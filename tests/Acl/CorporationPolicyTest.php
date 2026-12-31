<?php

/*
 * This file is part of SeAT
 *
 * Copyright (C) 2015 to 2020 Leon Jacobs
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

namespace Seat\Tests\Web\Acl;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Lunaweb\RedisMock\Providers\RedisMockServiceProvider;
use Orchestra\Testbench\TestCase;
use Seat\Eveapi\Models\Character\CharacterAffiliation;
use Seat\Eveapi\Models\Character\CharacterInfo;
use Seat\Eveapi\Models\Character\CharacterRole;
use Seat\Eveapi\Models\Corporation\CorporationInfo;
use Seat\Eveapi\Models\Corporation\CorporationRole;
use Seat\Eveapi\Models\RefreshToken;
use Seat\Web\Acl\EsiRolesMap;
use Seat\Web\Http\DataTables\Scopes\CorporationScope;
use Seat\Web\Http\Validation\StandingsExistingElementAdd;
use Seat\Web\Models\Acl\Permission;
use Seat\Web\Models\Acl\Role;
use Seat\Web\Models\User;
use Seat\Web\WebServiceProvider;

/**
 * Class CorporationPolicyTest.
 *
 * @package Seat\Tests\Web\Acl
 */
class CorporationPolicyTest extends TestCase
{
    /**
     * @param \Illuminate\Foundation\Application $app
     */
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

    /**
     * @param \Illuminate\Foundation\Application $app
     * @return array|string[]
     */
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

