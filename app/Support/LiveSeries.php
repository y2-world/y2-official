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
    // 回数（福山☆冬の大感謝祭 其の十七、vol.3、第2回）も年号と同じに、シリーズの名前の区切りにする
    private const YEAR = '/(?<![0-9])(?:(?:19|20)\d{2}(?:\s*[-\/⇒→~〜～]\s*(?:(?:19|20)\d{2}|\d{2}))?(?![0-9])|[\'’‘]\d{2}(?![0-9])|(\d{2})\/(\d{2})(?![0-9]))|其の[一二三四五六七八九十百]+|vol\.?\s*\d+|第[0-9一二三四五六七八九十百]+回/iu';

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
                'scope' => (int) $concert->type === 2 && $concert->fes && !$concert->is_guest ? 'event' : 'artist' . $concert->artist_id,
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
            ->keys()->sortByDesc(fn ($key) => mb_strlen($key))->values();

        return $keys->map(function ($key, $id) use ($items, $series) {
            if ($key !== null && $series->contains($key)) {
                return $key;
            }
            $scope = $items[$id]['scope'] . ':';
            $whole = static::normalizeKey($items[$id]['title']);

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
                ];
            })
            ->sortBy(fn ($row) => (string) $row['date1'])->values();

        return static::manyYears($rows->pluck('title')) ? $rows : collect();
    }

    // シリーズの名前：いちばん新しい回のタイトルの年号より前
    public static function name(Collection $rows): string
    {
        $names = $rows->map(fn ($row) => static::strip($row['title']))->filter();

        return (string) ($names->filter(fn ($name) => !isset(self::SAME_SERIES[static::normalizeKey($name)]))->last() ?? $names->last());
    }
}
