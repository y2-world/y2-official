<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ArtistController;
use App\Http\Controllers\YearController;
use App\Http\Controllers\DbSongController;
use App\Http\Controllers\DbSingleController;
use App\Http\Controllers\DbAlbumController;
use App\Http\Controllers\DbConcertController;
use App\Http\Controllers\BioController;
use App\Http\Controllers\DatabaseController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OfficialNewsController;
use App\Http\Controllers\LyricController;
use App\Http\Controllers\ExternalAuthController;
use App\Http\Controllers\MyPageController;
use App\Http\Controllers\MyPageHubController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\MyPageStatsController;
use App\Http\Controllers\ManageController;
use App\Http\Controllers\TimelineController;
use App\Http\Controllers\UserArtistController;
use App\Http\Controllers\UserConcertController;
use App\Http\Controllers\UserSongController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Yuki's Setlists の公演のカバー写真（Yuki 本人だけ。投稿の写真と共用）
// ページを開いたときにブラウザが測った時間（layouts.app の script から送る）
Route::post('page-timings', [App\Http\Controllers\PageTimingController::class, 'store'])->middleware('throttle:120,1')->name('page_timings.store');
Route::post('setlists/{id}/cover', [App\Http\Controllers\SlSetlistController::class, 'updateCover'])->middleware('auth:external')->name('setlists.cover')->whereNumber('id');
Route::resource('setlists', 'SlSetlistController');
Route::resource('venue', 'VenueController');
Route::get('setlists/songs/{id}', [App\Http\Controllers\SlSongController::class, 'show']);
// Route::resource('songs', 'SongController');
// Route::resource('singles', 'SingleController');
Route::prefix('setlists')->group(function () {
    Route::get('artists', [ArtistController::class, 'index']);
    Route::get('artists/{id}', [ArtistController::class, 'show']);
    // 他のアーティスト関連のルートもここに追加する

    Route::get('years', [YearController::class, 'index']);
    Route::get('years/{year}', [YearController::class, 'show']);
    // Yuki の1年の Recap（年のページの Stats のアイコンから）
    Route::get('years/{year}/recap', [\App\Http\Controllers\RecapController::class, 'yuki'])->name('recap.yuki')->whereNumber('year');
    // 他の年関連のルートもここに追加する
});
Route::prefix('database')->group(function () {
    // アーティスト選択トップ
    Route::get('/', [DatabaseController::class, 'index']);

    // アーティスト別DB（新URL構造）
    Route::prefix('artists/{artistId}')->group(function () {
        Route::get('/', [DatabaseController::class, 'show'])->name('database.artist');
        Route::get('songs', [DbSongController::class, 'index'])->name('database.songs');
        // 登録していない曲（セットリストに名前だけで入っている曲）：その曲を演奏したライブの一覧（?title=曲名）
        Route::get('song', [DbSongController::class, 'textSong'])->name('database.text_song');
        Route::get('singles', [DbSingleController::class, 'index'])->name('database.singles');
        Route::get('albums', [DbAlbumController::class, 'index'])->name('database.albums');
        Route::get('live', [DbConcertController::class, 'index'])->name('database.live');
        Route::get('venues', [DbConcertController::class, 'venues'])->name('database.venues');
        Route::get('biography', [BioController::class, 'index'])->name('database.biography');
        Route::get('biography/{year}', [BioController::class, 'show'])->name('database.biography.year');
    });

    // 全アーティストの会場
    Route::get('venues', [DbConcertController::class, 'allVenues'])->name('database.all_venues');

    // 個別詳細ページ（アーティスト問わず同一URL）
    Route::get('songs/{id}', [DbSongController::class, 'show'])->name('songs.show');
    Route::get('singles/{id}', [DbSingleController::class, 'show'])->name('singles.show');
    Route::get('albums/{id}', [DbAlbumController::class, 'show'])->name('albums.show');
    Route::get('live/{id}', [DbConcertController::class, 'show'])->name('live.show');
    // イベント全体のページ（出演者を日付・会場ごとに）
    Route::get('events/{id}', [DbConcertController::class, 'event'])->name('database.event');
    // 年号だけ違うライブのシリーズ（id はシリーズのどれかのライブ。LiveSeries）
    Route::get('series/{id}', [DbConcertController::class, 'series'])->name('database.series')->whereNumber('id');
    Route::get('series/{id}/stats', [DbConcertController::class, 'seriesStats'])->name('database.series.stats')->whereNumber('id');

    // 旧URL → Mr.Children のアーティストIDへリダイレクト（後方互換）
    Route::get('songs', function () {
        $id = \App\Models\Artist::where('name', 'Mr.Children')->value('id');
        return redirect("/database/artists/{$id}/songs");
    });
    Route::get('singles', function () {
        $id = \App\Models\Artist::where('name', 'Mr.Children')->value('id');
        return redirect("/database/artists/{$id}/singles");
    });
    Route::get('albums', function () {
        $id = \App\Models\Artist::where('name', 'Mr.Children')->value('id');
        return redirect("/database/artists/{$id}/albums");
    })->name('albums.index');
    Route::get('live', function () {
        $id = \App\Models\Artist::where('name', 'Mr.Children')->value('id');
        return redirect("/database/artists/{$id}/live");
    });
    Route::get('years/{year}', function ($year) {
        $id = \App\Models\Artist::where('name', 'Mr.Children')->value('id');
        return redirect("/database/artists/{$id}/biography/{$year}");
    });
});


