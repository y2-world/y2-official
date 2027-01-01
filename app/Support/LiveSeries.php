<?php

namespace App\Support;

use App\Models\DbConcert;
use Illuminate\Support\Collection;

// 年号が変わるライブ（ROCK IN JAPAN FESTIVAL 2008 / 2009、COUNTDOWN JAPAN 07/08 / 08/09、LIVE-GYM Pleasure '91 / 2023 -STARS- など）を1つのシリーズにまとめる。
// タイトルの年号より前が同じなら同じシリーズ（年号の後ろの副題は見ない。登録はしない）。年号の前の書き方が違うもの（FES. と FESTIVAL など）はまとめない。
// フェス（イベントでフェスのチェックあり）はアーティストを問わずまとめ、それ以外は同じアーティストの中だけでまとめる
// （「学園祭ライブ」のような、どのアーティストにもありそうな名前を一緒にしないため）。年が2つ以上あるときだけシリーズにする（同じ年の別公演だけならしない）
class LiveSeries
{
    private static ?Collection $dbKeys = null;

    // 年号：2008・'05・07/08（続いた2年だけ）・2013⇒2014・2016→2017・2026-2027。前後に数字が続くもの（8820 など）は年号にしない。
    // 回数（福山☆冬の大感謝祭 其の十七、vol.3、第2回、B'z presents UNITE #02）も年号と同じに、シリーズの名前の区切りにする
    private const YEAR = '/(?<![0-9])(?:(?:19|20)\d{2}(?:\s*[-\/⇒→~〜～]\s*(?:(?:19|20)\d{2}|\d{2}))?(?![0-9])|[\'’‘]\d{2}(?![0-9])|(\d{2})\/(\d{2})(?![0-9]))|其の[一二三四五六七八九十百]+|vol\.?\s*\d+|#\s*\d+|第[0-9一二三四五六七八九十百]+回/iu';

    // シリーズの名前：タイトルの最初の年号より前（年号が無い・年号より前が空なら null）。後ろに残るかっこ・引用符・区切りは外す
    public static function strip(?string $title): ?string
    {
        return static::split($title)[0];
    }

    // [シリーズの名前, 年号（比べる用）]
    private static function split(?string $title): array
    {
        preg_match_all(self::YEAR, (string) $title, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $m) {
            // 07/08 の形は続いた2年のときだけ年号（47/47 などは年号にしない）
            if (isset($m[1]) && $m[1][0] !== '' && ((int) $m[1][0] + 1) % 100 !== (int) $m[2][0]) {
                continue;
            }
            $name = substr((string) $title, 0, $m[0][1]);
            // 年号がかっこの中にあれば（ファンクラブイベントツアー「V.I.P. Vol.2」、HONEY ENTERTAINMENT presents 「SingRavure Vol.5」）、かっこの中がシリーズの名前
            foreach (['「' => '」', '『' => '』', '“' => '”'] as $open => $close) {
                $at = mb_strrpos($name, $open);
                if ($at !== false && $at > (mb_strrpos($name, $close) === false ? -1 : mb_strrpos($name, $close))) {
                    $name = mb_substr($name, $at + 1);
                }
            }
            $name = trim(preg_replace('/[\s“”"「『(（\[\-–—〜～~:：]+$/u', '', $name));

            return [$name === '' ? null : $name, preg_replace('/\s/u', '', mb_strtolower($m[0][0]))];
        }

        return [null, null];
    }

    // 一般的な言葉だけの名前（Tour・LIVE TOUR・DOME TOUR・LIVE-GYM など）はシリーズにしない（アーティストのツアー全部がまとまってしまうため）
    private const GENERIC_WORDS = ['tour', 'live', 'dome', 'hall', 'arena', 'stadium', 'asia', 'concert', '&', 'live-gym'];

    // 歌手名＋ツアー（ARASHI LIVE TOUR・Koshi Inaba LIVE・Perfume LIVE・ONE OK ROCK など）もシリーズにしない。
    // 歌手名は Database のアーティスト名と、タイトルで使う英語の名前（アーティスト名には無いもの）
    private const SINGER_NAMES = ['arashi', 'koshi inaba', 'tak matsumoto', 'tmg', 'one ok rock'];

    private static ?array $singerNames = null;

    // 歌手名を外すと一般的な言葉しか残らない名前か
    private static function isGeneric(string $name): bool
    {
        $text = ' ' . mb_strtolower(\Normalizer::normalize($name, \Normalizer::FORM_KC)) . ' ';
        static::$singerNames ??= collect(\App\Models\Artist::pluck('name'))
            ->map(fn ($artist) => mb_strtolower(\Normalizer::normalize($artist, \Normalizer::FORM_KC)))
            ->merge(self::SINGER_NAMES)->sortByDesc(fn ($singer) => mb_strlen($singer))->values()->all();
        foreach (static::$singerNames as $singer) {
            $text = str_replace(' ' . $singer . ' ', '  ', $text);
        }
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        return array_diff($words, self::GENERIC_WORDS) === [];
    }

