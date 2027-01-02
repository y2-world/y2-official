<?php

namespace App\Http\Controllers;

use App\Models\ExternalUser;
use App\Models\VenuePrefecture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MyPageHubController extends Controller
{
    // My Pageトップ（ハブ画面）。Timeline / My Statistics / My Stamp Books /
    // Manage My Artists & Setlists への入り口を並べる。いちばん上にお知らせの箱（mypage._notices）
    public function index()
    {
        return view('mypage.hub', ['notices' => \App\Support\MyPageNotices::for(Auth::guard('external')->user())]);
    }

    // ベルの件数と一覧の中身（開いたままのページで、ときどき取り直して新しいお知らせを出す）
    public function notices()
    {
        $notices = \App\Support\MyPageNotices::for(Auth::guard('external')->user());

        return response()->json([
            'count' => \App\Support\MyPageNotices::count($notices),
            'html' => view('mypage._notice_entries', ['notices' => $notices])->render(),
        ])->header('Cache-Control', 'no-store');
    }

    // サイトの上の My Page・Admin の件数。ページを先に出して、あとから読み込む（計算が重いことがあり、ページの表示を待たせないため）
    public function noticeCount()
    {
        $user = Auth::guard('external')->user();

        return response()->json([
            'mypage' => \App\Support\MyPageNotices::count(\App\Support\MyPageNotices::for($user)),
            'admin' => \App\Filament\Widgets\DataNotices::countFor($user),
        ])->header('Cache-Control', 'no-store');
    }

    // お知らせの箱（都道府県が未設定の会場）：会場の都道府県を決める（自分の記録の会場で、まだ都道府県が決まっていないものだけ。決まっているものは変えない）
    // お知らせの key（お知らせの一覧に書いてあるもの）
    private const NOTICE_KEY = '/^((live|complete|welcome|today):(sl:)?\d+|post:\d+|comment:\d+|recap:\d{4}|playback|venue:[0-9a-f]{40})$/';

    // お知らせの × ：そのお知らせを一覧から消す
    public function dismissNotice(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:80', 'regex:' . self::NOTICE_KEY]]);
        \App\Models\MyPageNoticeRead::mark(Auth::guard('external')->id(), $data['key']);

        return response()->json(['ok' => true]);
    }

    // お知らせを押して開いた（一覧・ブラウザの通知）：一覧には残して薄くし、件数にも数えない
    public function readNotice(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:80', 'regex:' . self::NOTICE_KEY]]);
        \App\Models\MyPageNoticeRead::mark(Auth::guard('external')->id(), 'read:' . $data['key']);

        return response()->json(['ok' => true]);
    }

    // ベルを開いた：今出ているお知らせを全部「見た」にして、件数を消す（一覧には残る）
    public function seeNotices()
    {
        $user = Auth::guard('external')->user();
        foreach (\App\Support\MyPageNotices::keys(\App\Support\MyPageNotices::for($user)) as $key) {
            \App\Models\MyPageNoticeRead::mark($user->id, 'seen:' . $key);
        }

        return response()->json(['ok' => true]);
    }

    // ブラウザの通知をオンにする：そのブラウザの送り先を保存する（同じブラウザはまとめる）
    public function pushSubscribe(Request $request)
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url', 'starts_with:https://', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        \App\Models\PushSubscription::updateOrCreate(
            ['endpoint_hash' => \App\Models\PushSubscription::hashOf($data['endpoint'])],
            ['external_user_id' => Auth::guard('external')->id(), 'endpoint' => $data['endpoint'], 'p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth']]
        );

        return response()->json(['ok' => true]);
    }

    // ブラウザの通知をオフにする（自分の送り先だけ消せる）
    public function pushUnsubscribe(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);
        \App\Models\PushSubscription::where('external_user_id', Auth::guard('external')->id())
            ->where('endpoint_hash', \App\Models\PushSubscription::hashOf($data['endpoint']))->delete();

        return response()->json(['ok' => true]);
    }

    public function setVenuePrefecture(Request $request)
    {
        $data = $request->validate([
            'venue' => ['required', 'string', 'max:255'],
            'prefecture' => ['required', 'string', 'in:' . implode(',', array_keys(VenuePrefecture::NAMES))],
            'country' => ['nullable', 'string', 'max:100', 'required_if:prefecture,' . VenuePrefecture::OVERSEAS],
        ]);
        $venues = collect(\App\Support\MyPageNotices::unassignedVenues(Auth::guard('external')->user()))->pluck('venue');
        abort_unless($venues->contains($data['venue']), 422);
        VenuePrefecture::updateOrCreate(['venue' => $data['venue']], [
            'prefecture' => $data['prefecture'],
            'country' => $data['prefecture'] === VenuePrefecture::OVERSEAS ? trim($data['country']) : null,
        ]);

        return response()->json(['ok' => true]);
    }
}
