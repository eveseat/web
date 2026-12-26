<?php

/*
 * This file is part of SeAT
 *
 * Copyright (C) 2015 to present Leon Jacobs
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, write to the Free Software Foundation, Inc.,
 * 51 Franklin Street, Fifth Floor, Boston, MA 02110-1301 USA.
 */

namespace Seat\Tests\Web\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Lunaweb\RedisMock\Providers\RedisMockServiceProvider;
use Orchestra\Testbench\TestCase;
use Seat\Eveapi\Models\Character\CharacterInfo;
use Seat\Eveapi\Models\Corporation\CorporationInfo;
use Seat\Eveapi\Models\Killmails\Killmail;
use Seat\Web\Http\Controllers\Character\AssetsController as CharacterAssetsController;
use Seat\Web\Http\Controllers\Character\ContractsController as CharacterContractsController;
use Seat\Web\Http\Controllers\Character\KillmailController;
use Seat\Web\Http\Controllers\Character\MailController;
use Seat\Web\Http\Controllers\Corporation\AssetsController as CorporationAssetsController;
use Seat\Web\Http\Controllers\Corporation\ContractsController as CorporationContractsController;
use Seat\Web\Http\Controllers\Corporation\KillmailsController;
use Seat\Web\Http\Controllers\Corporation\ProjectController;
use Seat\Web\Http\Controllers\Squads\ApplicationsController;
use Seat\Web\Http\Controllers\Tools\NotesController;
use Seat\Web\Http\Validation\NewIntelNote;
use Seat\Web\Models\Squads\Squad;
use Seat\Web\Models\UniverseMoonReport;
use Seat\Web\Models\User;
use Seat\Web\WebServiceProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Class EntityAccessTest.
 *
 * @package Seat\Tests\Web\Http\Controllers
 */
class EntityAccessTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);
        $app['config']->set('database.redis.client', 'mock');
    }

    protected function getPackageProviders($app)
    {
        return [
            RedisMockServiceProvider::class,
            WebServiceProvider::class,
        ];
    }

    public function testDeleteRoutesRequireSuperuser()
    {
        foreach (['character', 'corporation', 'alliance'] as $entity) {
            $route = Route::getRoutes()->getByName("seatcore::$entity.destroy");

            $this->assertContains('can:global.superuser', $route->gatherMiddleware(), $entity);
        }
    }

    /**
     * Grant abilities on the entity with ID 1 only.
     */
    private function actWith(string ...$abilities)
    {
        // refused checks are written to the security log
        Event::fake();

        $this->be((new User)->forceFill(['id' => 5]));

        foreach ($abilities as $ability)
            Gate::define($ability, fn ($user, $entity) => $entity->getKey() == 1);
    }

    private function table(string $name, array $columns, array ...$rows)
    {
        Schema::create($name, function (Blueprint $table) use ($columns) {
            foreach ($columns as $column)
                $table->string($column)->nullable();
        });

        DB::table($name)->insert(array_map(fn ($row) => array_combine($columns, $row), $rows));
    }

    private function character(): CharacterInfo
    {
        return (new CharacterInfo)->forceFill(['character_id' => 1]);
    }

    private function corporation(): CorporationInfo
    {
        return (new CorporationInfo)->forceFill(['corporation_id' => 1]);
    }

    private function assertStatus(int $status, callable $call)
    {
        try {
            $call();
        } catch (ModelNotFoundException $e) {
            $this->assertEquals($status, 404);

            return;
        } catch (AuthorizationException $e) {
            $this->assertEquals($status, 403);

            return;
        } catch (HttpException $e) {
            $this->assertEquals($status, $e->getStatusCode());

            return;
        }

        $this->fail('Access was granted.');
    }

    public function testCharacterAssetsAreLimitedToTheirOwner()
    {
        $this->table('character_assets', ['item_id', 'character_id'], [10, 1], [20, 2]);

        foreach (['getFitting', 'getContainer'] as $method) {
            $open = fn ($id) => (new CharacterAssetsController)->$method($this->character(), $id);

            $this->assertEquals(10, $open(10)->getData()['asset']->item_id);
            $this->assertStatus(404, fn () => $open(20));
        }
    }

    public function testCorporationAssetsAreLimitedToTheirOwnerAndDivision()
    {
        $this->actWith('corporation.asset_first_division');
        Gate::define('corporation.asset_second_division', fn () => false);
        $this->table('corporation_divisions', ['corporation_id', 'type']);
        $this->table('corporation_assets', ['item_id', 'corporation_id', 'location_id', 'location_flag'],
            [10, 1, 99, 'CorpSAG1'], [11, 1, 10, 'Unlocked'], [12, 1, 99, 'CorpDeliveries'],
            [20, 1, 99, 'CorpSAG2'], [21, 1, 20, 'Unlocked'], [30, 1, 99, 'OfficeFolder'], [40, 2, 99, 'CorpSAG1']);

        foreach (['getFitting', 'getContainer'] as $method) {
            $open = fn ($id) => (new CorporationAssetsController)->$method($this->corporation(), $id);

            foreach ([10, 11, 12] as $id)
                $this->assertEquals($id, $open($id)->getData()['asset']->item_id);

            foreach ([20 => 403, 21 => 403, 30 => 404, 40 => 404] as $id => $status)
                $this->assertStatus($status, fn () => $open($id));
        }
    }

    public function testNotesRequireIntelAccess()
    {
        $this->actWith('character.intel');
        $this->table('character_infos', ['character_id'], [1], [2]);
        $this->table('notes', ['id', 'object_type', 'object_id', 'title', 'note', 'created_at', 'updated_at'],
            [1, CharacterInfo::class, 1, 'a', 'mine', null, null],
            [2, CharacterInfo::class, 2, 'b', 'other', null, null],
            [3, 'Some\Plugin', 1, 'c', 'plugin', null, null]);

        $controller = new NotesController;
        $form = fn ($type, $id) => new NewIntelNote(['object_type' => $type, 'object_id' => $id, 'title' => 'x', 'note' => 'y']);

        $this->assertEquals('mine', $controller->show(1)->getData()->note);

        foreach ([2, 3] as $id) {
            $this->assertStatus(403, fn () => $controller->show($id));
            $this->assertStatus(403, fn () => $controller->update($form(null, null), $id));
            $this->assertStatus(403, fn () => $controller->destroy($id));
        }

        $this->assertStatus(403, fn () => $controller->store($form(CharacterInfo::class, 2)));
        $this->assertStatus(403, fn () => $controller->store($form('Some\Plugin', 1)));

        $rules = (new NewIntelNote)->rules();
        $this->assertTrue(Validator::make($form(CharacterInfo::class, '1')->all(), $rules)->passes());
        $this->assertTrue(Validator::make(['title' => 'x', 'note' => 'y'], $rules)->passes());
        $this->assertFalse(Validator::make($form(CharacterInfo::class, '1.9')->all(), $rules)->passes());
        $this->assertFalse(Validator::make($form(['x'], 1)->all(), $rules)->passes());

        $this->assertEquals(['mine', 'other', 'plugin'], DB::table('notes')->pluck('note')->all());

        $controller->update($form(null, null), 1);
        $this->assertEquals('y', DB::table('notes')->where('id', 1)->value('note'));

        $controller->destroy(1);
        $this->assertEquals(2, DB::table('notes')->count());
    }

    public function testMailRequiresAccessToARecipient()
    {
        $this->actWith('character.mail');
        $this->table('character_infos', ['character_id'], [1], [2], [3]);
        $this->table('mail_headers', ['mail_id', 'from'], [100, 2], [200, 1], [400, 2], [500, 2]);
        $this->table('mail_bodies', ['mail_id', 'body']);
        $this->table('mail_recipients', ['mail_id', 'recipient_id', 'recipient_type'],
            [100, 1, 'character'], [100, 2, 'character'], [200, 2, 'character'],
            [400, 700, 'corporation'], [500, 1, 'mailing_list']);
        $this->table('character_affiliations', ['character_id', 'corporation_id', 'alliance_id']);
        $this->table('refresh_tokens', ['character_id', 'user_id', 'deleted_at']);
        $this->table('roles', ['id'], [1]);
        $this->table('role_user', ['role_id', 'user_id'], [1, 5]);
        $this->table('permissions', ['id', 'title'], [1, 'character.mail']);
        $this->table('permission_role', ['permission_id', 'role_id', 'not', 'filters'],
            [1, 1, 0, '{"corporation":[{"id":700,"text":"x"}]}']);
        $this->table('universe_names', ['entity_id', 'name', 'category']);

        $controller = new MailController;

        $this->assertEquals(100, $controller->show($this->character(), 100)->getData()['mail']->mail_id);
        // opened from the page of another character
        $other = (new CharacterInfo)->forceFill(['character_id' => 3]);
        $this->assertEquals(100, $controller->show($other, 100)->getData()['mail']->mail_id);

        // addressed to a corporation the user has mail access to
        $this->assertEquals(400, $controller->show($other, 400)->getData()['mail']->mail_id);

        $this->assertStatus(404, fn () => $controller->show($this->character(), 500));
        $this->assertStatus(404, fn () => $controller->show($this->character(), 200));
        $this->assertStatus(404, fn () => $controller->show($this->character(), 300));
    }

    public function testKillmailsRequireAParticipant()
    {
        $this->actWith('character.killmail');
        $this->table('character_infos', ['character_id'], [1], [2], [3]);
        $this->table('character_affiliations', ['character_id', 'corporation_id', 'alliance_id']);
        $this->table('refresh_tokens', ['character_id', 'user_id', 'deleted_at']);
        $this->table('roles', ['id']);
        $this->table('role_user', ['role_id', 'user_id']);
        $this->table('killmails', ['killmail_id'], [100], [200], [300]);
        $this->table('killmail_victims', ['killmail_id', 'character_id', 'corporation_id'], [100, 2, 2], [200, 1, 1], [300, 2, 2]);
        $this->table('killmail_attackers', ['killmail_id', 'character_id', 'corporation_id'], [100, 1, 1], [200, 2, 2], [300, 2, 2]);

        $other = (new CharacterInfo)->forceFill(['character_id' => 3]);

        foreach ([100, 200] as $id) {
            $killmail = Killmail::find($id);

            // from its own page, the page of another character and the corporation
            $this->assertEquals($id, (new KillmailController)->show($this->character(), $killmail)->getData()['killmail']->killmail_id);
            $this->assertEquals($id, (new KillmailController)->show($other, $killmail)->getData()['killmail']->killmail_id);
            $this->assertEquals($id, (new KillmailsController)->show($this->corporation(), $killmail)->getData()['killmail']->killmail_id);
        }

        $this->assertStatus(404, fn () => (new KillmailController)->show($this->character(), Killmail::find(300)));
        $this->assertStatus(404, fn () => (new KillmailsController)->show($this->corporation(), Killmail::find(300)));
    }

    public function testProjectDescriptionsArePurified()
    {
        $this->table('corporation_projects', ['id', 'corporation_id', 'creator_id', 'description', 'configuration'],
            ['abc', 1, null, 'Bring<br>ore<script>alert(1)</script>', null]);
        $this->table('corporation_project_contributors', ['project_id', 'corporation_project_id']);
        $this->table('universe_names', ['entity_id', 'name', 'category']);

        $this->assertEquals('Bring<br>ore', (new ProjectController)->getProject($this->corporation(), 'abc')->getData()['description']);
    }

    public function testContractsAndProjectsAreLimitedToTheirOwner()
    {
        $this->table('character_contracts', ['character_id', 'contract_id'], [2, 20]);
        $this->table('corporation_contracts', ['corporation_id', 'contract_id'], [2, 20]);
        $this->table('contract_details', ['contract_id'], [20]);
        $this->table('corporation_projects', ['id', 'corporation_id'], ['abc', 2]);

        $this->assertStatus(404, fn () => (new CharacterContractsController)->show($this->character(), 20));
        $this->assertStatus(404, fn () => (new CorporationContractsController)->show($this->corporation(), 20));
        $this->assertStatus(404, fn () => (new ProjectController)->getProject($this->corporation(), 'abc'));
    }

    public function testApplicationsAreLimitedToTheirSquad()
    {
        $this->table('squad_applications', ['application_id', 'squad_id', 'user_id', 'message'], [20, 2, 6, 'hi']);

        $squad = (new Squad)->forceFill(['id' => 1]);

        foreach (['show', 'approve', 'reject'] as $method)
            $this->assertStatus(404, fn () => (new ApplicationsController)->$method($squad, 20));

        $this->assertEquals(1, DB::table('squad_applications')->count());
    }

    public function testMoonNotesArePurified()
    {
        $moon = new UniverseMoonReport;
        $moon->notes = '<p>new</p><script>alert(1)</script>';
        $this->assertEquals('<p>new</p>', $moon->notes);

        $moon->setRawAttributes(['notes' => '<p>old</p><script>alert(1)</script>']);
        $this->assertEquals('<p>old</p>', $moon->safe_notes);
    }
}
