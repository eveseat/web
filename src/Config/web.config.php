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

return [
    'queue_status_update_time' => 10 * 1000, // milliseconds = seconds x 1,000
    'datatables_max_length' => 1000, // most rows a single table request can return, exports excluded

    // whether CEOs and directors can see the characters of their corporation without a SeAT role
    'ceo_director_character_access' => filter_var(env('CEO_DIRECTOR_CHARACTER_ACCESS', true), FILTER_VALIDATE_BOOLEAN),

    // whether CEOs and directors can see the pages of their corporation without a SeAT role
    'ceo_director_corporation_access' => filter_var(env('CEO_DIRECTOR_CORPORATION_ACCESS', true), FILTER_VALIDATE_BOOLEAN),

    // whether in-game roles, such as Accountant, open the matching pages of the corporation without a SeAT role
    'ingame_role_corporation_access' => filter_var(env('INGAME_ROLE_CORPORATION_ACCESS', true), FILTER_VALIDATE_BOOLEAN),
];
