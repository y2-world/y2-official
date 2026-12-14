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
                PushNotifier::send([$attendance->external_user_id],
                    ($comment->externalUser?->name ?: 'ゲスト') . 'さんがコメントしました',
                    // 本文：コメントだけ（全文。押すとその投稿が開くので、ライブ名は付けない）
                    (string) $comment->body,
                    // 押したら、その投稿のコメントのタブを開く
                    route('mypage.attendances.show', ['attendance' => $attendance, 'tab' => 'comment']));
            });
        });

        ExternalUserAttendance::saved(function (ExternalUserAttendance $attendance) {
            $created = $attendance->wasRecentlyCreated;
            $setlistAdded = $attendance->wasChanged(['db_setlist_id', 'user_setlist_id']) && ($attendance->db_setlist_id || $attendance->user_setlist_id);
            $venueSet = $created || $attendance->wasChanged('venue');
            static::later(function () use ($attendance, $created, $setlistAdded, $venueSet) {
                $attendance = $attendance->fresh(['externalUser', 'dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist', 'slSetlist']);
                if (!$attendance) {
                    return;
                }
                $tour = $attendance->attendedTour;
                // ほかの人の投稿
                if ($created && $tour?->artist) {
                    $others = PushSubscription::where('external_user_id', '!=', $attendance->external_user_id)->distinct()->pluck('external_user_id')->all();
                    PushNotifier::send($others, ($attendance->externalUser?->name ?: 'ゲスト') . 'さんが投稿しました',
                        trim($tour->artist->name . ' ' . $tour->title), route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'timeline']));
                }
                // セトリを登録した：First Listens・Complete（Yuki は Yuki's Setlists の方で送る）
                if (($created || $setlistAdded) && !$attendance->is_planned && !$attendance->is_sl_post && !$attendance->externalUser?->is_yuki) {
                    static::sendLive($attendance->external_user_id, MyPageNotices::liveRowForAttendance($attendance));
                }
                // 都道府県が未設定の会場（Yuki は Yuki's Setlists の方で送る）
                if ($venueSet && $attendance->externalUser && !$attendance->externalUser->is_yuki) {
                    static::sendVenue($attendance->externalUser, (string) $attendance->venue);
                }
            });
        });

        SlSetlist::saved(function (SlSetlist $setlist) {
            // 都道府県が未設定の会場：登録した時点で（先の公演も）
            if ($setlist->wasRecentlyCreated || $setlist->wasChanged('venue')) {
                static::later(function () use ($setlist) {
                    if ($yuki = ExternalUser::where('is_yuki', true)->first()) {
                        static::sendVenue($yuki, (string) $setlist->venue);
                    }
                });
            }
            if (!$setlist->wasRecentlyCreated && !$setlist->wasChanged(['setlist', 'encore', 'fes_setlist', 'fes_encore', 'date', 'artist_id'])) {
                return;
            }
            static::later(function () use ($setlist) {
                $setlist = $setlist->fresh('artist');
                if (!$setlist || !$setlist->date || substr((string) $setlist->date, 0, 10) > now()->toDateString()) {
                    return;
                }
                if ($yuki = ExternalUser::where('is_yuki', true)->value('id')) {
                    static::sendLive($yuki, MyPageNotices::liveRowForSetlist($setlist));
                }
            });
        });
    }

    // ライブのお知らせを送る（First Listens と Complete は別の通知。同じ公演のそれぞれは1回だけ）
    // 都道府県が未設定の会場：その会場がまだ未設定なら送る（同じ人・同じ会場は1回だけ）
    public static function sendVenue(ExternalUser $user, string $venue): void
    {
        $venue = trim($venue);
        if ($venue === '') {
            return;
        }
        $resolved = \App\Models\VenueAlias::resolve($venue);
        $match = collect(MyPageNotices::unassignedVenues($user))->first(fn ($v) => \App\Models\VenueAlias::resolve($v['venue']) === $resolved);
        if ($match && Cache::add('push_sent:' . $user->id . ':' . MyPageNotices::venueKey($match['venue']), true, now()->addDays(MyPageNotices::LIVE_DAYS))) {
            PushNotifier::send([$user->id], '都道府県が未設定の会場があります', $match['venue'], route('mypage.index'));
        }
    }

    private static function sendLive(int $userId, array $row): void
    {
        foreach (MyPageNotices::livePushTexts($row) as [$key, $title, $body, $url]) {
            if (Cache::add('push_sent:' . $key, true, now()->addDays(MyPageNotices::LIVE_DAYS))) {
                PushNotifier::send([$userId], $title, $body, $url);
            }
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
