<?php

namespace App\Http\Controllers;

use App\Models\SlSetlist;
use App\Support\YearRecap;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

// 1年の Recap（App\Support\YearRecap）。Yuki の分は誰でも見られる（年のページの Stats のアイコンから）。
// ログインしている人は、自分の参加記録の分（/mypage/recap/{year}。年の最後の通知から）。Yuki が自分の分を開いたら Yuki の分へ
class RecapController extends Controller
{
    public function yuki(int $year)
    {
        abort_if($year < 1900 || $year > (int) now()->format('Y'), 404);
        // 公演を登録・直したら作り直す（Yuki's Setlists のいちばん新しい更新日時を鍵に入れる）
        $version = (string) SlSetlist::max('updated_at');
        $recap = Cache::remember('recap4:yuki:' . $year . ':' . md5($version . now()->toDateString()), 86400, function () use ($year) {
            $stats = app(StatsController::class);
            $shows = SlSetlist::with('artist')->where('date', '<=', now()->toDateString())->get()
                ->map(fn ($s) => ['date' => substr((string) $s->date, 0, 10), 'title' => $s->title, 'venue' => $s->venue, 'url' => route('setlists.show', $s->id),
                    'artistName' => $s->artist?->name ?? '',
                    'cover' => \App\Support\YukiSetlistRows::coverFor($s->id),
                    // 出演したアーティスト（一番ライブに行ったアーティスト・出会ったアーティストを、聴いた曲のアーティストではなく出演で数える）
                    'artists' => $stats->showArtistIds($s)])->all();

            return YearRecap::build($year, 'Yuki', $stats->yukiHeardByArtist(), $shows);
        });
        $viewer = Auth::guard('external')->user();

        return view('recap.show', [
            'recap' => $recap,
            'backUrl' => url('/setlists/years/' . $year),
            // ログインしているほかの人には、自分の Recap へのリンクも出す
            'otherUrl' => $viewer && !$viewer->is_yuki ? route('mypage.recap', $year) : null,
            'otherLabel' => 'My Recap',
        ]);
    }

    public function mine(int $year)
    {
        return $this->forUser(Auth::guard('external')->user(), $year);
    }

    // ほかの人の Recap（その人の Stats のカードから。ほかの人の Stats と同じく、ログインしている人なら見られる）
    public function user(\App\Models\ExternalUser $user, int $year)
    {
        return $this->forUser($user, $year);
    }

    private function forUser(\App\Models\ExternalUser $user, int $year)
    {
        abort_if($year < 1900 || $year > (int) now()->format('Y'), 404);
        if ($user->is_yuki) {
            return redirect()->route('recap.yuki', $year);
        }
        $isOwner = (int) Auth::guard('external')->id() === (int) $user->id;
        // 参加予定（セットリストを選んでいない記録）は数えない（マイページの Stats と同じ）
        $attendances = $user->attendances()->withSetlist()->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist'])->get()
            ->filter(fn ($a) => $a->attended_date && $a->attended_date->toDateString() <= now()->toDateString());
        $shows = $attendances->map(fn ($a) => ['date' => $a->attended_date->format('Y-m-d'), 'title' => $a->attendedTour?->title ?? '',
            'venue' => $a->venue ?: $a->attendedTour?->venue, 'url' => route('mypage.attendances.show', $a), 'cover' => $a->cover_image_url,
            'artistName' => $a->attendedTour?->artist?->name ?? ''])->values()->all();
        $recap = YearRecap::build($year, $user->name ?: 'My', MyPageController::heardByArtist($attendances), $shows);

        return view('recap.show', [
            'recap' => $recap,
            'backUrl' => $isOwner ? route('mypage.stats') : route('mypage.users.stats', ['user' => $user]),
            'otherUrl' => route('recap.yuki', $year),
            'otherLabel' => "Yuki's Recap",
        ]);
    }
}
