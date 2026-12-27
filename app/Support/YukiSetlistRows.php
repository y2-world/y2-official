<?php

namespace App\Support;

use App\Models\Artist;
use App\Models\DbSong;
use App\Models\ExternalUser;
use App\Models\SlSetlist;
use App\Models\SlSong;
use App\Models\UserArtist;
use App\Models\UserSong;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Yuki 本人の My Setlists（マイページの参加記録の一覧）を、Yuki's Setlists の公演で作る。
// マイページの参加記録は Yuki's Setlists から抜き出して投稿したものなので、一覧は Yuki's Setlists の全公演にし、
// 投稿した公演（同じ日に参加記録がある公演）は参加記録のページへ、投稿していない公演は Yuki's Setlists のページへリンクする。
// 行は参加記録の一覧の行と同じ形（attended_date・venue・attendedTour（title・type・artist）・is_official）にして、一覧の表をそのまま使う
class YukiSetlistRows
{
    // $artist：Artist か UserArtist（マイページのアーティストは同じ名前の公式アーティストで探す）、$song：DbSong か UserSong
    public static function rows(ExternalUser $yuki, $artist = null, ?string $year = null, ?string $venue = null, $song = null): Collection
    {
        $query = SlSetlist::query();
        if ($artist) {
            $official = $artist instanceof UserArtist ? ArtistLink::officialFor($artist) : $artist;
            if (!$official) {
                return collect();
            }
            static::whereArtist($query, (int) $official->id);
        }
        if ($year) {
            $query->whereYear('date', $year);
        }
        if ($venue) {
            // 参加記録の会場と Yuki's Setlists の会場で、空白や全角・半角だけ違うこともあるので、その違いは無視して同じ会場にする
            $slVenues = SlSetlist::distinct()->pluck('venue')->filter();
            $sameVenues = collect(\App\Models\VenueAlias::sameVenueNames($venue, $slVenues))->push($venue);
            $normalized = $sameVenues->map(fn ($name) => ArtistLink::normalize((string) $name))->flip();
            $query->whereIn('venue', $slVenues->filter(fn ($name) => isset($normalized[ArtistLink::normalize($name)]))->values()->all());
        }
        $setlists = $query->with('dbConcert')->chronological()->get();
        if ($song) {
            $slSongIds = static::slSongIdsFor($song);
            $setlists = $setlists->filter(fn ($setlist) => (bool) array_intersect(static::songIdsIn($setlist), $slSongIds))->values();
        }

        // 投稿した参加記録（日付ごと）。フェスで同じ日に何組か投稿していれば、絞り込んでいるアーティストのもの、無ければ最初のもの
        $posted = $yuki->attendances()->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist'])
            ->whereNotNull('attended_date')->orderBy('id')->get()
            ->groupBy(fn ($attendance) => $attendance->attended_date->format('Y-m-d'));
        $artists = Artist::whereIn('id', $setlists->pluck('artist_id')->filter()->unique())->get()->keyBy('id');

        return $setlists->map(function (SlSetlist $setlist) use ($posted, $artists, $artist) {
            $date = substr((string) $setlist->date, 0, 10);
            $sameDay = $posted->get($date, collect());
            $attendance = ($artist ? $sameDay->first(fn ($a) => $a->attendedTour?->artist?->name === $artist->name) : null) ?? $sameDay->first();
            $isFes = (bool) $setlist->fes;

            return (object) [
                'id' => 'sl-' . $setlist->id,
                // ツアーごとのまとめ表示用：つながっている Database のツアーと、そのツアー名（無ければ null。フェスは同じタイトルでまとめる）
                'sl_db_concert_id' => $setlist->db_concert_id,
                'sl_tour_title' => $setlist->dbConcert?->title,
                'sl_fes_title' => $isFes ? $setlist->title : null,
                'attended_date' => Carbon::parse($date),
                'venue' => $setlist->venue,
                'is_official' => true,
                'attendedTour' => (object) ['title' => $setlist->title, 'type' => $isFes ? 2 : 0, 'artist' => $isFes ? null : $artists->get($setlist->artist_id)],
                'url' => $attendance ? route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'attendances']) : route('setlists.show', $setlist->id),
                'posted' => (bool) $attendance,
                // カバー写真（マイページの一覧のカードの背景）。Yuki's Setlists の公演の写真（投稿していない公演も）、
                // 無ければ投稿の写真（フェスでその投稿に無ければ、同じ日のほかの投稿の写真）
                'cover_image_url' => static::coverFor($setlist->id)
                    ?: ($attendance?->cover_image_url ?: $sameDay->first(fn ($a) => $a->cover_image_url)?->cover_image_url),
            ];
        });
    }

    // Yuki's Setlists の一覧のカードの投稿の印（マイページの Yuki の一覧と同じ）。ログインしているときだけ。日付（Y-m-d）=> HTML
    // 投稿した公演（同じ日に Yuki の参加記録がある）は投稿済みのアイコン（参加記録のページへ）。投稿していない公演は、Yuki 本人が見ているときだけ「+」
    //（Database にその日のライブがある公演だけ。マイページと同じ）
    private static ?array $postedIcons = null;

    // 公演ページの見出しのボタン用：投稿の印のリンク（['url', 'label', 'icon']）。出さないときは null
    public static function postedLink(?string $date): ?array
    {
        $date = $date ? substr($date, 0, 10) : null;
        if (!$date || !\Illuminate\Support\Facades\Auth::guard('external')->check()) {
            return null;
        }
        static::loadPostedIcons();
        if (isset(static::$postedIcons['posted'][$date])) {
            return ['url' => static::$postedIcons['posted'][$date], 'label' => '投稿済み', 'icon' => 'fa-pen-to-square'];
        }

        return isset(static::$postedIcons['addable'][$date])
            ? ['url' => route('mypage.attendances.create', ['date' => $date]), 'label' => '投稿を追加', 'icon' => 'fa-plus']
            : null;
    }

    public static function postedIcon(?string $date): string
    {
        $date = $date ? substr($date, 0, 10) : null;
        if (!$date || !\Illuminate\Support\Facades\Auth::guard('external')->check()) {
            return '';
        }
        static::loadPostedIcons();
        if (isset(static::$postedIcons['posted'][$date])) {
            return '<a href="' . e(static::$postedIcons['posted'][$date]) . '" class="posted-link" title="投稿済み" aria-label="投稿済み"><i class="fa-solid fa-pen-to-square"></i></a>';
        }

        return isset(static::$postedIcons['addable'][$date])
            ? '<a href="' . e(route('mypage.attendances.create', ['date' => $date])) . '" class="posted-add" title="投稿を追加" aria-label="投稿を追加"><i class="fa-solid fa-plus"></i></a>'
            : '';
    }

    // Yuki's Setlists の一覧の「投稿あり」（Yuki 本人がログインしていて ?posted=1 のとき）：Yuki が参加記録を投稿した日の公演だけにする
    public static function postedOnly(): bool
    {
        return static::viewerIsYuki() && request()->boolean('posted');
    }

    // 見ている人が Yuki 本人か（Posted の絞り込みは Yuki 本人だけ。ほかの人には Yuki が投稿したかどうかで絞り込む意味が無い）
    public static function viewerIsYuki(): bool
    {
        return (bool) \Illuminate\Support\Facades\Auth::guard('external')->user()?->is_yuki;
    }

    public static function filterPosted($query)
    {
        if (static::postedOnly()) {
            static::loadPostedIcons();
            $query->whereIn('date', array_keys(static::$postedIcons['posted']));
        }

        return $query;
    }

    // その公演のカバー写真（Yuki's Setlists の公演に付けた写真、無ければその公演の記録の Yuki の投稿の写真）。Yuki's Setlists の一覧のカードと公演のページの見出しの背景。ログインしていなくても出す。無ければ null
    public static function coverFor($setlistId): ?string
    {
        if (!$setlistId) {
            return null;
        }
        static::loadPostedIcons();

        return static::$postedIcons['covers'][(int) $setlistId] ?? null;
    }

    public static function isPosted(string $date): bool
    {
        static::loadPostedIcons();

        return isset(static::$postedIcons['posted'][substr($date, 0, 10)]);
    }

    // まだ投稿していない、追加できる日（[日付 => 位置]）。参加記録の一覧・詳細の「+」も同じものを使う。
    // 計算が重い（候補を全部作る）のでページごとには作り直さない。
    // 参加記録・セトリ・ライブ・パターン・アーティストのどれかが変わったか、日付が変わったときだけ作り直す（2026-12-27）
    public static function addableDates(ExternalUser $yuki): array
    {
        return \Illuminate\Support\Facades\Cache::remember('yuki_addable_dates:v1:' . static::addableVersion($yuki), 86400, function () use ($yuki) {
            $candidates = YukiSetlistCandidates::for($yuki);

            return collect($candidates['matched'])->concat($candidates['planned'])
                ->concat(collect($candidates['unmatched'])->filter(fn ($candidate) => $candidate['tour']))
                ->concat($candidates['slOnly'])->concat($candidates['slPlanned'])
                ->pluck('date')->flip()->all();
        });
    }

    // 追加できる日の計算に使うデータの版（どれかの更新日時・件数が変われば変わる）。1回の問い合わせで
    private static function addableVersion(ExternalUser $yuki): string
    {
        $parts = ['(select coalesce(max(updated_at)::text, \'\') || \'/\' || count(*) from external_user_attendances where external_user_id = ?)'];
        foreach (['sl_setlists', 'db_concerts', 'db_setlists', 'artists', 'user_artists', 'user_concerts', 'user_setlists'] as $table) {
            $parts[] = "(select coalesce(max(updated_at)::text, '') || '/' || count(*) from {$table})";
        }
        $row = \Illuminate\Support\Facades\DB::selectOne('select concat_ws(\'|\', ' . implode(', ', $parts) . ') as v', [$yuki->id]);

        return sha1(now()->toDateString() . '|' . $row->v);
    }

    private static function loadPostedIcons(): void
    {
        if (static::$postedIcons === null) {
            static::$postedIcons = ['posted' => [], 'addable' => [], 'covers' => []];
            // Yuki's Setlists の公演に付けた写真（投稿していない公演にも付けられる。投稿の写真と共用）
            // 公演ごと（同じ日でも別の公演なら別の写真）
            foreach (SlSetlist::whereNotNull('cover_image_url')->get(['id', 'cover_image_url']) as $setlist) {
                static::$postedIcons['covers'][(int) $setlist->id] = $setlist->cover_image_url;
            }
            $yuki = ExternalUser::where('is_yuki', true)->first();
            if ($yuki) {
                foreach ($yuki->attendances()->whereNotNull('attended_date')->orderBy('id')->get() as $attendance) {
                    static::$postedIcons['posted'][$attendance->attended_date->format('Y-m-d')] ??= route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'attendances']);
                }
                // 投稿の写真は、その投稿がどの公演の記録か決まるときだけ、その公演に
                $covered = $yuki->attendances()->whereNotNull('attended_date')->whereNotNull('cover_image_url')
                    ->with(['dbSetlist.tour', 'dbConcert', 'userSetlist.concert.artist', 'userConcert.artist'])->orderBy('id')->get();
                if ($covered->isNotEmpty()) {
                    $slByDate = SlSetlist::whereIn('date', $covered->map(fn ($attendance) => $attendance->attended_date->format('Y-m-d'))->unique()->values())
                        ->get()->groupBy(fn ($setlist) => substr((string) $setlist->date, 0, 10));
                    foreach ($covered as $attendance) {
                        $setlistId = YukiSetlistCandidates::setlistIdOf($attendance, $slByDate[$attendance->attended_date->format('Y-m-d')] ?? collect());
                        if ($setlistId) {
                            static::$postedIcons['covers'][$setlistId] ??= $attendance->cover_image_url;
                        }
                    }
                }
                if ($yuki->id === \Illuminate\Support\Facades\Auth::guard('external')->id()) {
                    // 追加できる日は、計算が重い（候補を全部作る）のでページごとには作り直さない。
                    // 参加記録・セトリ・ライブ・パターン・アーティストのどれかが変わったか、日付が変わったときだけ作り直す（2026-12-27）
                    static::$postedIcons['addable'] = static::addableDates($yuki);
                }
            }
        }
    }

    // 絞り込みのプルダウン：Yuki's Setlists に出てくるアーティスト（単独ライブとフェスの出演）と、年
    public static function artists(?string $year = null): Collection
    {
        $setlists = SlSetlist::when($year, fn ($q) => $q->whereYear('date', $year))->get();
        $ids = [];
        foreach ($setlists as $setlist) {
            if ($setlist->artist_id) {
                $ids[(int) $setlist->artist_id] = true;
            }
            foreach (array_merge((array) ($setlist->fes_setlist ?? []), (array) ($setlist->fes_encore ?? [])) as $block) {
                foreach (\App\Support\Performers::ids($block) as $performerId) {
                    $ids[$performerId] = true;
                }
            }
        }

        return JapaneseNameSorter::sortBy(Artist::whereIn('id', array_keys($ids))->get());
    }

    public static function years($artist = null): Collection
    {
        return SlSetlist::query()
            ->when($artist, function ($q) use ($artist) {
                $official = $artist instanceof UserArtist ? ArtistLink::officialFor($artist) : $artist;
                $official ? static::whereArtist($q, (int) $official->id) : $q->whereRaw('1 = 0');
            })
            ->pluck('date')->map(fn ($date) => substr((string) $date, 0, 4))->unique()->sort()->values();
    }

    // そのアーティストの単独ライブと、フェスでそのアーティストが出たもの（Yuki's Setlists のアーティストのページと同じ探し方）
    private static function whereArtist($query, int $artistId): void
    {
        // 2人以上で歌ったステージ（co_artists）に入っている人も
        $query->where(fn ($q) => $q->where('artist_id', $artistId)
            ->orWhereRaw(\App\Support\Performers::containsSql('fes_setlist'), [(string) $artistId, (string) $artistId])
            ->orWhereRaw(\App\Support\Performers::containsSql('fes_encore'), [(string) $artistId, (string) $artistId]));
    }

    // その曲の Yuki's Setlists の曲（Database の曲は結び付いている曲、マイページの曲は同じ名前の公式アーティストの同じ曲名）
    private static function slSongIdsFor($song): array
    {
        if ($song instanceof DbSong) {
            return SlSong::where('db_song_id', $song->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        $official = $song instanceof UserSong && $song->artist ? ArtistLink::officialFor($song->artist) : null;
        if (!$official) {
            return [];
        }
        $title = ArtistLink::normalize($song->title);

        return SlSong::where('artist_id', $official->id)->get()
            ->filter(fn ($slSong) => ArtistLink::normalize($slSong->title) === $title)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    // Yuki's Setlists（今日までの公演）で聴いた曲の、結び付いている Database の曲の id（マイページの曲検索の候補に使う）
    public static function heardDbSongIds(): array
    {
        $slSongIds = [];
        foreach (SlSetlist::where('date', '<=', now()->toDateString())->get() as $setlist) {
            array_push($slSongIds, ...static::songIdsIn($setlist));
        }

        return SlSong::whereIn('id', array_unique($slSongIds))->whereNotNull('db_song_id')
            ->pluck('db_song_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    // セットリストの曲（Yuki's Setlists の曲の id）。フェスの塊の中の曲も
    private static function songIdsIn(SlSetlist $setlist): array
    {
        $ids = [];
        $walk = function ($items) use (&$walk, &$ids) {
            foreach ((array) $items as $item) {
                if (($item['type'] ?? 'song') === 'block') {
                    $walk($item['songs'] ?? []);
                } elseif (is_numeric($item['song'] ?? null)) {
                    $ids[] = (int) $item['song'];
                }
            }
        };
        foreach ([$setlist->setlist, $setlist->encore, $setlist->fes_setlist, $setlist->fes_encore] as $items) {
            $walk($items ?? []);
        }

        return $ids;
    }
}
