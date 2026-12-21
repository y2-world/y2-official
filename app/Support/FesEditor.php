<?php

namespace App\Support;

use App\Models\DbConcert;
use App\Models\DbSetlist;
use Illuminate\Support\Facades\DB;

// イベント（フェス）の編集画面：イベント全体（タイトル・会場・日程）と、その中の出演者。
// データはアーティストごとのライブ（DbConcert）のまま。保存すると、出演者のライブにまとめて書き込む。
// 出演者のライブは FesLineup::members（ライブのページのボタンに並ぶライブ。アーティストごとに1つ）
class FesEditor
{
    // 画面に出す形：['venues' => [会場, …], 'days' => [['date', 'venue', 'concerts' => [['id', 'name', 'venue', 'hasSetlist', 'editUrl', 'setlistUrl'], …]], …]]（days は日付・会場ごとのまとまり）
    // 日ごとの並びは出演順（FesLineup::saveDay で入れたもの）→ 登録順
    public static function load(DbConcert $concert): array
    {
        $members = FesLineup::members($concert)->keyBy('id');
        $positions = FesLineup::positions(FesLineup::key($concert->title));
        $withSongs = DbSetlist::whereIn('tour_id', $members->keys())->get(['tour_id', 'setlist', 'encore'])
            ->filter(fn ($model) => !empty($model->setlist) || !empty($model->encore))
            ->pluck('tour_id')->map(fn ($id) => (int) $id)->unique()->all();

        $days = [];
        $venues = [];
        foreach ($members as $id => $member) {
            foreach (collect($member->parseScheduleEntries())->filter(fn ($entry) => !empty($entry['date']))->groupBy(fn ($entry) => substr((string) $entry['date'], 0, 10)) as $date => $entries) {
                $venue = (string) ($entries->first()['venue'] ?? '');
                $days[$date][] = [
                    'id' => (int) $id,
                    'name' => (string) $member->artist?->name,
                    'venue' => $venue,
                    'hasSetlist' => in_array((int) $id, $withSongs, true),
                    // 出演者ごとのライブ情報（アーティスト・ゲスト出演・テキストなど）は、1組分の元の編集画面で
                    'editUrl' => \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $id, 'single' => 1]),
                    'setlistUrl' => \App\Filament\Resources\DbSetlistResource::getUrl('manage-tour', ['tourId' => $id]),
                ];
                if ($venue !== '') {
                    $venues[$venue] = true;
                }
            }
        }
        ksort($days);

        // 日付・会場ごとのまとまり（同じ日に別の会場でやるイベントがある。東京と大阪など）。会場の書き方が違えば別のまとまりになる
        $groups = [];
        foreach ($days as $date => $rows) {
            foreach (collect($rows)->groupBy('venue') as $venue => $venueRows) {
                $groups[] = [
                    'date' => $date,
                    'venue' => (string) $venue,
                    'concerts' => $venueRows
                        ->sortBy(fn ($row) => [$positions[$row['id']][$date] ?? PHP_INT_MAX, (int) $members[$row['id']]->artist_id])
                        ->values()->all(),
                ];
            }
        }
        // 日付 → その日の出演順で最初の出演者の順
        usort($groups, fn ($a, $b) => [$a['date'], $positions[$a['concerts'][0]['id']][$a['date']] ?? PHP_INT_MAX, $a['venue']]
            <=> [$b['date'], $positions[$b['concerts'][0]['id']][$b['date']] ?? PHP_INT_MAX, $b['venue']]);

        return ['venues' => array_keys($venues), 'days' => $groups];
    }

    // 保存：タイトル・タイプ・フェスを全員に、出演者ごとの出た日と会場から日付・会場・スケジュールを作って書き込む（変わったライブだけ）。
    // 出た日が1日も無くなったライブは書き込まない（ライブを消すのはそのライブの削除で）。戻り値：書き込んだライブの数と、書き込まなかったライブの名前
    public static function apply(DbConcert $concert, array $event, array $days): array
    {
        $members = FesLineup::members($concert)->keyBy('id');
        $oldKey = FesLineup::key($concert->title);

        // 出演者ごとの [日付 => 会場]
        $appearances = [];
        foreach ($days as $day) {
            foreach ($day['concerts'] ?? [] as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($members->has($id) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($day['date'] ?? ''))) {
                    $appearances[$id][$day['date']] = trim((string) ($day['venue'] ?? ''));
                }
            }
        }

        $written = 0;
        $skipped = [];
        $title = (string) $event['title'];
        DB::transaction(function () use ($members, $appearances, $event, $title, &$written, &$skipped) {
            foreach ($members as $id => $member) {
                $byDate = $appearances[$id] ?? [];
                if ($byDate === []) {
                    $skipped[] = (string) $member->artist?->name;
                    continue;
                }
                ksort($byDate);
                $changes = self::changesFor($member, $byDate);
                if ($member->title !== $title) {
                    $changes['title'] = $title;
                }
                if ((string) $member->type !== (string) $event['type']) {
                    $changes['type'] = $event['type'];
                }
                if ((bool) $member->fes !== (bool) $event['fes']) {
                    $changes['fes'] = (bool) $event['fes'];
                }
                if ($changes !== []) {
                    $member->newQuery()->whereKey($id)->update($changes);
                    $written++;
                }
            }
        });

        // 出演順はイベント名で結び付けているので、名前が変わったら付け替える
        $newKey = FesLineup::key($title);
        if ($newKey !== $oldKey) {
            DB::table('fes_lineup_orders')->where('fes_key', $oldKey)->whereIn('db_concert_id', $members->keys())->update(['fes_key' => $newKey]);
        }

        return ['written' => $written, 'skipped' => $skipped];
    }

    // 1組のライブの日付・会場・スケジュール。出た日と会場が今と同じなら何も変えない（書き方はそのまま）。
    // 1部・2部などは、今のスケジュールにあればそのまま残す。
    // 決まり：続いた日で会場が1つ・部なしならスケジュールは書かない（期間から作る）。日が飛ぶ・会場が違う・部があるときはスケジュールを書く
    private static function changesFor(DbConcert $member, array $byDate): array
    {
        $old = collect($member->parseScheduleEntries())->filter(fn ($entry) => !empty($entry['date']));
        $oldByDate = $old->groupBy(fn ($entry) => substr((string) $entry['date'], 0, 10));
        $same = $oldByDate->keys()->sort()->values()->all() === array_keys($byDate)
            && collect($byDate)->every(fn ($venue, $date) => (string) ($oldByDate[$date]->first()['venue'] ?? '') === $venue);
        if ($same) {
            return [];
        }

        $entries = [];
        foreach ($byDate as $date => $venue) {
            $parts = ($oldByDate[$date] ?? collect())->pluck('part')->filter()->values();
            foreach ($parts->isEmpty() ? [null] : $parts as $part) {
                $entries[] = ['date' => $date, 'venue' => $venue, 'part' => $part];
            }
        }
        $dates = array_keys($byDate);
        $venues = array_values(array_unique(array_values($byDate)));
        $consecutive = true;
        for ($i = 1; $i < count($dates); $i++) {
            if (date('Y-m-d', strtotime($dates[$i - 1] . ' +1 day')) !== $dates[$i]) {
                $consecutive = false;
            }
        }
        $hasParts = collect($entries)->contains(fn ($entry) => $entry['part'] !== null);
        $noSchedule = $consecutive && count($venues) === 1 && !$hasParts;

        return [
            'date1' => $dates[0],
            'date2' => count($dates) > 1 ? end($dates) : null,
            'venue' => count($venues) === 1 ? $venues[0] : null,
            'schedule' => $noSchedule ? null : implode("\n", array_map(fn ($entry) => self::scheduleLine($entry), $entries)),
        ];
    }

    // 「7月21日 (月) つま恋多目的広場 (1部)」
    private static function scheduleLine(array $entry): string
    {
        $time = strtotime($entry['date']);
        $line = (int) date('n', $time) . '月' . (int) date('j', $time) . '日 (' . ['日', '月', '火', '水', '木', '金', '土'][(int) date('w', $time)] . ') ' . $entry['venue'];

        return trim($line) . ($entry['part'] ? ' (' . $entry['part'] . ')' : '');
    }
}
