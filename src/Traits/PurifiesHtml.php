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

namespace Seat\Web\Traits;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Trait PurifiesHtml.
 *
 * @package Seat\Web\Traits
 */
trait PurifiesHtml
{
    /**
     * @param  string|null  $html
     * @return string
     */
    protected static function purifyHtml(?string $html): string
    {
        $cache = storage_path('framework/cache/htmlpurifier');

        if (! is_dir($cache))
            @mkdir($cache, 0755, true);

        // tags and classes the quill toolbar produces
        $config = HTMLPurifier_Config::createDefault();
        // keeps <br> as quill writes it
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
        $config->set('HTML.Allowed', 'p[class],br,span[style],strong[style],em[style],u[style],s[style],a[href|target|rel|style],ul,ol,li[class],h1[class],h2[class],h3[class],h4[class],h5[class],h6[class],blockquote[class]');
        $config->set('Attr.AllowedClasses', [
            'ql-align-center', 'ql-align-right', 'ql-align-justify',
            'ql-indent-1', 'ql-indent-2', 'ql-indent-3', 'ql-indent-4',
            'ql-indent-5', 'ql-indent-6', 'ql-indent-7', 'ql-indent-8',
        ]);
        $config->set('CSS.AllowedProperties', ['color']);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('Attr.AllowedRel', ['noopener', 'noreferrer']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);

        // purifier warns on an unwritable cache, skip it instead
        if (is_writable($cache))
            $config->set('Cache.SerializerPath', $cache);
        else
            $config->set('Cache.DefinitionImpl', null);

        return (new HTMLPurifier($config))->purify($html ?? '');
    }
}
