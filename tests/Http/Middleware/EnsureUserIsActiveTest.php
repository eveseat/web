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

namespace Seat\Tests\Web\Http\Middleware;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Lunaweb\RedisMock\Providers\RedisMockServiceProvider;
use Orchestra\Testbench\TestCase;
use Seat\Web\Models\User;
use Seat\Web\WebServiceProvider;

/**
 * Class EnsureUserIsActiveTest.
 *
 * @package Seat\Tests\Web\Http\Middleware
 */
class EnsureUserIsActiveTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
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

        // logging in and out is written to the security log
        Event::fake();

        // the way plugins register their pages
        Route::middleware(['web', 'auth'])->get('plugin', fn () => 'plugin page');
    }

    public function testActiveUserIsLetThrough()
    {
        $this->actingAs($this->user(true))->get('plugin')->assertOk();
    }

    public function testDisabledUserIsLoggedOut()
    {
        $this->actingAs($this->user(false))->get('plugin')
            ->assertRedirect(route('seatcore::auth.login'))
            ->assertSessionHas('error', trans('web::seat.account_disabled'));

        $this->assertGuest();
    }

    public function testDisabledUserGetsUnauthorizedOnAjax()
    {
        $this->actingAs($this->user(false))->getJson('plugin')->assertUnauthorized();

        $this->assertGuest();
    }

    public function testActiveUserCanImpersonateDisabledUser()
    {
        $this->actingAs($this->user(false))
            ->withSession(['impersonation_origin' => $this->user(true)])
            ->get('plugin')->assertOk();
    }

    public function testDisabledUserCannotKeepImpersonating()
    {
        $origin = $this->user(true);
        User::whereKey($origin->id)->update(['active' => false]);

        $this->actingAs($this->user(true))
            ->withSession(['impersonation_origin' => $origin])
            ->get('plugin')->assertRedirect(route('seatcore::auth.login'));

        $this->assertGuest();
    }

    public function testDisabledSuperuserCannotUseLogViewer()
    {
        $this->assertTrue(Gate::forUser($this->user(true, true))->allows('viewLogViewer'));
        $this->assertFalse(Gate::forUser($this->user(false, true))->allows('viewLogViewer'));
    }

    private function user(bool $active, bool $admin = false): User
    {
        return User::factory()->create(['active' => $active, 'admin' => $admin]);
    }
}
