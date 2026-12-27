<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// マイページに Yuki でログインしていれば、管理画面にも管理者のアカウント（マイページに結び付いていない users の行）で入った状態にする。
// 見出しのペン（管理画面で編集）から、もう一度ログインしなくても開けるように
class AdminLoginForYuki
{
    public function handle(Request $request, Closure $next)
    {
        if (!Auth::guard('web')->check() && Auth::guard('external')->user()?->is_yuki) {
            $admin = User::whereNull('external_user_id')->orderBy('id')->first();
            if ($admin) {
                Auth::guard('web')->login($admin);
            }
        }

        return $next($request);
    }
}
