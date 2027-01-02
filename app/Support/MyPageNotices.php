<?php

namespace App\Support;

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\MyPageController;
use App\Http\Controllers\SlSetlistController;
use App\Models\ExternalUser;
use App\Models\ExternalUserAttendance;
use App\Models\MyPageNoticeRead;
use App\Models\SlSetlist;
use App\Models\TimelineComment;
use Illuminate\Support\Facades\Cache;

// My Page のお知らせ（右上のベル。mypage._notices）に出すもの。お知らせがあれば、ヘッダーの My Page に点を付ける。
// 種類を足すときは、for と mypage._notices に足す
class MyPageNotices
{
    private static array $cache = [];

    // 今のユーザーの「読んだ」（押して開いた。薄く出す）・「見た」（ベルを開いた。件数に数えない）印。[key => true]
    private static array $readKeys = [];
    private static array $seenKeys = [];
    // ブラウザの通知を送った日時（'sent:キー' の印。一覧ではその日時に並べる）[キー => 日時]
    private static array $sentTimes = [];
    // Yuki の id（Complete の Themes を数えるとき。公演ごとに読み直さない）
    private static ?int $yukiId = null;

    // ブラウザの通知を送る範囲（登録・公演日がこの日数以内のライブ。NoticePushes）
    const LIVE_DAYS = 30;

    // ベルは通知の履歴なので期限で消さず、種類をまぜて新しい方から通知 LIMIT 件。
    // 今日の公演のお知らせは、朝の通知を始めた 12/15 から
    const TODAY_START = '2026-12-15';
    const LIMIT = 50;

    // [['type' => 種類, …], …]
    public static function for(ExternalUser $user): array
    {
        if (isset(static::$cache[$user->id])) {
            return static::$cache[$user->id];
        }
        $notices = [];
        $marks = MyPageNoticeRead::where('external_user_id', $user->id)->where(fn ($q) => $q->where('key', 'like', 'read:%')->orWhere('key', 'like', 'seen:%'))->pluck('key');
        static::$sentTimes = MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'like', 'sent:%')->get(['key', 'created_at'])
            ->mapWithKeys(fn ($m) => [substr($m->key, 5) => $m->created_at])->all();
        static::$readKeys = $marks->filter(fn ($k) => str_starts_with($k, 'read:'))->mapWithKeys(fn ($k) => [substr($k, 5) => true])->all();
        static::$seenKeys = $marks->filter(fn ($k) => str_starts_with($k, 'seen:'))->mapWithKeys(fn ($k) => [substr($k, 5) => true])->all();
        // 都道府県が未設定の会場は、管理画面のダッシュボードの通知（DataNotices）に移した
        // 最近登録したライブでできたこと（First Listens・Complete）。× で消すまで出す
        if ($rows = BatchMemo::run(fn () => static::liveEvents($user))) {
            $notices[] = ['type' => 'live', 'lives' => $rows];
        }

        // 自分の投稿へのコメント（× で消すまで出す）
        if ($comments = static::comments($user)) {
            $notices[] = ['type' => 'comments', 'comments' => $comments];
        }
        // 今日の公演（朝のブラウザの通知と同じ。× で消すまで出す）
        if ($todays = static::todayPlans($user)) {
            $notices[] = ['type' => 'today', 'todays' => $todays];
        }
        // ほかの人の投稿（× で消すまで出す）
        if ($posts = static::posts($user)) {
            $notices[] = ['type' => 'posts', 'posts' => $posts];
        }
        // 1年の Recap（送った記録 'sent:recap:年' がある年。× で消すまで出す）
        if ($recaps = static::recaps($user)) {
            $notices[] = ['type' => 'recap', 'recaps' => $recaps];
        }
        // Playback のお知らせ（送った記録 'sent:playback' がある人。× で消すまで出す）
        if ($playbacks = static::playbacks($user)) {
            $notices[] = ['type' => 'playback', 'playbacks' => $playbacks];
        }

