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

namespace Seat\Tests\Web\Http\DataTables;

use Lunaweb\RedisMock\Providers\RedisMockServiceProvider;
use Orchestra\Testbench\TestCase;
use Seat\Eveapi\Models\Character\CharacterAffiliation;
use Seat\Eveapi\Models\Character\CharacterInfo;
use Seat\Eveapi\Models\Corporation\CorporationInfo;
use Seat\Eveapi\Models\Corporation\CorporationRole;
use Seat\Eveapi\Models\RefreshToken;
use Seat\Web\Http\DataTables\Scopes\CharacterScope;
use Seat\Web\Models\User;
use Seat\Web\WebServiceProvider;

/**
 * Class CharacterScopeTest.
 *
 * @package Seat\Tests\Web\Http\DataTables
 */
class CharacterScopeTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadMigrationsFrom(realpath(__DIR__ . '/../../database/migrations'));

        CharacterAffiliation::unsetEventDispatcher();
    }

    public function testCeoOfTwoCorporationsSeesMembersOfBoth()
    {
        $user = User::factory()->create();
        $ceo = $this->ownedCharacter($user);

        $members = $this->corporationWithMembers(3, ['ceo_id' => $ceo->character_id])
            ->merge($this->corporationWithMembers(2, ['ceo_id' => $ceo->character_id]));
        $this->corporationWithMembers(2);

        $this->assertVisible($user, $members->push($ceo));
    }

    public function testDirectorsInTwoCorporationsSeeMembersOfBoth()
    {
        $user = User::factory()->create();
        $expected = collect();

        foreach ([3, 2] as $count) {
            $director = $this->ownedCharacter($user);
            $members = $this->corporationWithMembers($count);
            $corporation_id = $members->first()->affiliation->corporation_id;

            $director->affiliation()->create(['corporation_id' => $corporation_id]);
            CorporationRole::create([
                'corporation_id' => $corporation_id,
                'character_id' => $director->character_id,
                'type' => 'roles',
                'role' => 'Director',
            ]);

            $expected = $expected->merge($members)->push($director);
        }
        $this->corporationWithMembers(2);

        $this->assertVisible($user, $expected);
    }

    public function testCeoSeesOnlyOwnCharactersWhenTurnedOff()
    {
        config(['web.config.ceo_director_character_access' => false]);

        $user = User::factory()->create();
        $ceo = $this->ownedCharacter($user);
        $this->corporationWithMembers(2, ['ceo_id' => $ceo->character_id]);

        $this->assertVisible($user, collect([$ceo]));
    }

    private function ownedCharacter(User $user): CharacterInfo
    {
        $character = CharacterInfo::factory()->create();
        RefreshToken::factory()->create([
            'character_id' => $character->character_id,
            'user_id' => $user->id,
        ]);

        return $character;
    }

    private function corporationWithMembers(int $count, array $attributes = [])
    {
        $corporation = CorporationInfo::factory()->create($attributes);

        return CharacterInfo::factory($count)->create()->each(function ($character) use ($corporation) {
            $character->affiliation()->create(['corporation_id' => $corporation->corporation_id]);
        })->toBase();
    }

    private function assertVisible(User $user, $characters): void
    {
        $this->actingAs($user);

        $visible = (new CharacterScope)->apply(CharacterInfo::query())->pluck('character_id');

        $this->assertEqualsCanonicalizing($characters->pluck('character_id')->all(), $visible->all());
    }
}
