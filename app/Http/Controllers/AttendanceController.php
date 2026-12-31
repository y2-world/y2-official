<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SplitsKindRef;
use App\Models\Artist;
use App\Models\DbConcert;
use App\Models\DbSetlist;
use App\Models\DbSong;
use App\Models\ExternalUserAttendance;
use App\Models\UserArtist;
use App\Models\UserConcert;
use App\Models\UserSetlist;
use App\Models\UserSong;
use App\Support\JapaneseNameSorter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * My Pageの出席（セットリスト）登録フロー。
 *
 * データベースは「公式」（Filament管理画面で登録、artists/db_concerts/db_setlists）と
 * 「ユーザー登録」（My Pageで誰かが追加、user_artists/user_concerts/user_setlists）の
 * 2系統に分かれている。ユーザー登録データは誰が登録したかに関わらず全ユーザーが閲覧・追加できる
 * （公式データと同じ扱い。ただし公式アーティスト・公式ツアーへの新規ツアー/セットリストパターン追加は
 * My Pageからは行えない）。テーブルが違うだけで役割は同じなので、URL上はどちらも
 * "official-{id}" / "user-{id}" という文字列で区別する（新規作成前は "new"）。
 */
class AttendanceController extends Controller
{
    use SplitsKindRef;

    // ?user_id= で他ユーザーの一覧も同じ画面で見られる（プロフィール画面のアーティストリンク等から）。
    // 省略時はログイン中の自分。
    public function index(Request $request)
    {
        // 公演日になった参加予定に、Database に登録されたセットリストを付ける（PlannedSetlistAttacher）
        \App\Support\PlannedSetlistAttacher::run();
        $targetUser = $request->filled('user_id')
            ? \App\Models\ExternalUser::findOrFail($request->input('user_id'))
            : Auth::guard('external')->user();

        $query = $targetUser
            ->attendances()
            ->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist']);

        $artistId = $request->input('artist_id'); // "official-{id}" or "user-{id}"
        $filterArtist = null;
        if ($artistId) {
            [$kind, $id] = $this->splitRef($artistId);
            if ($kind === 'official') {
                $query->whereHas('dbSetlist.tour', fn ($q) => $q->where('artist_id', $id));
                $filterArtist = Artist::find($id);
            } else {
                $query->whereHas('userSetlist.concert', fn ($q) => $q->where('user_artist_id', $id));
                $filterArtist = UserArtist::find($id);
            }
        }

        $year = $request->input('year');
        if ($year) {
            $query->whereYear('attended_date', $year);
        }

        // 会場：前の名前・書き方の違いの参加記録もまとめて出す（VenueAlias）
        $venue = $request->input('venue');
        if ($venue) {
            $query->whereIn('venue', \App\Models\VenueAlias::sameVenueNames($venue, $targetUser->attendances()->distinct()->pluck('venue')));
        }

        $songId = $request->input('song_id'); // "official-{id}" or "user-{id}"
        $song = null;
        $songKind = null;
        // My Live Attendancesタブ用：自分の参加記録を古い順に見ていったとき、そのアーティストの
        // 曲の中で何番目に初めて登場したか。自分がまだこの曲を聴いた記録がなければnullのまま。
        $initialTitle = null;
        // 曲で絞り込んでいるときの表記ごとの絞り込み用（曲で絞り込んでいなければ空のまま）
        $tourTitles = [];
        $partialPatterns = [];
        $onlyPatterns = [];
        $songNumberMine = null;
        $previousSongMine = null;
        $nextSongMine = null;
        // Live Performancesタブ用：DbSong/UserSong詳細ページと同じ、アーティスト内のsort_order順位
        $songNumberPerformances = null;
        $previousSongPerformances = null;
        $nextSongPerformances = null;
        $tours = collect(); // Live Performances（この曲が実際に演奏された全ライブ、参加記録に関わらず）
        $secondTab = null; // null=タブなし, 'mine'=自分の参加履歴
        if ($songId) {
            [$songKind, $songIdValue] = $this->splitRef($songId);
            // 別曲として扱う表記の仮の曲（マイナスの id）は、元の曲をその表記で絞り込んで開く
            if ($songKind === 'official' && is_numeric($songIdValue) && (int) $songIdValue < 0 && ($separatedTitle = \App\Support\SeparateTitles::titleOf((int) $songIdValue)) !== null) {
                return redirect()->route('mypage.attendances.index', ['song_id' => 'official-' . \App\Support\SeparateTitles::baseOf((int) $songIdValue)] + $request->query() + ['title' => $separatedTitle]);
            }
            $song = $songKind === 'official' ? DbSong::find($songIdValue) : UserSong::find($songIdValue);

            if ($song) {
                // Yuki 本人は、聴いた記録を Yuki's Setlists で数える（マイページの参加記録は Yuki's Setlists から抜き出したものなので）。
                // マイページで作ったアーティストの曲は、同じ名前の公式アーティストの Yuki's Setlists で数える（その公式アーティストの stats がこのアーティストの曲で数えているときだけ）
                $yukiHeard = null;
                if ($targetUser->is_yuki) {
                    $yukiArtist = $songKind === 'official' ? $song->artist : ($song->artist ? \App\Support\ArtistLink::officialFor($song->artist) : null);
                    if ($yukiArtist) {
                        $yukiResult = (new StatsController())->yukiHeard($yukiArtist, \App\Models\SlSetlist::where('date', '<=', now()->toDateString())->get());
                        if ($songKind === 'official' || $yukiResult['topicUserArtist']?->id === (int) $song->user_artist_id) {
                            $yukiHeard = $yukiResult['heard'];
                        }
                    }
                }

                if ($yukiHeard !== null) {
                    $firstSeenOrder = [];
                    foreach (collect($yukiHeard)->sortBy('date') as $show) {
                        foreach ($show['song_ids'] as $sid) {
                            $firstSeenOrder[$sid] ??= count($firstSeenOrder) + 1;
                        }
                    }
                } else {
                    $firstSeenOrder = $songKind === 'official'
                        ? DbSong::firstSeenOrderFor($targetUser, $song->artist_id)
                        : UserSong::firstSeenOrderFor($targetUser, $song->user_artist_id);
                }

                $songNumberMine = $firstSeenOrder[(int) $songIdValue] ?? null;

                // 初めて聴いた順で前後の曲を求める
                $orderedSongIds = array_keys($firstSeenOrder);
                $currentIndex = array_search((int) $songIdValue, $orderedSongIds, true);
                $previousSongId = $currentIndex !== false && $currentIndex > 0 ? $orderedSongIds[$currentIndex - 1] : null;
                $nextSongId = $currentIndex !== false && $currentIndex < count($orderedSongIds) - 1 ? $orderedSongIds[$currentIndex + 1] : null;
                $songModel = $songKind === 'official' ? DbSong::class : UserSong::class;
                $previousSongMine = $previousSongId ? $songModel::find($previousSongId) : null;
                $nextSongMine = $nextSongId ? $songModel::find($nextSongId) : null;

                // アーティスト内のsort_order順位（DbSongController::show / UserSongController::show と同じ）
                if ($songKind === 'official') {
                    $songNumberPerformances = DbSong::where('artist_id', $song->artist_id)->where('sort_order', '<=', $song->sort_order)->count();
                    $previousSongPerformances = DbSong::where('artist_id', $song->artist_id)->where('sort_order', '<', $song->sort_order)->orderBy('sort_order', 'desc')->first();
                    $nextSongPerformances = DbSong::where('artist_id', $song->artist_id)->where('sort_order', '>', $song->sort_order)->orderBy('sort_order')->first();
                } else {
                    $songNumberPerformances = UserSong::where('user_artist_id', $song->user_artist_id)->where('sort_order', '<=', $song->sort_order)->count();
                    $previousSongPerformances = UserSong::where('user_artist_id', $song->user_artist_id)->where('sort_order', '<', $song->sort_order)->orderBy('sort_order', 'desc')->first();
                    $nextSongPerformances = UserSong::where('user_artist_id', $song->user_artist_id)->where('sort_order', '>', $song->sort_order)->orderBy('sort_order')->first();
                }

                $tourSetlists = $song->performedTourSetlists();

                // 表記ごとの絞り込み（All / 表記1 / 表記2）。曲のページと同じく、一覧の行ごとにその公演で使われた表記を持たせ、
                // 別表記で開いたとき（?title=）は、その表記で演奏した記録があればそのタブを選んだ状態で開く
                $titlesIn = fn ($setlist) => $setlist ? \App\Support\PerformanceTitles::in(
                    array_merge($setlist->setlist ?? [], $setlist->encore ?? []),
                    fn ($entry) => is_numeric($entry) && (int) $entry === (int) $songIdValue,
                    $song->title
                ) : [];
                $tourTitles = [];
                $tourKey = fn ($setlist) => $songKind === 'official' ? $setlist->tour_id : $setlist->user_concert_id;
                foreach ($tourSetlists as $setlist) {
                    $tourTitles[$tourKey($setlist)] = array_values(array_unique(array_merge($tourTitles[$tourKey($setlist)] ?? [], $titlesIn($setlist))));
                }
                // ツアーの全パターンではやっていない曲は、やったパターン（段を全部やっていれば段のタイトル）をツアー名の下に出す
                $partialPatterns = \App\Support\PartialPatterns::of(collect($tourSetlists));
                $onlyPatterns = \App\Support\PartialPatterns::onlyOne(collect($tourSetlists));

                if ($songKind === 'official') {
                    $tours = $tourSetlists->pluck('tour')->filter()->unique('id')->values();
                    $query->whereIn('db_setlist_id', $tourSetlists->pluck('id'));
                } else {
                    $tours = $tourSetlists->pluck('concert')->filter()->unique('id')->values();
                    $query->whereIn('user_setlist_id', $tourSetlists->pluck('id'));
                }

                // 「Live Performances」（この曲が演奏された全ライブ）と「My Live Attendances」
                // （自分の参加記録、既存の$attendances）の2タブのうち、どちらを最初に見せるか。
                // このページは認証必須（mypage配下）で常にログイン中なので、基本はMy Live
                // Attendancesをデフォルトにする。Live Performancesを見ていたところから
                // Previous/Nextで移動した場合だけ、?tab=performances を引き継いで維持する。
                $secondTab = $request->query('tab') === 'performances' ? 'performances' : 'mine';

                // Analyze のタブ：ほかの曲のページと同じ（db_songs._analyze）。聴いた記録は、このページの参加記録（$targetUser）で数える
                $isUserArtist = $songKind !== 'official';
                $songArtistId = (int) ($isUserArtist ? $song->user_artist_id : $song->artist_id);
                $songStats = (new \App\Support\ArtistTopics($songArtistId, $isUserArtist, false))->songStats((int) $song->id);
                // Yuki 本人は Yuki's Setlists で数える（上の $yukiHeard）
                if ($songStats && $yukiHeard !== null) {
                    $songListens = \App\Support\ArtistTopics::songListens((int) $song->id, $yukiHeard);
                    // Yuki's Listens は回数の順位も出す（Yuki's Setlists の曲のページと同じ）
                    if ($songListens && ($rank = \App\Support\ArtistTopics::listenRank((int) $song->id, $yukiHeard))) {
                        $songListens['count_rank'] = $rank;
                    }
                    if ($request->query('tab') === 'analyze') {
                        $secondTab = 'analyze';
                    }
                } elseif ($songStats) {
                    $songListens = \App\Support\ArtistTopics::songListens((int) $song->id, \App\Support\ArtistTopics::heardFromAttendances(
                        $isUserArtist
                            ? $targetUser->attendances()->with('userSetlist.concert')->whereHas('userSetlist.concert', fn ($q) => $q->where('user_artist_id', $songArtistId))->get()
                            : $targetUser->attendances()->with('dbSetlist.tour')->whereHas('dbSetlist.tour', fn ($q) => $q->ofSongArtist($songArtistId))->get(),
                        $isUserArtist));
                    if ($request->query('tab') === 'analyze') {
                        $secondTab = 'analyze';
                    }
                }
            }
        }
        $songStats ??= [];
        $songListens ??= null;
        // Analyze の Stamp：Database の曲のページと同じ（このページの参加記録の人のスタンプ帳）
        [$songStamp, $songStampLists] = $song && $songStats ? \App\Support\SongStamp::forUser($targetUser, $songKind, (int) ($songKind === 'official' ? $song->artist_id : $song->user_artist_id), (int) $song->id) : [null, []];
        $listensLabel = (filled($targetUser->name) ? $targetUser->name . "'s" : 'My') . ' Listens';

        if ($song) {
            $query->orderByDesc('attended_date');
        } else {
            $query->orderBy('attended_date');
        }
        $attendances = $query->get();

        // 曲で絞り込んでいるときの表記ごとの絞り込み。参加記録の行は、その参加記録のセットリストで使われた表記
        $attendanceTitles = [];
        $performanceTitles = [];
        if ($song && isset($titlesIn)) {
            foreach ($attendances as $attendance) {
                $attendanceTitles[$attendance->id] = $titlesIn($songKind === 'official' ? $attendance->dbSetlist : $attendance->userSetlist);
            }
            $performanceTitles = \App\Support\PerformanceTitles::options($song->title, ...array_values($tourTitles), ...array_values($attendanceTitles));
            $initialTitle = \App\Support\PerformanceTitles::pick($performanceTitles, $request->query('title'));
        }

        $userId = $targetUser->id;

        // セレクトの候補は、もう一方の絞り込みに合わせる（本家と同じ）。
        // 年で絞り込んでいればその年に参加したアーティストだけ、アーティストで絞り込んでいればそのアーティストに参加した年だけ
        $inYear = fn ($q) => $q->where('external_user_id', $userId)->when($year, fn ($q2) => $q2->whereYear('attended_date', $year));

        $officialArtists = JapaneseNameSorter::sortBy(Artist::whereHas('tours', function ($q) use ($inYear) {
            $q->whereHas('tourSetlists', function ($q2) use ($inYear) {
                $q2->whereHas('attendances', $inYear);
            });
        })->get());

        $myArtists = JapaneseNameSorter::sortBy(UserArtist::whereHas('concerts', function ($q) use ($inYear) {
                $q->whereHas('setlists', function ($q2) use ($inYear) {
                    $q2->whereHas('attendances', $inYear);
                });
            })
            ->get());

        $yearQuery = $targetUser->attendances()->whereNotNull('attended_date');
        if ($artistId) {
            [$yearArtistKind, $yearArtistId] = $this->splitRef($artistId);
            if ($yearArtistKind === 'official') {
                $yearQuery->whereHas('dbSetlist.tour', fn ($q) => $q->where('artist_id', $yearArtistId));
            } else {
                $yearQuery->whereHas('userSetlist.concert', fn ($q) => $q->where('user_artist_id', $yearArtistId));
            }
        }
        $years = $yearQuery
            ->get()
            ->pluck('attended_date')
            ->map(fn ($date) => $date->format('Y'))
            ->unique()
            ->sort()
            ->values();

        // Yuki 本人の一覧は Yuki's Setlists の全公演（マイページの参加記録は Yuki's Setlists から抜き出して投稿したもの）。
        // 投稿した公演は参加記録のページ、投稿していない公演は Yuki's Setlists のページへ。絞り込みの候補も Yuki's Setlists から
        $yukiAddableDates = [];
        if ($targetUser->is_yuki) {
            $attendances = \App\Support\YukiSetlistRows::rows($targetUser, $filterArtist, $year, $venue, $song);
            if ($song) {
                $attendances = $attendances->reverse()->values();
            }
            $officialArtists = \App\Support\YukiSetlistRows::artists($year);
            $myArtists = collect();
            $years = \App\Support\YukiSetlistRows::years($filterArtist);
            // アーティストのプルダウンの Live / Fes は Yuki's Setlists と同じ（SetlistArtistGroups）
            $liveArtistRefs = array_map(fn ($id) => 'official-' . $id, \App\Support\SetlistArtistGroups::ids()['Live']);
            // 投稿していない公演の「+」。Database にライブが無い公演も、Yuki's Setlists の公演のまま投稿できるので出す
            if ($targetUser->id === Auth::guard('external')->id()) {
                // Yuki's Setlists の「+」と同じ、保存してある追加できる日を使う（毎回は作り直さない）
                $yukiAddableDates = \App\Support\YukiSetlistRows::addableDates($targetUser);
            }
            // 並びも Yuki's Setlists と同じく、初めてライブに行った順（同じ日なら登録した順）
            $artistFirstDates = collect(\App\Support\SetlistArtistGroups::firstDates())->mapWithKeys(fn ($date, $id) => ['official-' . $id => $date])->all();
        } else {
            // 並びは初めてライブに行った順（同じ日なら名前順）
            $artistFirstDates = \App\Models\ExternalUserAttendance::firstDatesByArtistRef(
                $targetUser->attendances()->with(['dbSetlist.tour', 'userSetlist.concert'])->get());
            // アーティストのプルダウンを Yuki's Setlists と同じく Live（単独のライブに行った）/ Fes（フェス・イベントでだけ見た）に分ける。
            // 年で絞り込んでいても、分け方は全期間で決める。フェス・イベントは一覧の表と同じく type 2・3・4
            $liveTour = fn ($q) => $q->whereNotIn('type', [2]);
            $liveArtistRefs = array_merge(
                $targetUser->attendances()->whereHas('dbSetlist.tour', $liveTour)->with('dbSetlist.tour')->get()->map(fn ($a) => 'official-' . $a->dbSetlist->tour->artist_id)->all(),
                $targetUser->attendances()->whereHas('userSetlist.concert', $liveTour)->with('userSetlist.concert')->get()->map(fn ($a) => 'user-' . $a->userSetlist->concert->user_artist_id)->all(),
            );
        }
        $liveArtistRefs = array_flip(array_unique($liveArtistRefs));

        // ライブの種別（Yuki's Setlists と同じ ?type=1 / 2）：1 = Live（ツアー・単発ライブ）、2 = Fes（フェス・イベント。一覧の表と同じく type 2・3・4）
        $liveType = in_array((string) $request->input('type'), ['1', '2'], true) ? (string) $request->input('type') : null;
        if ($liveType) {
            $attendances = $attendances->filter(fn ($attendance) => in_array((int) ($attendance->attendedTour?->type ?? 0), [2], true) === ($liveType === '2'))->values();
        }

        return view('mypage.attendances.index', compact(
            'attendances', 'officialArtists', 'myArtists', 'artistId', 'liveArtistRefs', 'artistFirstDates', 'yukiAddableDates', 'song', 'songKind', 'liveType',
            'songNumberMine', 'previousSongMine', 'nextSongMine',
            'songNumberPerformances', 'previousSongPerformances', 'nextSongPerformances',
            'filterArtist', 'years', 'year', 'venue', 'targetUser', 'tours', 'secondTab', 'initialTitle', 'songStamp', 'songStampLists',
            'performanceTitles', 'tourTitles', 'attendanceTitles', 'partialPatterns', 'onlyPatterns', 'songStats', 'songListens', 'listensLabel'
        ));
    }

