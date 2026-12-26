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

namespace Seat\Web\Http\Validation\Custom;

use InvalidArgumentException;

/**
 * Class PublicUrl.
 *
 * @package Seat\Web\Http\Validation\Custom
 */
class PublicUrl
{
    /**
     * Special use ranges php's private and reserved flags let through.
     *
     * @var string[]
     */
    const BLOCKED_RANGES = [
        '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15',
        '192.88.99.0/24', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4',
        // public v6 is 2000::/3, block the rest of the space
        '::/3', '4000::/2', '8000::/1',
        '2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20',
    ];

    /**
     * @param  $attribute
     * @param  $value
     * @param  $parameters
     * @param  $validator
     * @return bool
     */
    public function validate($attribute, $value, $parameters, $validator)
    {
        if (! is_string($value))
            return false;

        $parts = parse_url($value);

        if (! isset($parts['scheme'], $parts['host']))
            return false;

        if (! in_array(strtolower($parts['scheme']), ['http', 'https']))
            return false;

        // v6 literals come wrapped in brackets
        $host = trim($parts['host'], '[]');

        $ips = [];

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            array_push($ips, $host);
        } else {
            // every A and AAAA record, guzzle may connect to any of them
            foreach (gethostbynamel($host) ?: [] as $ip)
                array_push($ips, $ip);

            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record)
                array_push($ips, $record['ipv6']);
        }

        if (count($ips) == 0)
            return false;

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip))
                return false;
        }

        return true;
    }

    /**
     * Guzzle on_redirect hook, a public uri can still redirect somewhere internal.
     *
     * @param  \Psr\Http\Message\RequestInterface  $request
     * @param  \Psr\Http\Message\ResponseInterface  $response
     * @param  \Psr\Http\Message\UriInterface  $uri
     */
    public function onRedirect($request, $response, $uri)
    {
        if (! $this->validate('uri', (string) $uri, [], null))
            throw new InvalidArgumentException('Redirect to a non-public host: ' . $uri);
    }

    /**
     * @param  string  $ip
     * @return bool
     */
    private function isPublicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
            return false;

        foreach (self::BLOCKED_RANGES as $range) {
            if ($this->inRange($ip, $range))
                return false;
        }

        return true;
    }

    /**
     * @param  string  $ip
     * @param  string  $range
     * @return bool
     */
    private function inRange(string $ip, string $range): bool
    {
        [$net, $bits] = explode('/', $range);

        $ip = inet_pton($ip);
        $net = inet_pton($net);

        // v4 against a v6 range or the other way round
        if (strlen($ip) != strlen($net))
            return false;

        $bytes = intdiv((int) $bits, 8);

        if (substr($ip, 0, $bytes) !== substr($net, 0, $bytes))
            return false;

        $rest = $bits % 8;

        if ($rest == 0)
            return true;

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($ip[$bytes]) & $mask) == (ord($net[$bytes]) & $mask);
    }
}
