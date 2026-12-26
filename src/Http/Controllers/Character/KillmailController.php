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

namespace Seat\Web\Http\Controllers\Character;

use Illuminate\Support\Facades\Gate;
use Seat\Eveapi\Models\Character\CharacterInfo;
use Seat\Eveapi\Models\Killmails\Killmail;
use Seat\Web\Http\Controllers\Controller;
use Seat\Web\Http\DataTables\Character\Military\KillMailDataTable;
use Seat\Web\Http\DataTables\Scopes\KillMailCharacterScope;

/**
 * Class KillmailController.
 *
 * @package Seat\Web\Http\Controllers\Character
 */
class KillmailController extends Controller
{
    /**
     * @param  \Seat\Eveapi\Models\Character\CharacterInfo  $character
     * @param  \Seat\Web\Http\DataTables\Character\Military\KillMailDataTable  $dataTable
     * @return mixed
     */
    public function index(CharacterInfo $character, KillMailDataTable $dataTable)
    {
        return $dataTable
            ->addScope(new KillMailCharacterScope(request()->input('characters', [])))
            ->render('web::character.killmails', compact('character'));
    }

    /**
     * @param  \Seat\Eveapi\Models\Character\CharacterInfo  $character
     * @param  \Seat\Eveapi\Models\Killmails\Killmail  $killmail
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function show(CharacterInfo $character, Killmail $killmail)
    {
        // the killmail may come from another character selected in the table
        $character_ids = $killmail->attackers->pluck('character_id')->push($killmail->victim->character_id);
        $has_access = $character_ids->contains($character->character_id) ||
            CharacterInfo::with('affiliation')->whereIn('character_id', $character_ids)->get()->contains(function ($participant) {
                return Gate::allows('character.killmail', $participant);
            });

        // or be listed without any character selected
        if (! $has_access)
            $has_access = (new KillMailCharacterScope)->apply(Killmail::where('killmail_id', $killmail->killmail_id))->exists();

        abort_unless($has_access, 404);

        return view('web::common.killmails.modals.show.content', compact('killmail'));
    }
}