    // ステップ1: アーティストを選ぶ
    // 公式（Filament管理画面で登録）と、My Pageでユーザーが追加したアーティストを分けて表示する。
    // ユーザー登録アーティストは誰が登録したかに関わらず全ユーザーが閲覧・選択できる。
    public function create(Request $request)
    {
        // 新しく登録を始めるときは、参加予定にセットリストを付けている途中の状態を捨てる
        session()->forget('attach_attendance_id');
        $officialArtists = JapaneseNameSorter::sortBy(Artist::whereHas('tours')->get());
        $myArtists = JapaneseNameSorter::sortBy(UserArtist::visibleTo()->get());
        // Yuki 本人のアカウントは、Yuki's Setlists の公演（まだ登録していない日）からも選べる
        $user = Auth::guard('external')->user();
        $yukiCandidates = $user?->is_yuki ? \App\Support\YukiSetlistCandidates::for($user) : null;
        // My Setlists のまだ投稿していない公演の「+」から来たとき（?date=）は、その日の公演だけにする。選べるものが1つだけなら、そのまま参加日・会場の入力へ
        $date = (string) $request->query('date');
        if ($yukiCandidates && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $yukiCandidates = array_map(fn ($list) => array_values(array_filter($list, fn ($candidate) => $candidate['date'] === $date)), $yukiCandidates);
            $choices = [];
            foreach ($yukiCandidates['matched'] as $candidate) {
                foreach ($candidate['patterns'] as $choice) {
                    $choices[] = route('mypage.attendances.form', ['setlistId' => 'official-' . $choice['pattern']->id, 'date' => $candidate['date'], 'venue' => $candidate['venue'], 'selected_daily_songs' => $choice['daily']]);
                }
            }
            foreach ($yukiCandidates['planned'] as $candidate) {
                $choices[] = route('mypage.attendances.planned', ['tourId' => 'official-' . $candidate['tour']->id, 'date' => $candidate['date'], 'venue' => $candidate['venue']]);
            }
            // Database にライブが無い公演（Yuki's Setlists の公演のまま投稿する）
            foreach (array_merge($yukiCandidates['slOnly'], $yukiCandidates['slPlanned']) as $candidate) {
                $choices[] = route('mypage.attendances.sl_form', ['slSetlistId' => $candidate['setlist']->id, 'artistId' => $candidate['artist_id']] + (filled($candidate['label'] ?? null) ? ['label' => $candidate['label']] : []));
            }
            // 選べるものが1つならそのまま進む。
            // フェスの日（と、参加記録のページの参加アーティストの「+」から来たとき（?choose=1））は、1つでもアーティストを選ぶ画面を出す
            $chooseMode = $request->boolean('choose')
                || \App\Models\SlSetlist::whereDate('date', $date)->where('fes', '!=', 0)->exists();
            if (count($choices) === 1 && !$chooseMode) {
                return redirect($choices[0]);
            }
            // Database のライブはあるが、その日のパターンが決まらない公演だけの日は、そのライブのパターンを選ぶ画面へ
            $unmatchedTours = collect($yukiCandidates['unmatched'])->pluck('tour')->filter();
            if (!$choices && !$chooseMode && count($yukiCandidates['unmatched']) === 1 && $unmatchedTours->count() === 1) {
                return redirect()->route('mypage.attendances.setlists', 'official-' . $unmatchedTours->first()->id);
            }
        }
        $filterDate = $yukiCandidates && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null;
        $chooseMode = $filterDate && ($chooseMode ?? false);
        // アーティストを選ぶ画面では、その日にもう投稿したアーティストもグレーで出す（並びは Yuki's Setlists のステージの順）
        $registeredCards = [];
        $stageOrder = [];
        $fesHeading = [];
        if ($chooseMode) {
            // 見出し（フェス名・会場・日付）。まだ投稿していないアーティストのカードから決まらないとき（全員投稿済みなど）に使う
            $fesSetlist = \App\Models\SlSetlist::whereDate('date', $filterDate)->where('fes', '!=', 0)->orderBy('id')->first();
            if ($fesSetlist) {
                $fesHeading = ['tour' => $fesSetlist->title, 'venue' => $fesSetlist->venue, 'date' => \Illuminate\Support\Carbon::parse($filterDate)->format('Y.m.d')];
            }
            $artistNames = Artist::pluck('name', 'id');
            foreach (\App\Models\SlSetlist::whereDate('date', $filterDate)->where('fes', '!=', 0)->orderBy('id')->get() as $setlist) {
                // 投稿の単位（アーティスト、コーナー名のブロックはコーナー名）の出演順。カードと同じ名前で並べる
                foreach (\App\Support\YukiSetlistCandidates::stageEntries($setlist) as $stageEntry) {
                    $name = $stageEntry['label'] ?? $artistNames[$stageEntry['artist_id']] ?? null;
                    if ($name !== null && !isset($stageOrder[\App\Support\ArtistLink::normalize($name)])) {
                        $stageOrder[\App\Support\ArtistLink::normalize($name)] = count($stageOrder);
                    }
                }
            }
            $registeredCards = $user->attendances()->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist'])
                ->whereDate('attended_date', $filterDate)->orderBy('id')->get()
                ->filter(fn ($attendance) => $attendance->attendedTour?->artist)
                ->map(function ($attendance) {
                    $tour = $attendance->attendedTour;

                    return ['artist' => $tour instanceof DbConcert ? $tour->stageName() : $tour->artist->name, 'registered' => true,
                        'url' => route('mypage.attendances.show', ['attendance' => $attendance])];
                })
                ->unique('artist')->values()->all();
        }
        return view('mypage.attendances.create', compact('officialArtists', 'myArtists', 'yukiCandidates', 'filterDate', 'chooseMode', 'registeredCards', 'stageOrder', 'fesHeading'));
    }

