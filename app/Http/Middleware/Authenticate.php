<?php

namespace App\Http\Middleware;

use App\Support\AuthSessionMarker;
use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string
     */
    protected function redirectTo($request)
    {
        if ($request->expectsJson()) {
            return null;
        }

        // Idle session expired (auth gone, marker cookie still present).
        if (AuthSessionMarker::present($request)) {
            return route('session.expired');
        }

        return route('login');
    }
}