// Route::resource('tours', 'TourController');
// Route::resource('find', 'FindController');
// Route::resource('search', 'SearchController');
// Route::resource('apbankfes', 'ApbankController');
// Route::resource('events', 'EventController');
// Route::resource('live', 'LiveController');
// Route::resource('news', 'NewsController');
Route::resource('profile', 'ProfileController');
Route::resource('music', 'OfficialReleaseController');
// Route::resource('single', 'DiscoSingleController');
// Route::resource('album', 'DiscoAlbumController');
// Route::resource('radio', 'RadioController');
// Route::resource('lyrics', 'LyricController');
Route::resource('/', 'HomeController');
// Route::resource('/home', 'HomeController');
Route::get('/find', [DbSongController::class, 'search']);
Route::get('/find-setlist-song', [App\Http\Controllers\SlSongController::class, 'search']);

// routes/web.php
Route::get('/top/news', [HomeController::class, 'getAllNews'])->name('news.all');
Route::get('/top/music', [HomeController::class, 'getAllMusic'])->name('music.all');
Route::get('/news/{id}', [OfficialNewsController::class, 'show'])->name('news.show');
Route::get('/lyrics/{id}', [LyricController::class, 'show'])->name('lyric.show');

// Statistics routes
Route::get('/stats', [App\Http\Controllers\StatsController::class, 'index'])->name('stats.index');
Route::get('/stats/map', [App\Http\Controllers\StatsController::class, 'map'])->name('stats.map');
// Recap & Playback：Recap（年ごと）と Playback（アーティストごと）のカードの一覧（Playback の通知から）
Route::get('/stats/recap-playback', [App\Http\Controllers\StatsController::class, 'recapPlayback'])->name('stats.recapPlayback');
Route::get('/stats/artist/{id}', [App\Http\Controllers\StatsController::class, 'getArtistTopSongs'])->name('stats.artist');
Route::get('/stats/artist/{id}/playback', [App\Http\Controllers\StatsController::class, 'playback'])->name('stats.playback')->whereNumber('id');
Route::get('/stats/artist/{id}/stamps', [App\Http\Controllers\StatsController::class, 'getStampBook'])->name('stats.stamps');