    // シリーズの名前を比べるためのキー（全角・半角、大文字・小文字、空白、引用符の違いは同じ）。シリーズにしない名前は null
    private static function titleKey(?string $title): ?string
    {
        $name = static::strip($title);
        if ($name === null) {
            return null;
        }
        if (static::isGeneric($name)) {
            return null;
        }

        $key = static::normalizeKey($name);

        return self::SAME_SERIES[$key] ?? $key;
    }

    // 年号の前の書き方が違うが同じシリーズ（キー => まとめる先のキー）。シリーズの名前はまとめる先の書き方の回から取る
    private const SAME_SERIES = [
        'amusefesinmakuhari' => 'amusefes',
        'rockinjapanfes.' => 'rockinjapanfestival',
    ];

    // シリーズの名前を含まないが同じシリーズの回（タイトルの中の書き方 => シリーズの名前の書き方）
    private const SAME_IN_TITLE = [
        'live-gymthefinalpleasure' => 'live-gympleasure',
    ];

    private static function normalizeKey(string $text): string
    {
        return preg_replace('/[“”"「」『』☆★♪♡♥]/u', '', FesLineup::key($text));
    }

    // 年が2つ以上あるか
    private static function manyYears(Collection $titles): bool
    {
        return $titles->map(fn ($title) => static::split($title)[1])->filter()->unique()->count() >= 2;
    }

    // Database のライブ id => シリーズのキー（シリーズに入らないライブは入れない）
    private static function dbKeys(): Collection
    {
        return static::$dbKeys ??= static::buildKeys(DbConcert::query()->get(['id', 'title', 'type', 'fes', 'is_guest', 'artist_id'])
            ->mapWithKeys(fn ($concert) => [$concert->id => [
                'title' => $concert->title,
                'scope' => (int) $concert->type === 2 && $concert->fes ? 'event' : 'artist' . $concert->artist_id,
            ]]));
    }

    // id => ['title', 'scope'] から id => 「scope:キー」。年号より前の名前が同じで、年が2つ以上あればシリーズ。
    // シリーズに入らなかったタイトルも、同じ scope のシリーズの名前がタイトルの中にあればそのシリーズに入れる（いちばん長く合う名前）。
    // 年号の無い B'z の SHOWCASE “GO! GO! HEAVEN”、名前の前に言葉が付いた「5%還元イベント 福山 冬の大感謝祭」「Are You Ready for 30th Anniversary？福山☆冬の大感謝祭 其の十九」など
    private static function buildKeys(Collection $items): Collection
    {
        $keys = $items->map(function ($item) {
            $key = static::titleKey($item['title']);

            return $key === null ? null : $item['scope'] . ':' . $key;
        });
        $series = $keys->filter()->groupBy(fn ($key) => $key, true)
            ->filter(fn ($group) => static::manyYears($group->keys()->map(fn ($id) => $items[$id]['title'])))
            ->keys();
        // 年号が無くても、あるタイトルがそのまま同じ scope のほかのタイトルの頭にあればシリーズ（FATHER & MOTHER Special Prelive / … エントランスのエントランス など）
        $wholes = $items->map(fn ($item) => strtr(static::normalizeKey($item['title']), self::SAME_IN_TITLE));
        foreach ($items as $id => $item) {
            $whole = $wholes[$id];
            // 頭にあるタイトルに年号・回数があるもの（Perfume 6th Tour 2016 COSMIC EXPLORER と … Dome Edition など）は同じツアーの別公演なのでシリーズにしない
            // 「3rd Tour」「15th Anniversary」のような番号付きのツアー・周年も、1つのツアー・周年の別公演なのでシリーズにしない
            if ($whole === '' || static::split($item['title'])[1] !== null || preg_match('/\d+(?:st|nd|rd|th)\b/i', $item['title']) || static::isGeneric($item['title']) || $series->contains(fn ($key) => str_starts_with($key, $item['scope'] . ':') && str_contains($whole, substr($key, strlen($item['scope']) + 1)))) {
                continue;
            }
            $hasLonger = $items->contains(fn ($other, $otherId) => $otherId !== $id && $other['scope'] === $item['scope'] && $wholes[$otherId] !== $whole && str_starts_with($wholes[$otherId], $whole));
            if ($hasLonger) {
                $series->push($item['scope'] . ':' . $whole);
            }
        }
        $series = $series->unique()->sortByDesc(fn ($key) => mb_strlen($key))->values();

        return $keys->map(function ($key, $id) use ($items, $series) {
            if ($key !== null && $series->contains($key)) {
                return $key;
            }
            $scope = $items[$id]['scope'] . ':';
            $whole = strtr(static::normalizeKey($items[$id]['title']), self::SAME_IN_TITLE);

            return $series->first(fn ($name) => str_starts_with($name, $scope) && str_contains($whole, substr($name, strlen($scope))));
        })->filter();
    }

