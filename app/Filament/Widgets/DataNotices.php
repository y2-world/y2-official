<?php

namespace App\Filament\Widgets;

use App\Models\ExternalUser;
use App\Models\MyPageNoticeRead;
use App\Models\SlSong;
use App\Models\VenuePrefecture;
use App\Support\MyPageNotices;
use App\Support\SongTitleNormalizer;
use App\Models\VenueAlias;
use Filament\Forms\Components\TextInput;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

// 管理画面のダッシュボードの「通知」。データを直すための通知（マイページのベルから移した）：
// ・都道府県が未設定の会場（Yuki は Yuki's Setlists の全公演、ほかの人は自分の参加記録）。その場で都道府県を選べる
// ・同じ会場かもしれないのに別の会場になっている名前の組（Yuki だけ。VenueMismatch）。押すと会場の別名の「通知」のページで統合・別名に登録ができる。× で消える
// ・Database のツアーに紐付いているのに公演名が違う Yuki's Setlists の公演（Yuki だけ。前からある公演も）。押すとその公演の編集画面へ
// ・紐付いているのにタイトルが違う曲（Yuki だけ。Yuki's Setlists の曲 → Database の曲）。押すとその曲の編集画面へ（開いただけでは消さない）。タイトルを揃えるか × で消える
// 読んだ・消した記録はマイページのお知らせと同じ表（my_page_notice_reads）に、マイページのアカウントで残す
class DataNotices extends Widget implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    protected static string $view = 'filament.widgets.data-notices';

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        return ['entries' => static::dashboardEntries(static::member())];
    }

    // 通知の会場名の行（$rows は venueRows の中から書き換えるもの）の会場名を $target に書き換える。書き換えた件数を返す
    public static function rewriteVenueRows(array $rows, string $target): int
    {
        $changed = 0;
        $schedules = [];
        foreach ($rows as $r) {
            if ($target === '' || $r['venue'] === $target) {
                continue;
            }
            if ($r['kind'] === 'sl' || $r['kind'] === 'concert') {
                $model = $r['kind'] === 'sl' ? \App\Models\SlSetlist::find($r['id']) : \App\Models\DbConcert::find($r['id']);
                if ($model && trim((string) $model->venue) === $r['venue']) {
                    $model->venue = $target;
                    $model->save();
                    $changed++;
                }
            } else {
                $schedules[$r['id']][$r['line']][] = $r['venue'];
            }
        }
        // スケジュールは、その行の中の会場名だけを書き換える
        foreach ($schedules as $concertId => $lines) {
            $concert = \App\Models\DbConcert::find($concertId);
            if (!$concert) {
                continue;
            }
            $text = preg_split('/\r\n|\r|\n/', (string) $concert->schedule);
            foreach ($lines as $line => $olds) {
                foreach ($olds as $old) {
                    if (isset($text[$line]) && ($pos = mb_strpos($text[$line], $old)) !== false) {
                        $text[$line] = mb_substr($text[$line], 0, $pos) . $target . mb_substr($text[$line], $pos + mb_strlen($old));
                        $changed++;
                    }
                }
            }
            $concert->schedule = implode("\n", $text);
            $concert->save();
        }

        return $changed;
    }

    public static function venuePair(array $arguments): ?array
    {
        return collect(\App\Support\VenueMismatch::pairs())
            ->first(fn ($p) => \App\Support\VenueMismatch::pairId($p['a'], $p['b']) === ($arguments['id'] ?? null));
    }

    // 直せる公演：[['field', 'kind' => sl|db, 'id', 'line', 'name' => 通知の名前, 'venue' => 書いてある会場名, 'label' => 日付・ツアー名], …]
    public static function venueRows(array $arguments): array
    {
        // アーティストを分けず、すべての公演から。names を渡せばその名前（いくつかの組をまとめて統合するとき）
        if (isset($arguments['names'])) {
            $names = array_values($arguments['names']);
        } else {
            $pair = static::venuePair($arguments);
            if (!$pair) {
                return [];
            }
            $names = [$pair['a'], $pair['b']];
        }
        $rows = [];
        foreach (\App\Models\SlSetlist::with('artist')->orderBy('date')->get(['id', 'artist_id', 'title', 'date', 'venue', 'fes']) as $s) {
            $venue = trim((string) $s->venue);
            if ($venue !== '' && in_array($name = VenueAlias::resolve($venue), $names, true)) {
                $rows[] = ['field' => 'sl_' . $s->id, 'kind' => 'sl', 'id' => $s->id, 'line' => null, 'name' => $name, 'venue' => $venue, 'where' => "Yuki's Setlists", 'artist' => $s->artist?->name, 'url' => \App\Filament\Resources\SlSetlistResource::getUrl('edit', ['record' => $s->id]),
                    'label' => str_replace('-', '.', substr((string) $s->date, 0, 10)) . '　' . $s->title];
            }
        }
        foreach (\App\Models\DbConcert::with('artist')->whereNotNull('schedule')->orderBy('date1')->get() as $c) {
            $seen = [];
            foreach ($c->parseScheduleEntries(true) as $e) {
                $venue = trim((string) ($e['venue'] ?? ''));
                // 同じ行の何日か（4月24日〜25日）は1つにする
                if ($venue === '' || isset($seen[$e['line']]) || !in_array($name = VenueAlias::resolve($venue), $names, true)) {
                    continue;
                }
                $seen[$e['line']] = true;
                $rows[] = ['field' => 'db_' . $c->id . '_' . $e['line'], 'kind' => 'db', 'id' => $c->id, 'line' => $e['line'], 'name' => $name, 'venue' => $venue, 'where' => 'Database', 'artist' => $c->artist?->name, 'url' => \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $c->id]),
                    'label' => str_replace('-', '.', $e['date']) . '　' . $c->title];
            }
        }
        // スケジュールの無いツアーは、ツアーの会場名
        foreach (\App\Models\DbConcert::with('artist')->where(fn ($q) => $q->whereNull('schedule')->orWhere('schedule', ''))->whereNotNull('venue')->orderBy('date1')->get() as $c) {
            $venue = trim((string) $c->venue);
            if ($venue !== '' && in_array($name = VenueAlias::resolve($venue), $names, true)) {
                $rows[] = ['field' => 'concert_' . $c->id, 'kind' => 'concert', 'id' => $c->id, 'line' => null, 'name' => $name, 'venue' => $venue, 'where' => 'Database', 'artist' => $c->artist?->name, 'url' => \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $c->id]),
                    'label' => str_replace('-', '.', substr((string) $c->date1, 0, 10)) . '　' . $c->title];
            }
        }
        // 日付の順
        usort($rows, fn ($x, $y) => strcmp($x['label'], $y['label']));

        return $rows;
    }

    public function dismiss(string $key): void
    {
        $user = static::member();
        if ($user && preg_match('/^(venue|songtitle|venuepair|tourtitle):[0-9a-f]{40}$/', $key)) {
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

    // 件数（会場名は2組のアーティストの下に出ることがあるので、同じ通知は1件と数える）
    public static function countFor(?ExternalUser $user): int
    {
        return collect(static::dashboardEntries($user))->unique('key')->count();
    }

    // サイトの上の「Admin」の件数・管理画面のダッシュボードの件数にも使う
    // ダッシュボードの通知と件数（同じ会場かもしれない名前の組は「会場の別名」の類似会場名タブだけに出す）
    public static function dashboardEntries(?ExternalUser $user): array
    {
        return array_values(array_filter(static::entriesFor($user), fn ($e) => $e['type'] !== 'venuepair'));
    }

    // 類似会場名（同じ会場かもしれない名前の組）の件数。会場の別名のメニューとタブのバッジ
    public static function venuePairCount(?ExternalUser $user): int
    {
        return collect(static::entriesFor($user))->where('type', 'venuepair')->unique('key')->count();
    }

    public static function entriesFor(?ExternalUser $user): array
    {
        if (!$user) {
            return [];
        }
        $hidden = MyPageNoticeRead::where('external_user_id', $user->id)
            ->where(fn ($q) => $q->where('key', 'like', 'venue:%')->orWhere('key', 'like', 'songtitle:%')->orWhere('key', 'like', 'venuepair:%')->orWhere('key', 'like', 'tourtitle:%'))
            ->pluck('key')->flip();
        $venues = collect(MyPageNotices::unassignedVenues($user))
            ->map(fn ($v) => ['type' => 'venue', 'key' => MyPageNotices::venueKey($v['venue']), 'venue' => $v['venue']]);
        $songs = $user->is_yuki ? collect(static::songTitleEntries())->sortBy('artist', SORT_NATURAL)->values() : collect();
        // 同じ会場かもしれない名前の組（Yuki だけ。VenueMismatch）。会場はアーティスト共通なので、アーティストで分けない（1組1行）
        $pairs = $user->is_yuki ? collect(\App\Support\VenueMismatch::pairs())->map(fn ($p) => [
            'type' => 'venuepair',
            'key' => 'venuepair:' . \App\Support\VenueMismatch::pairId($p['a'], $p['b']),
        ] + collect($p)->except('artists')->all())->sortBy('a', SORT_NATURAL)->values() : collect();

        $tours = $user->is_yuki ? collect(static::tourTitleEntries())->sortBy('artist', SORT_NATURAL)->values() : collect();

        return $venues->merge($tours)->merge($songs)->merge($pairs)->reject(fn ($e) => isset($hidden[$e['key']]))->values()->all();
    }

    // 紐付いているのにタイトルが違う曲（タイトル一致の自動の紐付けにならなかったもの）。どちらかのタイトルが変われば、また出る
    private static function tourTitleEntries(): array
    {
        return \App\Models\SlSetlist::whereNotNull('db_concert_id')
            ->with(['dbConcert:id,title', 'artist:id,name'])->orderByDesc('created_at')->get(['id', 'title', 'db_concert_id', 'date', 'created_at', 'artist_id', 'fes'])
            ->filter(fn ($s) => $s->dbConcert && static::loose((string) $s->title) !== static::loose((string) $s->dbConcert->title))
            ->map(fn ($s) => [
                'type' => 'tourtitle',
                'artist' => $s->fes ? 'フェス・イベント' : ($s->artist?->name ?? ''),
                'key' => 'tourtitle:' . sha1($s->id . "\n" . $s->title . "\n" . $s->dbConcert->title),
                'id' => $s->id,
                'from' => (string) $s->title,
                'to' => (string) $s->dbConcert->title,
                'concert_id' => $s->db_concert_id,
            ])->values()->all();
    }

    // 機種で変わる表記の違いだけは同じとみなす（DeviceNotation）。空白・記号の違い（Mr.Trouble と Mr. Trouble）は出す
    private static function loose(string $title): string
    {
        return \App\Support\DeviceNotation::fold($title);
    }

    // どのページでも数えるので、曲が変わるまで覚えておく
    private static function songTitleEntries(): array
    {
        $version = SlSong::max('updated_at') . '|' . \App\Models\DbSong::max('updated_at') . '|' . SlSong::count();

        return \Illuminate\Support\Facades\Cache::remember('data_notices:songs:v6:' . sha1($version), 3600, fn () => SlSong::whereNotNull('db_song_id')->with(['dbSong:id,title', 'artist:id,name'])->orderByDesc('updated_at')->get(['id', 'title', 'db_song_id', 'artist_id'])
            ->filter(fn ($s) => $s->dbSong && static::loose($s->title) !== static::loose($s->dbSong->title))
            ->map(fn ($s) => [
                'type' => 'songtitle',
                'artist' => $s->artist?->name ?? '',
                'key' => 'songtitle:' . sha1($s->id . "\n" . $s->title . "\n" . $s->dbSong->title),
                'id' => $s->id,
                'from' => $s->title,
                'to' => $s->dbSong->title,
            ])->values()->all());
    }
}
