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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class CreateSquadsTestTables.
 */
class CreateSquadsTestTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('squads', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->text('description');
            $table->mediumText('logo')->nullable();
            $table->string('type')->default('auto');
            $table->json('filters')->nullable();
            $table->boolean('is_classified')->default(false);
            $table->timestamps();
        });

        Schema::create('squad_member', function (Blueprint $table) {
            $table->unsignedInteger('squad_id');
            $table->unsignedInteger('user_id');
            $table->timestamps();

            $table->primary(['squad_id', 'user_id']);
        });

        Schema::create('squad_moderator', function (Blueprint $table) {
            $table->unsignedInteger('squad_id');
            $table->unsignedInteger('user_id');

            $table->primary(['squad_id', 'user_id']);
        });

        Schema::create('squad_role', function (Blueprint $table) {
            $table->unsignedInteger('squad_id');
            $table->unsignedInteger('role_id');

            $table->primary(['squad_id', 'role_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('squad_role');
        Schema::drop('squad_moderator');
        Schema::drop('squad_member');
        Schema::drop('squads');
    }
}
