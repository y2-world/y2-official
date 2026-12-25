<?php

namespace App\Filament\Widgets;

use App\Models\ExternalUser;
use App\Models\MyPageNoticeRead;
use App\Models\SlSong;
use App\Models\VenuePrefecture;
use App\Support\MyPageNotices;
use App\Support\SongTitleNormalizer;
use Filament\Widgets\Widget;

// 管理画面のダッシュボードの「通知」。データを直すための通知（マイページのベルから移した）：
// ・都道府県が未設定の会場（Yuki は Yuki's Setlists の全公演、ほかの人は自分の参加記録）。その場で都道府県を選べる
// ・紐付いているのにタイトルが違う曲（Yuki だけ。Yuki's Setlists の曲 → Database の曲）。押すとその曲の編集画面へ（開いただけでは消さない）。タイトルを揃えるか × で消える
// 読んだ・消した記録はマイページのお知らせと同じ表（my_page_notice_reads）に、マイページのアカウントで残す
class DataNotices extends Widget
{
    protected static string $view = 'filament.widgets.data-notices';

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        return ['entries' => static::entriesFor(static::member())];
    }

    public function dismiss(string $key): void
    {
        $user = static::member();
        if ($user && preg_match('/^(venue|songtitle):[0-9a-f]{40}$/', $key)) {
            MyPageNoticeRead::mark($user->id, $key);
        }
    }

    public function savePrefecture(string $venue, string $prefecture, ?string $country = null): void
    {
        $user = static::member();
        abort_unless($user && array_key_exists($prefecture, VenuePrefecture::NAMES), 422);
        abort_unless(collect(MyPageNotices::unassignedVenues($user))->pluck('venue')->contains($venue), 422);
        $country = trim((string) $country);
        abort_if($prefecture === VenuePrefecture::OVERSEAS && ($country === '' || mb_strlen($country) > 100), 422);
        VenuePrefecture::updateOrCreate(['venue' => $venue], [
            'prefecture' => $prefecture,
            'country' => $prefecture === VenuePrefecture::OVERSEAS ? $country : null,
        ]);
    }

    // 管理画面のアカウントに結び付いたマイページのアカウント。管理者のアカウント（結び付きなし）は Yuki
    public static function member(): ?ExternalUser
    {
        $user = auth()->user();

        return $user?->external_user_id
            ? ExternalUser::find($user->external_user_id)
            : ExternalUser::where('is_yuki', true)->first();
    }

    // サイトの上の「Admin」の件数・管理画面のダッシュボードの件数にも使う
    public static function entriesFor(?ExternalUser $user): array
    {
        if (!$user) {
            return [];
        }
        $hidden = MyPageNoticeRead::where('external_user_id', $user->id)
            ->where(fn ($q) => $q->where('key', 'like', 'venue:%')->orWhere('key', 'like', 'songtitle:%'))
            ->pluck('key')->flip();
        $venues = collect(MyPageNotices::unassignedVenues($user))
            ->map(fn ($v) => ['type' => 'venue', 'key' => MyPageNotices::venueKey($v['venue']), 'venue' => $v['venue']]);
        $songs = $user->is_yuki ? collect(static::songTitleEntries()) : collect();

        return $venues->merge($songs)->reject(fn ($e) => isset($hidden[$e['key']]))->values()->all();
    }

    // 紐付いているのにタイトルが違う曲（タイトル一致の自動の紐付けにならなかったもの）。どちらかのタイトルが変われば、また出る
    // 機種（入力した端末）で変わる表記の違いは同じとみなす：全角/半角・’と'・〜と～（SongTitleNormalizer）に加えて、
    // “”と"、ハイフン・マイナスの種類（‐ ‑ – −）、半角の中黒（･）と・
    private static function loose(string $title): string
    {
        return str_replace(['“', '”', '″', '‐', '‑', '–', '−', '･'], ['"', '"', '"', '-', '-', '-', '-', '・'], SongTitleNormalizer::normalize($title));
    }

    // どのページでも数えるので、曲が変わるまで覚えておく
    private static function songTitleEntries(): array
    {
        $version = SlSong::max('updated_at') . '|' . \App\Models\DbSong::max('updated_at') . '|' . SlSong::count();

        return \Illuminate\Support\Facades\Cache::remember('data_notices:songs:v3:' . sha1($version), 3600, fn () => SlSong::whereNotNull('db_song_id')->with('dbSong:id,title')->orderByDesc('updated_at')->get(['id', 'title', 'db_song_id'])
            ->filter(fn ($s) => $s->dbSong && static::loose($s->title) !== static::loose($s->dbSong->title))
            ->map(fn ($s) => [
                'type' => 'songtitle',
                'key' => 'songtitle:' . sha1($s->id . "\n" . $s->title . "\n" . $s->dbSong->title),
                'id' => $s->id,
                'from' => $s->title,
                'to' => $s->dbSong->title,
            ])->values()->all());
    }
}
