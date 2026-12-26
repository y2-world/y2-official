<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 会場の都道府県（Statistics の Map）。prefecture は都道府県コード（01〜47）、海外は overseas（country に国の名前）、決まっていなければ空
class VenuePrefecture extends Model
{
    protected $fillable = ['venue', 'prefecture', 'country'];

    public const OVERSEAS = 'overseas';

    public const NAMES = [
        '01' => '北海道', '02' => '青森県', '03' => '岩手県', '04' => '宮城県', '05' => '秋田県', '06' => '山形県', '07' => '福島県',
        '08' => '茨城県', '09' => '栃木県', '10' => '群馬県', '11' => '埼玉県', '12' => '千葉県', '13' => '東京都', '14' => '神奈川県',
        '15' => '新潟県', '16' => '富山県', '17' => '石川県', '18' => '福井県', '19' => '山梨県', '20' => '長野県', '21' => '岐阜県',
        '22' => '静岡県', '23' => '愛知県', '24' => '三重県', '25' => '滋賀県', '26' => '京都府', '27' => '大阪府', '28' => '兵庫県',
        '29' => '奈良県', '30' => '和歌山県', '31' => '鳥取県', '32' => '島根県', '33' => '岡山県', '34' => '広島県', '35' => '山口県',
        '36' => '徳島県', '37' => '香川県', '38' => '愛媛県', '39' => '高知県', '40' => '福岡県', '41' => '佐賀県', '42' => '長崎県',
        '43' => '熊本県', '44' => '大分県', '45' => '宮崎県', '46' => '鹿児島県', '47' => '沖縄県',
        'overseas' => '海外',
    ];

    // 都道府県が空の書き方のうち、同じ会場の別の名前（VenueAlias の組）に都道府県があるもの：[書き方 => ['prefecture' => …, 'country' => …]]。
    // 地図（VenueMap）はこれを使うので、この書き方には都道府県が要らない（会場メニューでは組の都道府県を薄く出し、未設定に数えない）
    public static function inherited(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $empty = static::whereNull('prefecture')->pluck('venue');
        if ($empty->isEmpty()) {
            return $cache = [];
        }
        $byGroup = static::whereNotNull('prefecture')->where('prefecture', '!=', '')->get(['venue', 'prefecture', 'country'])
            ->groupBy(fn ($r) => VenueAlias::resolve(trim($r->venue)))->map->first();
        $cache = [];
        foreach ($empty as $venue) {
            if ($row = $byGroup[VenueAlias::resolve(trim($venue))] ?? null) {
                $cache[$venue] = ['prefecture' => $row->prefecture, 'country' => $row->country];
            }
        }

        return $cache;
    }

    // 地図で使う会場名（Yuki's Setlists・マイページの参加記録・マイページのライブ）。都道府県が要るのはこれだけ
    private static function mapVenuesQuery()
    {
        return \Illuminate\Support\Facades\DB::query()->fromSub(
            \Illuminate\Support\Facades\DB::table('sl_setlists')->selectRaw('TRIM(venue) AS v')
                ->union(\Illuminate\Support\Facades\DB::table('external_user_attendances')->selectRaw('TRIM(venue) AS v'))
                ->union(\Illuminate\Support\Facades\DB::table('user_concerts')->selectRaw('TRIM(venue) AS v')),
            'x'
        )->whereNotNull('v')->where('v', '!=', '')->select('v');
    }

    // 都道府県が空の会場（別名の組の都道府県で表示できるものは除く）。Database だけの会場も入る（都道府県未設定のタブ。組のどの名前も使われていない会場は除く）
    public function scopeWithoutPrefecture($query)
    {
        $used = static::usedNames();

        return $query->whereNull('prefecture')->whereNotIn('venue', array_keys(static::inherited()))
            ->whereIn('venue', collect(static::groups())->filter(fn ($names) => collect($names)->contains(fn ($n) => isset($used[$n])))->keys()->all());
    }

    // 1会場1行にするときの行：別名の組の会場名と、組に入っていない会場（旧名称・別の書き方の行は除く）
    public function scopeMains($query)
    {
        return $query->whereIn('venue', array_keys(static::groups()));
    }

