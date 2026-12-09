<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    protected function redirectTo($request)
    {
        if ($request->expectsJson()) {
            return null;
        }

        // Yuki's Setlists のカバー写真の保存（マイページのログインが要る）も、マイページのログインへ
        if ($request->is('mypage*') || $request->is('setlists/*/cover')) {
            return route('mypage.login');
        }

        return route('login');
    }
}