// My Page routes (external/fan user accounts, separate from admin users)
Route::prefix('mypage')->name('mypage.')->group(function () {
    Route::middleware('guest:external')->group(function () {
        Route::get('register', [ExternalAuthController::class, 'showRegister'])->name('register');
        Route::post('register', [ExternalAuthController::class, 'register']);
        Route::get('login', [ExternalAuthController::class, 'showLogin'])->name('login');
        Route::post('login', [ExternalAuthController::class, 'login']);
    });

    Route::middleware('auth:external')->group(function () {
        Route::post('logout', [ExternalAuthController::class, 'logout'])->name('logout');

        Route::get('/', [MyPageHubController::class, 'index'])->name('index');
        // お知らせの箱：都道府県が未設定の会場の都道府県を選ぶ
        Route::post('venue-prefecture', [MyPageHubController::class, 'setVenuePrefecture'])->name('venue_prefecture');
        Route::get('notices', [MyPageHubController::class, 'notices'])->name('notices');
        Route::get('notices/count', [MyPageHubController::class, 'noticeCount'])->name('notices.count');
        Route::post('notices/dismiss', [MyPageHubController::class, 'dismissNotice'])->name('notices.dismiss');
        Route::post('notices/read', [MyPageHubController::class, 'readNotice'])->name('notices.read');
        Route::post('notices/seen', [MyPageHubController::class, 'seeNotices'])->name('notices.seen');
        Route::post('push/subscribe', [MyPageHubController::class, 'pushSubscribe'])->name('push.subscribe');
        Route::post('push/unsubscribe', [MyPageHubController::class, 'pushUnsubscribe'])->name('push.unsubscribe');
        Route::get('stats', [MyPageController::class, 'index'])->name('stats');
        // ユーザーのプロフィール（アイコン・名前・自己紹介文・Stats へのリンク・最近の参加記録・最近のコメント）
        Route::get('users/{user}', [MyPageController::class, 'profile'])->name('users.show')->whereNumber('user');
        Route::get('users/{user}/stats', [MyPageController::class, 'show'])->name('users.stats');
        Route::get('stats/map', [MyPageController::class, 'map'])->name('stats.map');
        // Recap & Playback（本人。Playback の通知から）
        Route::get('stats/recap-playback', [MyPageController::class, 'recapPlayback'])->name('stats.recapPlayback');
        Route::get('users/{user}/stats/map', [MyPageController::class, 'showMap'])->name('users.stats.map');
        // 自分の1年の Recap（年の最後の通知から）
        Route::get('recap/{year}', [\App\Http\Controllers\RecapController::class, 'mine'])->name('recap')->whereNumber('year');
        Route::get('users/{user}/recap/{year}', [\App\Http\Controllers\RecapController::class, 'user'])->name('users.recap')->whereNumber('year');
        // Venue Map のパネルのチェック（ライブ以外で行った場所）
        Route::post('stats/map/visited', [MyPageController::class, 'toggleVisitedPlace'])->name('stats.map.visited');

        // ユーザー登録アーティストの「データベース」的な閲覧ページ（公式のdatabase.live/live.show相当）。
        // 誰が登録したかに関わらず全ツアーが並ぶ、認可制限のない一覧・詳細。
        Route::get('artists', [UserArtistController::class, 'index'])->name('user_artists.index');
        Route::get('artists/{artistId}', [UserArtistController::class, 'show'])->name('user_artists.show')->whereNumber('artistId');
        Route::get('artists/{artistId}/live', [UserConcertController::class, 'index'])->name('user_artists.live');
        Route::get('artists/{artistId}/songs', [UserSongController::class, 'index'])->name('user_artists.songs');
        Route::get('artists/{artistId}/stats', [UserArtistController::class, 'stats'])->name('user_artists.stats');
        Route::get('artists/{artistId}/biography/{year}', [UserArtistController::class, 'biography'])->name('user_artists.biography.year')->whereNumber(['artistId', 'year']);
        Route::get('live/{id}', [UserConcertController::class, 'show'])->name('user_concerts.show');
        Route::get('songs/{id}', [UserSongController::class, 'show'])->name('user_songs.show');
        // ユーザーのアーティストのシングル・アルバム
        Route::get('artists/{artistId}/singles', [\App\Http\Controllers\UserDiscController::class, 'index'])->name('user_artists.singles')->defaults('kind', 'singles');
        Route::get('artists/{artistId}/albums', [\App\Http\Controllers\UserDiscController::class, 'index'])->name('user_artists.albums')->defaults('kind', 'albums');
        Route::get('singles/{id}', [\App\Http\Controllers\UserDiscController::class, 'show'])->name('user_singles.show')->defaults('kind', 'singles');
        Route::get('albums/{id}', [\App\Http\Controllers\UserDiscController::class, 'show'])->name('user_albums.show')->defaults('kind', 'albums');

        Route::prefix('timeline')->name('timeline.')->group(function () {
            Route::get('/', [TimelineController::class, 'index'])->name('index');
            Route::post('{attendance}', [TimelineController::class, 'update'])->name('update');
            Route::post('{attendance}/comments', [TimelineController::class, 'storeComment'])->name('comments.store');
            Route::put('comments/{comment}', [TimelineController::class, 'updateComment'])->name('comments.update');
            Route::delete('comments/{comment}', [TimelineController::class, 'destroyComment'])->name('comments.destroy');
        });

        Route::prefix('attendances')->name('attendances.')->group(function () {
            // アーティスト/ツアーIDは "official-{id}" / "user-{id}" / "new" のいずれか
            Route::get('/', [AttendanceController::class, 'index'])->name('index');
            Route::get('create', [AttendanceController::class, 'create'])->name('create');
            Route::post('create/artists', [AttendanceController::class, 'newArtist'])->name('artists.new');
            Route::get('create/artists/{artistId}/tours', [AttendanceController::class, 'tours'])->name('tours')->where('artistId', '(official|user)-[0-9]+|new');
            Route::post('create/artists/{artistId}/tours', [AttendanceController::class, 'newTour'])->name('tours.new')->where('artistId', '(official|user)-[0-9]+|new');
            Route::get('create/tours/{tourId}/setlists', [AttendanceController::class, 'setlists'])->name('setlists')->where('tourId', '(official|user)-[0-9]+');
            Route::post('create/tours/{tourId}/setlists/new-pattern', [AttendanceController::class, 'newSetlistPattern'])->name('setlists.new_pattern')->where('tourId', '(official|user)-[0-9]+');
            Route::get('create/artists/{artistId}/tours/{tourId}/setlist', [AttendanceController::class, 'setlistCreate'])->name('setlist_create')->where(['artistId' => '(official|user)-[0-9]+|new', 'tourId' => '(official|user)-[0-9]+|new']);
            Route::post('create/artists/{artistId}/tours/{tourId}/setlist', [AttendanceController::class, 'setlistConfirm'])->name('setlist_create.confirm')->where(['artistId' => '(official|user)-[0-9]+|new', 'tourId' => '(official|user)-[0-9]+|new']);
            Route::post('create/artists/{artistId}/tours/{tourId}/confirm', [AttendanceController::class, 'setlistStore'])->name('setlist_create.store')->where(['artistId' => '(official|user)-[0-9]+|new', 'tourId' => '(official|user)-[0-9]+|new']);
            Route::get('create/setlists/{setlistId}/daily', [AttendanceController::class, 'dailySongs'])->name('daily_songs')->where('setlistId', '(official|user)-[0-9]+');
            Route::post('create/setlists/{setlistId}/daily', [AttendanceController::class, 'dailySongsConfirm'])->name('daily_songs.confirm')->where('setlistId', '(official|user)-[0-9]+');
            Route::get('create/setlists/{setlistId}', [AttendanceController::class, 'form'])->name('form')->where('setlistId', '(official|user)-[0-9]+');
            // 参加予定（セットリストパターンを選ばずに、参加日・会場だけ登録する）
            Route::get('create/tours/{tourId}/planned', [AttendanceController::class, 'plannedForm'])->name('planned')->where('tourId', '(official|user)-[0-9]+');
            // Database にライブが無い公演（Yuki 本人）：Yuki's Setlists の公演のまま投稿する（フェスは出演者ごと）
            Route::get('create/yuki-setlists/{slSetlistId}/artists/{artistId}', [AttendanceController::class, 'slForm'])->name('sl_form')->where(['slSetlistId' => '[0-9]+', 'artistId' => '[0-9]+']);
            Route::post('create/yuki-setlists', [AttendanceController::class, 'slStore'])->name('sl_store');
            Route::post('/', [AttendanceController::class, 'store'])->name('store');
            // 参加予定の記録にセットリスト（パターン）を付ける
            Route::get('{attendance}/add-setlist', [AttendanceController::class, 'addSetlist'])->name('add_setlist');
            Route::get('{attendance}/edit', [AttendanceController::class, 'edit'])->name('edit');
            Route::put('{attendance}', [AttendanceController::class, 'update'])->name('update');
            Route::delete('{attendance}', [AttendanceController::class, 'destroy'])->name('destroy');
            Route::get('{attendance}', [AttendanceController::class, 'show'])->name('show');
        });

        Route::get('stamp-books', [MyPageStatsController::class, 'index'])->name('stamps.index');
        Route::get('stats/artist/{artistId}', [MyPageStatsController::class, 'artist'])->name('stats.artist');
        Route::get('stats/artist/{artistId}/playback', [MyPageStatsController::class, 'playback'])->name('stats.playback');
        Route::get('stats/artist/{artistId}/stamps', [MyPageStatsController::class, 'stamps'])->name('stats.stamps');
        Route::post('stats/artist/{artistId}/stamps/colors', [MyPageStatsController::class, 'saveStampColors'])->name('stats.stamps.colors')->where('artistId', '(official|user)-[0-9]+');
        Route::post('stats/artist/{artistId}/stamps/mark', [MyPageStatsController::class, 'saveStampMark'])->name('stats.stamps.mark')->where('artistId', '(official|user)-[0-9]+');

        // Manage My Artists & Setlists（/mypage/manage）は一旦廃止（2026-10-25）。マイページのデータは管理画面（/admin）で直す。
        // ManageController・ManageDiscController と mypage/manage の画面は残してある

        Route::get('settings', [ExternalAuthController::class, 'showSettings'])->name('settings');
        // 設定は項目ごとのページ（設定のページは項目の一覧）
        Route::get('settings/{section}', [ExternalAuthController::class, 'showSettings'])->whereIn('section', ['profile', 'notifications', 'password'])->name('settings.section');
        Route::put('settings/profile', [ExternalAuthController::class, 'updateProfile'])->name('settings.profile');
        Route::put('settings/password', [ExternalAuthController::class, 'updatePassword'])->name('settings.password');
        Route::put('settings/notifications', [ExternalAuthController::class, 'updateNotifications'])->name('settings.notifications');
    });
});
