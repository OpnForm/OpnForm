<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\RedirectResponse;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return RedirectResponse|null
     */
    protected function redirectTo($request): ?RedirectResponse
    {
        if (! $request->expectsJson()) {
            return redirect(front_url('login'));
        }

        return null;
    }
}
