<?php

namespace App\Http\Controllers;

use App\Models\PageTiming;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// ページを開いたときにブラウザが測った時間を受け取って残す（layouts.app の script から。実際の表示の速さを見るため）。
// 残すのはパスと時間だけ（? 以降・IP・ユーザーの id・User-Agent は残さない。見ている人は yuki / member / guest の区別と、ロボットかどうかだけ）
class PageTimingController extends Controller
{
    public function store(Request $request)
    {
        $ms = 'nullable|integer|min:0|max:600000';
        $data = $request->validate([
            'path' => 'required|string|max:2000',
            'nav_type' => 'nullable|string|in:navigate,reload,back_forward,prerender',
            'ttfb' => 'required|integer|min:0|max:600000',
            'download' => 'required|integer|min:0|max:600000',
            'dom' => $ms,
            'load' => $ms,
            'bytes' => 'nullable|integer|min:0|max:100000000',
            'app_ms' => $ms,
            'db_ms' => $ms,
            'queries' => 'nullable|integer|min:0|max:1000000',
            'wd' => 'nullable|in:0,1',
        ]);
        $path = parse_url($data['path'], PHP_URL_PATH);
        if (!is_string($path) || $path === '' || $path[0] !== '/') {
            return response()->noContent();
        }
        $user = Auth::guard('external')->user();
        // サーバーの中の時間は Yuki のときだけ（Server-Timing を付けるのが Yuki のときだけなので）
        $isYuki = (bool) $user?->is_yuki;

        // ロボット（検索エンジンなど）か。User-Agent の名前か、ブラウザを自動で動かしている（navigator.webdriver）かで決める。
        // User-Agent そのものは残さない
        $bot = ($data['wd'] ?? '0') === '1'
            || (bool) preg_match('/bot|crawl|spider|slurp|headless|lighthouse|inspectiontool|googleother|pagespeed|preview|facebookexternalhit|gtmetrix|pingdom/i', (string) $request->userAgent());

        PageTiming::create([
            'path' => mb_substr($path, 0, 300),
            'viewer' => $isYuki ? 'yuki' : ($user ? 'member' : 'guest'),
            'bot' => $bot,
            'nav_type' => $data['nav_type'] ?? null,
            'ttfb' => $data['ttfb'],
            'download' => $data['download'],
            'dom' => $data['dom'] ?? null,
            'load' => $data['load'] ?? null,
            'bytes' => $data['bytes'] ?? null,
            'app_ms' => $isYuki ? ($data['app_ms'] ?? null) : null,
            'db_ms' => $isYuki ? ($data['db_ms'] ?? null) : null,
            'queries' => $isYuki ? ($data['queries'] ?? null) : null,
        ]);

        return response()->noContent();
    }
}
