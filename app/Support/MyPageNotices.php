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

    // ライブ・コメントのお知らせを出す期間（セトリの登録・コメントから）。全ユーザー、この期間のものは出す
    const LIVE_DAYS = 30;

    // [['type' => 種類, …], …]
    public static function for(ExternalUser $user): array
    {
        if (isset(static::$cache[$user->id])) {
            return static::$cache[$user->id];
        }
        $notices = [];
        $marks = MyPageNoticeRead::where('external_user_id', $user->id)->where(fn ($q) => $q->where('key', 'like', 'read:%')->orWhere('key', 'like', 'seen:%'))->pluck('key');
        static::$readKeys = $marks->filter(fn ($k) => str_starts_with($k, 'read:'))->mapWithKeys(fn ($k) => [substr($k, 5) => true])->all();
        static::$seenKeys = $marks->filter(fn ($k) => str_starts_with($k, 'seen:'))->mapWithKeys(fn ($k) => [substr($k, 5) => true])->all();
        // 都道府県が未設定の会場（その場で都道府県を選べる）
        if ($venues = static::unassignedVenues($user)) {
            // × で消したものは出さない（'venue:会場名の sha1'）
            $hidden = MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'like', 'venue:%')->pluck('key')->flip();
            $venues = array_values(array_filter($venues, fn ($v) => !isset($hidden[static::venueKey($v['venue'])])));
            if ($venues) {
                $notices[] = ['type' => 'venue_prefecture', 'venues' => $venues];
            }
        }
        // 最近登録したライブでできたこと（First Listens・Complete）。× で消すまで出す
        if ($rows = static::liveEvents($user)) {
            $notices[] = ['type' => 'live', 'lives' => $rows];
        }

        // 自分の投稿へのコメント（× で消すまで出す）
        if ($comments = static::comments($user)) {
            $notices[] = ['type' => 'comments', 'comments' => $comments];
        }
        // 今日の公演（朝のブラウザの通知と同じ。その日のあいだだけ、× で消すまで出す）
        if ($todays = static::todayPlans($user)) {
            $notices[] = ['type' => 'today', 'todays' => $todays];
        }
        // ほかの人の投稿（× で消すまで出す）
        if ($posts = static::posts($user)) {
            $notices[] = ['type' => 'posts', 'posts' => $posts];
        }

        return static::$cache[$user->id] = $notices;
    }

    // 一覧に出すお知らせの key（一覧の data-key と同じ。ライブは First Listens・Welcome Back・Complete を別に）
    public static function keys(array $notices): array
    {
        $keys = [];
        foreach ($notices as $n) {
            foreach ($n['comments'] ?? [] as $comment) {
                $keys[] = 'comment:' . $comment->id;
            }
            foreach ($n['posts'] ?? [] as $post) {
                $keys[] = 'post:' . $post->id;
            }
            foreach ($n['todays'] ?? [] as $today) {
                $keys[] = $today['key'];
            }
            foreach ($n['lives'] ?? [] as $row) {
                if ($row['first']) {
                    $keys[] = $row['key'];
                }
                if (!empty($row['welcome'])) {
                    $keys[] = static::welcomeKey($row['key']);
                }
                if ($row['completes']) {
                    $keys[] = static::completeKey($row['key']);
                }
            }
            foreach ($n['venues'] ?? [] as $v) {
                $keys[] = static::venueKey($v['venue']);
            }
        }

        return $keys;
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

    // 今日の公演（NoticePushes::sendTodayPlans と同じ）。Yuki は Yuki's Setlists の今日の公演、ほかの人は今日の参加記録。× で消したものは出さない
    // [['key' => 'today:ID' か 'today:sl:ID', 'title' => …, 'body' => …, 'url' => …, 'time' => その日の9時], …]
    public static function todayPlans(ExternalUser $user): array
    {
        $today = now()->toDateString();
        $dismissed = MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'like', 'today:%')->pluck('key')->flip();
        $time = now()->startOfDay()->setTime(9, 0);
        $rows = [];
        if ($user->is_yuki) {
            foreach (SlSetlist::with('artist')->whereDate('date', $today)->orderBy('id')->get() as $setlist) {
                $rows[] = ['key' => 'today:sl:' . $setlist->id] + static::todayText($setlist->fes ? null : $setlist->artist?->name, $setlist->title, $setlist->venue)
                    + ['url' => route('setlists.show', $setlist->id), 'time' => $time];
            }
        } else {
            $attendances = $user->attendances()->whereDate('attended_date', $today)
                ->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist', 'slSetlist', 'slArtist'])->orderBy('id')->get();
            foreach ($attendances as $attendance) {
                $tour = $attendance->attendedTour;
                if ($tour?->artist) {
                    $rows[] = ['key' => 'today:' . $attendance->id] + static::todayText($tour->artist->name, $tour->title, $attendance->venue)
                        + ['url' => route('mypage.attendances.show', $attendance), 'time' => $time];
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

    // ほかの人の投稿を出す期間（ほかのお知らせと同じ30日）
    const POSTS_DAYS = 30;

    // ほかの人が最近投稿した参加記録（参加予定も。Timeline と同じ）のうち、× で消していないもの（'post:ID'）。新しい順
    public static function posts(ExternalUser $user): array
    {
        $dismissed = MyPageNoticeRead::where('external_user_id', $user->id)->where('key', 'like', 'post:%')->pluck('key')->flip();

        return ExternalUserAttendance::with(['externalUser', 'dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist'])
            ->where('external_user_id', '!=', $user->id)->where('created_at', '>', now()->subDays(static::POSTS_DAYS))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get()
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
            ->where('external_user_id', '!=', $user->id)->where('created_at', '>', now()->subDays(static::LIVE_DAYS))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get()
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
        $since = now()->subDays(static::LIVE_DAYS)->toDateTimeString();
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
            // 新しく登録した公演と、最近の公演（30日以内）でセトリを直したもの。昔の公演をまとめて直したもの（取り込み・表記の直し）は出さない
            $setlists = SlSetlist::with('artist')->where('date', '<=', now()->toDateString())
                ->where(fn ($q) => $q->where('created_at', '>=', $since)
                    ->orWhere(fn ($q2) => $q2->where('updated_at', '>=', $since)->where('date', '>=', now()->subDays(static::LIVE_DAYS)->toDateString())))
                ->orderByDesc('date')->get();
            foreach ($setlists as $setlist) {
                $rows[] = $unread(static::liveRowForSetlist($setlist));
            }
        } else {
            // 新しく登録した参加記録と、最近の公演（30日以内）でセトリを足した・直したもの
            $attendances = $user->attendances()
                ->where(fn ($q) => $q->where('created_at', '>=', $since)
                    ->orWhere(fn ($q2) => $q2->where('updated_at', '>=', $since)->where('attended_date', '>=', now()->subDays(static::LIVE_DAYS)->toDateString())))
                ->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist', 'slSetlist', 'externalUser'])
                ->orderByDesc('attended_date')->get();
            foreach ($attendances as $attendance) {
                if (!$attendance->is_planned) {
                    $rows[] = $unread(static::liveRowForAttendance($attendance));
                }
            }
        }

        return array_values(array_filter($rows, fn ($row) => $row['first'] || $row['completes'] || $row['welcome']));
    }

    // Yuki's Setlists の公演1つのお知らせ（liveEvents の1行。ブラウザの通知でも使う）
    public static function liveRowForSetlist(SlSetlist $setlist): array
    {
        $key = 'live:sl:' . $setlist->id;
        $row = Cache::remember('mypage_notice:v13:' . $key . ':' . $setlist->updated_at?->timestamp, 3600, function () use ($setlist) {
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
                    foreach ($context['topics']->completedBy($context['show'], $context['heard'], ExternalUser::where('is_yuki', true)->value('id')) as $filter => $title) {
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
        $row = Cache::remember('mypage_notice:v13:' . $key . ':' . $attendance->updated_at?->timestamp, 3600, function () use ($attendance, $tour) {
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

    // ライブのお知らせの日時（一覧を新しい順に並べるのに使う）：登録した日時。期間より前に登録して最近セトリを直したものは、直した日時
    private static function noticeTime($model): ?\Illuminate\Support\Carbon
    {
        $since = now()->subDays(static::LIVE_DAYS);

        return $model->created_at && $model->created_at->gte($since) ? $model->created_at : ($model->updated_at ?? $model->created_at);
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

        return $ids ? \App\Models\SlSong::whereIn('id', $ids)->whereNotNull('db_song_id')->pluck('title', 'db_song_id')->all() : [];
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
        $counts = $user->is_yuki
            ? \App\Models\VenueAlias::countByVenue(SlSetlist::whereNotNull('venue')->where('venue', '!=', '')
                ->get(['venue', 'date'])->map(fn ($s) => [$s->venue, $s->date]))->mapWithKeys(fn ($v) => [$v->venue => $v->count])
            : MyPageController::venueCounts($user->attendances()->whereNotNull('venue')->where('venue', '!=', '')->get(['id', 'venue', 'attended_date']));

        return VenueMap::build($counts)['unassigned'];
    }
}