    // 一覧に無いアーティスト名を入力し、そのままツアー選択画面へ進む。
    // この時点ではDBに何も保存しない（最後の参加日登録まで確定させない）。
    // 名前はクエリparamで次画面に引き継ぐ。
    public function newArtist(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        return redirect()->route('mypage.attendances.tours', ['artistId' => 'new', 'name' => $request->input('name')]);
    }

    // ステップ2: そのアーティストのツアーを選ぶ
    // artistId は "official-{id}" / "user-{id}" / "new"。
    // ユーザー登録アーティストは誰が登録したかに関わらず、全ユーザーがツアーを閲覧・追加できる。
    public function tours(Request $request, $artistId)
    {
        if ($artistId === 'new') {
            $artist = null;
            $artistName = $request->query('name', '');
            abort_if($artistName === '', 404);
            $tours = collect();
            $canAddTour = true;
        } else {
            [$kind, $id] = $this->splitRef($artistId);

            if ($kind === 'official') {
                $artist = Artist::findOrFail($id);
                $artistName = $artist->name;
                $tours = DbConcert::where('artist_id', $id)->orderBy('date1', 'desc')->get();
                // 公式アーティストは、Yuki本人が管理画面から正式にツアーを登録する対象であり、
                // My Page利用者が勝手にツアーを追加すべきではない
                $canAddTour = false;
            } else {
                $artist = UserArtist::visibleTo()->findOrFail($id);
                $artistName = $artist->name;
                $tours = UserConcert::where('user_artist_id', $id)->orderBy('date1', 'desc')->get();
                $canAddTour = true;
            }
        }

        return view('mypage.attendances.tours', compact('artist', 'artistId', 'artistName', 'tours', 'canAddTour'));
    }