    // シリーズの回（年）ごとの行：['title', 'date1', 'date2', 'venue', 'url']。古い順。シリーズでなければ空
    public static function dbRows(DbConcert $concert): Collection
    {
        $key = static::dbKeys()->get($concert->id);
        if ($key === null) {
            return collect();
        }
        $ids = static::dbKeys()->filter(fn ($other) => $other === $key)->keys();
        $rows = DbConcert::with('artist')->whereIn('id', $ids)->orderBy('date1')->orderBy('id')->get()
            // 同じ年のフェスは、出演したアーティストごとにライブがあるので1行にまとめる
            ->groupBy(fn ($member) => str_starts_with($key, 'event:') ? FesLineup::key($member->title) : $member->id)
            ->map(function (Collection $members) {
                $first = $members->first();
                $last = $members->max(fn ($member) => $member->date2 ?? $member->date1);
                $artists = $members->pluck('artist_id')->unique()->count();
                $venue = $members->pluck('venue')->filter()->countBy()->sortDesc()->keys()->first();
                // 会場は Database の会場のページへ（ライブの一覧と同じ。その会場のライブのアーティストの会場のページ）
                // フェスは出演したアーティストのうち、会場のページがあるアーティストのもの
                $venueOf = $members->first(fn ($member) => $member->venue === $venue && DbConcert::linkableVenue($member->artist_id, $venue) !== null);
                $venueKeyword = $venueOf ? DbConcert::linkableVenue($venueOf->artist_id, $venue) : null;

                return [
                    'title' => $first->title,
                    'date1' => $members->min('date1'),
                    'date2' => $last !== $members->min('date1') ? $last : null,
                    'venue' => $venue,
                    'venue_url' => $venueKeyword ? route('database.venues', [$venueOf->artist_id, 'keyword' => $venueKeyword]) : null,
                    // 2組以上出ていればイベント全体のページ、1組ならそのライブのページ
                    'url' => $artists >= 2 ? route('database.event', $first->id) : route('live.show', $first->id),
                    'ids' => $members->pluck('id')->all(),
                    'artist_ids' => $members->pluck('artist_id')->unique()->values()->all(),
                ];
            })
            ->sortBy(fn ($row) => (string) $row['date1'])->values();

        return $rows->count() >= 2 ? $rows : collect();
    }

    // フェスのシリーズの Stats で選べるアーティスト：[アーティスト id => 名前]。セットリストのある回が2回以上のアーティストだけ（1回だけなら Stats を出さない）。回の多い順、同じなら名前の順
    public static function eventArtists(Collection $rows): array
    {
        $ids = $rows->pluck('ids')->flatten()->all();
        $artistOf = DbConcert::whereIn('id', $ids)->pluck('artist_id', 'id');
        // 自分の出番のパターンがある公演だけ（ほかの人の出番に出ただけの回は数えない）
        $withSetlists = \App\Models\DbSetlist::whereIn('tour_id', $ids)->get(['tour_id', 'tab_artist_id', 'tab_label'])
            ->reject(fn ($pattern) => self::otherStage($pattern, (int) $artistOf[$pattern->tour_id]))->pluck('tour_id')->unique()->flip();
        $counts = [];
        foreach ($rows as $row) {
            foreach (collect($row['ids'])->filter(fn ($id) => isset($withSetlists[$id]))->map(fn ($id) => (int) $artistOf[$id])->unique() as $artistId) {
                $counts[$artistId] = ($counts[$artistId] ?? 0) + 1;
            }
        }
        $names = \App\Models\Artist::whereIn('id', array_keys($counts))->pluck('name', 'id');

        return collect($counts)->filter(fn ($count) => $count >= 2)
            ->sortBy(fn ($count, $artistId) => [-$count, static::sortKey($names[$artistId] ?? '')])
            ->map(fn ($count, $artistId) => $names[$artistId] ?? '')->all();
    }

    // フェスのシリーズの回を、1組のアーティストの出演分だけにする（その組が出ていない回は外す。回のリンクはそのアーティストのライブのページ）
    public static function rowsForArtist(Collection $rows, int $artistId): Collection
    {
        $artistOf = DbConcert::whereIn('id', $rows->pluck('ids')->flatten())->pluck('artist_id', 'id');

        return $rows->map(function ($row) use ($artistOf, $artistId) {
            $ids = array_values(array_filter($row['ids'], fn ($id) => (int) $artistOf[$id] === $artistId));

            return $ids ? ['ids' => $ids, 'artist_ids' => [$artistId], 'only_artist' => $artistId, 'url' => route('live.show', $ids[0])] + $row : null;
        })->filter()->values();
    }

    // ほかの人の出番のパターン（タブにほかのアーティスト・名前が入っている）
    private static function otherStage($pattern, int $artistId): bool
    {
        return $pattern->isTab() && (int) $pattern->tab_artist_id !== $artistId;
    }

