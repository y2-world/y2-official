<?php

namespace App\Http\Controllers;

use App\Models\UserArtist;
use App\Models\UserSetlist;
use App\Models\UserSong;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ユーザー登録曲の一覧・詳細ページ（認証必須。mypage配下）。DbSongController相当。
 * アルバム・シングルの概念が無いため、演奏履歴（Live Performances）と前後リンクのみ。
 */
class UserSongController extends Controller
{
    // そのアーティストの全曲一覧（database.songs相当）。ページネーション・検索・
    // アルバム分けは無く、曲名一覧から個別の詳細ページへ遷移できるだけのシンプルな構成。
    public function index($artistId)
    {
        $artist = UserArtist::visibleTo()->findOrFail($artistId);
        $songs = UserSong::where('user_artist_id', $artistId)->orderBy('sort_order')->get();

        // 曲ごとの収録シングル・アルバム（公式の曲の一覧と同じく、それぞれ発売日がいちばん早いもの）。まとめて1回で読む
        $firstDiscBySong = function (string $model) use ($artistId) {
            $bySong = [];
            foreach ($model::where('user_artist_id', $artistId)->orderBy('date')->orderBy('id')->get() as $disc) {
                foreach ($disc->tracklist ?? [] as $track) {
                    $bySong[(int) ($track['id'] ?? 0)] ??= $disc;
                }
            }
            return $bySong;
        };
        $singlesBySong = $firstDiscBySong(\App\Models\UserSingle::class);
        $albumsBySong = $firstDiscBySong(\App\Models\UserAlbum::class);
        // 管理画面で収録シングル・アルバムを手動指定した曲は、それを優先する（曲のページと同じ）
        $singlesById = \App\Models\UserSingle::where('user_artist_id', $artistId)->get()->keyBy('id');
        $albumsById = \App\Models\UserAlbum::where('user_artist_id', $artistId)->get()->keyBy('id');
        foreach ($songs as $song) {
            if ($song->single_id && isset($singlesById[$song->single_id])) {
                $singlesBySong[$song->id] = $singlesById[$song->single_id];
            }
            if ($song->album_id && isset($albumsById[$song->album_id])) {
                $albumsBySong[$song->id] = $albumsById[$song->album_id];
            }
        }

        return view('mypage.user_songs.index', compact('artist', 'songs', 'singlesBySong', 'albumsBySong'));
    }

