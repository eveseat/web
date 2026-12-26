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

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lunaweb\RedisMock\Providers\RedisMockServiceProvider;
use Orchestra\Testbench\TestCase;
use Seat\Web\WebServiceProvider;
use Yajra\DataTables\ButtonsServiceProvider;
use Yajra\DataTables\DataTablesServiceProvider;
use Yajra\DataTables\HtmlServiceProvider;
use Yajra\DataTables\Services\DataTable;

/**
 * Class LimitedRequestTest.
 *
 * @package Seat\Tests\Web\Http\DataTables
 */
class LimitedRequestTest extends TestCase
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
            DataTablesServiceProvider::class,
            HtmlServiceProvider::class,
            ButtonsServiceProvider::class,
            WebServiceProvider::class,
        ];
    }

    /**
     * @dataProvider lengths
     */
    public function testTableRequestsAreLimited(array $input, int $expected)
    {
        $this->app->instance('request', Request::create('/', 'GET', $input));

        $response = $this->table()->ajax()->getData(true);

        $this->assertCount($expected, $response['data']);
        $this->assertSame(1500, $response['recordsTotal']);
    }

    public static function lengths(): array
    {
        return [
            'no parameters'       => [[], 1000],
            'missing length'      => [['draw' => 1, 'start' => 0], 1000],
            'missing start'       => [['draw' => 1, 'length' => 25], 25],
            'all rows'            => [['draw' => 1, 'start' => 0, 'length' => -1], 1000],
            'all rows, as export' => [['action' => 'csv', 'start' => 0, 'length' => -1], 1000],
            'too many rows'       => [['draw' => 1, 'start' => 0, 'length' => 999999], 1000],
            'not a number'        => [['draw' => 1, 'start' => 0, 'length' => 'abc'], 1000],
            'usual page'          => [['draw' => 1, 'start' => 0, 'length' => 25], 25],
            'last page'           => [['draw' => 1, 'start' => 1000, 'length' => 1000], 500],
        ];
    }

    public function testExportsContainEveryRow()
    {
        $this->app->instance('request', Request::create('/', 'GET', ['action' => 'csv', 'start' => 0, 'length' => 25]));

        $table = $this->table();
        $export = new \ReflectionMethod($table, 'getAjaxResponseData');

        $this->assertCount(1500, $export->invoke($table));
    }

    private function table(): DataTable
    {
        return new class extends DataTable {
            public function ajax(): JsonResponse
            {
                return datatables()->collection(collect(range(1, 1500))->map(fn ($id) => ['id' => $id]))->make(true);
            }
        };
    }
}
