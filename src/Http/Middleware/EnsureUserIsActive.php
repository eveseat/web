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

namespace Seat\Web\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Seat\Web\Models\User;

/**
 * Class EnsureUserIsActive.
 *
 * End the session of any authenticated user whose account has been disabled.
 *
 * @package Seat\Web\Http\Middleware
 */
class EnsureUserIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();

        if (is_null($user))
            return $next($request);

        // While impersonating, the account which matters is the one of the real user.
        // The session holds a serialized copy, so its current state has to be read again.
        if ($request->session()->has('impersonation_origin'))
            $user = User::find($request->session()->get('impersonation_origin')->id);

        if ($user?->isActive())
            return $next($request);

        // This also drops the remember-me cookie and rotates its token.
        auth()->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->ajax() || $request->expectsJson())
            return response('Unauthorized.', 401);

        return redirect()->route('seatcore::auth.login')
            ->with('error', trans('web::seat.account_disabled'));
    }
}
