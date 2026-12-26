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

namespace Seat\Tests\Web\Http\Validation;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Seat\Web\Http\Controllers\Configuration\SeatController;
use Seat\Web\Http\Validation\Custom\PublicUrl;

/**
 * Class PublicUrlTest.
 *
 * @package Seat\Tests\Web\Http\Validation
 */
class PublicUrlTest extends TestCase
{
    private function passes(string $url): bool
    {
        return (new PublicUrl)->validate('uri', $url, [], null);
    }

    public function testPublicAddressesPass()
    {
        $this->assertTrue($this->passes('https://1.1.1.1/repos/eveseat/web/releases'));
        $this->assertTrue($this->passes('http://8.8.8.8/CHANGELOG.md'));
        $this->assertTrue($this->passes('https://[2606:4700:4700::1111]/CHANGELOG.md'));
    }

    public function testInternalAddressesAreRejected()
    {
        foreach ([
            'http://127.0.0.1/', 'http://localhost/', 'http://10.0.0.5/', 'http://172.16.0.1/',
            'http://192.168.1.1/', 'http://169.254.169.254/latest/meta-data/', 'http://0.0.0.0/',
            'http://100.64.0.1/', 'http://100.100.100.200/', 'http://[::1]/', 'http://[::ffff:127.0.0.1]/', 'http://[::7f00:1]/',
        ] as $url)
            $this->assertFalse($this->passes($url), $url);
    }

    public function testSpecialUseRangesAreRejected()
    {
        foreach ([
            '192.0.0.1', '192.0.2.1', '198.18.0.1', '198.51.100.7', '203.0.113.9', '224.0.0.1',
            '64:ff9b::7f00:1', '2002:7f00:1::', '2001:db8::1', 'fec0::1', 'ff02::1',
            '::7f00:1', '::ffff:0:a9fe:a9fe', '2001::1', '3fff::1', '100::1', 'fd00::1', 'fe80::1', '192.88.99.1',
        ] as $ip) {
            $method = new \ReflectionMethod(PublicUrl::class, 'isPublicIp');
            $method->setAccessible(true);

            $this->assertFalse($method->invoke(new PublicUrl, $ip), $ip);
        }
    }

    public function testNonStringIsRejected()
    {
        $this->assertFalse((new PublicUrl)->validate('uri', ['x'], [], null));
        $this->assertFalse((new PublicUrl)->validate('uri', null, [], null));
    }

    public function testRedirectToInternalHostIsRefused()
    {
        $this->expectException(InvalidArgumentException::class);

        $this->fetch([new Response(302, ['Location' => 'http://169.254.169.254/latest/']), new Response(200)]);
    }

    public function testRedirectToPublicHostIsFollowed()
    {
        $response = $this->fetch([new Response(302, ['Location' => 'https://8.8.8.8/next']), new Response(200, [], 'ok')]);

        $this->assertEquals('ok', (string) $response->getBody());
    }

    /**
     * Send a request with the client the changelog controller uses.
     */
    private function fetch(array $responses): Response
    {
        $method = new \ReflectionMethod(SeatController::class, 'getChangelogClient');
        $client = $method->invoke(new SeatController);

        return $client->request('GET', 'https://1.1.1.1/start', [
            'handler' => HandlerStack::create(new MockHandler($responses)),
        ]);
    }

    public function testNonHttpSchemesAreRejected()
    {
        foreach (['file:///etc/passwd', 'gopher://1.1.1.1/', 'ftp://1.1.1.1/', 'not a url'] as $url)
            $this->assertFalse($this->passes($url), $url);
    }

    public function testUnresolvableHostIsRejected()
    {
        $this->assertFalse($this->passes('http://does-not-exist.invalid/'));
    }
}