    // 一覧に無いツアー・ライブ名を入力し、セットリスト入力画面へ進む。
    // この時点でもDBに何も保存しない。アーティスト名・ツアー名はクエリparamで次画面に引き継ぐ。
    public function newTour(Request $request, $artistId)
    {
        // 公式アーティストには、My Pageからツアーを追加できない
        if ($artistId !== 'new') {
            [$kind, $id] = $this->splitRef($artistId);
            abort_unless($kind === 'user', 403);
            UserArtist::visibleTo()->findOrFail($id);
        }

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'date1' => ['nullable', 'date'],
            'date2' => ['nullable', 'date', 'after:date1'],
            'schedule' => ['nullable', 'string', 'max:10000'],
        ], ['date2.after' => '終了日は開始日より後の日にしてください。1日だけのときは空にしてください。']);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $data = $validator->validated();

        $params = ['artistId' => $artistId, 'tourId' => 'new', 'title' => $data['title']];
        if (filled($data['schedule'] ?? null)) {
            $params['schedule'] = trim($data['schedule']);
        }
        if (!empty($data['date1'])) {
            $params['date1'] = $data['date1'];
        }
        if (!empty($data['date2'])) {
            $params['date2'] = $data['date2'];
        }
        $params['tour_type'] = UserConcert::typeFromRequest($request);
        if ($artistId === 'new') {
            $params['name'] = $request->query('name', $request->input('name'));
        }

        return redirect()->route('mypage.attendances.setlist_create', $params);
    }

    // ステップ3: そのツアー内のセットリストパターンを選ぶ
    // パターンが1つしかない場合は選ぶまでもないので、曲目未入力なら曲目入力画面へ、
    // 入力済みならそのまま参加日入力フォームへ進める
    public function setlists($tourId)
    {
        [$kind, $id] = $this->splitRef($tourId);

        if ($kind === 'official') {
            $tour = DbConcert::findOrFail($id);
            $tourSetlists = DbSetlist::where('tour_id', $id)->orderBy('row', 'asc')->orderBy('order_no', 'asc')->get()->reject(fn ($setlist) => $setlist->isTab())->values();
            // タブのパターン（共演コーナーなど、同じ公演の一部）は選ばせない（本編のパターンを選ぶ）
        } else {
            $tour = UserConcert::findOrFail($id);
            $tourSetlists = UserSetlist::where('user_concert_id', $id)->orderBy('row', 'asc')->orderBy('order_no', 'asc')->get()->reject(fn ($setlist) => $setlist->isTab())->values();
        }

        // 開催期間がまだ終わっていないツアーでは、いちばん上に「参加予定」を出す
        // （参加予定にセットリストを付けている途中は出さない）
        $attachTarget = $this->attachTarget($kind, (int) $id);
        $canPlan = !$attachTarget && substr((string) ($tour->date2 ?: $tour->date1), 0, 10) >= now()->toDateString();

        // パターンが1つしかなくても曲目未入力（空）の場合だけは、
        // プレビューする内容が無いので曲目入力画面へ直接進める（参加予定を選べるときは選択画面を出す）
        if ($tourSetlists->count() === 1 && !$canPlan) {
            $only = $tourSetlists->first();
            if (empty($only->setlist) && empty($only->encore)) {
                $artistRef = $kind === 'official' ? 'official-' . $tour->artist_id : 'user-' . $tour->user_artist_id;
                return redirect()->route('mypage.attendances.setlist_create', ['artistId' => $artistRef, 'tourId' => $tourId]);
            }
        }

        $songs = $kind === 'official' ? DbSong::orderBy('sort_order', 'asc')->get() : UserSong::where('user_artist_id', $tour->user_artist_id)->orderBy('sort_order', 'asc')->get();

        return view('mypage.attendances.setlists', compact('tour', 'tourSetlists', 'songs', 'kind', 'tourId', 'canPlan', 'attachTarget'));
    }

    // 既存ツアーに、別日程用の新しいセットリストパターンを追加する画面へ進む（未保存）
    public function newSetlistPattern($tourId)
    {
        [$kind, $id] = $this->splitRef($tourId);

        // 公式ツアーは、Yuki本人が管理画面から正式にセットリストを登録する対象であり、
        // My Page利用者が勝手にセットリストパターンを追加すべきではない
        abort_unless($kind === 'user', 403);

        $tour = UserConcert::findOrFail($id);
        $artistRef = 'user-' . $tour->user_artist_id;

        return redirect()->route('mypage.attendances.setlist_create', ['artistId' => $artistRef, 'tourId' => $tourId]);
    }

    // 新規セットリストパターンの曲目入力画面。
    // artistId/tourId が 'new' の場合は、まだ何もDBに存在しない状態。
    public function setlistCreate(Request $request, $artistId, $tourId)
    {
        $artistName = null;
        $tourTitle = null;
        $tourDate1 = null;
        $tourDate2 = null;
        $songOptions = collect();

        if ($artistId !== 'new') {
            [$artistKind, $artistDbId] = $this->splitRef($artistId);
            if ($artistKind === 'official') {
                $artist = Artist::findOrFail($artistDbId);
                $artistName = $artist->name;
                $songOptions = DbSong::where('artist_id', $artistDbId)->orderBy('sort_order', 'asc')->pluck('title');
            } else {
                $artist = UserArtist::visibleTo()->findOrFail($artistDbId);
                $artistName = $artist->name;
                $songOptions = UserSong::where('user_artist_id', $artistDbId)->orderBy('sort_order', 'asc')->pluck('title');
            }
        } else {
            $artistName = $request->query('name', '');
            abort_if($artistName === '', 404);
        }

        $isFes = false;
        $tourType = 0;
        if ($tourId !== 'new') {
            [$tourKind, $tourDbId] = $this->splitRef($tourId);
            if ($tourKind === 'official') {
                $tour = DbConcert::findOrFail($tourDbId);
                $tourTitle = $tour->title;
            } else {
                $tour = UserConcert::findOrFail($tourDbId);
                $tourTitle = $tour->title;
            }
        } else {
            $tourTitle = $request->query('title', '');
            abort_if($tourTitle === '', 404);
            $tourDate1 = $request->query('date1');
            $tourDate2 = $request->query('date2');
            $tourSchedule = $request->query('schedule');
            $tourType = UserConcert::typeFromRequest($request);
            $isFes = $tourType === 2;
        }
        $tourSchedule = $tourSchedule ?? null;

        return view('mypage.attendances.setlist_create', compact('artistId', 'artistName', 'tourId', 'tourTitle', 'tourDate1', 'tourDate2', 'tourSchedule', 'songOptions', 'isFes', 'tourType'));
    }

    // 曲目入力の次の画面（参加日・会場の入力）。まだDBには何も保存しない。
    // 入力済みの曲目はhiddenフィールドとしてこの画面が保持し、次の最終送信までそのまま引き継ぐ。
    public function setlistConfirm(Request $request, $artistId, $tourId)
    {
        $validator = Validator::make($request->all(), [
            'setlist' => ['array'],
            'setlist.*' => ['nullable', 'string', 'max:255'],
            'encore' => ['array'],
            'encore.*' => ['nullable', 'string', 'max:255'],
            // 曲ごとの別表記（setlist / encore と同じ並び）。曲名が空で別表記だけならカバーなど
            'setlist_alt' => ['array'],
            'setlist_alt.*' => ['nullable', 'string', 'max:255'],
            'encore_alt' => ['array'],
            'encore_alt.*' => ['nullable', 'string', 'max:255'],
        ]);

        // 0曲のパターンは作らせない（曲名か別表記を1つ以上）
        $validator->after(function ($validator) use ($request) {
            if (!UserSetlist::inputHasSong($request->all())) {
                $validator->errors()->add('setlist', '曲を1曲以上入力してください。');
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        if ($artistId === 'new') {
            $artistName = $request->input('artist_name');
        } else {
            [$artistKind, $artistDbId] = $this->splitRef($artistId);
            $artistName = $artistKind === 'official' ? Artist::findOrFail($artistDbId)->name : UserArtist::visibleTo()->findOrFail($artistDbId)->name;
        }

        if ($tourId === 'new') {
            $tourTitle = $request->input('tour_title');
            $tourDate1 = $request->input('tour_date1');
            $tourDate2 = $request->input('tour_date2');
            $tourSchedule = $request->input('tour_schedule');
            $tourType = UserConcert::typeFromRequest($request);
            $isFes = $tourType === 2;
            // 参加日・会場の候補は、入力した SCHEDULE から作る
            $scheduleOptions = (new UserConcert())->forceFill(['schedule' => $tourSchedule, 'date1' => $tourDate1, 'date2' => $tourDate2])->parseScheduleEntries();
        } else {
            [$tourKind, $tourDbId] = $this->splitRef($tourId);
            $existingTour = $tourKind === 'official' ? DbConcert::findOrFail($tourDbId) : UserConcert::findOrFail($tourDbId);
            $tourTitle = $existingTour->title;
            $tourDate1 = null;
            $tourDate2 = null;
            $tourSchedule = null;
            $isFes = false;
            $tourType = 0;
            $scheduleOptions = $existingTour->parseScheduleEntries();
        }

        // 曲名と別表記を組にして、どちらも空の行だけ捨てる（曲名が空で別表記だけの行はカバーなど）
        $toRows = fn (array $titles, array $alternativeTitles) => collect(array_values($titles))
            ->map(fn ($title, $i) => ['title' => trim((string) $title), 'alternative_title' => trim((string) (array_values($alternativeTitles)[$i] ?? ''))])
            ->filter(fn ($row) => $row['title'] !== '' || $row['alternative_title'] !== '')
            ->values()
            ->all();
        $setlist = $toRows($request->input('setlist', []), $request->input('setlist_alt', []));
        $encore = $toRows($request->input('encore', []), $request->input('encore_alt', []));

        // 単発ライブで開始日のみ分かっている場合は、参加日の初期値として使う
        $defaultAttendedDate = $tourDate1 && !$tourDate2 ? $tourDate1 : null;
        $defaultVenue = null;

        // 参加予定にセットリストを付けているところなら、参加予定の日付・会場を初期値にする
        if ($tourId !== 'new') {
            [$attachKind, $attachTourId] = $this->splitRef($tourId);
            if ($attachTarget = $this->attachTarget($attachKind, (int) $attachTourId)) {
                $defaultAttendedDate = $attachTarget->attended_date?->format('Y-m-d') ?? $defaultAttendedDate;
                $defaultVenue = $attachTarget->venue;
            }
        }

        return view('mypage.attendances.confirm', compact(
            'artistId', 'artistName', 'tourId', 'tourTitle', 'tourDate1', 'tourDate2', 'tourSchedule', 'setlist', 'encore', 'defaultAttendedDate', 'defaultVenue', 'isFes', 'tourType', 'scheduleOptions'
        ));
    }

    // 曲目・参加日をまとめて確定登録する。
    // ここで初めてDBへの書き込みが発生する（アーティスト・ツアー・セットリスト・出席記録を一括作成）。
    // 途中でブラウザバック等により離脱した場合、それまでの入力内容はどこにも保存されない。
    //
    // ユーザー登録データ（user_artists/user_concerts/user_setlists）は誰が作成したかに関わらず
    // 全ユーザーが追加できる。ただし公式アーティスト・公式ツアー配下への新規ツアー/パターン追加は
    // 許可しない（tours画面・newTourで既にガード済みだが、URL直叩き対策として再度ここでも守る）。
    public function setlistStore(Request $request, $artistId, $tourId)
    {
        $validator = Validator::make($request->all(), [
            'setlist' => ['array'],
            'setlist.*' => ['nullable', 'string', 'max:255'],
            'encore' => ['array'],
            'encore.*' => ['nullable', 'string', 'max:255'],
            // 曲ごとの別表記（setlist / encore と同じ並び）。曲名が空で別表記だけならカバーなど
            'setlist_alt' => ['array'],
            'setlist_alt.*' => ['nullable', 'string', 'max:255'],
            'encore_alt' => ['array'],
            'encore_alt.*' => ['nullable', 'string', 'max:255'],
            'attended_date' => ['required', 'date'],
            'venue' => ['required', 'string', 'max:255'],
        ]);

        // 0曲のパターンは作らせない（曲名か別表記を1つ以上）
        $validator->after(function ($validator) use ($request) {
            if (!UserSetlist::inputHasSong($request->all())) {
                $validator->errors()->add('setlist', '曲を1曲以上入力してください。');
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $data = $validator->validated();
        $userId = Auth::guard('external')->id();

        $attendance = DB::transaction(function () use ($request, $artistId, $tourId, $data, $userId) {
            // アーティストを確定させる（常にuser_artists側。公式アーティストへの新規ツアー追加は許可しない）
            if ($artistId === 'new') {
                $userArtist = UserArtist::firstOrCreate(
                    ['external_user_id' => $userId, 'name' => $request->input('artist_name')],
                    []
                );
            } else {
                [$artistKind, $artistDbId] = $this->splitRef($artistId);
                abort_unless($artistKind === 'user', 403);
                $userArtist = UserArtist::visibleTo()->findOrFail($artistDbId);
            }

            // ツアーとセットリストパターンを確定させる
            if ($tourId === 'new') {
                // 種類は作るときに選ぶ（0 ツアー / 1 単発ライブ / 2 イベント。公式と同じ）。
                // イベント（2）はスタンプ帳集計で他アーティストのゲスト出演として扱われる。
                $tourType = UserConcert::typeFromRequest($request);
                $tour = UserConcert::create([
                    'external_user_id' => $userId,
                    'user_artist_id' => $userArtist->id,
                    'title' => $request->input('tour_title'),
                    'type' => $tourType,
                    'date1' => $request->input('tour_date1') ?: null,
                    'date2' => $request->input('tour_date2') ?: null,
                    'schedule' => filled($request->input('tour_schedule')) ? trim($request->input('tour_schedule')) : null,
                ]);
                $userSetlist = UserSetlist::create([
                    'user_concert_id' => $tour->id,
                    'external_user_id' => $userId,
                    'order_no' => 1,
                    'row' => 1,
                    'setlist' => [],
                    'encore' => [],
                ]);
            } else {
                [$tourKind, $tourDbId] = $this->splitRef($tourId);
                abort_unless($tourKind === 'user', 403);
                $tour = UserConcert::findOrFail($tourDbId);

                // 既存ツアーに曲目未入力の空パターンが既にあれば、重複作成せずそれを使う
                $emptyExisting = UserSetlist::where('user_concert_id', $tour->id)
                    ->get()
                    ->first(fn (UserSetlist $s) => empty($s->setlist) && empty($s->encore));

                if ($emptyExisting) {
                    $userSetlist = $emptyExisting;
                } else {
                    $nextOrderNo = (UserSetlist::where('user_concert_id', $tour->id)->max('order_no') ?? 0) + 1;
                    $userSetlist = UserSetlist::create([
                        'user_concert_id' => $tour->id,
                        'external_user_id' => $userId,
                        'order_no' => $nextOrderNo,
                        'row' => 1,
                        'setlist' => [],
                        'encore' => [],
                    ]);
                }
            }

            $userSetlist->update([
                'setlist' => UserSetlist::itemsFromInput($userArtist->id, $data['setlist'] ?? [], $data['setlist_alt'] ?? []),
                'encore' => UserSetlist::itemsFromInput($userArtist->id, $data['encore'] ?? [], $data['encore_alt'] ?? []),
            ]);

            $attendanceData = [
                'user_setlist_id' => $userSetlist->id,
                'attended_date' => $data['attended_date'],
                'venue' => $data['venue'] ?? null,
            ];

            // 参加予定にセットリストを付けているところなら、新しく作らずにその記録に付ける
            $attachTarget = $this->attachTarget('user', (int) $tour->id);
            if ($attachTarget) {
                $attachTarget->update($attendanceData + ['db_concert_id' => null, 'user_concert_id' => null]);
                session()->forget('attach_attendance_id');
                return $attachTarget;
            }

            return Auth::guard('external')->user()->attendances()->create($attendanceData);
        });
        $this->shareFesCover($request, $attendance);

        // 参加予定にセットリストを付けたときは「セットリストを追加」、新しく記録を作ったときは「参加記録を追加」
        return redirect()->route('mypage.attendances.show', $attendance)
            ->with('success', $attendance->wasRecentlyCreated ? '参加記録を追加しました。' : 'セットリストを追加しました。');
    }

    // ステップ3.5: 日替わり曲の選択（選んだパターンにis_dailyの曲が1つでもある場合のみ）。
    // 会場・日時を入れる前に、その日実際に演奏された日替わり曲を選んでもらう。
    // is_dailyの曲が無ければ何もせずform画面へ直接進める。
    public function dailySongs($setlistId)
    {
        [$kind, $id] = $this->splitRef($setlistId);

        if ($kind === 'official') {
            $setlist = DbSetlist::findOrFail($id);
        } else {
            $setlist = UserSetlist::findOrFail($id);
        }

        $setlistClusters = array_map(
            fn ($c) => $c + ['section' => 'setlist'],
            groupDailySongClusters($setlist->setlist ?? [])
        );
        $encoreClusters = array_map(
            fn ($c) => $c + ['section' => 'encore'],
            groupDailySongClusters($setlist->encore ?? [])
        );
        $allClusters = array_merge($setlistClusters, $encoreClusters);

        // 候補が1曲しかない枠は選ぶ意味が無いので、自動的にその1曲を選択済み扱いにする。
        // 実際に選んでもらう必要がある（候補2曲以上の）枠だけを画面に出す。
        $autoSelected = [];
        $clusters = [];
        foreach ($allClusters as $cluster) {
            if (count($cluster['items']) <= 1) {
                if (isset($cluster['items'][0]['_uuid'])) {
                    $autoSelected[] = $cluster['items'][0]['_uuid'];
                }
                continue;
            }
            $clusters[] = $cluster;
        }

        if (empty($clusters)) {
            return redirect()->route('mypage.attendances.form', array_filter([
                'setlistId' => $setlistId,
                'selected_daily_songs' => $autoSelected,
            ]));
        }

        $songs = $kind === 'official'
            ? DbSong::whereIn('id', $this->collectDailyClusterSongIds($clusters))->get()->keyBy('id')
            : UserSong::whereIn('id', $this->collectDailyClusterSongIds($clusters))->get()->keyBy('id');

        return view('mypage.attendances.daily_songs', compact('setlistId', 'kind', 'setlist', 'clusters', 'songs', 'autoSelected'));
    }

    // 日替わり選択item配列から、DbSong/UserSongのidとして解決できるsongの値だけを集める
    private function collectDailyClusterSongIds(array $clusters): array
    {
        $ids = [];
        foreach ($clusters as $cluster) {
            foreach ($cluster['items'] as $item) {
                if (is_numeric($item['song'] ?? null)) {
                    $ids[] = (int) $item['song'];
                }
            }
        }
        return $ids;
    }

    // 選ばれた日替わり曲（各塊の_uuid）を受け取り、form画面へhidden inputとして引き継ぐ
    public function dailySongsConfirm(Request $request, $setlistId)
    {
        $selected = array_values(array_filter((array) $request->input('selected_daily_songs', [])));
        $autoSelected = array_values(array_filter((array) $request->input('auto_selected_daily_songs', [])));
        $selected = array_values(array_unique(array_merge($selected, $autoSelected)));

        return redirect()->route('mypage.attendances.form', array_filter([
            'setlistId' => $setlistId,
            'selected_daily_songs' => $selected,
        ]));
    }

    // ステップ4: 参加日・会場の入力フォーム（既存のセットリストパターンを選んだ場合に使用）。
    // setlistId は "official-{id}" / "user-{id}"。
    public function form($setlistId)
    {
        [$kind, $id] = $this->splitRef($setlistId);

        if ($kind === 'official') {
            $setlist = DbSetlist::with('tour.artist')->findOrFail($id);
        } else {
            $setlist = UserSetlist::with('concert.artist')->findOrFail($id);
        }

        $tour = $kind === 'official' ? $setlist->tour : $setlist->concert;

        // 単発開催（date2が無い）の場合は参加日が一意に決まるため、date1を初期値にする
        $defaultAttendedDate = !$tour->date2 ? $tour->date1 : null;

        // スケジュール表（db_concerts.schedule）から日付・会場の候補をドロップダウン用に用意する。
        // パースできる行のみ候補になり、パース失敗時は従来通り手入力にフォールバックできる。
        $scheduleOptions = $this->patternScheduleOptions($tour, $setlist);
        // 参加日を決めて開いたとき（Yuki's Setlists の公演から選んだとき ?date=&venue=）は、その日付・会場のまま登録する
        // （Database のスケジュールに無い日でも、スケジュールの別の日に置き換えない）
        $wantedDate = (string) request('date', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $wantedDate)) {
            $onDate = array_values(array_filter($scheduleOptions, fn ($option) => substr((string) $option['date'], 0, 10) === $wantedDate));
            $scheduleOptions = $onDate ?: [['date' => $wantedDate, 'venue' => trim((string) request('venue', ''))]];
        }

        $selectedDailySongs = request('selected_daily_songs', []);
        $attachTarget = $this->attachTarget($kind, (int) $tour->id);
        $coverUrl = $this->slCoverFor($kind, $tour, $scheduleOptions);

        return view('mypage.attendances.form', compact('setlistId', 'kind', 'setlist', 'tour', 'defaultAttendedDate', 'scheduleOptions', 'selectedDailySongs', 'attachTarget', 'coverUrl'));
    }

    // Yuki が Yuki's Setlists の公演から投稿するとき（参加日が1つに決まっているとき）は、その公演にもう付いているカバー写真を最初から選んでおく
    // （保存すると、写真を選ばなくてもその写真になる：shareFesCover）
    private function slCoverFor(string $kind, $tour, array $scheduleOptions): ?string
    {
        if ($kind !== 'official' || count($scheduleOptions) !== 1 || !Auth::guard('external')->user()?->is_yuki) {
            return null;
        }
        $date = substr((string) $scheduleOptions[0]['date'], 0, 10);

        return \App\Support\YukiSetlistRows::coverFor(\App\Support\YukiSetlistCandidates::setlistIdOn($date, $tour->artist_id ? (int) $tour->artist_id : null));
    }

    // パターンを選んだときの参加日・会場の候補。パターンにスケジュールから選んだ公演日（schedule_dates）があれば、その日だけ。
    // 無ければタイトルの日付（「7.17 大阪1」の 7.17、「4.4-5.17」「6.13-」のような範囲。SubtitleScheduleDates）で絞る。
    // どちらにも日付が無い（またはどの日にも当たらない）パターンは、スケジュールの全部の日
    private function patternScheduleOptions($tour, $setlist): array
    {
        $options = $tour->parseScheduleEntries();
        if (filled($setlist?->schedule_dates)) {
            return \App\Support\PatternTitle::entries((array) $setlist->schedule_dates, $options) ?: $options;
        }

        return \App\Support\SubtitleScheduleDates::entries((string) $setlist?->subtitle, $options) ?: $options;
    }

    public function store(Request $request)
    {
        if ($request->filled('planned_tour_id')) {
            return $this->storePlanned($request);
        }

        $userId = Auth::guard('external')->id();
        $setlistId = $request->input('setlist_id');
        [$kind, $id] = $this->splitRef($setlistId);

        if ($kind === 'official') {
            $setlist = DbSetlist::with('tour.artist')->find($id);
        } else {
            $setlist = UserSetlist::with('concert.artist')->find($id);
        }

        $validator = Validator::make($request->all(), [
            'attended_date' => [
                'required',
                'date',
                Rule::unique('external_user_attendances')->where(
                    fn ($query) => $query
                        ->where('external_user_id', $userId)
                        ->where($kind === 'official' ? 'db_setlist_id' : 'user_setlist_id', $id)
                ),
            ],
            'venue' => ['required', 'string', 'max:255'],
            'cover_image' => ['nullable', 'image', 'max:5120'],
        ], [
            'attended_date.unique' => 'この公演はすでに登録されています。',
        ] + self::COVER_IMAGE_MESSAGES);

        if (!$setlist) {
            abort(404);
        }

        $tour = $kind === 'official' ? $setlist->tour : $setlist->concert;

        $selectedDailySongs = array_values(array_filter((array) $request->input('selected_daily_songs', [])));

        if ($validator->fails()) {
            // セッションフラッシュ経由のリダイレクトだと、setlists()（一覧選択画面）の
            // 自動リダイレクト（パターンが1つしかない場合）が間に挟まってエラーが失われることがあるため、
            // リダイレクトせずこの場でform画面をエラー付きで直接描画する
            $defaultAttendedDate = !$tour->date2 ? $tour->date1 : null;
            $scheduleOptions = $this->patternScheduleOptions($tour, $setlist);

            $errorBag = new \Illuminate\Support\ViewErrorBag();
            $errorBag->put('default', $validator->errors());
            $attachTarget = $this->attachTarget($kind, (int) $tour->id);

            return response()
                ->view('mypage.attendances.form', compact('setlistId', 'kind', 'setlist', 'tour', 'defaultAttendedDate', 'scheduleOptions', 'selectedDailySongs', 'attachTarget') + [
                    'errors' => $errorBag,
                ])
                ->setStatusCode(422);
        }

        $data = $this->withCoverImage($request, $validator->validated());
        $data[$kind === 'official' ? 'db_setlist_id' : 'user_setlist_id'] = $id;
        $data['selected_daily_songs'] = $selectedDailySongs;

        // 参加予定にセットリストを付けているところなら、新しく作らずにその記録に付ける
        $attachTarget = $this->attachTarget($kind, (int) $tour->id);
        if ($attachTarget) {
            $attachTarget->update($data + ['db_concert_id' => null, 'user_concert_id' => null]);
            session()->forget('attach_attendance_id');
            return redirect()->route('mypage.attendances.show', $attachTarget)
                ->with('success', 'セットリストを追加しました。');
        }

        // 同じ公演（同じツアーの同じ日）の参加予定がすでにあれば、新しく作らずにその記録にセットリストを付ける（同じ公演を2つ登録しない）
        $planned = ExternalUserAttendance::where('external_user_id', $userId)->whereDate('attended_date', $data['attended_date'])
            ->where($kind === 'official' ? 'db_concert_id' : 'user_concert_id', $tour->id)->orderBy('id')->first();
        if ($planned) {
            $planned->update($data + ['db_concert_id' => null, 'user_concert_id' => null]);
            $this->shareFesCover($request, $planned);
            return redirect()->route('mypage.attendances.show', $planned)
                ->with('success', '参加予定の記録にセットリストを追加しました。');
        }

        $attendance = Auth::guard('external')->user()->attendances()->create($data);
        $this->shareFesCover($request, $attendance);

        return redirect()->route('mypage.attendances.show', $attendance)
            ->with('success', '参加記録を追加しました。');
    }

    // 参加予定（セットリストパターンを選ばない記録）の参加日・会場の入力。開催期間が終わっていないツアーだけ
    public function plannedForm($tourId)
    {
        [$kind, $id] = $this->splitRef($tourId);
        $tour = $kind === 'official' ? DbConcert::with('artist')->findOrFail($id) : UserConcert::with('artist')->findOrFail($id);
        abort_unless(substr((string) ($tour->date2 ?: $tour->date1), 0, 10) >= now()->toDateString(), 404);

        $setlist = null;
        $setlistId = null;
        $planned = true;
        $defaultAttendedDate = !$tour->date2 ? $tour->date1 : null;
        // 候補は今日以降の公演だけ
        $scheduleOptions = array_values(array_filter($tour->parseScheduleEntries(), fn ($option) => $option['date'] >= now()->toDateString()));
        // 参加日を決めて開いたとき（Yuki's Setlists のこれからの公演から選んだとき ?date=&venue=）は、その日付・会場のまま登録する（form と同じ）
        $wantedDate = (string) request('date', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $wantedDate)) {
            $onDate = array_values(array_filter($scheduleOptions, fn ($option) => substr((string) $option['date'], 0, 10) === $wantedDate));
            $scheduleOptions = $onDate ?: [['date' => $wantedDate, 'venue' => trim((string) request('venue', ''))]];
        }
        $selectedDailySongs = [];
        $attachTarget = null;
        $coverUrl = $this->slCoverFor($kind, $tour, $scheduleOptions);

        return view('mypage.attendances.form', compact('setlistId', 'kind', 'setlist', 'tour', 'defaultAttendedDate', 'scheduleOptions', 'selectedDailySongs', 'attachTarget', 'planned', 'tourId', 'coverUrl'));
    }

    private function storePlanned(Request $request)
    {
        $userId = Auth::guard('external')->id();
        $tourId = (string) $request->input('planned_tour_id');
        [$kind, $id] = $this->splitRef($tourId);
        $tour = $kind === 'official' ? DbConcert::findOrFail($id) : UserConcert::findOrFail($id);
        $column = $kind === 'official' ? 'db_concert_id' : 'user_concert_id';

        $validator = Validator::make($request->all(), [
            'attended_date' => [
                'required',
                'date',
                Rule::unique('external_user_attendances')->where(fn ($query) => $query->where('external_user_id', $userId)->where($column, $id)),
            ],
            'venue' => ['required', 'string', 'max:255'],
            // 回（1部・2部など）。スケジュールから選んだときだけ来る
            'attended_part' => ['nullable', 'string', 'max:50'],
            'cover_image' => ['nullable', 'image', 'max:5120'],
        ], [
            'attended_date.unique' => 'この公演はすでに参加予定に登録されています。',
        ] + self::COVER_IMAGE_MESSAGES);

        // 同じ公演（同じツアーの同じ日）を、パターンを選んですでに登録していても止める
        $validator->after(function ($validator) use ($request, $userId, $kind, $tour) {
            if (!$validator->errors()->has('attended_date') && $request->filled('attended_date')
                && $this->sameShow((int) $userId, $kind, (int) $tour->id, (string) $request->input('attended_date'), null)) {
                $validator->errors()->add('attended_date', 'この公演はすでに登録されています。');
            }
        });

        if ($validator->fails()) {
            return redirect()->route('mypage.attendances.planned', $tourId)->withErrors($validator)->withInput();
        }

        $attendance = Auth::guard('external')->user()->attendances()->create($this->withCoverImage($request, $validator->validated()) + [$column => $tour->id]);
        $this->shareFesCover($request, $attendance);

        return redirect()->route('mypage.attendances.show', $attendance)
            ->with('success', '参加予定を追加しました。');
    }

    // 参加予定の記録に、セットリスト（パターン）を付ける。いつものパターン選択から進み、最後に新しく作らずこの記録に付ける
    public function addSetlist(ExternalUserAttendance $attendance)
    {
        $this->authorizeOwnership($attendance);
        // セットリストを追加できるのは公演日以降
        abort_unless($attendance->can_add_setlist, 404);

        session(['attach_attendance_id' => $attendance->id]);
        $tourRef = ($attendance->is_official ? 'official-' : 'user-') . ($attendance->db_concert_id ?: $attendance->user_concert_id);

        return redirect()->route('mypage.attendances.setlists', $tourRef);
    }

    // 同じ公演（同じツアーの同じ日）の、その人の記録。参加予定（パターンなし）と、パターンを選んだ記録の両方を見る。
    // 同じ日に昼・夜など別のパターンの公演に行くことはあるので、パターンを選んだ記録どうしは、同じパターンのときだけ同じ公演とみなす
    // （$setlistId：これから登録するパターン。参加予定なら null）。$exceptId の記録は除く（参加日の変更）
    private function sameShow(int $userId, string $kind, int $tourId, string $date, ?int $setlistId, ?int $exceptId = null): ?ExternalUserAttendance
    {
        $official = $kind === 'official';

        return ExternalUserAttendance::where('external_user_id', $userId)
            ->whereDate('attended_date', $date)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where(fn ($q) => $q
                // 同じツアーの参加予定
                ->where($official ? 'db_concert_id' : 'user_concert_id', $tourId)
                // 同じツアーのパターンを選んだ記録（これから登録するのが参加予定なら全部、パターンなら同じパターンだけ）
                ->orWhereHas($official ? 'dbSetlist' : 'userSetlist', fn ($s) => $s->where($official ? 'tour_id' : 'user_concert_id', $tourId)
                    ->when($setlistId, fn ($s2) => $s2->where('id', $setlistId))))
            ->orderBy('id')
            ->first();
    }

    // セットリストを付けている途中の参加予定の記録（本人のもので、選んでいるツアーと同じときだけ）
    private function attachTarget(string $kind, int $tourId): ?ExternalUserAttendance
    {
        $attendanceId = session('attach_attendance_id');
        if (!$attendanceId) {
            return null;
        }
        $attendance = ExternalUserAttendance::where('external_user_id', Auth::guard('external')->id())->find($attendanceId);
        if (!$attendance || !$attendance->is_planned) {
            return null;
        }
        $plannedTourId = $kind === 'official' ? $attendance->db_concert_id : $attendance->user_concert_id;

        return (int) $plannedTourId === $tourId ? $attendance : null;
    }

    // Database にライブが無い公演（Yuki 本人）：Yuki's Setlists の公演のまま投稿する画面。フェスは出演者ごと（$artistId のステージ）
    public function slForm(Request $request, $slSetlistId, $artistId)
    {
        // コーナー名のブロック（?label=）は、同じ人のほかのブロックとは別の投稿
        $label = filled($request->query('label')) ? (string) $request->query('label') : null;
        [$setlist, $artist] = $this->slTarget((int) $slSetlistId, (int) $artistId, $label);
        $date = substr((string) $setlist->date, 0, 10);
        if ($posted = $this->slPosted($setlist, (int) $artist->id, $label)) {
            return redirect()->route('mypage.attendances.show', $posted)->with('success', 'この公演はすでに登録されています。');
        }

        // この公演にもう付いているカバー写真を最初から選んでおく（form と同じ）
        $coverUrl = \App\Support\YukiSetlistRows::coverFor($setlist->id);

        return view('mypage.attendances.sl_form', compact('setlist', 'artist', 'date', 'coverUrl', 'label'));
    }

    public function slStore(Request $request)
    {
        $label = filled($request->input('sl_label')) ? (string) $request->input('sl_label') : null;
        [$setlist, $artist] = $this->slTarget((int) $request->input('sl_setlist_id'), (int) $request->input('sl_artist_id'), $label);
        if ($posted = $this->slPosted($setlist, (int) $artist->id, $label)) {
            return redirect()->route('mypage.attendances.show', $posted)->with('success', 'この公演はすでに登録されています。');
        }
        $validator = Validator::make($request->all(), [
            'cover_image' => ['nullable', 'image', 'max:5120'],
        ], self::COVER_IMAGE_MESSAGES);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        // 参加日・会場は Yuki's Setlists の公演のもの
        $data = $this->withCoverImage($request, [
            'sl_setlist_id' => $setlist->id,
            'sl_artist_id' => $artist->id,
            'sl_label' => $label,
            'attended_date' => substr((string) $setlist->date, 0, 10),
            'venue' => trim((string) $setlist->venue),
        ]);
        $attendance = Auth::guard('external')->user()->attendances()->create($data);
        $this->shareFesCover($request, $attendance);

        return redirect()->route('mypage.attendances.show', $attendance)->with('success', '参加記録を追加しました。');
    }

    // Yuki's Setlists の公演の曲目を、Database のパターンの形（保存しない DbSetlist）にする。単独のライブは本編とアンコール、
    // フェスはその出演者のステージの曲。曲は Database の曲につながっていればその曲、つながっていなければ曲名の文字にして、
    // Yuki's Setlists のその曲のページへのリンク（_link）を付ける
    private function slSetlistModel(\App\Models\SlSetlist $slSetlist, int $artistId, DbConcert $tour, ?string $label = null): DbSetlist
    {
        // フェスはその投稿の単位（アーティスト、コーナー名のブロックはそのブロック）の曲
        [$main, $encore] = $slSetlist->fes
            ? [\App\Support\YukiSetlistCandidates::stageItems($slSetlist, $artistId, $label) ?? [], []]
            : [(array) ($slSetlist->setlist ?? []), (array) ($slSetlist->encore ?? [])];
        $slSongs = \App\Models\SlSong::whereIn('id', collect([$main, $encore])->flatten(1)->pluck('song')->filter(fn ($song) => is_numeric($song))->all())->get()->keyBy('id');
        $convert = fn (array $items) => array_map(function ($item) use ($slSongs) {
            $song = $item['song'] ?? '';
            if (is_numeric($song)) {
                $slSong = $slSongs[(int) $song] ?? null;
                $item['song'] = $slSong?->db_song_id ?: ($slSong?->title ?? '');
                if ($slSong && !$slSong->db_song_id) {
                    $item['_link'] = url('/setlists/songs/' . $slSong->id);
                }
            }

            return $item;
        }, array_values(array_filter($items, fn ($item) => is_array($item))));
        $model = new DbSetlist();
        $model->forceFill(['setlist' => $convert($main), 'encore' => $convert($encore)]);
        $model->setRelation('tour', $tour);

        return $model;
    }

    // Yuki's Setlists の公演を、保存しない DbConcert にしたもの（セットリストの部品に渡すため。名前とアーティストだけ）
    private function slTourFor(\App\Models\SlSetlist $setlist, int $artistId): DbConcert
    {
        $tour = new DbConcert();
        $tour->forceFill(['title' => $setlist->title, 'artist_id' => $artistId]);

        return $tour;
    }

    // Yuki's Setlists の公演と出演者。Yuki 本人だけ・その公演に出た人だけ（フェスはステージのある人、単独のライブは公演のアーティスト）
    private function slTarget(int $slSetlistId, int $artistId, ?string $label = null): array
    {
        abort_unless(Auth::guard('external')->user()?->is_yuki, 403);
        $setlist = \App\Models\SlSetlist::findOrFail($slSetlistId);
        // これからの公演は、まだステージ（曲目）が無いことがあるので、公演のアーティストでもよい（コーナー名のブロックは、そのブロックがあるときだけ）
        abort_unless(\App\Support\YukiSetlistCandidates::stageItems($setlist, $artistId, $label) !== null || ($label === null && (int) $setlist->artist_id === $artistId), 404);

        return [$setlist, Artist::findOrFail($artistId)];
    }

    // もう投稿したその公演の記録（投稿の候補と同じ決め方：単独のライブはその日の投稿、フェスはその日のその出演者の投稿）
    private function slPosted(\App\Models\SlSetlist $setlist, int $artistId, ?string $label = null): ?ExternalUserAttendance
    {
        $sameDay = Auth::guard('external')->user()->attendances()
            ->with(['dbSetlist.tour', 'dbConcert', 'userSetlist.concert.artist', 'userConcert.artist'])
            ->whereDate('attended_date', substr((string) $setlist->date, 0, 10))->orderBy('id')->get();

        return $setlist->fes
            ? $sameDay->first(fn ($attendance) => (int) \App\Support\YukiSetlistCandidates::artistIdOf($attendance) === $artistId
                && (string) ($attendance->is_sl_post ? $attendance->sl_label : '') === (string) $label)
            : $sameDay->first();
    }

    // 参加記録の詳細（セットリスト表示）。Timeline経由で誰でも他人の投稿を閲覧できるが、
    // 前後ナビゲーション・編集操作は本人の記録内でのみ意味を持つため、本人閲覧時だけ表示する。
    // 参加記録のページの、セトリの下のその公演の stats（First Listens など）。[stats（無ければ null）, 曲のリンク先, ライブのリンク先]。
    // 参加記録のページと、マイページのお知らせ（First Listens ができたとき。MyPageNotices）で使う
    public function liveStatsFor(ExternalUserAttendance $attendance): array
    {
        $isOfficial = $attendance->is_official;
        $isSlPost = $attendance->is_sl_post;
        $artist = $attendance->attendedTour?->artist;
        if (!$artist) {
            return [null, null, null, null];
        }
        $liveStats = null;
        $context = null;
        $liveStatsSongUrl = $isOfficial ? null : fn ($id) => route('mypage.user_songs.show', $id);
        $liveStatsTourUrl = $isOfficial ? null : fn ($id) => route('mypage.user_concerts.show', $id);
        if (!$attendance->is_planned && ($isOfficial ? $attendance->dbSetlist : $attendance->userSetlist)) {
            // 名義の曲が無いソロプロジェクト（桜井和寿など）のライブは、帰属しているバンドの曲を演奏しているので、バンドの記録で見る
            $statsArtist = $isOfficial && $artist->band_artist_id && !DbSong::where('artist_id', $artist->id)->exists()
                ? (Artist::find($artist->band_artist_id) ?? $artist)
                : $artist;
            $heard = \App\Support\ArtistTopics::heardFromAttendances(
                ExternalUserAttendance::where('external_user_id', $attendance->external_user_id)
                    ->when($isOfficial,
                        fn ($q) => $q->with('dbSetlist.tour')->whereHas('dbSetlist.tour', fn ($t) => $t->ofSongArtist($statsArtist->id)),
                        fn ($q) => $q->with('userSetlist.concert')->whereHas('userSetlist.concert', fn ($t) => $t->where('user_artist_id', $artist->id)))
                    ->get(),
                !$isOfficial
            );
            $show = collect($heard)->firstWhere('attendance_id', $attendance->id);
            if ($show) {
                $topics = new \App\Support\ArtistTopics((int) $statsArtist->id, !$isOfficial);
                $liveStats = $topics->attendanceSummary($show, $heard);
                // DOUBLE ENCORE（弾き語り）でだけ演奏した曲（福山雅治だけ）。Analyze・Timeline の曲名の後のギター
                $liveStats['hikigatari'] = $isOfficial && $attendance->dbSetlist ? $topics->doubleEncoreOnly([$attendance->dbSetlist]) : [];
                // 通常でも DOUBLE ENCORE でも演奏した曲は、ギターとマイク（曲の一覧と同じ）
                $liveStats['hikigatariBoth'] = $isOfficial && $attendance->dbSetlist ? $topics->doubleEncoreAndNormal([$attendance->dbSetlist]) : [];
                $liveStats['returnsNoDouble'] = $isOfficial ? $topics->returnsWithoutDoubleEncore($show, $liveStats['hikigatari']) : null;
                $context = ['topics' => $topics, 'heard' => $heard, 'show' => $show];
            }
            // Yuki 本人のアカウントは、マイページの参加記録ではなく Yuki's Setlists の参加記録で見る（Yuki's Setlists のセットリストのページと同じ。
            // マイページには一部しか登録していないため）。その日の Yuki's Setlists の公演が無ければ、マイページの記録のまま
            if ($isOfficial && $attendance->externalUser?->is_yuki && $attendance->attended_date) {
                ['heard' => $yukiHeard, 'topics' => $yukiTopics, 'topicUserArtist' => $yukiUserArtist] = (new StatsController())
                    ->yukiHeard($statsArtist, \App\Models\SlSetlist::where('date', '<=', now()->toDateString())->get());
                $yukiShow = collect($yukiHeard)->firstWhere('date', $attendance->attended_date->format('Y-m-d'));
                if ($yukiShow && !$yukiUserArtist) {
                    $liveStats = $yukiTopics->attendanceSummary($yukiShow + ['tour_id' => $attendance->dbSetlist->tour_id], $yukiHeard);
                    $liveStats['hikigatari'] = $attendance->dbSetlist ? $yukiTopics->doubleEncoreOnly([$attendance->dbSetlist]) : [];
                    $liveStats['hikigatariBoth'] = $attendance->dbSetlist ? $yukiTopics->doubleEncoreAndNormal([$attendance->dbSetlist]) : [];
                    $liveStats['returnsNoDouble'] = $yukiTopics->returnsWithoutDoubleEncore($yukiShow + ['tour_id' => $attendance->dbSetlist->tour_id], $liveStats['hikigatari']);
                    $liveStatsSongUrl = fn ($id) => route('songs.show', ['id' => $id, 'tab' => 'mine']);
                }
            }
            // マイページで作ったアーティストの記録も、同じ名前の公式アーティスト（ArtistLink。Yuki's Stats と同じ結び付け）の
            // Yuki's Setlists の参加記録で見る。曲・ライブはマイページのアーティストのもの
            if (!$isOfficial && $attendance->externalUser?->is_yuki && $attendance->attended_date) {
                if ($officialArtist = \App\Support\ArtistLink::officialFor($artist)) {
                    ['heard' => $yukiHeard, 'topics' => $yukiTopics, 'topicUserArtist' => $yukiUserArtist] = (new StatsController())
                        ->yukiHeard($officialArtist, \App\Models\SlSetlist::where('date', '<=', now()->toDateString())->get());
                    $yukiShow = collect($yukiHeard)->firstWhere('date', $attendance->attended_date->format('Y-m-d'));
                    if ($yukiShow && $yukiUserArtist?->id === $artist->id) {
                        $liveStats = $yukiTopics->attendanceSummary($yukiShow + ['tour_id' => $attendance->userSetlist->user_concert_id], $yukiHeard);
                    }
                }
            }
        }

        // Yuki's Setlists の公演の投稿は、その公演の stats も Yuki's Setlists のセットリストのページと同じもの（その出演者の分）。
        // Database に曲が無いアーティストも、Yuki's Setlists の曲で初めて聴いた曲・久しぶりに聴いた曲を出す
        if ($isSlPost && $attendance->slSetlist && !$attendance->is_planned) {
            $slStats = collect((new SlSetlistController())->liveStats($attendance->slSetlist))
                ->first(fn ($entry) => (int) $entry['artist']->id === (int) $attendance->sl_artist_id);
            if ($slStats) {
                [$liveStats, $liveStatsSongUrl, $liveStatsTourUrl] = [$slStats['stats'], $slStats['songUrl'], $slStats['tourUrl']];
            }
        }

        // 4つめ：その公演の [ArtistTopics, その人の参加記録, その公演]（お知らせの Complete で使う。Yuki・Yuki's Setlists の投稿は Yuki's Setlists で見るので null）
        return [$liveStats, $liveStatsSongUrl, $liveStatsTourUrl, $attendance->externalUser?->is_yuki || $isSlPost ? null : $context];
    }

    public function show(Request $request, ExternalUserAttendance $attendance)
    {
        // 公演日になった参加予定なら、Database に登録されたセットリストを付けてから出す
        if (\App\Support\PlannedSetlistAttacher::attach($attendance)) {
            $attendance->refresh();
        }
        $userId = Auth::guard('external')->id();
        $isOwner = $attendance->external_user_id === $userId;

        $attendance->load(['externalUser', 'dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist', 'slSetlist', 'slArtist', 'comments']);
        $isOfficial = $attendance->is_official;
        $isSlPost = $attendance->is_sl_post;
        // 参加予定の記録はセットリストを持たない（セトリは出さず、本人には追加の「＋」を出す）。Yuki's Setlists の公演の投稿は、セトリを Yuki's Setlists から出す
        $tourSetlists = $attendance->is_planned || $isSlPost ? collect() : collect([$isOfficial ? $attendance->dbSetlist : $attendance->userSetlist]);
        $tour = $attendance->attendedTour;
        // ツアーが消えている記録（パターンだけ残ったもの）は、500 エラーにせず「見つからない」にする
        abort_unless($tour?->artist, 404);
        $artist = $tour->artist;
        $songs = $isOfficial ? DbSong::orderBy('sort_order', 'asc')->get() : UserSong::where('user_artist_id', $artist->id)->orderBy('sort_order', 'asc')->get();
        // Yuki's Setlists の公演の投稿：曲目を Database のパターンの形（保存しない DbSetlist）にして、ほかの投稿と同じカードで出す
        $slSetlistModel = $isSlPost && $attendance->slSetlist ? $this->slSetlistModel($attendance->slSetlist, (int) $attendance->sl_artist_id, $tour, $attendance->sl_label) : null;

        $previous = null;
        $next = null;
        if ($isOwner) {
            $previous = ExternalUserAttendance::where('external_user_id', $userId)
                ->where(function ($q) use ($attendance) {
                    $q->where('attended_date', '<', $attendance->attended_date)
                        ->orWhere(function ($q2) use ($attendance) {
                            $q2->where('attended_date', $attendance->attended_date)->where('id', '<', $attendance->id);
                        });
                })
                ->orderByDesc('attended_date')->orderByDesc('id')->first();
            $next = ExternalUserAttendance::where('external_user_id', $userId)
                ->where(function ($q) use ($attendance) {
                    $q->where('attended_date', '>', $attendance->attended_date)
                        ->orWhere(function ($q2) use ($attendance) {
                            $q2->where('attended_date', $attendance->attended_date)->where('id', '>', $attendance->id);
                        });
                })
                ->orderBy('attended_date')->orderBy('id')->first();
        }

        // url()->previous()（リファラー）は、セットリスト登録のような複数ステップの
        // POSTフローを経由した直後だと、そのステップ内の中間ページ（存在しないパラメータの
        // ままの古いURL等）を指してしまい404になることがある。そのため各リンク側で
        // 明示的に「戻り先」を?from=で指定してもらい、ここでは既知の値だけをホワイトリストで
        // 受け付ける。指定が無い・未知の値の場合は常にMy Pageトップへ安全にフォールバックする。
        $from = $request->query('from');
        if (is_string($from) && preg_match('/^song-(official|user)-(\d+)$/', $from, $fromSong)) {
            // 曲の詳細から来たときは、その曲の詳細（参加記録のタブ）へ戻る
            $backUrl = $fromSong[1] === 'official'
                ? route('songs.show', ['id' => $fromSong[2], 'tab' => 'mine'])
                : route('mypage.user_songs.show', ['id' => $fromSong[2], 'tab' => 'mine']);
        } elseif (is_string($from) && str_starts_with($from, 'profile-')) {
            $profileUserId = substr($from, strlen('profile-'));
            // プロフィール（mypage/users/{id}）の最近の参加記録から開いたときは、そのプロフィールへ戻る
            $backUrl = ctype_digit($profileUserId)
                ? route('mypage.users.show', $profileUserId)
                : route('mypage.index');
        } else {
            $backUrl = match ($from) {
                'timeline' => route('mypage.timeline.index'),
                'stats' => route('mypage.stats'),
                'attendances' => route('mypage.attendances.index'),
                default => route('mypage.index'),
            };
        }

        // Timeline経由は「データベースとして見る」文脈（誰でも見られる情報が主役）、
        // それ以外（My Stats等）は「自分の参加記録として見る」文脈。
        // ページ構成は共通のまま、アーティスト名・曲名のリンク先だけこの文脈で出し分ける。
        $isFromTimeline = $request->query('from') === 'timeline';

        // セトリの下の、その公演の stats（初めて聴いた曲・久しぶりに聴いた曲・久しぶりに演奏された曲・初披露の曲）。
        // 聴いた曲はその記録の人の、そのアーティストの参加記録で見る（マイページのアーティストの stats と同じ）。
        // Database のパターンの記録は Database の演奏記録、マイページで作ったアーティストの記録はそのアーティストに登録されたライブで見る
        [$liveStats, $liveStatsSongUrl, $liveStatsTourUrl] = $this->liveStatsFor($attendance);

        // 同じ公演（同じツアーの同じ日）に参加した・参加予定のほかの人の記録（見出しの下に名前を並べ、その人の記録へリンクする）
        $sameShowAttendances = collect();
        $showTourId = $attendance->is_planned
            ? ($attendance->db_concert_id ?: $attendance->user_concert_id)
            : ($isOfficial ? $attendance->dbSetlist?->tour_id : $attendance->userSetlist?->user_concert_id);
        if ($showTourId && $attendance->attended_date) {
            $sameShowAttendances = ExternalUserAttendance::with(['externalUser', 'comments.externalUser'])
                ->where('external_user_id', '!=', $attendance->external_user_id)
                ->whereDate('attended_date', $attendance->attended_date)
                ->where(fn ($q) => $isOfficial
                    ? $q->where('db_concert_id', $showTourId)->orWhereHas('dbSetlist', fn ($s) => $s->where('tour_id', $showTourId))
                    : $q->where('user_concert_id', $showTourId)->orWhereHas('userSetlist', fn ($s) => $s->where('user_concert_id', $showTourId)))
                ->orderBy('id')
                ->get()
                ->unique('external_user_id')
                ->values();
        }

        // 参加アーティスト：同じ人が同じフェス（同じ日で、フェス名か会場が同じ、ほかのアーティスト）に投稿した記録を並べる。
        // ライブの種類（type）では決めない（同じフェスでも、主催のアーティストは単発ライブ（type 1）で登録していることがある）。
        // フェス名・会場は空白・全角半角・波ダッシュ（〜・～）の違いを無視して比べる（Database でアーティストごとに書き方が違うことがある）
        $sameFesAttendances = collect();
        $sameFesAddUrl = null;
        if ($tour && $attendance->attended_date) {
            $sameFesAttendances = $this->sameFesAttendances($attendance);
            // Yuki 本人が見ているときは、そのフェスでまだ投稿していない出演者がいれば「+」（My Setlists の「+」と同じ、その日の公演から追加）
            if ($isOwner && $attendance->externalUser?->is_yuki) {
                $date = $attendance->attended_date->format('Y-m-d');
                // My Setlists の「+」と同じ、保存してある追加できる日を使う（毎回は作り直さない）
                $addable = isset(\App\Support\YukiSetlistRows::addableDates($attendance->externalUser)[$date]);
                $sameFesAddUrl = $addable ? route('mypage.attendances.create', ['date' => $date, 'choose' => 1]) : null;
            }
        }

        // 参加アーティストのタブの並び：その日の Yuki's Setlists のフェスのステージの順（出演順。アーティストを選ぶ画面と同じ）。
        // [アーティスト名（ArtistLink::normalize） => 順番]。Yuki's Setlists に無いアーティストは後ろ（投稿した順）
        $fesStageOrder = [];
        if ($sameFesAttendances->isNotEmpty() && $attendance->attended_date) {
            $artistNames = Artist::pluck('name', 'id');
            foreach (\App\Models\SlSetlist::whereDate('date', $attendance->attended_date)->where('fes', '!=', 0)->orderBy('id')->get() as $fesSetlist) {
                foreach (array_merge((array) $fesSetlist->fes_setlist, (array) $fesSetlist->fes_encore) as $block) {
                    foreach (\App\Support\Performers::ids($block) as $performerId) {
                        $name = isset($artistNames[$performerId]) ? \App\Support\ArtistLink::normalize($artistNames[$performerId]) : null;
                        if ($name !== null && !isset($fesStageOrder[$name])) {
                            $fesStageOrder[$name] = count($fesStageOrder);
                        }
                    }
                }
            }
        }

        // ほかの人の参加記録を見ているときは、曲・アーティストのリンクもその人（投稿者）の記録で開く（?user= / ?user_id=）
        $posterParam = $isOwner ? [] : ['user' => $attendance->external_user_id];
        // （Yuki's Setlists の公演の投稿は、曲のリンク先を Yuki's Setlists のページの stats と同じにしておく）
        if (!$isOwner && !$isSlPost) {
            $liveStatsSongUrl = $isOfficial
                ? fn ($id) => route('songs.show', ['id' => $id, 'tab' => 'mine'] + $posterParam)
                : fn ($id) => route('mypage.user_songs.show', ['id' => $id, 'tab' => 'mine'] + $posterParam);
        }

        return view('mypage.attendances.show', compact('attendance', 'tourSetlists', 'tour', 'artist', 'isOfficial', 'isSlPost', 'slSetlistModel', 'songs', 'previous', 'next', 'isOwner', 'backUrl', 'isFromTimeline', 'liveStats', 'liveStatsSongUrl', 'liveStatsTourUrl', 'posterParam', 'sameShowAttendances', 'sameFesAttendances', 'sameFesAddUrl', 'fesStageOrder'));
    }

    public function edit(ExternalUserAttendance $attendance)
    {
        $this->authorizeOwnership($attendance);

        $attendance->load(['dbSetlist.tour.artist', 'userSetlist.concert.artist']);

        // 参加日・会場は、登録のときと同じく公演日のプルダウンから選び直す（パターンの公演日。参加予定はツアーのスケジュール）。
        // スケジュールが無いときは今までどおり手入力。今の参加日・会場がプルダウンに無ければ、いちばん上に足しておく
        $tour = $attendance->attendedTour;
        $setlist = $attendance->attendedSetlist;
        $scheduleOptions = [];
        if ($tour) {
            $scheduleOptions = $setlist ? $this->patternScheduleOptions($tour, $setlist) : $tour->parseScheduleEntries();
        }
        $current = $attendance->attended_date?->format('Y-m-d');
        if ($scheduleOptions && $current && !collect($scheduleOptions)->contains(fn ($option) => substr((string) $option['date'], 0, 10) === $current && trim((string) $option['venue']) === trim((string) $attendance->venue))) {
            array_unshift($scheduleOptions, ['date' => $current, 'venue' => (string) $attendance->venue]);
        }

        return view('mypage.attendances.edit', compact('attendance', 'scheduleOptions'));
    }

    public function update(Request $request, ExternalUserAttendance $attendance)
    {
        $this->authorizeOwnership($attendance);

        $validator = Validator::make($request->all(), [
            'attended_date' => [
                'required',
                'date',
                Rule::unique('external_user_attendances')->where(
                    fn ($query) => $query
                        ->where('external_user_id', Auth::guard('external')->id())
                        ->where('db_setlist_id', $attendance->db_setlist_id)
                        ->where('user_setlist_id', $attendance->user_setlist_id)
                        // 参加予定の記録は、同じツアーの参加予定とだけ比べる
                        ->where('db_concert_id', $attendance->db_concert_id)
                        ->where('user_concert_id', $attendance->user_concert_id)
                        // Yuki's Setlists の公演の投稿は、同じ公演の同じ出演者とだけ比べる（フェスのほかの出演者の投稿とは重ならない）
                        ->where('sl_setlist_id', $attendance->sl_setlist_id)
                        ->where('sl_artist_id', $attendance->sl_artist_id)
                        ->where('sl_label', $attendance->sl_label)
                )->ignore($attendance->id),
            ],
            'venue' => ['required', 'string', 'max:255'],
            // カバー写真（客席から撮った写真など。プロフィール画像と同じく 5MB まで）
            'cover_image' => ['nullable', 'image', 'max:5120'],
            'remove_cover_image' => ['nullable', 'boolean'],
        ], [
            'attended_date.unique' => 'この公演はすでに登録されています。',
        ] + self::COVER_IMAGE_MESSAGES);
        // 参加日を変えて、同じ公演（同じツアーの同じ日）のほかの記録と重なるときも止める（参加予定とパターンを選んだ記録のあいだも）
        $validator->after(function ($validator) use ($request, $attendance) {
            if ($validator->errors()->has('attended_date') || !$request->filled('attended_date')) {
                return;
            }
            $kind = $attendance->is_official ? 'official' : 'user';
            $tourId = $attendance->is_planned
                ? ($attendance->db_concert_id ?: $attendance->user_concert_id)
                : ($attendance->is_official ? $attendance->dbSetlist?->tour_id : $attendance->userSetlist?->user_concert_id);
            $setlistId = $attendance->is_planned ? null : ($attendance->db_setlist_id ?: $attendance->user_setlist_id);
            if ($tourId && $this->sameShow((int) $attendance->external_user_id, $kind, (int) $tourId, (string) $request->input('attended_date'), $setlistId, $attendance->id)) {
                $validator->errors()->add('attended_date', 'この公演はすでに登録されています。');
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $data = $validator->validated();

        $data = $this->withCoverImage($request, $data);
        if (!$request->hasFile('cover_image') && $request->boolean('remove_cover_image')) {
            $data['cover_image_url'] = null;
        }
        unset($data['remove_cover_image']);

        $attendance->update($data);
        $this->shareFesCover($request, $attendance);

        return redirect()->route('mypage.attendances.show', $attendance)->with('success', '参加記録を更新しました。');
    }

    private const COVER_IMAGE_MESSAGES = [
        'cover_image.image' => 'カバー写真には画像を選択してください。',
        'cover_image.max' => 'カバー写真は 5MB までです。',
    ];

    // カバー写真が選ばれていれば Cloudinary に置き（プロフィール画像と同じ。ULID でファイル名の重なりを避ける）、cover_image_url に入れる。
    // 選ばれていなければ何も変えない（今のカバー写真はそのまま）
    // 同じ人が同じフェス（同じ日で、フェス名か会場が同じ、ほかのアーティスト）に投稿したほかの記録。
    // ライブの種類（type）では決めない（同じフェスでも、主催のアーティストは単発ライブ（type 1）で登録していることがある）。
    // フェス名・会場は空白・全角半角・波ダッシュ（〜・～）の違いを無視して比べる（Database でアーティストごとに書き方が違うことがある）
    private function sameFesAttendances(ExternalUserAttendance $attendance)
    {
        $tour = $attendance->attendedTour;
        if (!$tour?->artist || !$attendance->attended_date) {
            return collect();
        }
        $fesKey = fn ($text) => preg_replace('/[〜～~]/u', '~', \App\Support\ArtistLink::normalize((string) $text));

        return ExternalUserAttendance::with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist'])
            ->where('external_user_id', $attendance->external_user_id)
            ->where('id', '!=', $attendance->id)
            ->whereDate('attended_date', $attendance->attended_date)
            ->orderBy('id')->get()
            ->filter(fn ($other) => $other->attendedTour && $other->attendedTour->artist
                && $fesKey($other->attendedTour->artist->name) !== $fesKey($tour->artist->name)
                && ($fesKey($other->attendedTour->title) === $fesKey($tour->title) || $fesKey($other->venue) === $fesKey($attendance->venue)))
            ->values();
    }

    // フェスのカバー写真は、同じフェスの投稿（アーティストごとの記録）で共通にする。
    // 写真を付けた・外したときは、同じフェスのほかの投稿も同じにする。写真を選ばずに投稿したときは、同じフェスのほかの投稿の写真を使う
    // Yuki の投稿は、Yuki's Setlists のその公演の写真とも共用（付けた・外したら公演にも。写真を選ばずに投稿したら公演の写真を使う）。
    // 同じ日でも別の公演とは共用しない。どの公演か決まらなければ共用しない
    private function shareFesCover(Request $request, ExternalUserAttendance $attendance): void
    {
        $others = $this->sameFesAttendances($attendance);
        $slSetlistId = $attendance->externalUser?->is_yuki ? \App\Support\YukiSetlistCandidates::setlistIdOf($attendance) : null;
        $slSetlists = $slSetlistId ? \App\Models\SlSetlist::whereKey($slSetlistId) : null;
        if ($request->hasFile('cover_image') || $request->boolean('remove_cover_image')) {
            if ($others->isNotEmpty()) {
                ExternalUserAttendance::whereIn('id', $others->pluck('id'))->update(['cover_image_url' => $attendance->cover_image_url]);
            }
            $slSetlists?->update(['cover_image_url' => $attendance->cover_image_url]);
        } elseif (!$attendance->cover_image_url) {
            $cover = $others->first(fn ($other) => $other->cover_image_url)?->cover_image_url
                ?? $slSetlists?->whereNotNull('cover_image_url')->value('cover_image_url');
            if ($cover) {
                $attendance->update(['cover_image_url' => $cover]);
            }
        }
    }

    private function withCoverImage(Request $request, array $data): array
    {
        if ($request->hasFile('cover_image')) {
            $path = $request->file('cover_image')->storeAs('attendance-covers', (string) str()->ulid(), 'cloudinary');
            $data['cover_image_url'] = Storage::disk('cloudinary')->url($path);
        }
        unset($data['cover_image']);

        return $data;
    }

    public function destroy(ExternalUserAttendance $attendance)
    {
        $this->authorizeOwnership($attendance);

        $attendance->delete();

        return redirect()->route('mypage.index')->with('success', '参加記録を削除しました。');
    }

    private function authorizeOwnership(ExternalUserAttendance $attendance): void
    {
        abort_unless($attendance->external_user_id === Auth::guard('external')->id(), 403);
    }
}
