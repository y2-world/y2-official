<?php

namespace App\Support;

use App\Models\DbSetlist;
use App\Models\ExternalUserAttendance;
use App\Models\UserSetlist;

// 公演日になった（当日を含む）参加予定（セットリスト未選択）の記録に、Database に登録されたセットリスト（パターン）を自動で付ける。
// 参加記録のページ・一覧・タイムラインを開いたときと、毎朝の notices:today-plans で流す。
// 参加した日に当てはまるパターンが1つだけのときだけ付ける。同じ日に2つ以上あるとき（1部・2部など）は、参加予定で選んだ回（attended_part）で絞る。
// それでも決まらない（フェスの別々の出番など）・当てはまるものが無い・日替わり曲を選ぶ必要があるときは付けない（「セットリストを追加」から本人が選ぶ）
class PlannedSetlistAttacher
{
    // 付けた記録の数を返す
    public static function run(): int
    {
        $attached = 0;
        $plans = ExternalUserAttendance::whereNull('db_setlist_id')->whereNull('user_setlist_id')
            ->where(fn ($q) => $q->whereNotNull('db_concert_id')->orWhereNotNull('user_concert_id'))
            ->whereDate('attended_date', '<=', now()->toDateString())
            ->with(['dbConcert', 'userConcert'])
            ->get();
        foreach ($plans as $attendance) {
            if (static::attach($attendance)) {
                $attached++;
            }
        }

        return $attached;
    }

    public static function attach(ExternalUserAttendance $attendance): bool
    {
        $official = (bool) $attendance->db_concert_id;
        $tour = $official ? $attendance->dbConcert : $attendance->userConcert;
        if ($attendance->db_setlist_id || $attendance->user_setlist_id || !$tour || !$attendance->attended_date) {
            return false;
        }
        $date = $attendance->attended_date->toDateString();
        if ($date > now()->toDateString()) {
            return false;
        }
        $setlists = $official
            ? DbSetlist::where('tour_id', $tour->id)->orderBy('order_no')->get()
            : UserSetlist::where('user_concert_id', $tour->id)->orderBy('order_no')->get();
        // タブ（同じ公演の一部として別のタブに出すパターン）は選べるパターンではない
        $main = ($official ? DbSetlist::splitTabs($setlists) : UserSetlist::splitTabs($setlists))['main'];
        $schedule = $tour->parseScheduleEntries();
        $part = trim((string) $attendance->attended_part);
        $entriesOf = fn ($setlist) => filled($setlist->schedule_dates)
            ? (PatternTitle::entries((array) $setlist->schedule_dates, $schedule) ?: $schedule)
            : (SubtitleScheduleDates::entries((string) $setlist->subtitle, $schedule) ?: $schedule);
        $matches = $main->filter(function ($setlist) use ($schedule, $date, $tour) {
            // 参加日・会場の候補の決め方は、パターンを選んだときと同じ（AttendanceController::patternScheduleOptions）
            $entries = filled($setlist->schedule_dates)
                ? (PatternTitle::entries((array) $setlist->schedule_dates, $schedule) ?: $schedule)
                : (SubtitleScheduleDates::entries((string) $setlist->subtitle, $schedule) ?: $schedule);
            // 日程表から日付が作れないライブは、ライブの日付（date1〜date2）で見る
            if ($entries === []) {
                $from = substr((string) $tour->date1, 0, 10);
                $to = substr((string) ($tour->date2 ?: $tour->date1), 0, 10);

                return $from !== '' && $from <= $date && $date <= $to;
            }

            return collect($entries)->contains(fn ($entry) => substr((string) ($entry['date'] ?? ''), 0, 10) === $date);
        })->values();
        // 同じ日に2つ以上ある（1部・2部など）ときは、参加予定で選んだ回のパターンにする
        if ($matches->count() > 1 && $part !== '') {
            $matches = $matches->filter(fn ($setlist) => collect($entriesOf($setlist))
                ->contains(fn ($entry) => substr((string) ($entry['date'] ?? ''), 0, 10) === $date && trim((string) ($entry['part'] ?? '')) === $part))->values();
        }
        if ($matches->count() !== 1) {
            return false;
        }
        $setlist = $matches->first();

        // 日替わり曲：候補が2曲以上の枠があれば本人が選ぶ。候補が1曲だけの枠は、選ぶ画面と同じく選んだことにする
        $selected = [];
        foreach (array_merge(groupDailySongClusters($setlist->setlist ?? []), groupDailySongClusters($setlist->encore ?? [])) as $cluster) {
            if (count($cluster['items']) > 1) {
                return false;
            }
            if (isset($cluster['items'][0]['_uuid'])) {
                $selected[] = $cluster['items'][0]['_uuid'];
            }
        }

        // 同じ人が同じパターン・同じ日をもう登録していれば付けない
        $column = $official ? 'db_setlist_id' : 'user_setlist_id';
        $duplicate = ExternalUserAttendance::where('external_user_id', $attendance->external_user_id)
            ->where($column, $setlist->id)->whereDate('attended_date', $date)->exists();
        if ($duplicate) {
            return false;
        }

        $attendance->update([
            $column => $setlist->id,
            'selected_daily_songs' => $selected,
            'db_concert_id' => null,
            'user_concert_id' => null,
        ]);

        return true;
    }
}