        return static::$cache[$user->id] = $notices;
    }

    // ベルの一覧に出す通知を1件ずつ（['type' => 種類, 'key' => …, 'time' => …, 種類の中身 => [その1件]]）。
    // 通知の履歴なので、全部の種類をまぜて新しい順に LIMIT 件（都道府県が未設定の会場も日時の順に）。
    // ライブ1公演の First Listens・Welcome Back・Complete は、それぞれ1件（その部分だけを残した行にする）
    public static function entries(array $notices): \Illuminate\Support\Collection
    {
        return collect($notices)->flatMap(function ($n) {
            return match ($n['type']) {
                'comments' => collect($n['comments'])->map(fn ($c) => ['type' => 'comments', 'key' => 'comment:' . $c->id, 'comments' => [$c], 'time' => $c->created_at]),
                'posts' => collect($n['posts'])->map(fn ($p) => ['type' => 'posts', 'key' => 'post:' . $p->id, 'posts' => [$p], 'time' => $p->created_at]),
                'today' => collect($n['todays'])->map(fn ($row) => ['type' => 'today', 'key' => $row['key'], 'todays' => [$row], 'time' => $row['time']]),
                'live' => collect($n['lives'])->flatMap(fn ($row) => array_filter([
                    $row['first'] ? ['type' => 'live', 'key' => $row['key'], 'lives' => [['welcome' => [], 'completes' => []] + $row], 'time' => $row['time'] ?? null] : null,
                    !empty($row['welcome']) ? ['type' => 'live', 'key' => static::welcomeKey($row['key']), 'lives' => [['first' => 0, 'completes' => []] + $row], 'time' => $row['time'] ?? null] : null,
                    $row['completes'] ? ['type' => 'live', 'key' => static::completeKey($row['key']), 'lives' => [['first' => 0, 'welcome' => []] + $row], 'time' => $row['time'] ?? null] : null,
                ])),
                'recap' => collect($n['recaps'])->map(fn ($row) => ['type' => 'recap', 'key' => $row['key'], 'recaps' => [$row], 'time' => $row['time']]),
                'playback' => collect($n['playbacks'])->map(fn ($row) => ['type' => 'playback', 'key' => $row['key'], 'playbacks' => [$row], 'time' => $row['time']]),
                'venue_prefecture' => collect($n['venues'])->map(fn ($v) => ['type' => 'venue_prefecture', 'key' => static::venueKey($v['venue']), 'venues' => [$v], 'time' => $v['time'] ?? null]),
                default => [],
            };
        })
            // 一覧は届いた通知の記録：送った記録（'sent:キー'）の日時に並べる。記録を始める前（RECORD_START より前）の分は、
            // 種類ごとの日時（コメント・投稿は書いた日時、今日の公演は公演の日の9時、ライブは LIVE_HISTORY_FROM 以降の更新日時）。
            // 記録の無いもの（通知が来ていない）は出さない。都道府県が未設定の会場は通知の記録ではないので、そのまま
            ->map(function ($n) {
                // 都道府県が未設定の会場は、通知を送った日時（無ければその会場の公演を登録した日時）に並べる
                if ($n['type'] === 'venue_prefecture') {
                    $n['time'] = static::$sentTimes[$n['key']] ?? $n['time'];

                    return $n;
                }
                $n['time'] = static::$sentTimes[$n['key']] ?? ($n['time'] && $n['time']->lt(static::RECORD_START) ? $n['time'] : null);
                // 一覧を通知の記録にした日より前の通知は出さない（どの種類も）
                if ($n['time'] && $n['time']->toDateString() < static::LIVE_HISTORY_FROM) {
                    $n['time'] = null;
                }

                return $n;
            })
            ->reject(fn ($n) => $n['type'] !== 'venue_prefecture' && !$n['time'])
            ->sortByDesc(fn ($n) => $n['time'] ? $n['time']->getTimestamp() : -1)->values()->take(static::LIMIT)->values();
    }

    // 一覧に出すお知らせの key（一覧の data-key と同じ。ライブは First Listens・Welcome Back・Complete を別に）。一覧に出る LIMIT 件だけ
    public static function keys(array $notices): array
    {
        return static::entries($notices)->pluck('key')->all();
    }

    // ベルの件数：まだ見ていない（ベルを開いていない）お知らせの数。読んだもの・見たものは一覧に残すが数えない
    public static function count(array $notices): int
    {
        return count(array_filter(static::keys($notices), fn ($k) => !static::isRead($k) && !isset(static::$seenKeys[$k])));
    }

    // 押して開いたお知らせか（一覧では薄く出す）
    public static function isRead(string $key): bool
    {
        return isset(static::$readKeys[$key]);
    }

    // 1年の Recap のお知らせ（NoticePushes::sendRecap で送った年）。Yuki は公開の Recap、ほかの人はマイページの Recap へ
    public static function recaps(ExternalUser $user): array
    {
        $dismissed = MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'like', 'recap:%')->pluck('key')->flip();
        $rows = [];
        foreach (static::$sentTimes as $key => $time) {
            if (!preg_match('/^recap:(\d{4})$/', $key, $m) || isset($dismissed[$key])) {
                continue;
            }
            $rows[] = static::recapRow($user, (int) $m[1]) + ['time' => $time];
        }

        return $rows;
    }

    // Playback のお知らせ（NoticePushes::sendPlayback で送った人）
    public static function playbacks(ExternalUser $user): array
    {
        if (!isset(static::$sentTimes['playback']) || MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'playback')->exists()) {
            return [];
        }

        return [static::playbackRow($user) + ['time' => static::$sentTimes['playback']]];
    }

    // Playback のお知らせの文とリンク（ベルの一覧とブラウザの通知で同じもの）。Yuki は公開の Recap & Playback、ほかの人はマイページの Recap & Playback へ
    public static function playbackRow(ExternalUser $user): array
    {
        return [
            'key' => 'playback',
            'title' => 'Playbackで振り返ろう',
            'body' => 'アーティストごとに、これまでのライブを振り返れます',
            'url' => $user->is_yuki ? route('stats.recapPlayback') : route('mypage.stats.recapPlayback'),
        ];
    }

    // Recap のお知らせの文とリンク（ベルの一覧とブラウザの通知で同じもの）
    public static function recapRow(ExternalUser $user, int $year): array
    {
        return [
            'key' => 'recap:' . $year,
            'year' => $year,
            'title' => $year . '年のRecapが届きました',
            'body' => $year . '年のライブを振り返ろう',
            'url' => $user->is_yuki ? route('recap.yuki', $year) : route('mypage.recap', $year),
        ];
    }

    // 今日の公演のお知らせ（朝のブラウザの通知と同じもの）。ベルは通知の履歴なので、期限で消さず同じ文のまま残す（TODAY_START からの公演）。
    // Yuki は Yuki's Setlists の公演、ほかの人は参加記録。× で消したものは出さない。$onlyToday なら今日の公演だけ（朝に送るとき）
    // [['key' => 'today:ID' か 'today:sl:ID', 'title' => …, 'body' => …, 'url' => …, 'time' => 公演日の9時], …]
    public static function todayPlans(ExternalUser $user, bool $onlyToday = false): array
    {
        $today = now()->toDateString();
        $from = $onlyToday ? $today : static::TODAY_START;
        $dismissed = MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'like', 'today:%')->pluck('key')->flip();
        $nineOf = fn ($date) => \Illuminate\Support\Carbon::parse(substr((string) $date, 0, 10))->setTime(9, 0);
        $rows = [];
        if ($user->is_yuki) {
            foreach (SlSetlist::with('artist')->whereDate('date', '>=', $from)->whereDate('date', '<=', $today)->orderByDesc('date')->orderBy('id')->limit(static::LIMIT)->get() as $setlist) {
                $rows[] = ['key' => 'today:sl:' . $setlist->id] + static::todayText($setlist->fes ? null : $setlist->artist?->name, $setlist->title, $setlist->venue)
                    + ['url' => route('setlists.show', $setlist->id), 'time' => $nineOf($setlist->date)];
            }
        } else {
            $attendances = $user->attendances()->whereDate('attended_date', '>=', $from)->whereDate('attended_date', '<=', $today)
                ->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist', 'slSetlist', 'slArtist'])->orderByDesc('attended_date')->orderBy('id')->limit(static::LIMIT)->get();
            foreach ($attendances as $attendance) {
                $tour = $attendance->attendedTour;
                if ($tour?->artist) {
                    $rows[] = ['key' => 'today:' . $attendance->id] + static::todayText($tour->artist->name, $tour->title, $attendance->venue)
                        + ['url' => route('mypage.attendances.show', $attendance), 'time' => $nineOf($attendance->attended_date)];
                }
            }
        }

        return array_values(array_filter($rows, fn ($row) => !isset($dismissed[$row['key']])));
    }

    // 今日の公演の通知の文（ブラウザの通知とベルの一覧で同じ）。アーティストが無い（フェス）ときはタイトルを名前の代わりに
    public static function todayText(?string $artist, ?string $title, ?string $venue): array
    {
        return ['title' => '本日は' . ($artist ?? $title) . 'の公演に参加予定です',
            'body' => trim(($artist ? (string) $title : '') . ($venue ? "\n" . $venue : ''))];
    }

    // ほかの人が最近投稿した参加記録（参加予定も。Timeline と同じ）のうち、× で消していないもの（'post:ID'）。新しい順
    public static function posts(ExternalUser $user): array
    {
        $dismissed = MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'like', 'post:%')->pluck('key')->flip();

        return ExternalUserAttendance::with(['externalUser', 'dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist'])
            ->where('external_user_id', '!=', $user->id)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(static::LIMIT)->get()
            // ツアーが消えている記録は出さない（開いても 404 なので。Timeline と同じ）
            ->filter(fn ($a) => $a->attendedTour?->artist && !isset($dismissed['post:' . $a->id]))
            // 自分も同じ公演に参加した（参加予定も）投稿は「同じ公演に参加しました」（ブラウザの通知と同じ）
            ->each(fn ($a) => $a->notice_same_show = $a->sameShowOthers()->contains('external_user_id', $user->id))
            ->values()->all();
    }

    // 自分の投稿に、ほかの人が最近書いたコメントのうち、× で消していないもの（'comment:ID'）。新しい順
    public static function comments(ExternalUser $user): array
    {
        $dismissed = MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'like', 'comment:%')->pluck('key')->flip();

        return TimelineComment::with(['externalUser', 'attendance.dbSetlist.tour.artist', 'attendance.userSetlist.concert.artist', 'attendance.dbConcert.artist', 'attendance.userConcert.artist'])
            ->whereHas('attendance', fn ($q) => $q->where('external_user_id', $user->id))
            ->where('external_user_id', '!=', $user->id)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(static::LIMIT)->get()
            ->filter(fn ($comment) => $comment->attendance?->attendedTour?->artist && !isset($dismissed['comment:' . $comment->id]))
            ->values()->all();
    }

    // 都道府県が未設定の会場のお知らせを × で消したときの印（会場名は長いことがあるので sha1）
    public static function venueKey(string $venue): string
    {
        return 'venue:' . sha1($venue);
    }

    // 最近登録した（参加予定にセトリを足した）公演のうち、何かできたもので、× で消していないもの。公演日の新しい順。
    // [['key', 'url', 'date', 'artist', 'title', 'first' => 初めて生で聴いた曲の数, 'songs' => [その曲名], 'completes' => [全曲聴き終えたもの]], …]
    // Yuki は Yuki's Setlists の公演（Yuki's Setlists に登録したとき）、ほかの人はマイページの参加記録。中身は1時間覚えておく
    public static function liveEvents(ExternalUser $user): array
    {
        // First Listens（'live:…'）・Complete（'complete:…'）・Welcome Back（'welcome:…'）は別のお知らせ。見た印も別
        $read = MyPageNoticeRead::where('external_user_id', $user->id)->where(fn ($q) => $q->where('key', 'like', 'live:%')->orWhere('key', 'like', 'complete:%')->orWhere('key', 'like', 'welcome:%'))->pluck('key')->flip();
        $rows = [];
        $unread = function (array $row) use ($read) {
            if (isset($read[$row['key']])) {
                [$row['first'], $row['songs']] = [0, []];
            }
            if (isset($read[static::completeKey($row['key'])])) {
                $row['completes'] = [];
            }
            if (isset($read[static::welcomeKey($row['key'])])) {
                $row['welcome'] = [];
            }

            return $row;
        };

        if ($user->is_yuki) {
            // 更新した新しい順。1公演ずつ計算が重いので、新しい方から計算して、通知が LIMIT 件そろったら止める
            $setlists = SlSetlist::with('artist')->where('date', '<=', now()->toDateString())
                ->orderByRaw('coalesce(updated_at, created_at) desc nulls last')->orderByDesc('id')->get();
            foreach ($setlists as $setlist) {
                $rows[] = $unread(static::liveRowForSetlist($setlist));
                if (static::liveNoticeCount($rows) >= static::LIMIT) {
                    break;
                }
            }
        } else {
            // 更新した新しい順（通知が LIMIT 件そろったら止める）
            $attendances = $user->attendances()
                ->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist', 'slSetlist', 'externalUser'])
                ->orderByRaw('coalesce(updated_at, created_at) desc nulls last')->orderByDesc('id')->get();
            foreach ($attendances as $attendance) {
                if (!$attendance->is_planned) {
                    $rows[] = $unread(static::liveRowForAttendance($attendance));
                    if (static::liveNoticeCount($rows) >= static::LIMIT) {
                        break;
                    }
                }
            }
        }

        // ブラウザの通知を送った公演で、上の新しい順の範囲に入らなかったもの（ずっと前に登録しておいた公演）も入れる
        $have = array_flip(array_column($rows, 'key'));
        $sentIds = collect(array_keys(static::$sentTimes))
            ->map(fn ($k) => preg_match('/^(?:live|welcome|complete):(sl:)?(\d+)$/', $k, $m) ? [$m[1] === 'sl:', (int) $m[2]] : null)
            ->filter(fn ($x) => $x && $x[0] === (bool) $user->is_yuki && !isset($have['live:' . ($x[0] ? 'sl:' : '') . $x[1]]))
            ->map(fn ($x) => $x[1])->unique()->values();
        if ($sentIds->isNotEmpty()) {
            if ($user->is_yuki) {
                foreach (SlSetlist::with('artist')->whereIn('id', $sentIds)->get() as $setlist) {
                    $rows[] = $unread(static::liveRowForSetlist($setlist));
                }
            } else {
                foreach ($user->attendances()->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist', 'slSetlist', 'externalUser'])->whereIn('id', $sentIds)->get() as $attendance) {
                    $rows[] = $unread(static::liveRowForAttendance($attendance));
                }
            }
        }

        return array_values(array_filter($rows, fn ($row) => $row['first'] || $row['completes'] || $row['welcome']));
    }

    // ライブのお知らせの計算に使うデータの版（どれかの表の更新日時・件数か、日付が変われば変わる）。1回の問い合わせで、ページごとに1回。
    // 前は1時間で作り直していて、そのたびにベルの計算が本番で3〜5秒かかっていた。データが変わったときだけ作り直す（2026-12-27）
    private static ?string $dataVersion = null;

    private static function dataVersion(): string
    {
        if (static::$dataVersion !== null) {
            return static::$dataVersion;
        }
        $parts = [];
        foreach (['sl_setlists', 'sl_songs', 'db_songs', 'db_concerts', 'db_setlists', 'db_singles', 'db_albums', 'artists', 'user_artists', 'user_songs', 'user_concerts', 'user_setlists', 'user_singles', 'user_albums', 'external_user_attendances'] as $table) {
            $parts[] = "(select coalesce(max(updated_at)::text, '') || '/' || count(*) from {$table})";
        }
        $row = \Illuminate\Support\Facades\DB::selectOne("select concat_ws('|', " . implode(', ', $parts) . ') as v');

        return static::$dataVersion = sha1(now()->toDateString() . '|' . $row->v);
    }

    // Yuki's Setlists の公演1つのお知らせ（liveEvents の1行。ブラウザの通知でも使う）
    public static function liveRowForSetlist(SlSetlist $setlist): array
    {
        $key = 'live:sl:' . $setlist->id;
        $row = Cache::remember('mypage_notice:v16:' . $key . ':' . $setlist->updated_at?->timestamp . ':' . static::dataVersion(), 86400, function () use ($setlist) {
            $songs = [];
            $completes = [];
            $completeUrl = null;
            $welcome = [];
            // 曲名はセットリストの表記（Yuki's Setlists の曲名）で出す
            $slTitles = static::setlistSongTitles($setlist);
            foreach (app(SlSetlistController::class)->liveStats($setlist) as $entry) {
                static::addWelcome($welcome, $entry['stats']['welcomeBack'] ?? [], $slTitles);
                // 新曲（ライブの1年前以降に発売された曲）は入れない（First Listens の「新曲を除く」と同じ）。
                // フェスで2人以上で歌った曲は、歌った人それぞれに入っているので1曲にまとめる（同じ曲・同じ曲名）
                // 初めて行ったアーティストのライブは、初めて聴いた曲があって当たり前なので出さない
                $context = $entry['context'] ?? null;
                $firstTime = $context && !static::heardBefore($context['heard'], $context['show']);
                foreach ($firstTime ? [] : ($entry['stats']['firstHeard'] ?? []) as $song) {
                    if (empty($song['new'])) {
                        $songs[$song['song_id'] ?? $song['title']] ??= static::setlistTitle($song, $slTitles);
                    }
                }
                if ($context && $context['topics']) {
                    // Themes は Yuki が付けた色で数える
                    foreach ($context['topics']->completedBy($context['show'], $context['heard'], static::$yukiId ??= ExternalUser::where('is_yuki', true)->value('id')) as $filter => $title) {
                        $completes[] = $entry['artist']->name . '：' . $title;
                        $completeUrl ??= static::stampUrl(route('stats.stamps', $entry['artist']->id), $filter);
                    }
                }
            }

            $songs = array_values(array_unique($songs));

            return ['first' => count($songs), 'songs' => $songs, 'completes' => $completes, 'welcome' => static::finishWelcome($welcome),
                // コンプリートを押したら、そのアーティストのスタンプ帳（Yuki's Stamps）をコンプリートしたもので絞って開く
                'completeUrl' => $completeUrl];
        });

        return $row + ['key' => $key, 'url' => route('setlists.show', $setlist->id), 'date' => substr((string) $setlist->date, 0, 10),
            'artist' => $setlist->fes ? null : $setlist->artist?->name, 'title' => $setlist->title, 'time' => static::noticeTime($setlist)];
    }

    // マイページの参加記録1つのお知らせ（liveEvents の1行。ブラウザの通知でも使う）
    public static function liveRowForAttendance(ExternalUserAttendance $attendance): array
    {
        $key = 'live:' . $attendance->id;
        $tour = $attendance->attendedTour;
        $row = Cache::remember('mypage_notice:v16:' . $key . ':' . $attendance->updated_at?->timestamp . ':' . static::dataVersion(), 86400, function () use ($attendance, $tour) {
            [$stats, , , $context] = app(AttendanceController::class)->liveStatsFor($attendance);
            // 新曲は入れない（First Listens の「新曲を除く」と同じ）。初めて行ったアーティストのライブは出さない
            $firstTime = $context && !static::heardBefore($context['heard'], $context['show']);
            $notNew = $firstTime ? [] : array_values(array_filter($stats['firstHeard'] ?? [], fn ($song) => empty($song['new'])));

            // コンプリートを押したら、そのアーティストのスタンプ帳（My Page）をコンプリートしたもので絞って開く
            $ref = $tour?->artist ? ($tour->artist instanceof \App\Models\UserArtist ? 'user-' : 'official-') . $tour->artist->id : null;
            $done = $context ? $context['topics']->completedBy($context['show'], $context['heard'], $attendance->external_user_id) : [];

            $welcome = [];
            static::addWelcome($welcome, $stats['welcomeBack'] ?? []);

            return ['first' => count($notNew), 'songs' => array_column($notNew, 'title'), 'welcome' => static::finishWelcome($welcome),
                'completes' => array_values(array_map(fn ($title) => $tour?->artist?->name . '：' . $title, $done)),
                'completeUrl' => $ref && $done ? static::stampUrl(route('mypage.stats.stamps', $ref), array_key_first($done)) : null];
        });

        return $row + ['key' => $key, 'url' => route('mypage.attendances.show', $attendance), 'date' => $attendance->attended_date?->format('Y-m-d'),
            'artist' => $tour?->artist?->name, 'title' => $tour?->title, 'time' => static::noticeTime($attendance)];
    }

    // ライブの行から出る通知の数（First Listens・Welcome Back・Complete はそれぞれ1件）
    private static function liveNoticeCount(array $rows): int
    {
        // 届いた日時の分からない行（通知が来ていない）は一覧に出ないので数えない
        return array_sum(array_map(fn ($row) => $row['time'] ? (int) (bool) $row['first'] + (int) !empty($row['welcome']) + (int) (bool) $row['completes'] : 0, $rows));
    }

    // 一覧を通知の記録にした日。これより前の通知は一覧に出さない（どの種類も）
    const LIVE_HISTORY_FROM = '2026-12-20';
    // 通知を送った記録を残し始めた日時。これ以降は記録のある通知だけを一覧に出す
    const RECORD_START = '2026-12-23 00:00:00';

    // 通知が届いた日時（送った記録の無い、記録を始める前に送った分）：最後に更新した日時。LIVE_HISTORY_FROM 以降で、そのとき通知を送る範囲
    // （30日以内に登録したか、公演日が30日以内。NoticePushes::inLiveWindow）だったものだけ。範囲の外（昔の公演を直しただけ）は通知が来ていないので null
    private static function noticeTime($model): ?\Illuminate\Support\Carbon
    {
        $at = $model->updated_at ?? $model->created_at;
        if (!$at || $at->toDateString() < static::LIVE_HISTORY_FROM) {
            return null;
        }
        $since = $at->copy()->subDays(static::LIVE_DAYS);
        $date = substr((string) ($model instanceof SlSetlist ? $model->date : $model->attended_date?->format('Y-m-d')), 0, 10);

        return ($model->created_at && $model->created_at->gte($since)) || ($date !== '' && $date >= $since->toDateString()) ? $at : null;
    }

    // Welcome Back のお知らせに出す、あいた年数（この年数以上振りに聴いた曲だけ）
    const WELCOME_YEARS = 10;

    // Welcome Back の曲のうち、WELCOME_YEARS 年以上振りのものを [曲 => ['title', 'years']] に足す（フェスで2人以上で歌った曲は1曲に）
    private static function addWelcome(array &$welcome, array $rows, array $slTitles = []): void
    {
        foreach ($rows as $song) {
            if (($song['years'] ?? 0) >= static::WELCOME_YEARS) {
                $welcome[$song['song_id'] ?? $song['title']] ??= ['title' => static::setlistTitle($song, $slTitles), 'years' => (float) $song['years']];
            }
        }
    }

    // Yuki's Setlists の1公演の曲：Database の曲の ID => セットリストの曲名（Yuki's Setlists の曲がつながっている Database の曲）
    private static function setlistSongTitles(SlSetlist $setlist): array
    {
        $items = array_merge((array) ($setlist->setlist ?? []), (array) ($setlist->encore ?? []));
        foreach (array_merge((array) ($setlist->fes_setlist ?? []), (array) ($setlist->fes_encore ?? [])) as $item) {
            $items = array_merge($items, ($item['type'] ?? 'song') === 'block' ? (array) ($item['songs'] ?? []) : [$item]);
        }
        $ids = array_values(array_unique(array_map('intval', array_filter(array_column($items, 'song'), 'is_numeric'))));

        if (!$ids) {
            return [];
        }
        // まとめて計算するとき（BatchMemo::run の中）は、曲を1回だけ全部読んで使い回す
        if (!BatchMemo::active()) {
            return \App\Models\SlSong::whereIn('id', $ids)->whereNotNull('db_song_id')->pluck('title', 'db_song_id')->all();
        }
        $songs = BatchMemo::remember('slSongsWithDbSong', fn () => \App\Models\SlSong::whereNotNull('db_song_id')->orderBy('id')->get(['id', 'title', 'db_song_id'])->keyBy('id'));
        sort($ids);
        $titles = [];
        foreach ($ids as $id) {
            if ($song = $songs->get($id)) {
                $titles[$song->db_song_id] = $song->title;
            }
        }

        return $titles;
    }

    // お知らせに出す曲名：その公演の別表記があればそれ、なければセットリストの曲名、どちらも無ければ Database の曲名
    private static function setlistTitle(array $song, array $slTitles): string
    {
        return !empty($song['version']) ? $song['title'] : ($slTitles[$song['song_id'] ?? 0] ?? $song['title']);
    }

    // あいた年数の長い順
    private static function finishWelcome(array $welcome): array
    {
        $welcome = array_values($welcome);
        usort($welcome, fn ($a, $b) => $b['years'] <=> $a['years']);

        return $welcome;
    }

    // Welcome Back のお知らせの見た印（'welcome:…'）
    public static function welcomeKey(string $liveKey): string
    {
        return 'welcome:' . substr($liveKey, strlen('live:'));
    }

    // 「曲名（12年振り）」の形
    public static function welcomeLabel(array $song): string
    {
        return $song['title'] . '（' . (int) floor($song['years']) . '年振り）';
    }

    // スタンプ帳の URL に絞り込み（?filter=single / album-ID）を付ける。スタンプ帳ぜんぶ（all）は付けない
    public static function stampUrl(string $url, string $filter): string
    {
        return $filter === 'all' ? $url : $url . '?' . http_build_query(['filter' => $filter]);
    }

    // その公演より前に、そのアーティストのライブに行ったことがあるか
    public static function heardBefore(array $heard, array $show): bool
    {
        foreach ($heard as $other) {
            if ($other['date'] < $show['date']) {
                return true;
            }
        }

        return false;
    }

    // Complete のお知らせの見た印（'live:sl:188' → 'complete:sl:188'）
    public static function completeKey(string $liveKey): string
    {
        return 'complete:' . substr($liveKey, strlen('live:'));
    }

    // ライブのお知らせの、ブラウザの通知の文。First Listens と Complete は別の通知。[[見た印, タイトル, 本文], …]
    public static function livePushTexts(array $row): array
    {
        $show = trim(($row['artist'] ? $row['artist'] . ' ' : '') . $row['title']);
        $texts = [];
        if ($row['first']) {
            $texts[] = [$row['key'], '初めて生で聴いた曲が' . $row['first'] . '曲ありました', implode(' / ', array_slice($row['songs'], 0, 5)) . (count($row['songs']) > 5 ? ' ほか' : '') . "\n" . $show, $row['url']];
        }
        if (!empty($row['welcome'])) {
            // First Listens と同じ形：見出しに曲数、本文に先頭5曲（ほか）とライブ
            $labels = array_map(fn ($song) => static::welcomeLabel($song), $row['welcome']);
            $texts[] = [static::welcomeKey($row['key']), static::WELCOME_YEARS . '年以上振りに聴いた曲が' . count($labels) . '曲ありました',
                implode(' / ', array_slice($labels, 0, 5)) . (count($labels) > 5 ? ' ほか' : '') . "\n" . $show, $row['url']];
        }
        if ($row['completes']) {
            // 見出しは1行で切れるので短く、何をコンプリートしたかは本文に（本文は折り返して全部出る。ライブ名は付けない）
            $texts[] = [static::completeKey($row['key']), 'スタンプコンプリートしました', implode(' / ', $row['completes']), $row['completeUrl'] ?? $row['url']];
        }

        return $texts;
    }

    // 都道府県が未設定の会場。公演日を待たず、登録した時点で出す（先の公演の会場も）。
    // Yuki は Yuki's Setlists の全公演、ほかの人は自分の参加記録すべて（参加予定も）
    public static function unassignedVenues(ExternalUser $user): array
    {
        $records = $user->is_yuki
            ? SlSetlist::whereNotNull('venue')->where('venue', '!=', '')->get(['venue', 'date', 'created_at'])
            : $user->attendances()->whereNotNull('venue')->where('venue', '!=', '')->get(['id', 'venue', 'attended_date', 'created_at']);
        $counts = $user->is_yuki
            ? \App\Models\VenueAlias::countByVenue($records->map(fn ($s) => [$s->venue, $s->date]))->mapWithKeys(fn ($v) => [$v->venue => $v->count])
            : MyPageController::venueCounts($records);
        // 通知の一覧で並べる日時：その会場（同じ会場の別の名前も）の公演をいちばん最近登録した日時
        $times = $records->groupBy(fn ($r) => \App\Models\VenueAlias::resolve(trim((string) $r->venue)))->map(fn ($group) => $group->max('created_at'));

        return array_map(fn ($v) => $v + ['time' => $times[\App\Models\VenueAlias::resolve(trim((string) $v['venue']))] ?? null], VenueMap::build($counts)['unassigned']);
    }
}
