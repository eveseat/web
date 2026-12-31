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

namespace Seat\Tests\Web\Squads;

use Lunaweb\RedisMock\Providers\RedisMockServiceProvider;
use Orchestra\Testbench\TestCase;
use Seat\Web\Models\Acl\Role;
use Seat\Web\Models\Squads\Squad;
use Seat\Web\Models\User;
use Seat\Web\WebServiceProvider;

/**
 * Class HiddenSquadTest.
 *
 * @package Seat\Tests\Web\Squads
 */
class HiddenSquadTest extends TestCase
{
    /**
     * @param  \Illuminate\Foundation\Application  $app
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
     * @param  \Illuminate\Foundation\Application  $app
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
     * A moderator must not take away roles the member also gets from a squad the moderator can't see.
     */
    public function testKickKeepsRolesFromHiddenSquad()
    {
        $member = User::factory()->create(['id' => 10]);
        $moderator = User::factory()->create(['id' => 11]);
        $shared_role = Role::factory()->create(['id' => 1]);
        $other_role = Role::factory()->create(['id' => 2]);

        $manual = $this->createSquad('manual', [$shared_role, $other_role]);
        $manual->moderators()->save($moderator);
        $manual->members()->save($member);

        $hidden = $this->createSquad('hidden', [$shared_role]);
        $hidden->members()->save($member);

        $this->actingAs($moderator);
        $this->assertNull(Squad::find($hidden->id));

        $manual->members()->detach($member->id);

        $this->assertEquals([$shared_role->id], $member->roles()->pluck('id')->all());
    }

    /**
     * Taking a role off one squad must not take it from members who also get it from another squad.
     */
    public function testRemovedRoleIsKeptFromOtherSquad()
    {
        $member = User::factory()->create(['id' => 10]);
        $other_member = User::factory()->create(['id' => 11]);
        $role = Role::factory()->create(['id' => 1]);

        $manual = $this->createSquad('manual', [$role]);
        $manual->members()->saveMany([$member, $other_member]);

        $hidden = $this->createSquad('hidden', [$role]);
        $hidden->members()->save($member);

        // someone who can't see the hidden squad
        $this->actingAs($other_member);
        $manual->roles()->detach($role->id);

        $this->assertTrue($member->roles()->exists());
        $this->assertFalse($other_member->roles()->exists());

        $this->actingAs($member);
        $hidden->roles()->detach($role->id);

        $this->assertFalse($member->roles()->exists());
    }

    /**
     * Deleting a squad takes its roles from the members, unless another squad still grants them.
     */
    public function testDeletedSquadTakesItsRoles()
    {
        $member = User::factory()->create(['id' => 10]);
        $shared_role = Role::factory()->create(['id' => 1]);
        $other_role = Role::factory()->create(['id' => 2]);

        $manual = $this->createSquad('manual', [$shared_role, $other_role]);
        $manual->members()->save($member);

        $hidden = $this->createSquad('hidden', [$shared_role]);
        $hidden->members()->save($member);

        $manual->delete();
        $this->assertEquals([$shared_role->id], $member->roles()->pluck('id')->all());

        $hidden->delete();
        $this->assertFalse($member->roles()->exists());
    }

    /**
     * @param  string  $type
     * @param  array  $roles
     * @return \Seat\Web\Models\Squads\Squad
     */
    private function createSquad(string $type, array $roles = []): Squad
    {
        $squad = Squad::create([
            'name' => $type,
            'description' => 'Some description',
            'type' => $type,
            'filters' => '{}',
        ]);

        $squad->roles()->saveMany($roles);

        return $squad;
    }
}
