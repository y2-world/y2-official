<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 会場の別名（改称する前の名前・書き方の違い）=> 今の会場名。名前は DbConcert::venueKeyword の形（うしろのかっこ書きを外したもの）で引く
class VenueAlias extends Model
{
    protected $fillable = ['alias', 'venue'];

    // 1回のページ表示の間だけ覚えておく別名の表（map・resolve）。別名を保存したら flushCache で読み直す
    private static ?array $mapCache = null;

    private static ?array $byKeyCache = null;

    public static function flushCache(): void
    {
        static::$mapCache = null;
        static::$byKeyCache = null;
    }

    // 都道府県名（「県」などは付いていても無くても）
    public const PREFECTURES = '(?:北海道|東京都?|大阪府?|京都府?|(?:青森|岩手|宮城|秋田|山形|福島|茨城|栃木|群馬|埼玉|千葉|神奈川|新潟|富山|石川|福井|山梨|長野|岐阜|静岡|愛知|三重|滋賀|兵庫|奈良|和歌山|鳥取|島根|岡山|広島|山口|徳島|香川|愛媛|高知|福岡|佐賀|長崎|熊本|大分|宮崎|鹿児島|沖縄)県?)';

    // 1つの会場の別名をまとめて保存する（管理画面の会場の別名・ダッシュボードの通知のポップアップ）。
    // $oldVenue：直す前の会場名（その会場の別名を全部入れ替える）。別名の会場名が、ほかの会場の別名になっていれば、その別名ごとこの会場に移す
    public static function saveGroup(string $venue, array $aliases, ?string $oldVenue = null): void
    {
        $venue = trim($venue);
        $aliases = collect($aliases)->map(fn ($a) => trim((string) $a))->filter()->reject(fn ($a) => $a === $venue)->unique()->values();
        \Illuminate\Support\Facades\DB::transaction(function () use ($venue, $aliases, $oldVenue) {
            // 直す前の会場の別名のうち、外したものを消す（残すものは行をそのまま使う）
            if ($oldVenue !== null) {
                static::where('venue', $oldVenue)->whereNotIn('alias', $aliases)->delete();
            }
            // 別名にする名前が、それ自身の別名を持つ会場名だったとき：その別名もこの会場へ（別名の別名にしない）
            static::whereIn('venue', $aliases)->update(['venue' => $venue]);
            foreach ($aliases as $alias) {
                static::updateOrCreate(['alias' => $alias], ['venue' => $venue]);
            }
            // 会場名そのものが別名として残っていたら外す
            static::where('alias', $venue)->delete();
        });
        static::flushCache();
    }

    // 会場名を書き換えて未使用になった名前（$names）を別名の組から外す。外した名前が組の会場名だったときは、残った別名を書き換え先（$target）の会場へ移す
    // （書き換え先がほかの会場の別名なら、その会場へ）。公演に残っている名前は外さない
    public static function detachUnused(array $names, string $target): void
    {
        $target = trim($target);
        $names = collect($names)->map(fn ($n) => trim((string) $n))->filter(fn ($n) => $n !== '' && $n !== $target)
            ->reject(fn ($n) => \App\Models\VenuePrefecture::where('venue', $n)->used()->exists())->unique()->values()->all();
        if (!$names) {
            return;
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($names, $target) {
            $remaining = static::whereIn('venue', $names)->pluck('alias')
                ->reject(fn ($a) => in_array($a, $names, true) || $a === $target)->unique()->values()->all();
            static::whereIn('venue', $names)->delete();
            static::whereIn('alias', $names)->delete();
            if ($remaining) {
                $main = static::where('alias', $target)->value('venue') ?? $target;
                static::saveGroup($main, [...static::where('venue', $main)->pluck('alias')->all(), ...$remaining]);
            }
        });
        static::flushCache();
    }

    // 別名として使えない名前（ほかの会場の別名・会場名と同じ）を返す。$oldVenue の会場のものは除く
    public static function conflicts(string $venue, array $aliases, ?string $oldVenue = null): array
    {
        $venue = trim($venue);
        $errors = [];
        foreach (collect($aliases)->map(fn ($a) => trim((string) $a))->filter()->unique() as $alias) {
            if ($alias === $venue) {
                $errors[] = "「{$alias}」は会場名と同じです";
                continue;
            }
            $other = static::where('alias', $alias)->value('venue');
            if ($other !== null && $other !== $oldVenue && $other !== $venue) {
                $errors[] = "「{$alias}」はすでに「{$other}」の別名です";
            }
        }
        $owner = static::where('alias', $venue)->value('venue');
        if ($owner !== null && $owner !== $oldVenue && !collect($aliases)->contains($owner)) {
            $errors[] = "「{$venue}」はすでに「{$owner}」の別名です";
        }

        return $errors;
    }

