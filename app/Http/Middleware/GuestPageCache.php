<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// ログインしていない人に返したページ（HTML）を保存して、次からは作らずに返す（2026-12-27）。
// サーバーがアメリカにあり、ページを作る計算（0.1〜0.6秒）がそのまま待ち時間になっていたため。
// ・データが変わったら作り直す：内容の表（updated_at のある表）の更新日時・件数と、日付を版にして、保存の名前に入れる
// ・念のため、保存は10分まで
// ・ページの中の CSRF の値は人ごとに違うので、保存するときは印に置き換え、返すときにその人の値に戻す
// ・ログインしている人（マイページ・管理画面）、GET 以外、エラーのページ、入力のやり直し（フラッシュ）があるときは使わない
class GuestPageCache
{
    private const TTL = 600;

    private const TOKEN_MARK = '__GUEST_PAGE_CSRF__';

    // 見る人によって変わる・保存してはいけないページ
    private const SKIP_PREFIXES = ['mypage', 'admin', 'login', 'logout', 'register', 'password', 'livewire', 'page-timings', 'filament', 'auth'];

    // ? のあとで保存してよいもの（これ以外が付いた URL は保存しない。ロボットが色々な組み合わせを開いて保存が増えすぎないように）
    private const QUERY_KEYS = ['tab', 'artist_id', 'count', 'page', 'title', 'keyword', 'year', 'type', 'sort', 'order', 'filter', 'venue', 'song', 'posted', 'from'];

    // 版に入れない表（見る人ごとのもの・ページの中身に関係ないもの）
    private const IGNORE_TABLES = ['mypage_notice_reads', 'push_subscriptions', 'page_timings', 'migrations', 'failed_jobs', 'password_resets'];

    public function handle(Request $request, Closure $next)
    {
        if (!$this->cacheable($request)) {
            return $next($request);
        }
        $key = 'guest_page:v1:' . static::version() . ':' . sha1($request->fullUrl());
        $token = csrf_token();
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return new Response(str_replace(self::TOKEN_MARK, $token, $cached), 200, ['Content-Type' => 'text/html; charset=UTF-8', 'X-Guest-Cache' => 'HIT']);
        }

        $response = $next($request);
        // 作っている間にログインした・セッションに何か入った場合などは保存しない
        if ($response->getStatusCode() === 200
            && !Auth::guard('external')->check() && !Auth::guard('web')->check()
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && $response instanceof Response
            && !$response->headers->has('Location')) {
            $html = (string) $response->getContent();
            if ($html !== '' && str_contains($html, $token)) {
                Cache::put($key, str_replace($token, self::TOKEN_MARK, $html), self::TTL);
            }
            $response->headers->set('X-Guest-Cache', 'MISS');
        }

        return $response;
    }

    private function cacheable(Request $request): bool
    {
        if (!$request->isMethod('GET') || $request->ajax() || $request->expectsJson()) {
            return false;
        }
        if (Auth::guard('external')->check() || Auth::guard('web')->check()) {
            return false;
        }
        $path = ltrim($request->path(), '/');
        foreach (self::SKIP_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return false;
            }
        }
        if (array_diff(array_keys($request->query()), self::QUERY_KEYS)) {
            return false;
        }
        $session = $request->hasSession() ? $request->session() : null;
        // 入力エラー・お知らせの表示（フラッシュ）があるときは、その人だけのページなので保存しない
        if ($session && ($session->has('errors') || !empty($session->get('_flash.old')) || !empty($session->get('_flash.new')))) {
            return false;
        }

        return true;
    }

    // 内容の表の版。updated_at のある表すべての「最新の更新日時/件数」と、今日の日付から作る（1回の問い合わせ）
    public static function version(): string
    {
        static $version = null;
        if ($version !== null) {
            return $version;
        }
        $tables = Cache::remember('guest_page:tables', 3600, fn () => collect(DB::select(
            "select table_name from information_schema.columns where table_schema = 'public' and column_name = 'updated_at' order by table_name"
        ))->pluck('table_name')->diff(self::IGNORE_TABLES)->values()->all());
        if (!$tables) {
            return $version = 'none:' . now()->toDateString();
        }
        $parts = array_map(fn ($table) => "(select coalesce(max(updated_at)::text, '') || '/' || count(*) from \"{$table}\")", $tables);
        $row = DB::selectOne("select concat_ws('|', " . implode(', ', $parts) . ') as v');

        return $version = sha1(now()->toDateString() . '|' . $row->v);
    }
}
