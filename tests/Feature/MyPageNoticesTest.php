<?php

namespace Tests\Feature;

use App\Models\ExternalUser;
use App\Models\ExternalUserAttendance;
use App\Models\MyPageNoticeRead;
use App\Models\SlSetlist;
use App\Models\VisitedPlace;
use App\Support\ArtistTopics;
use App\Support\MyPageNotices;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

// マイページのお知らせ（右上のベル）と、地図の足あと。ローカルの本物の DB で確かめる（DatabaseTransactions で元に戻す。RefreshDatabase は使わない）
class MyPageNoticesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetNoticeCache();
    }

    private function resetNoticeCache(): void
    {
        (new \ReflectionProperty(MyPageNotices::class, 'cache'))->setValue(null, []);
    }

    private function yuki(): ExternalUser
    {
        return ExternalUser::where('is_yuki', true)->firstOrFail();
    }

    // 1. Complete：アルバムの最後の1曲をこの公演で聴いたら、そのアルバムが出る。前にそろっていたものは出ない
    public function test_completed_by_album(): void
    {
        $album = \App\Models\DbAlbum::where('artist_id', 1)->where(fn ($q) => $q->whereNull('best')->orWhere('best', 0))
            ->where(fn ($q) => $q->whereNull('special')->orWhere('special', 0))->where(fn ($q) => $q->whereNull('mini')->orWhere('mini', 0))
            ->get()->first(fn ($a) => count(array_filter($a->tracklist ?? [], fn ($t) => is_numeric($t['id'] ?? null))) >= 3);
        $this->assertNotNull($album, 'テストに使うアルバムが無い');
        $ids = array_values(array_unique(array_map(fn ($t) => (int) $t['id'], array_filter($album->tracklist, fn ($t) => is_numeric($t['id'] ?? null)))));
        $topics = new ArtistTopics(1);
        $last = array_pop($ids);
        $heard = [
            ['date' => '2020-01-01', 'song_ids' => $ids],
            ['date' => '2021-01-01', 'song_ids' => [$last]],
        ];
        $this->assertContains($album->title, $topics->completedBy($heard[1], $heard));
        // そろったあとの公演では出ない
        $heard[] = ['date' => '2022-01-01', 'song_ids' => [$last]];
        $this->assertNotContains($album->title, $topics->completedBy($heard[2], $heard));
        // 最後の曲が無ければ出ない
        $this->assertNotContains($album->title, $topics->completedBy($heard[0], [$heard[0]]));
    }

    // 2. スタンプ帳のコンプリート：そのアーティストの最後の1曲をこの公演で聴いたら「スタンプ帳」が出る
    public function test_completed_by_stamp_book(): void
    {
        $artistId = \App\Models\DbSong::selectRaw('artist_id')->groupBy('artist_id')->havingRaw('count(*) >= 2')->orderByRaw('count(*)')->value('artist_id');
        $ids = \App\Models\DbSong::where('artist_id', $artistId)->pluck('id')->all();
        $last = array_pop($ids);
        $heard = [['date' => '2020-01-01', 'song_ids' => $ids], ['date' => '2021-01-01', 'song_ids' => [$last]]];
        $topics = new ArtistTopics($artistId);
        $this->assertContains('スタンプ帳', $topics->completedBy($heard[1], $heard));
        $this->assertNotContains('スタンプ帳', $topics->completedBy($heard[0], $heard));
    }

    // 2b. Themes（自分で付けた色）とベスト盤などのアルバムも、そろったら出る（キーはスタンプ帳の絞り込みの値）
    public function test_completed_by_theme_and_any_album(): void
    {
        $user = ExternalUser::where('is_yuki', false)->firstOrFail();
        $songIds = \App\Models\DbSong::where('artist_id', 1)->orderBy('id')->limit(3)->pluck('id')->all();
        $this->assertCount(3, $songIds);
        $color = \App\Models\StampColor::create(['external_user_id' => $user->id, 'color' => '#123456', 'label' => 'テストのテーマ', 'sort_order' => 99]);
        foreach ($songIds as $id) {
            \App\Models\StampMark::create(['external_user_id' => $user->id, 'artist_ref' => 'official-1', 'song_id' => $id, 'stamp_color_id' => $color->id]);
        }
        $topics = new ArtistTopics(1);
        $heard = [['date' => '2020-01-01', 'song_ids' => array_slice($songIds, 0, 2)], ['date' => '2021-01-01', 'song_ids' => [$songIds[2]]]];
        $done = $topics->completedBy($heard[1], $heard, $user->id);
        $this->assertSame('テストのテーマ', $done['color:' . $color->id] ?? null);
        // 人を渡さなければ Themes は数えない。前の公演ではそろっていない
        $this->assertArrayNotHasKey('color:' . $color->id, $topics->completedBy($heard[1], $heard));
        $this->assertArrayNotHasKey('color:' . $color->id, $topics->completedBy($heard[0], $heard, $user->id));

        // ベスト盤・企画盤・ミニアルバムも数える
        $album = \App\Models\DbAlbum::where('artist_id', 1)->where(fn ($q) => $q->where('best', 1)->orWhere('special', 1)->orWhere('mini', 1))
            ->get()->first(fn ($a) => count(array_filter($a->tracklist ?? [], fn ($t) => is_numeric($t['id'] ?? null))) >= 2);
        if ($album) {
            $ids = array_values(array_unique(array_map(fn ($t) => (int) $t['id'], array_filter($album->tracklist, fn ($t) => is_numeric($t['id'] ?? null)))));
            $last = array_pop($ids);
            $heard = [['date' => '2020-01-01', 'song_ids' => $ids], ['date' => '2021-01-01', 'song_ids' => [$last]]];
            $this->assertSame($album->title, $topics->completedBy($heard[1], $heard)['album-' . $album->id] ?? null);
        }
    }

    // 3. Yuki：Yuki's Setlists にセトリを登録した公演が出て（First Listens の曲数）、そのセットリストのページを開くと消える
    public function test_yuki_live_event_from_sl_setlist(): void
    {
        $yuki = $this->yuki();
        $controller = app(\App\Http\Controllers\SlSetlistController::class);
        $first = fn ($s) => collect($controller->liveStats($s))->sum(fn ($e) => count(array_filter($e['stats']['firstHeard'] ?? [], fn ($song) => empty($song['new']))));
        $setlist = SlSetlist::where('date', '<=', now()->toDateString())->orderByDesc('date')->limit(40)->get()->first(fn ($s) => $first($s) > 0);
        $this->assertNotNull($setlist, 'First Listens のある公演が無い');
        // セトリを登録した（直した）ことにする（キャッシュのキーが前の実行と重ならないよう、時刻をずらす）
        SlSetlist::whereKey($setlist->id)->update(['created_at' => now()->subSeconds(random_int(1, 50)), 'updated_at' => now()->subSeconds(random_int(1, 50))]);
        // ブラウザで前に開いていると印（× の印・読んだ read:・ベルを開いた seen:）があるので、消してから（テストの中だけ。終わると戻る）
        $key = 'live:sl:' . $setlist->id;
        MyPageNoticeRead::where('external_user_id', $yuki->id)->whereIn('key', [$key, 'read:' . $key, 'seen:' . $key])->delete();
        // ベルの一覧は通知を送った記録から出すので、送ったことにする
        MyPageNoticeRead::mark($yuki->id, 'sent:' . $key);

        $row = collect(MyPageNotices::liveEvents($yuki->fresh()))->firstWhere('key', 'live:sl:' . $setlist->id);
        $this->assertNotNull($row, 'Yuki の公演のお知らせが出ない');
        $this->assertSame($first($setlist), $row['first']);
        $this->assertSame(route('setlists.show', $setlist->id), $row['url']);

        // ベルとヘッダーの点
        $hub = $this->actingAs($yuki, 'external')->get('/mypage')->assertOk()->getContent();
        $this->assertStringContainsString('初めて生で聴いた曲が <b>' . $row['first'] . '曲</b>', $hub);
        $this->assertSame($row['first'], count($row['songs']));
        $this->assertStringContainsString(e($row['songs'][0]), $hub);
        // ヘッダーの件数は、ページを出してから読み込む（/mypage/notices/count）
        $this->assertGreaterThan(0, $this->actingAs($yuki, 'external')->getJson('/mypage/notices/count')->assertOk()->json('mypage'));

        // ページを開いても消えない。× で消える
        $this->actingAs($yuki, 'external')->get('/setlists/' . $setlist->id)->assertOk();
        $this->resetNoticeCache();
        $this->assertNotNull(collect(MyPageNotices::liveEvents($yuki->fresh()))->firstWhere('key', 'live:sl:' . $setlist->id));
        $this->actingAs($yuki, 'external')->postJson('/mypage/notices/dismiss', ['key' => 'live:sl:' . $setlist->id])->assertOk();
        $this->resetNoticeCache();
        $row = collect(MyPageNotices::liveEvents($yuki->fresh()))->firstWhere('key', 'live:sl:' . $setlist->id);
        $this->assertTrue(!$row || !$row['first'], '× で消した First Listens が出ている');
    }

    // 4. Yuki 以外：マイページの参加記録（セトリを登録したとき）。開いても消えず、× で消える。30日より前の登録は出ない
    public function test_user_live_event_from_attendance(): void
    {
        $controller = app(\App\Http\Controllers\AttendanceController::class);
        $attendance = ExternalUserAttendance::withSetlist()->whereHas('externalUser', fn ($q) => $q->where('is_yuki', false))
            ->orderByDesc('attended_date')->limit(60)->get()->first(fn ($a) => count(array_filter($controller->liveStatsFor($a)[0]['firstHeard'] ?? [], fn ($song) => empty($song['new']))) > 0);
        $this->assertNotNull($attendance, 'First Listens のある参加記録が無い');
        $user = $attendance->externalUser;
        ExternalUserAttendance::whereKey($attendance->id)->update(['created_at' => now()->subSeconds(random_int(1, 50)), 'updated_at' => now()->subSeconds(random_int(1, 50))]);

        $row = collect(MyPageNotices::liveEvents($user->fresh()))->firstWhere('key', 'live:' . $attendance->id);
        $this->assertNotNull($row, '参加記録のお知らせが出ない');
        $this->assertGreaterThan(0, $row['first']);

        $other = ExternalUser::where('id', '!=', $user->id)->where('is_yuki', false)->first();
        if ($other) {
            $this->actingAs($other, 'external')->get('/mypage/attendances/' . $attendance->id);
            $this->resetNoticeCache();
            $this->assertNotNull(collect(MyPageNotices::liveEvents($user->fresh()))->firstWhere('key', 'live:' . $attendance->id));
        }
        $this->actingAs($user, 'external')->get('/mypage/attendances/' . $attendance->id)->assertOk();
        $this->resetNoticeCache();
        $this->assertNotNull(collect(MyPageNotices::liveEvents($user->fresh()))->firstWhere('key', 'live:' . $attendance->id));
        $this->actingAs($user, 'external')->postJson('/mypage/notices/dismiss', ['key' => 'live:' . $attendance->id])->assertOk();
        $this->resetNoticeCache();
        $row = collect(MyPageNotices::liveEvents($user->fresh()))->firstWhere('key', 'live:' . $attendance->id);
        $this->assertTrue(!$row || !$row['first'], '× で消した First Listens が出ている');

        // 通知は履歴なので、古い登録でも期限で消えない（× を消すとまた出る）
        MyPageNoticeRead::where('external_user_id', $user->id)->delete();
        ExternalUserAttendance::whereKey($attendance->id)->update(['created_at' => now()->subDays(60), 'updated_at' => now()->subDays(60)]);
        $this->resetNoticeCache();
        $this->assertNotNull(collect(MyPageNotices::liveEvents($user->fresh()))->firstWhere('key', 'live:' . $attendance->id));
    }

    // 4b. ほかの人の投稿：出る。自分の投稿は出ない。投稿や Timeline を開いても消えず、× で消える
    public function test_posts_notice(): void
    {
        $poster = ExternalUser::where('is_yuki', false)->get()->first(fn ($u) => ExternalUserAttendance::where('external_user_id', $u->id)->count() >= 2);
        $me = ExternalUser::where('is_yuki', false)->where('id', '!=', $poster?->id)->first();
        $this->assertNotNull($poster);
        $this->assertNotNull($me);
        $attendances = ExternalUserAttendance::where('external_user_id', $poster->id)->get()->filter(fn ($a) => $a->attendedTour?->artist)->take(2)->values();
        $this->assertCount(2, $attendances);
        ExternalUserAttendance::whereIn('id', $attendances->pluck('id'))->update(['created_at' => now()]);
        $mine = ExternalUserAttendance::where('external_user_id', $me->id)->first();
        $mine?->update(['created_at' => now()]);
        MyPageNoticeRead::where('external_user_id', $me->id)->delete();
        // ベルの一覧は通知を送った記録から出すので、送ったことにする
        foreach ($attendances as $attendance) {
            MyPageNoticeRead::mark($me->id, 'sent:post:' . $attendance->id);
        }

        $ids = collect(MyPageNotices::posts($me))->pluck('id');
        $this->assertTrue($ids->contains($attendances[0]->id) && $ids->contains($attendances[1]->id), 'ほかの人の投稿が出ない');
        if ($mine) {
            $this->assertFalse($ids->contains($mine->id), '自分の投稿が出ている');
        }
        $hub = $this->actingAs($me, 'external')->get('/mypage')->assertOk()->getContent();
        $this->assertStringContainsString('さんが投稿しました', $hub);

        // 投稿や Timeline を開いても消えない
        $this->actingAs($me, 'external')->get('/mypage/attendances/' . $attendances[0]->id)->assertOk();
        $this->actingAs($me, 'external')->get('/mypage/timeline')->assertOk();
        $ids = collect(MyPageNotices::posts($me))->pluck('id');
        $this->assertTrue($ids->contains($attendances[0]->id) && $ids->contains($attendances[1]->id), '開いただけで消えている');

        // × で消すとその1件だけ消える
        $this->actingAs($me, 'external')->postJson('/mypage/notices/dismiss', ['key' => 'post:' . $attendances[0]->id])->assertOk();
        $ids = collect(MyPageNotices::posts($me))->pluck('id');
        $this->assertFalse($ids->contains($attendances[0]->id));
        $this->assertTrue($ids->contains($attendances[1]->id));
    }

    // 4c. コメント：自分の投稿へのほかの人のコメントが出る。自分のコメントは出ない。投稿を開いても消えず、× で消える
    public function test_comments_notice(): void
    {
        $attendance = ExternalUserAttendance::whereHas('externalUser', fn ($q) => $q->where('is_yuki', false))->get()->first(fn ($a) => $a->attendedTour?->artist);
        $owner = $attendance->externalUser;
        $other = ExternalUser::where('id', '!=', $owner->id)->first();
        MyPageNoticeRead::where('external_user_id', $owner->id)->delete();
        $theirs = \App\Models\TimelineComment::create(['external_user_attendance_id' => $attendance->id, 'external_user_id' => $other->id, 'body' => 'テストのコメント']);
        $mine = \App\Models\TimelineComment::create(['external_user_attendance_id' => $attendance->id, 'external_user_id' => $owner->id, 'body' => '自分のコメント']);
        // ベルの一覧は通知を送った記録から出すので、送ったことにする
        MyPageNoticeRead::mark($owner->id, 'sent:comment:' . $theirs->id);

        $ids = collect(MyPageNotices::comments($owner))->pluck('id');
        $this->assertTrue($ids->contains($theirs->id), 'ほかの人のコメントが出ない');
        $this->assertFalse($ids->contains($mine->id), '自分のコメントが出ている');
        $hub = $this->actingAs($owner, 'external')->get('/mypage')->assertOk()->getContent();
        $this->assertStringContainsString('テストのコメント', $hub);
        $this->assertStringContainsString('さんがコメントしました', $hub);

        // 投稿や Timeline を開いても消えない
        $this->actingAs($owner, 'external')->get('/mypage/attendances/' . $attendance->id)->assertOk();
        $this->actingAs($owner, 'external')->get('/mypage/timeline')->assertOk();
        $this->assertTrue(collect(MyPageNotices::comments($owner))->pluck('id')->contains($theirs->id), '開いただけで消えている');

        // × で消すと出ない（おかしな key は 422）
        $this->actingAs($owner, 'external')->postJson('/mypage/notices/dismiss', ['key' => 'comment:' . $theirs->id])->assertOk();
        $this->assertFalse(collect(MyPageNotices::comments($owner))->pluck('id')->contains($theirs->id));
        $this->actingAs($owner, 'external')->postJson('/mypage/notices/dismiss', ['key' => 'bad key'])->assertStatus(422);
        $this->actingAs($owner, 'external')->postJson('/mypage/notices/dismiss', ['key' => 'venue:abc'])->assertStatus(422);

        // そのあとのコメントはまた出る
        $later = \App\Models\TimelineComment::create(['external_user_attendance_id' => $attendance->id, 'external_user_id' => $other->id, 'body' => 'あとのコメント']);
        $this->assertTrue(collect(MyPageNotices::comments($owner))->pluck('id')->contains($later->id));
    }

    // 5. 都道府県が未設定の会場：自分の会場だけ保存できる。海外は国が要る
    public function test_venue_prefecture_endpoint(): void
    {
        $yuki = $this->yuki();
        $this->actingAs($yuki, 'external')->postJson('/mypage/venue-prefecture', ['venue' => '存在しない会場', 'prefecture' => '13'])->assertStatus(422);
        $this->actingAs($yuki, 'external')->postJson('/mypage/venue-prefecture', ['venue' => 'x', 'prefecture' => '99'])->assertStatus(422);
        $this->actingAs($yuki, 'external')->postJson('/mypage/venue-prefecture', ['venue' => 'x', 'prefecture' => 'overseas'])->assertStatus(422);
        auth('external')->logout();
        $this->postJson('/mypage/venue-prefecture', ['venue' => 'x', 'prefecture' => '13'])->assertStatus(401);
    }

    // 6. 地図の足あと：本人だけ付け外しできる。おかしな場所は 422、ログインなしは 401
    public function test_visited_place_toggle(): void
    {
        $yuki = $this->yuki();
        $this->actingAs($yuki, 'external')->postJson('/mypage/stats/map/visited', ['place' => '47', 'visited' => true])->assertOk();
        $this->assertContains('47', array_map('strval', VisitedPlace::placesOf($yuki->id)));
        $this->actingAs($yuki, 'external')->postJson('/mypage/stats/map/visited', ['place' => '47', 'visited' => false])->assertOk();
        $this->assertNotContains('47', array_map('strval', VisitedPlace::placesOf($yuki->id)));
        $this->actingAs($yuki, 'external')->postJson('/mypage/stats/map/visited', ['place' => 'world:FR', 'visited' => true])->assertOk();
        $this->actingAs($yuki, 'external')->postJson('/mypage/stats/map/visited', ['place' => 'world:XX', 'visited' => true])->assertStatus(422);
        $this->actingAs($yuki, 'external')->postJson('/mypage/stats/map/visited', ['place' => 'overseas', 'visited' => true])->assertStatus(422);
        auth('external')->logout();
        $this->postJson('/mypage/stats/map/visited', ['place' => '47', 'visited' => true])->assertStatus(401);
    }

    // 6b. ブラウザ通知の送り先：本人だけ保存・削除できる。同じブラウザは1行。https 以外・ログインなしは弾く。ほかの人の送り先は消せない
    public function test_push_subscription_endpoints(): void
    {
        [$a, $b] = ExternalUser::orderBy('id')->limit(2)->get()->all();
        $sub = ['endpoint' => 'https://push.example.com/test/' . uniqid(), 'keys' => ['p256dh' => 'p256dh-test', 'auth' => 'auth-test']];
        $this->actingAs($a, 'external')->postJson('/mypage/push/subscribe', $sub)->assertOk();
        $this->actingAs($a, 'external')->postJson('/mypage/push/subscribe', $sub)->assertOk();
        $count = fn () => \App\Models\PushSubscription::where('endpoint_hash', \App\Models\PushSubscription::hashOf($sub['endpoint']))->count();
        $this->assertSame(1, $count());
        $this->actingAs($a, 'external')->postJson('/mypage/push/subscribe', ['endpoint' => 'http://push.example.com/x', 'keys' => ['p256dh' => 'x', 'auth' => 'y']])->assertStatus(422);
        $this->actingAs($a, 'external')->postJson('/mypage/push/subscribe', ['endpoint' => 'https://push.example.com/x'])->assertStatus(422);
        $this->actingAs($b, 'external')->postJson('/mypage/push/unsubscribe', ['endpoint' => $sub['endpoint']])->assertOk();
        $this->assertSame(1, $count());
        $this->actingAs($a, 'external')->postJson('/mypage/push/unsubscribe', ['endpoint' => $sub['endpoint']])->assertOk();
        $this->assertSame(0, $count());
        auth('external')->logout();
        $this->postJson('/mypage/push/subscribe', $sub)->assertStatus(401);
    }

    // 6c. フェスで2人で歌った曲は、First Listens の曲の一覧で1曲にまとめる
    public function test_live_row_dedupes_songs(): void
    {
        foreach (SlSetlist::where('fes', true)->where('date', '<=', now()->toDateString())->orderByDesc('date')->limit(10)->get() as $setlist) {
            $row = MyPageNotices::liveRowForSetlist($setlist);
            $this->assertSame(count(array_unique($row['songs'])), count($row['songs']), 'setlist ' . $setlist->id);
            $this->assertSame($row['first'], count($row['songs']));
        }
    }

    // 6d. 初めて行ったアーティストのライブは First Listens を出さない。Complete は First Listens と別のお知らせ（見た印も別）
    public function test_first_time_artist_and_separate_complete(): void
    {
        $this->assertFalse(MyPageNotices::heardBefore([['date' => '2020-01-01'], ['date' => '2020-01-01']], ['date' => '2020-01-01']));
        $this->assertTrue(MyPageNotices::heardBefore([['date' => '2019-01-01'], ['date' => '2020-01-01']], ['date' => '2020-01-01']));
        $this->assertSame('complete:sl:5', MyPageNotices::completeKey('live:sl:5'));
        $texts = MyPageNotices::livePushTexts(['key' => 'live:9', 'artist' => 'A', 'title' => 'T', 'first' => 2, 'songs' => ['x', 'y'], 'completes' => ['A：スタンプ帳'],
            'url' => '/live', 'completeUrl' => '/stamps']);
        // First Listens は公演のページ、コンプリートはスタンプ帳へ
        $this->assertSame(['/live', '/stamps'], array_column($texts, 3));
        $this->assertCount(2, $texts);
        $this->assertSame(['live:9', 'complete:9'], array_column($texts, 0));
        // コンプリート：見出しは短く、何をコンプリートしたかは本文に（ライブ名なし）
        $this->assertSame(['スタンプコンプリートしました', 'A：スタンプ帳'], [$texts[1][1], $texts[1][2]]);
        // Welcome Back：First Listens と同じ形（見出しに曲数、本文に先頭5曲とライブ）。別のお知らせ
        $songs = array_map(fn ($i) => ['title' => '曲' . $i, 'years' => 20 - $i], range(1, 6));
        $texts = MyPageNotices::livePushTexts(['key' => 'live:sl:9', 'artist' => 'A', 'title' => 'T', 'first' => 0, 'songs' => [], 'completes' => [],
            'welcome' => $songs, 'url' => '/live']);
        $this->assertSame([['welcome:sl:9', '10年以上振りに聴いた曲が6曲ありました', "曲1（19年振り） / 曲2（18年振り） / 曲3（17年振り） / 曲4（16年振り） / 曲5（15年振り） ほか\nA T", '/live']], $texts);
        $yuki = $this->yuki();
        $this->actingAs($yuki, 'external')->postJson('/mypage/notices/dismiss', ['key' => 'welcome:sl:5'])->assertOk();
        $this->actingAs($yuki, 'external')->postJson('/mypage/notices/dismiss', ['key' => 'complete:sl:5'])->assertOk();
    }

    // 7. ページ：地図（足あと込み・ライブだけの数）、ハブのベル、お知らせが無い人
    public function test_pages_render(): void
    {
        $yuki = $this->yuki();
        $map = $this->actingAs($yuki, 'external')->get('/stats/map')->assertOk()->getContent();
        $this->assertStringContainsString('id="venueMapMode"', $map);
        $this->assertStringContainsString('<span>/ 196</span>', $map);
        $this->assertStringNotContainsString('Venue Map', $map);
        $this->actingAs($yuki, 'external')->get('/mypage')->assertOk()->assertSee('id="hubNoticeToggle"', false);
        foreach (ExternalUser::where('is_yuki', false)->get() as $user) {
            $this->resetNoticeCache();
            $this->actingAs($user, 'external')->get('/mypage')->assertOk();
            $this->actingAs($user, 'external')->get('/mypage/stats/map')->assertOk();
        }
    }

    // 同じ公演（同じツアーの同じ日）のほかの人：参加予定どうし・別の日・同じ人
    public function test_same_show_others(): void
    {
        $tourId = \App\Models\DbConcert::value('id');
        $make = fn ($userId, $date) => ExternalUserAttendance::create(['external_user_id' => $userId, 'db_concert_id' => $tourId, 'attended_date' => $date]);
        $mine = $make(4, '2099-01-01');
        $other = $make(3, '2099-01-01');
        $make(3, '2099-01-02');
        $make(5, '2099-01-02');
        $this->assertSame([$other->id], $mine->sameShowOthers()->pluck('id')->all());
    }

    // 通知の設定：チェックした種類だけ受け取る（外した種類が push_off に入る）。知らない種類は受け付けない
    public function test_notification_settings(): void
    {
        $user = ExternalUser::find(4);
        $this->actingAs($user, 'external')->get('/mypage/settings')->assertOk()->assertSee('/mypage/settings/notifications')->assertDontSee('このブラウザで受け取る');
        $this->actingAs($user, 'external')->get('/mypage/settings/notifications')->assertOk()->assertSee('このブラウザで受け取る')->assertDontSee('現在のパスワード');
        $this->actingAs($user, 'external')->get('/mypage/settings/profile')->assertOk()->assertSee('自己紹介');
        $this->actingAs($user, 'external')->get('/mypage/settings/password')->assertOk()->assertSee('現在のパスワード');
        $this->actingAs($user, 'external')->put('/mypage/settings/notifications', ['on' => ['comment', 'today']])->assertRedirect('/mypage/settings/notifications');
        $this->assertSame(array_values(array_diff(array_keys(ExternalUser::PUSH_TYPES), ['comment', 'today'])), $user->fresh()->push_off);
        $this->actingAs($user, 'external')->put('/mypage/settings/notifications', [])->assertRedirect('/mypage/settings/notifications');
        $this->assertCount(count(ExternalUser::PUSH_TYPES), $user->fresh()->push_off);
        $this->actingAs($user, 'external')->put('/mypage/settings/notifications', ['on' => ['x']])->assertSessionHasErrors('on.0');
    }

    // ベルを開くと件数が消えて一覧には残る。押して開いたものは薄く（is-read）。× で消したものは出ない
    public function test_seen_read_and_dismiss(): void
    {
        $user = ExternalUser::find(4);
        $reset = fn () => (new \ReflectionProperty(MyPageNotices::class, 'cache'))->setValue(null, []);
        $post = ExternalUserAttendance::create(['external_user_id' => 3, 'db_concert_id' => \App\Models\DbConcert::value('id'), 'attended_date' => '2099-01-01']);
        $key = 'post:' . $post->id;
        MyPageNoticeRead::mark($user->id, 'sent:' . $key);
        $reset();
        $this->assertContains($key, MyPageNotices::keys(MyPageNotices::for($user)));
        $this->assertGreaterThan(0, MyPageNotices::count(MyPageNotices::for($user)));

        $this->actingAs($user, 'external')->postJson('/mypage/notices/seen')->assertOk();
        $reset();
        $this->assertSame(0, MyPageNotices::count(MyPageNotices::for($user)));
        $this->assertContains($key, MyPageNotices::keys(MyPageNotices::for($user)));
        $this->assertFalse(MyPageNotices::isRead($key));

        $this->actingAs($user, 'external')->postJson('/mypage/notices/read', ['key' => $key])->assertOk();
        $reset();
        $json = $this->actingAs($user, 'external')->getJson('/mypage/notices')->assertOk()->json();
        $this->assertSame(0, $json['count']);
        $this->assertStringContainsString('is-read" data-key="' . $key . '"', $json['html']);

        $this->actingAs($user, 'external')->postJson('/mypage/notices/dismiss', ['key' => $key])->assertOk();
        $reset();
        $this->assertNotContains($key, MyPageNotices::keys(MyPageNotices::for($user)));
        $this->actingAs($user, 'external')->postJson('/mypage/notices/read', ['key' => 'x'])->assertStatus(422);
    }
}