    // [別名 => 今の会場名]。1回のページ表示の間は覚えておく
    public static function map(): array
    {
        return static::$mapCache ??= static::pluck('venue', 'alias')->map(fn ($venue) => trim($venue))->all();
    }

    // 会場名を、まとめた会場の名前にする（別名でなければそのまま）。表に無い名前も、空白・「・」・全角半角・注記の違いだけなら同じ会場にする
    // （Yuki's Setlists・参加記録にしか無い書き方。「ザ・ヒロサワシティ会館」→「ザ・ヒロサワ・シティ会館」の会場）
    public static function resolve(string $venue): string
    {
        // うしろの公演の部（(昼公演)・(夜公演)・(1部) など）は会場名に含めない
        $venue = static::stripPart($venue);
        if (isset(static::map()[$venue])) {
            return static::map()[$venue];
        }
        $byKey = &static::$byKeyCache;
        if ($byKey === null) {
            $byKey = [];
            foreach (static::map() as $alias => $current) {
                $byKey[static::key($alias)] ??= $current;
                $byKey[static::key($current)] ??= $current;
            }
        }

        return $byKey[static::key($venue)] ?? $venue;
    }

    // 会場名のうしろの公演の部（「(昼公演)」「(夜公演)」「(1部)」「（2部）」）を外す。スケジュールの読み取り（DbConcert）と同じ書き方
    public static function stripPart(string $venue): string
    {
        return trim(preg_replace('/\s*[（(]\s*(?:\d+\s*部|昼公演|夜公演)\s*[）)]\s*$/u', '', $venue));
    }

    // 意味の変わらない違い（全角半角・空白・「・」・注記の《出演者》＜ゲスト＞・うしろの「(都道府県)」）を除いた形
    public static function key(string $venue): string
    {
        $key = \Normalizer::normalize($venue, \Normalizer::FORM_KC) ?: $venue;
        $key = preg_replace('/《[^》]*》|<[^>]*>|＜[^＞]*＞/u', '', $key);
        $key = preg_replace('/\((?:北海道|東京都|大阪府|京都府|\S{2,3}県)\)/u', '', $key);
        // 頭の「愛知・」のような都道府県名も外す（「・」でつないだときだけ。空白の区切りは会場名の一部のことがある）
        $key = preg_replace('/^' . static::PREFECTURES . '・/u', '', $key);
        $key = preg_replace('/[\s・･]/u', '', $key);

        return mb_strtolower(str_replace('＆', '&', $key));
    }

    // $names（会場名の一覧）のうち、$venue と同じ会場の名前（前の名前・書き方の違い）。会場のページで、同じ会場の公演をまとめて出すのに使う
    public static function sameVenueNames(string $venue, iterable $names): array
    {
        $group = static::resolve($venue);

        return collect($names)->map(fn ($name) => trim((string) $name))->filter()->unique()
            ->filter(fn ($name) => $name === $venue || static::resolve($name) === $group)->values()->all();
    }

    // 参加した公演の会場（[[会場名, 日付], …]）を会場ごとに数える。会場名は、その中で最後に使われた名前。多い順、同じ数なら最後の公演が新しい順
    public static function countByVenue(iterable $rows): \Illuminate\Support\Collection
    {
        return collect($rows)
            ->map(fn ($row) => ['name' => static::stripPart(trim((string) $row[0])), 'date' => (string) $row[1]])
            ->filter(fn ($row) => $row['name'] !== '')
            ->groupBy(fn ($row) => static::resolve($row['name']))
            ->map(fn ($group) => (object) [
                'venue' => $group->sortBy('date')->last()['name'],
                'count' => $group->count(),
                'last' => $group->max('date'),
            ])
            ->sort(fn ($a, $b) => [$b->count, $b->last] <=> [$a->count, $a->last])
            ->values();
    }

    // 今の会場名 => [別名, …]
    public static function aliasesByVenue(): array
    {
        $byVenue = [];
        foreach (static::map() as $alias => $venue) {
            $byVenue[$venue][] = $alias;
        }

        return $byVenue;
    }
}
