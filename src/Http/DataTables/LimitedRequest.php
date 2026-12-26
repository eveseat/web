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

namespace Seat\Web\Http\DataTables;

use Yajra\DataTables\Utilities\Request;

/**
 * Class LimitedRequest.
 *
 * Limits how many rows a table returns at once. By default, a missing length or a length
 * of -1 returns the entire table. Only exports can still do that.
 *
 * @package Seat\Web\Http\DataTables
 */
class LimitedRequest extends Request
{
    /**
     * @var bool
     */
    private bool $exporting = false;

    /**
     * Exports ask for every row by merging a length of -1, which users cannot do.
     *
     * @param  array  $input
     * @return $this
     */
    public function merge(array $input): static
    {
        if (($input['length'] ?? null) === -1)
            $this->exporting = true;

        $this->request->merge($input);

        return $this;
    }

    /**
     * @return bool
     */
    public function isPaginationable(): bool
    {
        return ! $this->exporting;
    }

    /**
     * @return int
     */
    public function length(): int
    {
        $max = config('web.config.datatables_max_length', 1000);
        $length = filter_var($this->request->input('length'), FILTER_VALIDATE_INT);

        return $length > 0 ? min($length, $max) : $max;
    }
}
