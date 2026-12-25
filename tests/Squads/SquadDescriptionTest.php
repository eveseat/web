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
use Seat\Web\Models\Squads\Squad;
use Seat\Web\WebServiceProvider;

/**
 * Class SquadDescriptionTest.
 *
 * @package Seat\Tests\Web\Squads
 */
class SquadDescriptionTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.redis.client', 'mock');
    }

    protected function getPackageProviders($app)
    {
        return [
            RedisMockServiceProvider::class,
            WebServiceProvider::class,
        ];
    }

    private function purify(?string $html): string
    {
        $squad = new Squad;
        $squad->description = $html;

        return $squad->getAttributes()['description'];
    }

    public function testQuillFormattingIsKept()
    {
        $html = '<h2 class="ql-align-center">Title</h2>' .
            '<p class="ql-indent-2"><strong style="color: rgb(230, 0, 0);">red</strong> <span style="color: rgb(0, 138, 0);">green</span></p>' .
            '<ul><li class="ql-indent-1">item</li></ul>';

        $clean = $this->purify($html);

        $this->assertStringContainsString('<h2 class="ql-align-center">', $clean);
        $this->assertStringContainsString('<p class="ql-indent-2">', $clean);
        $this->assertStringContainsString('<strong style="color:rgb(230,0,0);">', $clean);
        $this->assertStringContainsString('<span style="color:rgb(0,138,0);">', $clean);
        $this->assertStringContainsString('<li class="ql-indent-1">', $clean);
    }

    public function testLinksKeepTargetAndSchemes()
    {
        $clean = $this->purify('<p><a href="https://x.test" target="_blank" rel="noopener noreferrer">a</a> <a href="mailto:ceo@corp.test">m</a> <a href="tel:+123">t</a></p>');

        $this->assertStringContainsString('<a href="https://x.test" target="_blank" rel="noopener noreferrer">', $clean);
        $this->assertStringContainsString('<a href="mailto:ceo@corp.test">', $clean);
        $this->assertStringContainsString('<a href="tel:+123">', $clean);
    }

    public function testScriptsAndHandlersAreStripped()
    {
        $html = '<p class="evil" onclick="x()">a</p><script>alert(1)</script><img src=x onerror=alert(1)>' .
            '<a href="javascript:alert(1)">b</a><span style="position: fixed; background: url(javascript:alert(1))">c</span>';

        $clean = $this->purify($html);

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('position', $clean);
        $this->assertStringNotContainsString('evil', $clean);
    }

    public function testRawStoredDescriptionIsPurifiedOnRead()
    {
        $squad = new Squad;
        $squad->setRawAttributes(['description' => '<p>old</p><script>alert(1)</script>']);

        $this->assertEquals('<p>old</p>', $squad->safe_description);
    }

    public function testDescriptionIsPurifiedOnWrite()
    {
        $squad = new Squad;
        $squad->description = '<p>new</p><script>alert(1)</script>';

        $this->assertEquals('<p>new</p>', $squad->getAttributes()['description']);
    }

    public function testLineBreaksAreKeptAsWritten()
    {
        $this->assertEquals('<p>a</p><p><br></p><p>b</p>', $this->purify('<p>a</p><p><br></p><p>b</p>'));
    }

    public function testNullDescriptionIsEmpty()
    {
        $this->assertSame('', $this->purify(null));
    }
}