    // すべてのシリーズ：[['group' => アーティスト名（フェスは「Fes」）, 'name', 'id' => シリーズのどれかのライブ], …]。アーティスト名 → シリーズ名の順、フェスは最後。
    // シリーズの Stats のページのプルダウン（ほかのシリーズへ）で使う
    public static function allSeries(): Collection
    {
        // 全シリーズを作るのは時間がかかる（Stats のページを開くたびに2秒ほど）ので、ライブ・セットリスト・曲・アーティストが変わるまでキャッシュ
        $version = \Illuminate\Support\Facades\DB::selectOne("select concat_ws('|', "
            . implode(', ', array_map(fn ($table) => "(select coalesce(max(updated_at)::text, '') || '/' || count(*) from {$table})", ['db_concerts', 'db_setlists', 'db_songs', 'artists']))
            . ') as v')->v;

        return collect(\Illuminate\Support\Facades\Cache::remember('live_series:all:v1:' . sha1($version), 86400, fn () => static::buildAllSeries()->all()));
    }

    private static function buildAllSeries(): Collection
    {
        $artists = \App\Models\Artist::pluck('name', 'id');

        return static::dbKeys()->groupBy(fn ($key) => $key, true)
            ->map(function ($ids, $key) use ($artists) {
                $rows = static::dbRows(DbConcert::find($ids->keys()->first()));
                if ($rows->isEmpty()) {
                    return null;
                }
                $event = str_starts_with($key, 'event:');

                return [
                    'group' => $event ? 'Fes' : ($artists[(int) substr($key, 6, strpos($key, ':') - 6)] ?? ''),
                    'name' => static::name($rows),
                    'id' => $ids->keys()->first(),
                    'event' => $event,
                    'hasStats' => static::hasStats($rows, $event),
                ];
            })
            ->filter()
            ->sortBy(fn ($series) => [$series['event'] ? 1 : 0, static::sortKey($series['group']), static::sortKey($series['name'])])
            ->values();
    }

    // Stats を出せるシリーズか（フェスは、2回以上出たアーティストがいるとき）
    public static function hasStats(Collection $rows, bool $event): bool
    {
        return $event ? static::eventArtists($rows) !== [] : static::dbStats($rows) !== null;
    }

    // 名前の並べ替え用：大文字・小文字、全角・半角を区別しない（文字コードの順で小文字の名前が後ろに回らないように）
    private static function sortKey(string $name): string
    {
        // 頭の引用符・かっこ（"突然ライブ"、『Ready Set Go!!』）は飛ばす
        return preg_replace('/^[\s"“”\'‘’「」『』()（）]+/u', '', mb_strtolower(\Normalizer::normalize($name, \Normalizer::FORM_KC)));
    }

    // シリーズの名前：いちばん新しい回のタイトルの年号より前
    public static function name(Collection $rows): string
    {
        $names = $rows->map(fn ($row) => static::strip($row['title']))->filter();

        // 年号の無いシリーズは、いちばん短いタイトル（ほかのタイトルの頭にあるタイトル）
        return (string) ($names->filter(fn ($name) => !isset(self::SAME_SERIES[static::normalizeKey($name)]))->last() ?? $names->last()
            ?? $rows->pluck('title')->sortBy(fn ($title) => mb_strlen($title))->first());
    }

