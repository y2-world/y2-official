<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// 段の中のパターンを公演日の順に並べ、パターン番号（order_no）を 1 から振り直す。
// 公演日はスケジュールから選んだ公演日（schedule_dates の最初）、無ければタイトルの「7.17 大阪」から読む。
// 日付が読めないパターン（A・B など）は、いま保存したものなら入力した番号の位置（空欄なら段の最後）に置く。
// ほかの日付が読めないパターンは、番号ではなく「すぐ前にあったパターンの後ろ」に置いたままにする
// （番号のままだと、日付のあるパターンを足したときに段の最後にあった B が途中にずれる）。
// 段のグループ（パターンの group_id）は、グループごとにまとめて並べる（グループに入っていないパターンが先、そのあとグループの順）。
// グループの中は公演日の順。グループの行の order_no は、そのグループの先頭のパターンの番号に合わせる（公開のページはこの番号で区切りを出す）
class PatternOrder
{
    // $pinned: [いま保存したパターンの id => 入力した番号（null なら段の最後）]
    // $groupOrder: グループの並びを変えるときの、グループの id の並び（null なら今の並び）
    public static function reorder($tourId, $row, array $pinned = [], ?array $groupOrder = null): void
    {
        $tour = AdminData::query('concert')->find($tourId);
        $patterns = AdminData::query('setlist')->ofTour($tourId)->where('row', $row)->orderBy('order_no')->get();
        if (!$tour || $patterns->isEmpty()) {
            self::syncGroups($tourId, $row, collect());

            return;
        }

        $dated = [];
        $undated = [];
        $pinnedUndated = [];
        $previousId = null;
        foreach ($patterns as $pattern) {
            $date = self::dateKey($pattern, $tour->date1);
            if ($date !== null) {
                $dated[] = [$date, (int) $pattern->order_no, $pattern];
            } elseif (array_key_exists($pattern->id, $pinned)) {
                $slot = $pinned[$pattern->id];
                $pinnedUndated[] = [$slot === null || $slot === '' ? PHP_INT_MAX : (int) $slot, $pattern];
                continue;
            } else {
                $undated[] = [$previousId, $pattern];
            }
            $previousId = $pattern->id;
        }
        usort($dated, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $ordered = array_column($dated, 2);
        foreach ($undated as [$afterId, $pattern]) {
            $at = $afterId === null ? 0 : collect($ordered)->search(fn ($p) => $p->id === $afterId) + 1;
            array_splice($ordered, $at, 0, [$pattern]);
        }
        usort($pinnedUndated, fn ($a, $b) => $a[0] <=> $b[0]);
        foreach ($pinnedUndated as [$slot, $pattern]) {
            array_splice($ordered, max(0, min($slot - 1, count($ordered))), 0, [$pattern]);
        }

        // グループごとにまとめる（グループに入っていないパターンが先）。グループの順は $groupOrder、無ければ今の並び（グループの行の番号）
        $groups = self::groups($tourId, $row);
        $rank = $groupOrder !== null
            ? array_flip(array_values(array_filter($groupOrder, fn ($id) => $groups->has($id))))
            : $groups->sortBy('order_no')->keys()->flip()->all();
        $rankOf = fn ($pattern) => $pattern->group_id && isset($rank[$pattern->group_id]) ? $rank[$pattern->group_id] + 1 : 0;
        $position = array_flip(array_map(fn ($p) => $p->id, $ordered));
        usort($ordered, fn ($a, $b) => [$rankOf($a), $position[$a->id]] <=> [$rankOf($b), $position[$b->id]]);

        $newNumbers = [];
        foreach ($ordered as $i => $pattern) {
            $newNumbers[$pattern->id] = $i + 1;
        }
        self::renumber($tourId, $row, $patterns, $newNumbers);
        self::syncGroups($tourId, $row, collect($ordered)->map(fn ($p) => ['group_id' => $rank === [] ? null : ($p->group_id && isset($rank[$p->group_id]) ? (int) $p->group_id : null), 'order_no' => $newNumbers[$p->id]]));
    }

    // 段のグループ（id => グループの行）
    public static function groups($tourId, $row): \Illuminate\Support\Collection
    {
        return AdminData::query('setlistRow')->where(AdminData::column('setlistRow', 'tour_id'), $tourId)->where('row', $row)->get()->keyBy('id');
    }

    // グループの行の番号を、グループの先頭のパターンの番号にする。パターンが無くなったグループは消す。
    // ほかの段のグループを指しているパターン（段を変えたパターン）は、グループから外す
    private static function syncGroups($tourId, $row, \Illuminate\Support\Collection $ordered): void
    {
        $groups = self::groups($tourId, $row);
        AdminData::query('setlist')->ofTour($tourId)->where('row', $row)->whereNotNull('group_id')
            ->whereNotIn('group_id', $groups->keys()->all() ?: [0])->update(['group_id' => null]);
        $firstNumbers = $ordered->filter(fn ($p) => $p['group_id'])->groupBy('group_id')->map(fn ($ps) => $ps->min('order_no'));
        DB::transaction(function () use ($groups, $firstNumbers) {
            foreach ($groups as $id => $group) {
                if (!$firstNumbers->has($id)) {
                    $group->newQuery()->whereKey($id)->delete();
                } else {
                    // 番号の重なりが許されない（ツアー・段・番号で1つ）ので、いったんマイナスの番号に逃がしてから振る
                    $group->newQuery()->whereKey($id)->update(['order_no' => -$firstNumbers[$id]]);
                }
            }
            foreach ($firstNumbers as $id => $number) {
                if ($groups->has($id)) {
                    $groups[$id]->newQuery()->whereKey($id)->update(['order_no' => $number]);
                }
            }
        });
    }

    // 「セットリストを管理」の一覧でドラッグした順（$ids：段の中のパターンの id を上から）に番号を振り、そのあと reorder で並べ直す。
    // 公演日があるパターンは公演日の順に戻る（ドラッグで動かせるのは日付が無いパターンだけ）。日付が無いパターンは、ドラッグですぐ前に来たパターンの後ろに付く
    // $groupOrder：グループの並びも変えるとき、そのグループの id の並び（null なら今の並び）
    public static function applyDraggedOrder($tourId, $row, array $ids, ?array $groupOrder = null): void
    {
        $patterns = AdminData::query('setlist')->ofTour($tourId)->where('row', $row)->orderBy('order_no')->get();
        $ids = array_values(array_filter($ids, fn ($id) => $patterns->contains('id', $id)));
        $rest = $patterns->pluck('id')->reject(fn ($id) => in_array($id, $ids))->all();
        $newNumbers = [];
        foreach (array_merge($ids, $rest) as $i => $id) {
            $newNumbers[$id] = $i + 1;
        }
        self::renumber($tourId, $row, $patterns, $newNumbers);
        self::reorder($tourId, $row, [], $groupOrder);
    }

    // パターン番号を $newNumbers（id => 番号）に変える（グループの行の番号は syncGroups で合わせる）
    private static function renumber($tourId, $row, $patterns, array $newNumbers): void
    {
        if ($patterns->every(fn ($p) => (int) $p->order_no === $newNumbers[$p->id])) {
            return;
        }

        // 番号の重なりが許されない（ツアー・段・番号で1つ）ので、いったんマイナスの番号に逃がしてから振る
        DB::transaction(function () use ($patterns, $newNumbers) {
            foreach ($patterns as $pattern) {
                $pattern->newQuery()->whereKey($pattern->id)->update(['order_no' => -$newNumbers[$pattern->id]]);
            }
            foreach ($patterns as $pattern) {
                $pattern->newQuery()->whereKey($pattern->id)->update(['order_no' => $newNumbers[$pattern->id]]);
            }
        });
    }

    // 保存する前の仮の番号（段の最後の次）。保存したあと reorder で振り直す
    public static function temporaryNumber($tourId, $row): int
    {
        return (int) AdminData::query('setlist')->ofTour($tourId)->where('row', $row ?: 1)->max('order_no') + 1;
    }

    // 並べるための公演日（「2003-08-07 1部」のような文字。読めなければ null）
    public static function dateKey($pattern, $tourDate): ?string
    {
        $scheduled = array_values(array_filter((array) ($pattern->schedule_dates ?? [])));
        if ($scheduled !== []) {
            return PatternTitle::partOrder((string) $scheduled[0]);
        }

        if (!preg_match('/(?:(\d{4})\/)?(?<!\d)(\d{1,2})\.(\d{1,2})(?!\d)/', (string) ($pattern->subtitle ?? ''), $m)) {
            return null;
        }
        $month = (int) $m[2];
        $day = (int) $m[3];
        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }
        if ($m[1] !== '') {
            $year = (int) $m[1];
        } elseif ($tourDate) {
            // 年の書いていない日付は、ツアーの初日の年。初日の月より前の月なら翌年（年をまたぐツアー）
            $start = \Carbon\Carbon::parse($tourDate);
            $year = $start->year + ($month < $start->month ? 1 : 0);
        } else {
            $year = 0;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
