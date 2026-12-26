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

namespace Seat\Web\Http\Controllers\Corporation;

use Illuminate\Support\Facades\Gate;
use Seat\Eveapi\Models\Corporation\CorporationDivision;
use Seat\Eveapi\Models\Corporation\CorporationInfo;
use Seat\Web\Http\Controllers\Controller;
use Seat\Web\Http\DataTables\Corporation\Intel\Assets\DataTable;
use Seat\Web\Http\DataTables\Scopes\CorporationAssetDivisionsScope;
use Seat\Web\Http\DataTables\Scopes\CorporationScope;

/**
 * Class AssetsController.
 *
 * @package Seat\Web\Http\Controllers\Corporation
 */
class AssetsController extends Controller
{
    /**
     * Permission required by each hangar division.
     *
     * @var string[]
     */
    const DIVISION_PERMISSIONS = [
        1 => 'corporation.asset_first_division',
        2 => 'corporation.asset_second_division',
        3 => 'corporation.asset_third_division',
        4 => 'corporation.asset_fourth_division',
        5 => 'corporation.asset_fifth_division',
        6 => 'corporation.asset_sixth_division',
        7 => 'corporation.asset_seventh_division',
    ];

    /**
     * @param  \Seat\Eveapi\Models\Corporation\CorporationInfo  $corporation
     * @param  \Seat\Web\Http\DataTables\Corporation\Intel\Assets\DataTable  $dataTable
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function getAssets(CorporationInfo $corporation, DataTable $dataTable)
    {
        $division_ids = [];

        foreach (self::DIVISION_PERMISSIONS as $division_id => $ability) {
            if (Gate::allows($ability, $corporation))
                array_push($division_ids, $division_id);
        }

        return $dataTable->addScope(new CorporationScope('corporation.asset', [$corporation->corporation_id]))
            ->addScope(new CorporationAssetDivisionsScope($division_ids))
            ->render('web::corporation.assets.assets', compact('corporation'));
    }

    /**
     * @param  \Seat\Eveapi\Models\Corporation\CorporationInfo  $corporation
     * @param  int  $item_id
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function getFitting(CorporationInfo $corporation, int $item_id)
    {
        $asset = $this->getAsset($corporation, $item_id);

        return view('web::common.assets.modals.fitting.content', compact('asset'));
    }

    /**
     * @param  \Seat\Eveapi\Models\Corporation\CorporationInfo  $corporation
     * @param  int  $item_id
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function getContainer(CorporationInfo $corporation, int $item_id)
    {
        $asset = $this->getAsset($corporation, $item_id);
        $divisions = CorporationDivision::where('corporation_id', $corporation->corporation_id)->where('type', 'hangar')->get();

        return view('web::corporation.assets.modals.container.content', compact('asset', 'divisions'));
    }

    /**
     * @param  \Seat\Eveapi\Models\Corporation\CorporationInfo  $corporation
     * @param  int  $item_id
     * @return \Seat\Eveapi\Models\Assets\CorporationAsset
     */
    private function getAsset(CorporationInfo $corporation, int $item_id)
    {
        $asset = $parent = $corporation->assets()->findOrFail($item_id);

        // only the outermost container or ship knows its division
        while ($parent && ! preg_match('/^(AssetSafety|CorpDeliveries|CorpSAG[1-7])$/', $parent->location_flag))
            $parent = $corporation->assets()->find($parent->location_id);

        abort_if(is_null($parent), 404);

        if (str_starts_with($parent->location_flag, 'CorpSAG'))
            Gate::authorize(self::DIVISION_PERMISSIONS[(int) substr($parent->location_flag, 7)], $corporation);

        return $asset;
    }
}