    // シリーズの中の Stats（Database の Stats と同じ項目のうち、シリーズで意味のあるものだけ）。回（シリーズのページの1行）ごとに、1度でも演奏されたら1回と数える。
    // セットリストのある回が2回未満なら null。曲のランキングは1位が3回以上のときだけ、会場は半分以上の回に会場が入っているときだけ
    public static function dbStats(Collection $rows): ?array
    {
        $titles = \App\Models\DbSong::pluck('title', 'id')->all();
        // 数える曲は Database の Stats と同じく、そのライブのアーティストの曲だけ（組のバンドの曲も。カバー・ほかの人の曲は数えない）
        $songArtists = \App\Models\DbSong::pluck('artist_id', 'id');
        $bandOf = \App\Models\Artist::whereNotNull('band_artist_id')->pluck('band_artist_id', 'id');
        $isOwnSong = function ($item, $artistId) use ($titles, $songArtists, $bandOf) {
            if (!is_numeric($item['song'] ?? null) || !isset($titles[(int) $item['song']])) {
                return false;
            }
            $songArtist = (int) ($songArtists[(int) $item['song']] ?? 0);

            return $songArtist === $artistId || (isset($bandOf[$artistId]) && $songArtist === (int) $bandOf[$artistId]);
        };
        // 別に数える表記（I'll be の I’LL BE など）は、Database の Stats と同じく別の曲として数える（仮の id。曲名はその表記）
        $songKey = function ($item) use (&$titles) {
            $id = SeparateTitles::idFor((int) $item['song'], $item['alternative_title'] ?? null);
            $titles[$id] ??= SeparateTitles::titleOf($id);

            return $id;
        };
        $patterns = \App\Models\DbSetlist::whereIn('tour_id', $rows->pluck('ids')->flatten())->get()
            ->sortBy(fn ($pattern) => [(int) ($pattern->row ?? 1), (int) ($pattern->order_no ?? 0), $pattern->id])->groupBy('tour_id');
        // フェスのアーティストのタブ：ほかの人の出番（タブのパターン）は数えない
        if ($onlyArtist = $rows->first()['only_artist'] ?? null) {
            $patterns = $patterns->map(fn ($list) => $list->reject(fn ($pattern) => self::otherStage($pattern, $onlyArtist))->values());
        }
        $artistOf = DbConcert::whereIn('id', $rows->pluck('ids')->flatten())->pluck('artist_id', 'id');
        // 曲のランキングとパネルは、Database の Stats と同じく2つの数え方を用意する（「公演数統計に切替」で画面上で切り替える）。
        // tours：回（シリーズのページの1行）の数／shows：公演の数（パターンの公演。PatternShows）。福山雅治のシリーズは DOUBLE ENCORE を除いた版も
        $patternShows = PatternShows::of($patterns->flatten(1));
        $hikigatari = $artistOf->contains(fn ($artistId) => (int) $artistId === EncoreBlocks::HIKIGATARI_ARTIST_ID);
        $lists = ['songs', 'songsNoDoubleEncore', 'encore', 'encoreNoDoubleEncore', 'doubleEncore', 'opening', 'closing'];
        $units = ['tours' => array_fill_keys($lists, []), 'shows' => array_fill_keys($lists, [])];
        $played = $longest = $positions = [];
        $withSetlists = 0;
        // 平均曲数（Database の Stats の Avg Songs/Show と同じく、パターンごとの曲数。メドレーは1曲。公演数のときはパターンの公演の数だけ数える）
        $songTotal = ['tours' => 0, 'shows' => 0];
        $patternTotal = ['tours' => 0, 'shows' => 0];
        $showTotal = 0;
        foreach ($rows as $index => $row) {
            $rowSongs = [];
            $rowShows = [];
            foreach ($row['ids'] as $id) {
                $isSong = fn ($item) => $isOwnSong($item, (int) ($artistOf[$id] ?? 0));
                foreach ($patterns[$id] ?? [] as $pattern) {
                    $shows = $patternShows[$pattern->id] ?? [];
                    $rawMain = array_values((array) $pattern->setlist);
                    $rawEncore = array_values((array) $pattern->encore);
                    $main = array_values(array_filter($rawMain, $isSong));
                    $encore = array_values(array_filter($rawEncore, $isSong));
                    $isHikigatariShow = (int) ($artistOf[$id] ?? 0) === EncoreBlocks::HIKIGATARI_ARTIST_ID;
                    $encoreNoDouble = $isHikigatariShow ? array_values(array_filter(EncoreBlocks::withoutDoubleEncore($rawEncore), $isSong)) : $encore;
                    $closing = array_values(array_filter($main, fn ($item) => empty($item['medley'])));
                    $songsIn = [
                        'songs' => array_merge($main, $encore),
                        'songsNoDoubleEncore' => array_merge($main, $encoreNoDouble),
                        'encore' => $encore,
                        'encoreNoDoubleEncore' => $encoreNoDouble,
                        // DOUBLE ENCORE は福山雅治のライブだけ（Database の Stats と同じ）
                        'doubleEncore' => $isHikigatariShow ? array_values(array_filter(EncoreBlocks::doubleEncore($rawEncore), $isSong)) : [],
                        // Opening は本編の1曲目が数える曲のときだけ、Closing はメドレーを除いた本編の最後の曲（Database の Stats と同じ）
                        'opening' => $rawMain && $isSong($rawMain[0]) ? [$rawMain[0]] : [],
                        'closing' => $closing ? [end($closing)] : [],
                    ];
                    foreach ($songsIn as $list => $items) {
                        foreach ($items as $item) {
                            $key = $songKey($item);
                            $units['tours'][$list][$key][$index] = true;
                            foreach ($shows as $show) {
                                $units['shows'][$list][$key][$show] = true;
                            }
                        }
                    }
                    foreach ($songsIn['songs'] as $item) {
                        $rowSongs[$songKey($item)] = true;
                        // Performed Only Once の並び（その回のセットリストで最初に出てくる位置）
                        $positions[$index][$songKey($item)] ??= count($positions[$index] ?? []);
                    }
                    foreach ($shows as $show) {
                        $rowShows[$show] = true;
                    }
                    // Longest Setlists は Database の Stats と同じく、パターンごとの曲数（メドレーは1曲、日替わりの候補は1か所で1曲。Database にない曲も数える）
                    $actual = countActualSongs((array) $pattern->setlist) + countActualSongs((array) $pattern->encore);
                    if ($actual > 0) {
                        $longest[] = ['title' => $row['title'], 'url' => route('live.show', ['id' => $pattern->tour_id, 'view' => 'standard', 'pattern' => 'setlist-pattern-' . $pattern->id]), 'count' => $actual,
                            'subtitle' => \App\Support\PatternTitle::textHtml($pattern)];
                    }
                    $songTotal['tours'] += $actual;
                    $patternTotal['tours']++;
                    $songTotal['shows'] += $actual * count($shows);
                    $patternTotal['shows'] += count($shows);
                }
            }
            if (!$rowSongs) {
                continue;
            }
            foreach (array_keys($rowSongs) as $songId) {
                $played[$songId][] = $index;
            }
            $withSetlists++;
            // 公演数統計の Total Shows：セットリストのある回の公演の数（公演日が無い回は1公演）
            $showTotal += max(1, count($rowShows));
        }
        if ($withSetlists < 2) {
            return null;
        }
        // 並べ方：同じ回数なら曲の id の順（Database の Stats の Opening・Closing・Encore・DOUBLE ENCORE と同じ）。Most Performed は回数の順だけ
        $byId = ['songs' => false, 'songsNoDoubleEncore' => false, 'encore' => true, 'encoreNoDoubleEncore' => true, 'doubleEncore' => true, 'opening' => true, 'closing' => true];
        $limits = ['songs' => PHP_INT_MAX, 'songsNoDoubleEncore' => PHP_INT_MAX, 'encore' => 10, 'encoreNoDoubleEncore' => 10, 'doubleEncore' => 25, 'opening' => 10, 'closing' => 10];
        $sorted = [];
        $ranks = [];
        foreach ($units as $mode => $byList) {
            foreach ($byList as $list => $songs) {
                $counts = array_map('count', $songs);
                $byId[$list] ? uksort($counts, fn ($a, $b) => $counts[$b] !== $counts[$a] ? $counts[$b] - $counts[$a] : $a - $b) : arsort($counts);
                $sorted[$mode][$list] = $counts;
                // 順位（同じ回数は同じ順位。Database の Stats の statsRanks と同じ）。もう一方の数え方での順位を出すのに使う
                $rank = 0;
                $prev = null;
                $i = 0;
                foreach ($counts as $songId => $times) {
                    if ($times !== $prev) {
                        $rank = $i + 1;
                        $prev = $times;
                    }
                    $ranks[$mode][$list][$songId] = $rank;
                    $i++;
                }
            }
        }
        // シリーズの決まり：1位が3回以上のときだけ出す・1回だけの曲は並べない・同じ回数の曲は、最後の順位にかかっていれば全部出す
        $ranking = function (string $mode, string $list) use ($sorted, $ranks, $limits, $titles) {
            $counts = $sorted[$mode][$list];
            if ((reset($counts) ?: 0) < 3) {
                return [];
            }
            $other = $mode === 'tours' ? 'shows' : 'tours';
            $rows = [];
            foreach (array_filter($counts, fn ($times) => $times >= 2) as $songId => $times) {
                $rows[] = ['song_id' => $songId, 'title' => $titles[$songId], 'count' => $times,
                    'rank' => $ranks[$mode][$list][$songId], 'other_rank' => $ranks[$other][$list][$songId] ?? null];
            }
            $limit = $limits[$list];
            $cut = $rows[$limit - 1]['count'] ?? 0;

            return array_values(array_filter($rows, fn ($song, $i) => $i < $limit || $song['count'] === $cut, ARRAY_FILTER_USE_BOTH));
        };
        $modes = [];
        foreach (['tours', 'shows'] as $mode) {
            foreach ($lists as $list) {
                $modes[$mode][$list] = ($hikigatari || !in_array($list, ['songsNoDoubleEncore', 'encoreNoDoubleEncore', 'doubleEncore'])) ? $ranking($mode, $list) : [];
            }
            // Most Performed の見出しの曲数（Database の Stats と同じく、演奏された曲の数）
            $modes[$mode]['songCount'] = count($sorted[$mode]['songs']);
            $modes[$mode]['songCountNoDoubleEncore'] = count($sorted[$mode]['songsNoDoubleEncore']);
            $modes[$mode]['overall'] = [
                'total' => $mode === 'shows' ? $showTotal : $withSetlists,
                'avg' => $patternTotal[$mode] ? round($songTotal[$mode] / $patternTotal[$mode], 1) : 0,
            ];
        }
        // 年数は Database の Stats と同じく小数1桁（日付の差）
        $years = fn ($from, $to) => round((strtotime((string) $to) - strtotime((string) $from)) / 86400 / 365.25, 1);
        $latest = max(array_map(fn ($index) => (string) $rows[$index]['date1'], array_unique(array_merge(...array_values($played)))));
        // その回で、その曲を DOUBLE ENCORE（弾き語り）で演奏したか（福山雅治の回だけ）：'double'（DOUBLE ENCORE でだけ）・'both'（通常でも）・null。
        // 各欄で回の名前の後にギター（とマイク）を付けるため（Database の Stats・ライブのページと同じ印）
        $mark = fn ($songId, $index) => isset($units['tours']['doubleEncore'][$songId][$index])
            ? (isset($units['tours']['songsNoDoubleEncore'][$songId][$index]) ? 'both' : 'double') : null;
        $withMark = fn ($row, $songId, $index) => $row + ['mark' => $mark($songId, $index)];
        $returns = $dormant = $onlyOnce = [];
        foreach ($played as $songId => $indexes) {
            // 1曲1行（Database の Stats と同じく、いちばん長くあいたところ。前の回の最終日から次の回の初日まで。同じ年数なら先のほう）
            $best = null;
            for ($i = 1; $i < count($indexes); $i++) {
                $prev = $rows[$indexes[$i - 1]];
                $gap = $years($prev['date2'] ?? $prev['date1'], $rows[$indexes[$i]]['date1']);
                if (!$best || $gap > $best['years']) {
                    $best = ['song_id' => $songId, 'title' => $titles[$songId], 'years' => $gap, 'from' => $withMark($rows[$indexes[$i - 1]], $songId, $indexes[$i - 1]), 'to' => $withMark($rows[$indexes[$i]], $songId, $indexes[$i])];
                }
            }
            if ($best) {
                $returns[] = $best;
            }
            // Long Time No Play：最後に演奏された回から、シリーズの最新の回まで（Database の Stats は今日まで。シリーズは開かれた回で見る）。1年以上
            $last = $rows[end($indexes)];
            $idle = $years($last['date1'], $latest);
            if ($idle >= 1) {
                $dormant[] = ['song_id' => $songId, 'title' => $titles[$songId], 'years' => $idle, 'last' => $withMark($last, $songId, end($indexes)), 'count' => count($indexes)];
            }
            if (count($indexes) === 1) {
                $onlyOnce[] = ['song_id' => $songId, 'title' => $titles[$songId], 'row' => $rows[$indexes[0]], 'position' => $positions[$indexes[0]][$songId] ?? PHP_INT_MAX, 'mark' => $mark($songId, $indexes[0])];
            }
        }
        // 「DOUBLE ENCOREを除く」（福山雅治のシリーズだけ）：DOUBLE ENCORE（弾き語り）で演奏した回を数えずに決めた Long-Awaited Returns（Database の Stats と同じ決まり）
        $returnsNoDouble = [];
        if ($hikigatari) {
            foreach ($units['tours']['songsNoDoubleEncore'] as $songId => $byIndex) {
                $indexes = array_keys($byIndex);
                sort($indexes);
                $best = null;
                for ($i = 1; $i < count($indexes); $i++) {
                    $prev = $rows[$indexes[$i - 1]];
                    $gap = $years($prev['date2'] ?? $prev['date1'], $rows[$indexes[$i]]['date1']);
                    if (!$best || $gap > $best['years']) {
                        $best = ['song_id' => $songId, 'title' => $titles[$songId], 'years' => $gap, 'from' => $withMark($rows[$indexes[$i - 1]], $songId, $indexes[$i - 1]), 'to' => $withMark($rows[$indexes[$i]], $songId, $indexes[$i])];
                    }
                }
                if ($best) {
                    $returnsNoDouble[] = $best;
                }
            }
        }
        // Long-Awaited Returns はシリーズでは3年以上（毎年の回の間の1年は久しぶりではないため）。Database の Stats と同じく50曲まで
        $returns = array_filter($returns, fn ($r) => $r['years'] >= 3);
        usort($returns, fn ($a, $b) => $b['years'] <=> $a['years']);
        $returns = array_slice($returns, 0, 50);
        $returnsNoDouble = array_filter($returnsNoDouble, fn ($r) => $r['years'] >= 3);
        usort($returnsNoDouble, fn ($a, $b) => $b['years'] <=> $a['years']);
        $returnsNoDouble = array_slice($returnsNoDouble, 0, 50);
        // 除かない一覧と同じなら出さない（チェックを出さない）
        $sameReturns = fn ($a, $b) => array_map(fn ($r) => $r['song_id'] . '|' . $r['from']['url'] . '|' . $r['to']['url'], $a) === array_map(fn ($r) => $r['song_id'] . '|' . $r['from']['url'] . '|' . $r['to']['url'], $b);
        if (!$hikigatari || $sameReturns($returns, $returnsNoDouble)) {
            $returnsNoDouble = null;
        }
        usort($dormant, fn ($a, $b) => $b['years'] <=> $a['years']);
        // シングルのみ（Database の Stats と同じく、シングルの表題曲だけ。シリーズに出たアーティストのシングル）
        $singles = [];
        foreach ($rows->pluck('artist_ids')->flatten()->unique() as $artistId) {
            $singles += (new ArtistTopics((int) $artistId))->singleSongs();
        }
        $dormantSingles = array_slice(array_values(array_filter($dormant, fn ($row) => isset($singles[$row['song_id']]))), 0, 50);
        $dormant = array_slice($dormant, 0, 50);
        // Late Live Debuts：このシリーズで初めて演奏された回が、発売から1年以上たっていた曲（発売日はシリーズに出たアーティストのシングル・アルバムから）
        $released = [];
        foreach ($rows->pluck('artist_ids')->flatten()->unique() as $artistId) {
            $released += (new ArtistTopics((int) $artistId))->songReleaseDates();
        }
        // その表記で収録された盤が無ければ、元の曲の発売日（Database の Stats と同じ）
        foreach (array_keys($played) as $id) {
            if (SeparateTitles::isVirtual($id) && !isset($released[$id]) && isset($released[SeparateTitles::baseOf($id)])) {
                $released[$id] = $released[SeparateTitles::baseOf($id)];
            }
        }
        $lateDebuts = [];
        foreach ($played as $songId => $indexes) {
            $first = $rows[$indexes[0]];
            if (!isset($released[$songId]) || !$first['date1']) {
                continue;
            }
            $years = round((strtotime((string) $first['date1']) - strtotime($released[$songId])) / 86400 / 365.25, 1);
            if ($years >= 1) {
                $lateDebuts[] = ['song_id' => $songId, 'title' => $titles[$songId], 'released' => $released[$songId], 'first' => $withMark($first, $songId, $indexes[0]), 'years' => $years];
            }
        }
        usort($lateDebuts, fn ($a, $b) => $b['years'] <=> $a['years']);
        // Performed Only Once は Database の Stats と同じく新しい回から、同じ回の中はセットリストの順
        usort($onlyOnce, fn ($a, $b) => [(string) $b['row']['date1'], $a['position']] <=> [(string) $a['row']['date1'], $b['position']]);
        usort($longest, fn ($a, $b) => $b['count'] <=> $a['count']);
        // 会場：ツアー・単発ライブは Database の Stats の Top Venues と同じく、スケジュールの公演ごとに数える（ツアーはライブ情報に会場が入っていないため）。
        // スケジュールから会場が取れない（イベントなど）ときは、回ごとの会場で数える（半分以上の回に会場が入っているときだけ）
        $today = now()->toDateString();
        $scheduleVenues = collect();
        foreach ($rows->pluck('artist_ids')->flatten()->unique() as $artistId) {
            $scheduleVenues = $scheduleVenues->merge(DbConcert::venuePageEntries((int) $artistId, fn ($query) => $query->whereIn('id', $rows->pluck('ids')->flatten()->all()))
                ->filter(fn ($entry) => $entry['date'] <= $today));
        }
        $venues = $rows->pluck('venue')->filter();
        // Most Shows Tours：回ごとの公演の数（Database の Stats と同じく、スケジュールの公演とパターンの公演日を合わせて数える。フェスは出演したアーティストのライブを合わせて1回）
        $patternShows = PatternShows::of(\App\Models\DbSetlist::whereIn('tour_id', $rows->pluck('ids')->flatten())->get());
        $concerts = DbConcert::whereIn('id', $rows->pluck('ids')->flatten())->get()->keyBy('id');
        $showCounts = [];
        foreach ($rows as $index => $row) {
            $keys = [];
            foreach ($row['ids'] as $id) {
                foreach ($concerts[$id]?->parseScheduleEntries() ?? [] as $entry) {
                    $keys[PatternTitle::key($entry)] = true;
                }
            }
            foreach ($patternShows as $showKeys) {
                foreach ($showKeys as $key) {
                    [$tourId, $show] = explode('|', $key, 2);
                    if (in_array((int) $tourId, $row['ids'])) {
                        $keys[$show] = true;
                    }
                }
            }
            $showCounts[] = ['title' => $row['title'], 'url' => $row['url'], 'date1' => (string) $row['date1'], 'count' => max(1, count($keys))];
        }
        usort($showCounts, fn ($a, $b) => [$b['count'], $b['date1']] <=> [$a['count'], $a['date1']]);
        $venueCounts = $scheduleVenues->isNotEmpty()
            ? $scheduleVenues->groupBy('venue')->map(fn ($shows) => ['count' => $shows->count(), 'last' => $shows->max('date')])
                ->sort(fn ($a, $b) => [$b['count'], $b['last']] <=> [$a['count'], $a['last']])->map(fn ($venue) => $venue['count'])->take(25)->all()
            : ($venues->count() * 2 >= $rows->count() ? $venues->countBy()->sortDesc()->take(10)->all() : []);

        return [
            // 曲のランキングとパネル（Total Shows・Avg Songs）は数え方ごと（tours／shows）。Most Performed は Database の Stats と同じく全曲（最初の10曲のあとは Show More）
            'modes' => $modes,
            'hikigatari' => $hikigatari && $modes['tours']['doubleEncore'] !== [],
            'shows' => $withSetlists,
            'longest' => array_slice($longest, 0, 5),
            'venues' => $venueCounts,
            'venuesByShows' => $scheduleVenues->isNotEmpty(),
            // 公演が1つずつしかなければ並べても意味が無いので出さない
            'tourShows' => ($showCounts[0]['count'] ?? 0) >= 2 ? array_slice($showCounts, 0, 25) : [],
            'returns' => $returns,
            'returnsNoDouble' => $returnsNoDouble,
            'dormant' => $dormant,
            'dormantSingles' => $dormantSingles,
            'onlyOnce' => $onlyOnce,
            'lateDebuts' => array_slice($lateDebuts, 0, 25),
            'songCount' => count($played),
        ];
    }
}
