<?php

namespace App\Support;

use App\Models\ExternalUser;
use App\Models\ExternalUserAttendance;
use App\Models\PushSubscription;
use App\Models\SlSetlist;
use App\Models\TimelineComment;
use Illuminate\Support\Facades\Cache;

// ブラウザの通知（Web Push）を送るきっかけ。マイページのお知らせ（MyPageNotices）と同じもの：
// コメントされた（投稿した人へ）・ほかの人が投稿した（ほかの全員へ）・セトリを登録して First Listens / Complete ができた（本人へ。Yuki は Yuki's Setlists）。
// 画面からの操作のときだけ、返事を返したあとに送る（取り込みのコマンドやテストでは送らない）
class NoticePushes
{
    // テストで本当に送るときだけ true（ふだんはコマンド・テストでは送らない）
    public static bool $sendInConsole = false;

    public static function register(): void
    {
        TimelineComment::created(function (TimelineComment $comment) {
            static::later(function () use ($comment) {
                $attendance = $comment->attendance;
                if (!$attendance || $attendance->external_user_id === $comment->external_user_id) {
                    return;
                }
                static::record([$attendance->external_user_id], 'comment:' . $comment->id);
                PushNotifier::send([$attendance->external_user_id],
                    ($comment->externalUser?->name ?: 'ゲスト') . 'さんがコメントしました',
                    // 本文：コメントだけ（全文。押すとその投稿が開くので、ライブ名は付けない）
                    (string) $comment->body,
                    // 押したら、その投稿のコメントのタブを開く
                    route('mypage.attendances.show', ['attendance' => $attendance, 'tab' => 'comment']), type: 'comment', noticeKey: 'comment:' . $comment->id);
            });
        });

        ExternalUserAttendance::saved(function (ExternalUserAttendance $attendance) {
            $created = $attendance->wasRecentlyCreated;
            $setlistAdded = $attendance->wasChanged(['db_setlist_id', 'user_setlist_id']) && ($attendance->db_setlist_id || $attendance->user_setlist_id);
            static::later(function () use ($attendance, $created, $setlistAdded) {
                $attendance = $attendance->fresh(['externalUser', 'dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist', 'slSetlist']);
                if (!$attendance) {
                    return;
                }
                $tour = $attendance->attendedTour;
                // ほかの人の投稿。同じ公演に参加した・参加予定の人には「同じ公演に参加しました」（「投稿しました」は送らない）
                if ($created && $tour?->artist) {
                    $name = $attendance->externalUser?->name ?: 'ゲスト';
                    // ベルの一覧と同じく、ライブ名の下に日付・会場
                    $date = $attendance->attended_date?->format('Y.m.d') ?? ($tour->date1 ? str_replace('-', '.', substr((string) $tour->date1, 0, 10)) : null);
                    $place = implode(' ・ ', array_filter([$date, $attendance->venue ?: $tour->venue]));
                    $body = trim($tour->artist->name . ' ' . $tour->title) . ($place !== '' ? "\n" . $place : '');
                    $url = route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'timeline']);
                    $sameShow = $attendance->sameShowOthers()->pluck('external_user_id')->all();
                    // ベルの一覧（通知の記録）には、ブラウザの通知を ON にしていない人も含めて、書いた人以外の全員に残す
                    static::record(ExternalUser::where('id', '!=', $attendance->external_user_id)->pluck('id')->all(), 'post:' . $attendance->id);
                    $others = PushSubscription::where('external_user_id', '!=', $attendance->external_user_id)
                        ->whereNotIn('external_user_id', $sameShow)->distinct()->pluck('external_user_id')->all();
                    // 写真があれば通知にも出す
                    PushNotifier::send($sameShow, $name . ($attendance->is_upcoming_plan ? 'さんが同じ公演に参加予定です' : 'さんが同じ公演に参加しました'), $body, $url, $attendance->cover_image_url ?: null, 'same_show', 'post:' . $attendance->id);
                    PushNotifier::send($others, $name . 'さんが投稿しました', $body, $url, $attendance->cover_image_url ?: null, 'post', 'post:' . $attendance->id);
                }
                // セトリを登録した：First Listens・Complete（Yuki は Yuki's Setlists の方で送る）。
                // お知らせの一覧（MyPageNotices::liveEvents）と同じく、30日以内に登録した記録か、公演日が30日以内の記録だけ
                if (($created || $setlistAdded) && static::inLiveWindow($attendance->created_at, $attendance->attended_date) && !$attendance->is_planned && !$attendance->is_sl_post && !$attendance->externalUser?->is_yuki) {
                    static::sendLive($attendance->external_user_id, MyPageNotices::liveRowForAttendance($attendance));
                }
            });
        });

        SlSetlist::saved(function (SlSetlist $setlist) {
            // 都道府県が未設定の会場は送らない（管理画面のダッシュボードの通知だけ）
            if (!$setlist->wasRecentlyCreated && !$setlist->wasChanged(['setlist', 'encore', 'fes_setlist', 'fes_encore', 'date', 'artist_id'])) {
                return;
            }
            static::later(function () use ($setlist) {
                $setlist = $setlist->fresh('artist');
                if (!$setlist || !$setlist->date || substr((string) $setlist->date, 0, 10) > now()->toDateString()) {
                    return;
                }
                // お知らせの一覧（MyPageNotices::liveEvents）と同じく、30日以内に登録した公演か、公演日が30日以内の公演だけ（昔の公演を直したときは送らない）
                if (!static::inLiveWindow($setlist->created_at, $setlist->date)) {
                    return;
                }
                if ($yuki = ExternalUser::where('is_yuki', true)->value('id')) {
                    static::sendLive($yuki, MyPageNotices::liveRowForSetlist($setlist));
                }
            });
        });
    }

    // 今日の公演の参加記録がある人に「本日は○○の公演に参加予定です」（毎朝コマンドで。同じ記録は1回だけ）。送った数を返す
    public static function sendTodayPlans(): int
    {
        $sent = 0;
        // ベルの一覧（MyPageNotices::todayPlans）と同じものを送る。押したら一覧の方も読んだにする（noticeKey）
        $userIds = ExternalUserAttendance::whereDate('attended_date', now()->toDateString())->distinct()->pluck('external_user_id');
        if ($yukiId = ExternalUser::where('is_yuki', true)->value('id')) {
            $userIds->push($yukiId);
        }
        foreach (ExternalUser::whereIn('id', $userIds->unique())->orderBy('id')->get() as $user) {
            foreach (MyPageNotices::todayPlans($user, true) as $row) {
                if (!Cache::add('push_sent:' . $row['key'], true, now()->addDays(2))) {
                    continue;
                }
                static::record([$user->id], $row['key']);
                $sent += PushNotifier::send([$user->id], $row['title'], $row['body'], $row['url'], type: 'today', noticeKey: $row['key']);
            }
        }

        return $sent;
    }

    // 1年の Recap が届いたことを、参加記録がある人全員に（Yuki も。ベルの一覧に残す記録と、ブラウザの通知）。同じ年は1回だけ。送った数を返す
    public static function sendRecap(int $year, bool $dry = false): array
    {
        $users = ExternalUser::where(fn ($q) => $q->where('is_yuki', true)->orWhereHas('attendances'))->orderBy('id')->get();
        $targets = $users->reject(fn ($user) => \App\Models\MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'sent:recap:' . $year)->exists());
        if ($dry) {
            return ['users' => $targets->count(), 'sent' => 0];
        }
        $sent = 0;
        foreach ($targets as $user) {
            $row = MyPageNotices::recapRow($user, $year);
            static::record([$user->id], $row['key']);
            $sent += PushNotifier::send([$user->id], $row['title'], $row['body'], $row['url'], type: 'recap', noticeKey: $row['key']);
        }

        return ['users' => $targets->count(), 'sent' => $sent];
    }

    // Playback のお知らせを、参加記録がある人全員に（Yuki も。ベルの一覧に残す記録と、ブラウザの通知。Recap の通知を切っている人にはブラウザの通知を送らない）。1回だけ
    public static function sendPlayback(bool $dry = false): array
    {
        $users = ExternalUser::where(fn ($q) => $q->where('is_yuki', true)->orWhereHas('attendances'))->orderBy('id')->get();
        $targets = $users->reject(fn ($user) => \App\Models\MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'sent:playback')->exists());
        if ($dry) {
            return ['users' => $targets->count(), 'sent' => 0];
        }
        $sent = 0;
        foreach ($targets as $user) {
            $row = MyPageNotices::playbackRow($user);
            static::record([$user->id], $row['key']);
            $sent += PushNotifier::send([$user->id], $row['title'], $row['body'], $row['url'], type: 'recap', noticeKey: $row['key']);
        }

        return ['users' => $targets->count(), 'sent' => $sent];
    }

    // ライブのお知らせを送る（First Listens と Complete は別の通知。同じ公演のそれぞれは1回だけ）
    private static function sendLive(int $userId, array $row): void
    {
        foreach (MyPageNotices::livePushTexts($row) as [$key, $title, $body, $url]) {
            if (Cache::add('push_sent:' . $key, true, now()->addDays(MyPageNotices::LIVE_DAYS))) {
                // 種類：キーの頭（live → First Listens）
                $kind = explode(':', $key)[0];
                static::record([$userId], $key);
                PushNotifier::send([$userId], $title, $body, $url, type: $kind === 'live' ? 'first' : $kind, noticeKey: $key);
            }
        }
    }

    // 30日以内に登録したか、公演日が30日以内か（お知らせの一覧に出る範囲）
    private static function inLiveWindow($createdAt, $date): bool
    {
        $since = now()->subDays(MyPageNotices::LIVE_DAYS);

        return ($createdAt && \Illuminate\Support\Carbon::parse($createdAt)->gte($since))
            || ($date && substr((string) $date, 0, 10) >= $since->toDateString());
    }

    // 通知を送った（送ろうとした）記録。ベルの一覧は、この記録の日時に並べる（ブラウザの通知を ON にしていない人にも残す）
    private static function record(array $userIds, string $key): void
    {
        foreach (array_unique($userIds) as $userId) {
            \App\Models\MyPageNoticeRead::mark((int) $userId, 'sent:' . $key);
        }
    }

    // 画面からの操作のときだけ、返事を返したあとに送る
    private static function later(\Closure $job): void
    {
        if (app()->runningInConsole() && !static::$sendInConsole) {
            return;
        }
        app()->terminating(function () use ($job) {
            try {
                $job();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('ブラウザの通知を送れなかった: ' . $e->getMessage());
            }
        });
    }
}