    public function show(Request $request, $id)
    {
        $song = UserSong::findOrFail($id);
        abort_unless($song->artist?->isVisibleTo(), 404);
        $tourSetlists = $song->performedTourSetlists();
        $tours = $tourSetlists->pluck('concert')->filter()->unique('id')->values();

        // このページは認証必須（mypage配下）なので常にログイン中。「Live Performances」
        // （この曲が演奏された全ライブ）と「My Live Attendances」（自分の参加記録）を
        // 常に2タブ構成で出す。
        // ほかの人のプロフィール（stats）から ?user= で来たときは、その人の参加記録で出す（Database の曲のページと同じ）
        $statsUser = Auth::guard('external')->user();
        $viewedUser = null;
        if ($request->query('user') && (int) $request->query('user') !== (int) $statsUser->id) {
            $statsUser = $viewedUser = \App\Models\ExternalUser::findOrFail((int) $request->query('user'));
        }
        // 2つ目のタブの見出しは、その人のユーザー名（名前が無ければ My）
        $secondTabLabel = filled($statsUser->name) ? $statsUser->name . "'s Live Attendances" : 'My Live Attendances';
        $userParam = $viewedUser ? ['user' => $viewedUser->id] : [];
        $secondTabSetlists = $song->myAttendedTours($tourSetlists, $statsUser);

        // Previous/Nextで選んだタブをキープしたまま移動できるよう、?tab=mine をURLで引き継ぐ
        $secondTab = $request->query('tab') === 'mine' ? 'mine' : 'performances';

        // Analyze のタブ：Database の曲のページと同じ（そのアーティストに登録されたライブで数える）。聴いた記録は2つ目のタブと同じ人
        $songStats = (new \App\Support\ArtistTopics((int) $song->user_artist_id, true))->songStats((int) $song->id);
        $songListens = $songStats ? \App\Support\ArtistTopics::songListens((int) $song->id, \App\Support\ArtistTopics::heardFromAttendances(
            $statsUser->attendances()->with('userSetlist.concert')->whereHas('userSetlist.concert', fn ($q) => $q->where('user_artist_id', $song->user_artist_id))->get(), true)) : null;
        $listensLabel = filled($statsUser->name) ? $statsUser->name . "'s Listens" : 'My Listens';
        if ($songStats && $request->query('tab') === 'analyze') {
            $secondTab = 'analyze';
        }
        // Analyze の Stamp：Database の曲のページと同じ（2つ目のタブと同じ人のスタンプ帳）
        [$songStamp, $songStampLists] = $songStats ? \App\Support\SongStamp::forUser($statsUser, 'user', (int) $song->user_artist_id, (int) $song->id) : [null, []];

        // Live Performancesタブ用：アーティスト内のsort_order順位・前後の曲
        $previous = UserSong::where('user_artist_id', $song->user_artist_id)
            ->where('sort_order', '<', $song->sort_order)
            ->orderBy('sort_order', 'desc')
            ->first();
        $next = UserSong::where('user_artist_id', $song->user_artist_id)
            ->where('sort_order', '>', $song->sort_order)
            ->orderBy('sort_order')
            ->first();
        $songNumber = UserSong::where('user_artist_id', $song->user_artist_id)
            ->where('sort_order', '<=', $song->sort_order)
            ->count();

        // My Live Attendancesタブ用：自分の参加記録内での初めて聴いた順・前後の曲
        $firstSeenOrder = UserSong::firstSeenOrderFor($statsUser, $song->user_artist_id);
        $songNumberMine = $firstSeenOrder[$song->id] ?? null;
        $orderedSongIds = array_keys($firstSeenOrder);
        $currentIndex = array_search($song->id, $orderedSongIds, true);
        $previousSongIdMine = $currentIndex !== false && $currentIndex > 0 ? $orderedSongIds[$currentIndex - 1] : null;
        $nextSongIdMine = $currentIndex !== false && $currentIndex < count($orderedSongIds) - 1 ? $orderedSongIds[$currentIndex + 1] : null;
        $previousMine = $previousSongIdMine ? UserSong::find($previousSongIdMine) : null;
        $nextMine = $nextSongIdMine ? UserSong::find($nextSongIdMine) : null;

        // 表記ごとの絞り込み（All / 表記1 / 表記2）。公式の楽曲ページと同じく、別表記（alternative_title）で
        // 演奏されたことがある曲だけ出す。一覧の行ごとに、その公演で使われた表記を持たせる
        $isThisSong = fn ($songId) => is_numeric($songId) && (int) $songId === (int) $song->id;
        $titlesIn = fn (UserSetlist $setlist) => \App\Support\PerformanceTitles::in(
            array_merge($setlist->setlist ?? [], $setlist->encore ?? []), $isThisSong, $song->title
        );
        $tourTitles = [];
        // 表記のボタンは公式と同じく古い順（ライブの開始日、同じライブの中はパターンの順）
        foreach ($tourSetlists->sortBy(fn (UserSetlist $setlist) => [(string) ($setlist->concert->date1 ?? ''), (int) $setlist->order_no]) as $setlist) {
            $tourTitles[$setlist->user_concert_id] = array_values(array_unique(array_merge($tourTitles[$setlist->user_concert_id] ?? [], $titlesIn($setlist))));
        }
        // ツアーの全パターンではやっていない曲は、やったパターンの名前をツアー名の下に出す
        $partialPatterns = \App\Support\PartialPatterns::of(collect($tourSetlists));
        $onlyPatterns = \App\Support\PartialPatterns::onlyOne(collect($tourSetlists));
        $secondTabTitles = [];
        $myAttendances = $statsUser->attendances()
            ->whereIn('user_setlist_id', $tourSetlists->pluck('id'))->with('userSetlist.concert')->get();
        // 2つ目のタブは、その人の参加記録を1公演1行で（日付・会場は参加記録のもの。新しい順）
        $secondTabAttendances = $myAttendances->filter(fn ($attendance) => $attendance->userSetlist?->concert)
            ->sortByDesc(fn ($attendance) => $attendance->attended_date?->format('Y-m-d') . sprintf('%010d', $attendance->id))->values();
        foreach ($myAttendances as $attendance) {
            $concertId = $attendance->userSetlist->user_concert_id;
            $secondTabTitles[$concertId] = array_values(array_unique(array_merge($secondTabTitles[$concertId] ?? [], $titlesIn($attendance->userSetlist))));
        }
        $performanceTitles = \App\Support\PerformanceTitles::options($song->title, ...array_values($tourTitles), ...array_values($secondTabTitles));
        // セットリストやスタンプから ?title= で来た場合は、その表記を選んだ状態で開く
        $initialTitle = \App\Support\PerformanceTitles::pick($performanceTitles, $request->query('title'));

        return view('mypage.user_songs.show', compact(
            'song', 'tours', 'previous', 'next', 'songNumber', 'secondTab', 'secondTabSetlists',
            'songNumberMine', 'previousMine', 'nextMine', 'tourTitles', 'secondTabTitles', 'performanceTitles', 'initialTitle', 'partialPatterns', 'onlyPatterns', 'secondTabLabel', 'userParam', 'secondTabAttendances', 'viewedUser', 'songStats', 'songListens', 'listensLabel', 'songStamp', 'songStampLists'
        ));
    }
}