        $this->loadMigrationsFrom(realpath(__DIR__ . '/../database/migrations'));
    }

    /**
     * Test ACL corporation permissions as a random user.
     */
    public function testCorporationPermissionsAsGuest()
    {
        $permissions = array_keys(require __DIR__ . '/../../src/Config/Permissions/corporation.php');

        $user = User::factory()->create();

        $corporation = CorporationInfo::factory()->create();

        foreach ($permissions as $permission) {
            Redis::flushdb();

            $scope_permission = sprintf('corporation.%s', $permission);
            $this->assertFalse($user->can($scope_permission, $corporation));
        }
    }

    /**
     * Test ACL corporation permissions as a super-admin.
     */
    public function testCorporationPermissionsAsAdmin()
    {
        $permissions = array_keys(require __DIR__ . '/../../src/Config/Permissions/corporation.php');

        $user = User::factory()->create([
            'admin' => true,
        ]);

        $corporation = CorporationInfo::factory()->create();

        foreach ($permissions as $permission) {
            Redis::flushdb();

            $scope_permission = sprintf('corporation.%s', $permission);
            $this->assertTrue($user->can($scope_permission, $corporation));
        }
    }

    /**
     * Test ACL corporation permissions as CEO.
     */
    public function testCorporationPermissionsAsCeo()
    {
        Event::fake();

        $permissions = array_keys(require __DIR__ . '/../../src/Config/Permissions/corporation.php');

        $user = User::factory()->create();

        $ceo = CharacterInfo::factory()->create();
        $ceo->affiliation()->create([
            'corporation_id' => 1000001,
        ]);

        $corporation = CorporationInfo::factory()->create([
            'corporation_id' => 1000001,
            'ceo_id'         => $ceo->character_id,
        ]);

        RefreshToken::factory()->create([
            'character_id' => $ceo->character_id,
            'user_id'      => $user->id,
        ]);

        foreach ($permissions as $permission) {
            Redis::flushdb();

            $scope_permission = sprintf('corporation.%s', $permission);
            $this->assertTrue($user->can($scope_permission, $corporation));

            Redis::flushdb();
            config(['web.config.ceo_director_corporation_access' => false]);

            $this->assertFalse($user->can($scope_permission, $corporation));

            config(['web.config.ceo_director_corporation_access' => true]);
        }
    }

    /**
     * Test ACL corporation permissions without filters.
     */
    public function testCorporationPermissionsAsWildcard()
    {
        $permissions = array_keys(require __DIR__ . '/../../src/Config/Permissions/corporation.php');

        $user = User::factory()->create();

        $role = Role::factory()->create();
        $role->users()->save($user);

        $corporation = CorporationInfo::factory()->create();

        // seed role with all corporation permissions
        foreach ($permissions as $permission) {
            Redis::flushdb();

            $scope_permission = sprintf('corporation.%s', $permission);

            $role_permission = Permission::create([
                'title' => $scope_permission,
            ]);

            $role->permissions()->attach($role_permission->id);

            $this->assertTrue($user->can($scope_permission, $corporation));
        }
    }

    /**
     * Test ACL corporation permissions with character filters.
     */
    public function testCorporationPermissionsAsDelegatedCharacter()
    {
        // make sure this doesn't generate observer events that trigger the squads logic
        CharacterAffiliation::unsetEventDispatcher();

        $permissions = array_keys(require __DIR__ . '/../../src/Config/Permissions/corporation.php');

        $user = User::factory()->create();

        $role = Role::factory()->create();
        $role->users()->save($user);

        $corporation = CorporationInfo::factory()->create();

        $character = CharacterInfo::factory()->create();
        CharacterAffiliation::create([
            'character_id'   => $character->character_id,
            'corporation_id' => $corporation->corporation_id,
        ]);

        // seed role with all corporation permissions
        foreach ($permissions as $permission) {
            Redis::flushdb();

            $scope_permission = sprintf('corporation.%s', $permission);

            $role_permission = Permission::create([
                'title' => $scope_permission,
            ]);

            $role->permissions()->attach($role_permission->id, [
                'filters' => json_encode([
                    'character' => [
                        [
                            'id'   => $character->character_id,
                            'text' => $character->name,
                        ],
                    ],
                ]),
            ]);

            $this->assertFalse($user->can($scope_permission, $corporation));
        }
    }

    /**
     * Test ACL corporation permissions with corporation filters.
     */
    public function testCorporationPermissionsAsDelegatedCorporation()
    {
        $permissions = array_keys(require __DIR__ . '/../../src/Config/Permissions/corporation.php');

        $user = User::factory()->create();

        $role = Role::factory()->create();
        $role->users()->save($user);

        $corporations = CorporationInfo::factory(2)->create();
        $denied_corporation = $corporations->last();
        $granted_corporation = $corporations->first();

        // seed role with all corporation permissions
        foreach ($permissions as $permission) {
            Redis::flushdb();

            $scope_permission = sprintf('corporation.%s', $permission);

            $role_permission = Permission::create([
                'title' => $scope_permission,
            ]);

            $role->permissions()->attach($role_permission->id, [
                'filters' => json_encode([
                    'corporation' => [
                        [
                            'id'   => $granted_corporation->corporation_id,
                            'text' => $granted_corporation->name,
                        ],
                    ],
                ]),
            ]);

            $this->assertTrue($user->can($scope_permission, $granted_corporation));
            $this->assertFalse($user->can($scope_permission, $denied_corporation));
        }
    }

    /**
     * Test ACL corporation permissions with alliance filters.
     */
    public function testCorporationPermissionsAsDelegatedAlliance()
    {
        $permissions = array_keys(require __DIR__ . '/../../src/Config/Permissions/corporation.php');

        $user = User::factory()->create();

        $role = Role::factory()->create();
        $role->users()->save($user);

        $corporations = CorporationInfo::factory(2)->create();
        $denied_corporation = $corporations->first();
        $granted_corporation = $corporations->last();

        $granted_corporation->alliance_id = 99101010;
        $granted_corporation->save();

        // seed role with all corporation permissions
        foreach ($permissions as $permission) {
            Redis::flushdb();

            $scope_permission = sprintf('corporation.%s', $permission);

            $role_permission = Permission::create([
                'title' => $scope_permission,
            ]);

            $role->permissions()->attach($role_permission->id, [
                'filters' => json_encode([
                    'alliance' => [
                        [
                            'id'   => 99101010,
                            'text' => 'Testing Alliance',
                        ],
                    ],
                ]),
            ]);

            $this->assertTrue($user->can($scope_permission, $granted_corporation));
            $this->assertFalse($user->can($scope_permission, $denied_corporation));
        }
    }

    /**
     * Test ACL corporation permissions with alliance filters.
     */
    public function testCorporationPermissionAsDelegatedByInGameRole()
    {
        Event::fake();

        $user = User::factory()->create();

        $character = CharacterInfo::factory()->create();
        $corporation = CorporationInfo::factory()->create();

        CharacterAffiliation::create([
            'character_id'   => $character->character_id,
            'corporation_id' => $corporation->corporation_id,
        ]);

        RefreshToken::factory()->create([
            'character_id' => $character->character_id,
            'user_id'      => $user->id,
        ]);

        CharacterRole::create([
            'character_id' => $character->character_id,
            'role'         => 'Director',
            'scope'        => 'roles',
        ]);

        // seed role with all corporation permissions
        foreach (EsiRolesMap::DEFAULT_VALUES['Director'] as $permission) {
            Redis::flushdb();

            $this->assertTrue($user->can($permission, $corporation));

            Redis::flushdb();
            config(['web.config.ceo_director_corporation_access' => false]);

            $this->assertFalse($user->can($permission, $corporation));

            config(['web.config.ceo_director_corporation_access' => true]);
        }
    }

    /**
     * Test in-game roles when CEOs and directors have no access of their own.
     */
    public function testInGameRolesWithoutCeoAndDirectorAccess()
    {
        Event::fake();
        config(['web.config.ceo_director_corporation_access' => false]);

        $corporation = CorporationInfo::factory()->create();

        foreach ([['Accountant'], ['Accountant', 'Director']] as $roles) {
            $user = User::factory()->create();
            $character = CharacterInfo::factory()->create();

            CharacterAffiliation::create([
                'character_id'   => $character->character_id,
                'corporation_id' => $corporation->corporation_id,
            ]);

            RefreshToken::factory()->create([
                'character_id' => $character->character_id,
                'user_id'      => $user->id,
            ]);

            foreach ($roles as $role)
                CharacterRole::create([
                    'character_id' => $character->character_id,
                    'role'         => $role,
                    'scope'        => 'roles',
                ]);

            Redis::flushdb();

            $this->assertSame(! in_array('Director', $roles), $user->can('corporation.journal', $corporation));
        }
    }

    /**
     * Test that only CEOs and directors keep access when in-game roles don't open corporation pages.
     */
    public function testInGameRolesWithoutAccess()
    {
        Event::fake();

        foreach (['accountant', 'ceo', 'director from character', 'director from corporation'] as $case) {
            $user = User::factory()->create();
            $character = CharacterInfo::factory()->create();
            $corporation = CorporationInfo::factory()->create($case == 'ceo' ? ['ceo_id' => $character->character_id] : []);

            CharacterAffiliation::create([
                'character_id'   => $character->character_id,
                'corporation_id' => $corporation->corporation_id,
            ]);

            RefreshToken::factory()->create([
                'character_id' => $character->character_id,
                'user_id'      => $user->id,
            ]);

            if ($case == 'director from corporation')
                CorporationRole::create([
                    'corporation_id' => $corporation->corporation_id,
                    'character_id'   => $character->character_id,
                    'type'           => 'roles',
                    'role'           => 'Director',
                ]);
            else
                CharacterRole::create([
                    'character_id' => $character->character_id,
                    'role'         => $case == 'director from character' ? 'Director' : 'Accountant',
                    'scope'        => 'roles',
                ]);

            // character roles don't name their corporation, so on their own they never make someone a director
            // CEO and director access, in-game role access, expected result
            $settings = [
                [true, true, true],
                [true, false, in_array($case, ['ceo', 'director from corporation'])],
                [false, true, $case == 'accountant'],
                [false, false, false],
            ];

            foreach ($settings as [$ceo_director, $ingame_role, $expected]) {
                Redis::flushdb();
                config([
                    'web.config.ceo_director_corporation_access' => $ceo_director,
                    'web.config.ingame_role_corporation_access' => $ingame_role,
                ]);

                $this->assertSame($expected, $user->can('corporation.journal', $corporation), $case);
            }
        }
    }

    /**
     * Test the corporation list of a CEO.
     */
    public function testCorporationListAsCeo()
    {
        Event::fake();

        $user = User::factory()->create();
        $ceo = CharacterInfo::factory()->create();
        CorporationInfo::factory()->create(['ceo_id' => $ceo->character_id]);

        RefreshToken::factory()->create([
            'character_id' => $ceo->character_id,
            'user_id'      => $user->id,
        ]);

        $this->actingAs($user);

        foreach ([true, false] as $enabled) {
            config(['web.config.ceo_director_corporation_access' => $enabled]);

            $this->assertSame((int) $enabled, (new CorporationScope)->apply(CorporationInfo::query())->count());
        }
    }

    /**
     * Test the corporations a user can add to a standings profile, as CEO and from a role for another CEO.
     */
    public function testStandingsCorporationsAsCeo()
    {
        Event::fake();

        $user = User::factory()->create();
        $ceo = CharacterInfo::factory()->create();
        $other_ceo = CharacterInfo::factory()->create();
        $corporation = CorporationInfo::factory()->create(['ceo_id' => $ceo->character_id]);
        $other_corporation = CorporationInfo::factory()->create(['ceo_id' => $other_ceo->character_id]);

        RefreshToken::factory()->create([
            'character_id' => $ceo->character_id,
            'user_id'      => $user->id,
        ]);

        $role = Role::factory()->create();
        $role->users()->save($user);
        $role->permissions()->attach(Permission::create(['title' => 'corporation.summary'])->id, [
            'filters' => json_encode(['character' => [['id' => $other_ceo->character_id, 'text' => $other_ceo->name]]]),
        ]);

        $this->actingAs($user);

        foreach ([true, false] as $enabled) {
            config(['web.config.ceo_director_corporation_access' => $enabled]);

            $allowed = explode(',', str_replace('nullable|in:', '', (new StandingsExistingElementAdd)->rules()['corporation']));

            $this->assertSame($enabled, in_array($corporation->corporation_id, $allowed));
            $this->assertContains((string) $other_corporation->corporation_id, $allowed);
        }
    }

    /**
     * Test that in-game roles only point to permissions which exist.
     */
    public function testInGameRolesMapToExistingPermissions()
    {
        $permissions = array_map(
            fn ($name) => 'corporation.' . $name,
            array_keys(require __DIR__ . '/../../src/Config/Permissions/corporation.php')
        );

        foreach (EsiRolesMap::DEFAULT_VALUES as $mapped)
            foreach ($mapped as $permission)
                $this->assertContains($permission, $permissions);
    }

    /**
     * Test the pages opened by the project manager, contract manager and second container division roles.
     */
    public function testInGameRolesOpenMatchingPages()
    {
        Event::fake();

        $corporation = CorporationInfo::factory()->create();

        $roles = [
            'Project_Manager'  => 'corporation.projects',
            'Contract_Manager' => 'corporation.contract',
            'Container_Take_2' => 'corporation.asset_second_division',
        ];

        foreach ($roles as $role => $permission) {
            $user = User::factory()->create();
            $character = CharacterInfo::factory()->create();

            CharacterAffiliation::create([
                'character_id'   => $character->character_id,
                'corporation_id' => $corporation->corporation_id,
            ]);

            RefreshToken::factory()->create([
                'character_id' => $character->character_id,
                'user_id'      => $user->id,
            ]);

            CharacterRole::create([
                'character_id' => $character->character_id,
                'role'         => $role,
                'scope'        => 'roles',
            ]);

            Redis::flushdb();

            $this->assertTrue($user->can($permission, $corporation));
            $this->assertFalse($user->can('corporation.asset_first_division', $corporation));
        }
    }
}