    // 別名の組ごとの書き方：[会場名 => [会場名, 別名, …]]（この表にある名前だけ。会場名が先）
    public static function groups(): array
    {
        static $groups = null;
        if ($groups === null) {
            $groups = [];
            $names = static::orderBy('venue')->pluck('venue');
            foreach ($names as $venue) {
                $groups[VenueAlias::resolve($venue)] ??= [];
            }
            foreach ($names as $venue) {
                $main = VenueAlias::resolve($venue);
                if ($venue === $main) {
                    array_unshift($groups[$main], $venue);
                } else {
                    $groups[$main][] = $venue;
                }
            }
            // 会場名がこの表に無い組は、いちばん上の書き方を会場名の代わりにする
            foreach ($groups as $main => $list) {
                if (!in_array($main, $list, true)) {
                    unset($groups[$main]);
                    $groups[$list[0]] = $list;
                }
            }
        }

        return $groups;
    }

    // どこかの公演で使っている名前：[名前 => true]
    public static function usedNames(): array
    {
        static $used = null;

        return $used ??= static::mapVenuesQuery()->pluck('v')
            ->merge(static::databaseVenues())
            ->merge(\Illuminate\Support\Facades\DB::table('db_concerts')->whereNotNull('venue')->pluck('venue')->map(fn ($v) => trim($v)))
            ->filter()->flip()->map(fn () => true)->all();
    }

    // 都道府県がある会場（別名の組の都道府県で表示できるものも）
    public function scopeWithPrefecture($query)
    {
        return $query->where(fn ($q) => $q->whereNotNull('prefecture')->orWhereIn('venue', array_keys(static::inherited())));
    }

    // どこかの公演で使っている名前（地図で使う会場名・Database のツアーの会場名）
    public function scopeUsed($query)
    {
        return $query->where(fn ($q) => $q->whereIn('venue', static::mapVenuesQuery())
            ->orWhereIn('venue', static::databaseVenues()->all())
            ->orWhereIn('venue', \Illuminate\Support\Facades\DB::table('db_concerts')->selectRaw('TRIM(venue)')->whereNotNull('venue')));
    }

    // どの公演にも使っていない名前（会場名を直したあとの古い書き方など）
    public function scopeUnused($query)
    {
        return $query->whereNot(fn ($q) => $q->used());
    }

    // 都道府県が決まっていない会場：地図で使う会場名のうち、都道府県が空で、別名の組のどの名前にも無いもの（Database だけの会場は数えない）
    public function scopeUnassigned($query)
    {
        return $query->whereNull('prefecture')
            ->whereIn('venue', static::mapVenuesQuery())
            ->whereNotIn('venue', array_keys(static::inherited()));
    }

    // 地図で使う会場名と、Database のツアーの会場名（スケジュールの会場・スケジュールの無いツアーの会場）のうち、まだ表に無いものを足す（都道府県は空）。
    // Database の分は会場名の検索・修正のため（都道府県は要らない）
    public static function addMissingVenues(): void
    {
        $venues = static::mapVenuesQuery()->pluck('v')->merge(static::databaseVenues());
        $known = static::pluck('venue')->flip();
        $now = now();
        $rows = $venues->reject(fn ($v) => isset($known[$v]))->unique()->map(fn ($v) => ['venue' => $v, 'created_at' => $now, 'updated_at' => $now])->values()->all();
        foreach (array_chunk($rows, 500) as $chunk) {
            static::insertOrIgnore($chunk);
        }
    }

    // Database のツアーの会場名。スケジュールを全部読むので、ツアーが変わるまで覚えておく
    private static function databaseVenues(): \Illuminate\Support\Collection
    {
        $version = DbConcert::max('updated_at') . '|' . DbConcert::count();

        return collect(\Illuminate\Support\Facades\Cache::remember('venue_prefectures:db_venues:' . sha1($version), 86400, function () {
            $names = [];
            foreach (DbConcert::get(['id', 'schedule', 'venue', 'date1', 'date2']) as $concert) {
                $entries = filled($concert->schedule) ? $concert->parseScheduleEntries() : [];
                foreach ($entries as $entry) {
                    $names[] = trim((string) ($entry['venue'] ?? ''));
                }
                if (!$entries) {
                    $names[] = trim((string) $concert->venue);
                }
            }

            return array_values(array_unique(array_filter($names, fn ($v) => $v !== '')));
        }));
    }
}
