<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// Yuki でログインしているときだけ、返事に Server-Timing（サーバーの中の時間・DB の時間・問い合わせの回数）を付ける。
// ブラウザの開発ツールのタイミングに出る。ページの時間の記録（page_timings）にも一緒に残す
class ServerTiming
{
    public function handle(Request $request, Closure $next)
    {
        $start = microtime(true);
        $queries = 0;
        $dbMs = 0.0;
        DB::listen(function ($query) use (&$queries, &$dbMs) {
            $queries++;
            $dbMs += $query->time;
        });

        $response = $next($request);

        if (Auth::guard('external')->user()?->is_yuki) {
            $appMs = (microtime(true) - $start) * 1000;
            $response->headers->set('Server-Timing', sprintf('app;dur=%.0f;desc="App", db;dur=%.0f;desc="DB %d queries", queries;dur=%d;desc="Queries"', $appMs, $dbMs, $queries, $queries), false);
        }

        return $response;
    }
}
