@extends('layouts.app')
@section('title', 'Yuki Official - ' . ($tour->title ?? '参加記録'))

@section('content')
    {{-- 編集ボタンの分の下の余白（has-hero-edit）は、ボタンが出る本人の記録だけ --}}
    {{-- カバー写真があれば、見出しの背景に出す（文字が読めるように暗く重ねる） --}}
    <div class="database-hero database-hero--detail{{ $isOwner ? ' has-hero-edit hero-edit-top' : '' }}{{ $attendance->cover_image_url ? ' has-cover-image cover-zoomable' : '' }}"
        @if ($attendance->cover_image_url) style="--cover-image: url('{{ $attendance->cover_image_url }}');" @endif>
        <div class="container">
            @php
                // ゲスト出演（ほかの人のステージ）は、メインアーティスト（guest_of）をタイトルの上に、単独のライブと同じ形で出す（ボタンにしない）
                $guestStageHost = filled($tour->guest_of ?? null) ? $tour->guest_of : null;
            @endphp
            <p class="database-subtitle{{ $artist && (!in_array((int) $tour->type, [2], true) || $guestStageHost) ? '' : ' is-artist-empty' }}" style="">
                {{-- type=0（ツアー）・1（単発ライブ）以外は複数アーティスト出演のフェス等のため、単独アーティスト名は表示しない --}}
                @if ($artist && (!in_array((int) $tour->type, [2], true) || $guestStageHost))
                    @php
                        // アーティスト名は常に自分の参加記録一覧（フィルタ済み）へのリンクにする。
                        $artistLink = route('mypage.attendances.index', ['artist_id' => ($isOfficial ? 'official-' : 'user-') . $artist->id] + (isset($posterParam['user']) ? ['user_id' => $posterParam['user']] : []));
                    @endphp
                    {{-- ゲスト出演のメインアーティストは、記録のアーティストではないのでリンクにしない --}}
                    @if ($guestStageHost)
                        {{ $guestStageHost }}
                    @else
                        <a href="{{ $artistLink }}" class="header-link">
                            {{ $artist->name }}
                        </a>
                    @endif
                @endif
            </p>
            @php
                // ツアー名からライブのページへ（公式は Database、ユーザー登録はそのライブのページ）。
                // Yuki's Setlists の公演の投稿は Database のライブではないので、リンクにしない
                $tourLink = $isSlPost
                    ? null
                    : ($tour ? ($isOfficial ? route('live.show', $tour->id) : route('mypage.user_concerts.show', $tour->id)) : null);
            @endphp
            {{-- タイトルの最後の2文字と「>」は改行しない1つのかたまりにする（「>」や閉じかっこだけが次の行に落ちないように。splitTitleTail） --}}
            @php [$titleHead, $titleTail] = splitTitleTail($tour->title ?? ''); @endphp
            <h1 class="database-title" style="">@if ($tourLink)<a href="{{ $tourLink }}" class="header-link">{{ $titleHead }}@if (preg_match('/^[「『]/u', $titleTail))<wbr>@endif<span style="white-space: nowrap;">{{ $titleTail }}&nbsp;<i class="fa-solid fa-chevron-right header-link-arrow" aria-hidden="true"></i></span></a>@else{{ $tour->title ?? '' }}@endif</h1>
            @php
                // 参加アーティストのボタン（セトリの上）：同じフェスのほかの記録か「+」があるとき。フェス・ゲスト出演のイベント（type 2）は1組だけでも出す（アーティスト名はそこに出るので、見出しには出さない）
                $showFesArtists = $sameFesAttendances->isNotEmpty() || $sameFesAddUrl
                    || ($artist && in_array((int) $tour?->type, [2], true) && ($tour->fes ?? true) && !$guestStageHost);
            @endphp
            <p class="database-subtitle" id="attendanceDisplay">
                @if ($attendance->attended_date)
                    {{ $attendance->attended_date->format('Y.m.d') }}
                @endif
                <br>
                {{-- 会場は、その会場の参加記録の一覧へ（アーティスト名と同じく、見ている人の一覧） --}}
                @if ($attendance->venue)
                    <a href="{{ route('mypage.attendances.index', ['venue' => $attendance->venue] + (isset($posterParam['user']) ? ['user_id' => $posterParam['user']] : [])) }}" class="header-link">{{ $attendance->venue }}</a>
                @endif
            </p>
            @if ($isOwner)
                {{-- 参加日・会場の編集と削除は、編集の画面（attendances.edit）で --}}
                <div class="hero-edit-actions">
                    <a href="{{ route('mypage.attendances.edit', $attendance) }}" class="hero-edit-btn hero-edit-btn--icon" title="編集" aria-label="編集"><i class="fa-solid fa-pen"></i></a>
                </div>
            @endif
            @unless ($isOwner)
                <p class="database-subtitle" style="text-align: center;">
                    by <a href="{{ route('mypage.users.show', $attendance->external_user_id) }}" style="color: white; text-decoration: underline;">{{ $attendance->externalUser->name ?: 'ゲスト' }}</a>
                </p>
            @endunless
            {{-- 同じ公演（同じツアーの同じ日）に参加した・参加予定のほかの人を、アイコン（プロフィール画像。無ければ名前の頭文字）で並べる。
                 押すとその人の参加記録へ。名前はアイコンに重ねると出る（title） --}}
            @if ($sameShowAttendances->isNotEmpty())
                <div class="same-show-users">
                    <span class="same-show-users-label">同じ公演に参加</span>
                    @foreach ($sameShowAttendances as $other)
                        <a href="{{ route('mypage.attendances.show', $other) }}" class="same-show-user" title="{{ $other->externalUser->name ?: 'ゲスト' }}" aria-label="{{ $other->externalUser->name ?: 'ゲスト' }}">
                            @if ($other->externalUser->avatar_url)
                                <img src="{{ $other->externalUser->avatar_url }}" alt="">
                            @else
                                {{-- 画像が無い人は、名前の頭文字（名前も無ければ人の印） --}}
                                @if ($other->externalUser->initial)
                                    <span class="same-show-user-initial">{{ $other->externalUser->initial }}</span>
                                @else
                                    <i class="fa-solid fa-user"></i>
                                @endif
                            @endif
                        </a>
                    @endforeach
                </div>
                <style>
                    .same-show-users { display: flex; align-items: center; justify-content: center; gap: 6px; margin-top: 6px; }
                    .same-show-users-label { color: rgba(255, 255, 255, 0.85); font-size: 0.75rem; margin-right: 2px; }
                    .same-show-user { width: 28px; height: 28px; border-radius: 50%; overflow: hidden; display: inline-flex; align-items: center; justify-content: center;
                        border: 2px solid rgba(255, 255, 255, 0.6); background: rgba(255, 255, 255, 0.15); color: rgba(255, 255, 255, 0.8); font-size: 0.75rem; text-decoration: none; }
                    .same-show-user img { width: 100%; height: 100%; object-fit: cover; }
                    .same-show-user-initial { font-size: 0.8rem; font-weight: 600; color: white; line-height: 1; }
                    .same-show-user:hover { border-color: white; color: white; }
                </style>
            @endif

            {{-- フェス：参加アーティスト（タブの上。どのタブでも出す。この記録のアーティストと、同じ人が同じフェスで投稿したほかのアーティストを出演順（Yuki's Setlists のステージの順）に。ほかのアーティストは押すとその参加記録へ。
                 まだ投稿していない出演者がいれば「+」。フェスは1組だけでも出す） --}}
            @if ($showFesArtists)
                @php $sameFesAttendances = $sameFesAttendances->collect(); @endphp
                {{-- アーティストが1つだけのときは押せないようにする（指のマーク・反転なし） --}}
                <div class="same-fes-artists same-fes-artists--hero{{ $sameFesAttendances->isEmpty() ? ' same-fes-artists--single' : '' }}">
                    {{-- 並びは出演順（Yuki's Setlists のステージの順）。分からないものは投稿した順で後ろに --}}
                    @foreach ($sameFesAttendances->push($attendance)->sortBy(fn ($other) => [($fesStageOrder ?? [])[\App\Support\ArtistLink::normalize((string) $other->attendedTour?->artist?->name)] ?? 9999, $other->id]) as $other)
                        @if ($other->id === $attendance->id)
                            <button type="button" class="same-fes-artist same-fes-artist--current">{{ $tour instanceof \App\Models\DbConcert ? $tour->stageName() : $artist->name }}</button>
                        @else
                            <a href="{{ route('mypage.attendances.show', $other) }}" class="same-fes-artist">{{ $other->attendedTour instanceof \App\Models\DbConcert ? $other->attendedTour->stageName() : $other->attendedTour->artist->name }}</a>
                        @endif
                    @endforeach
                    @if ($sameFesAddUrl)
                        <a href="{{ $sameFesAddUrl }}" class="same-fes-add" title="投稿を追加" aria-label="投稿を追加"><i class="fa-solid fa-plus"></i></a>
                    @endif
                </div>
                <style>
                    .same-fes-artists { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; margin: 12px 0 12px; }
                    .same-fes-label { color: #718096; font-size: 0.85rem; margin-right: 2px; }
                    /* 名前が長くて折り返すときは、ボタンの高さを文字に合わせて伸ばす（Database のライブのページと同じ） */
                    .same-fes-artist { display: inline-flex; align-items: center; justify-content: center; min-height: 30px; max-width: 100%; padding: 4px 14px; border-radius: 15px; border: 1px solid #764ba2;
                        background: white; color: #764ba2; font-size: 0.85rem; line-height: 1.4; text-align: center; text-decoration: none; }
                    .same-fes-add { width: 30px; height: 30px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
                        border: 1px solid #764ba2; color: #764ba2; font-size: 0.75rem; text-decoration: none; }
                    .same-fes-artist:hover, .same-fes-add:hover { background: #764ba2; color: white; text-decoration: none; }
                    .same-fes-artist--current { background: #764ba2; color: white; }
                    button.same-fes-artist { cursor: pointer; font-family: inherit; }
                    /* 見出しの中（紫の上）：白抜き。開いているのは白地に紫 */
                    .same-fes-artists--hero { margin: 16px 0 4px; }
                    .same-fes-artists--hero .same-fes-artist, .same-fes-artists--hero .same-fes-add { border-color: rgba(255, 255, 255, 0.7); background: transparent; color: white; }
                    .same-fes-artists--hero .same-fes-artist:hover, .same-fes-artists--hero .same-fes-add:hover,
                    .same-fes-artists--hero .same-fes-artist--current { background: white; border-color: white; color: #764ba2; }
                    .same-fes-artists--hero .same-fes-artist--current:hover { background: transparent; border-color: rgba(255, 255, 255, 0.7); color: white; }
                    /* アーティストが1つだけのときは押せない（指のマークも、重ねたときの反転も出さない） */
                    .same-fes-artists--single .same-fes-artist--current { cursor: default; pointer-events: none; }
                </style>
            @endif
        </div>
    </div>

    <div class="container database-year-content">
        <div class="row justify-content-center">
            <div class="col-xl-9 live-detail-column">
                @if ($attendance->is_planned)
                    {{-- 参加予定：セットリストはまだ無い。公演日より前は「参加予定」、公演日以降は本人に「セットリストを追加」を出す --}}
                    <div style="text-align: center; padding: 30px 0 10px;">
                        @if ($isOwner && $attendance->can_add_setlist)
                            <a href="{{ route('mypage.attendances.add_setlist', $attendance) }}" class="mypage-add-row" style="text-decoration: none;">
                                <span class="mypage-add-row-label">セットリストを追加</span>
                                <span class="mypage-add-button"><i class="fas fa-plus"></i></span>
                            </a>
                        @elseif ($attendance->is_upcoming_plan)
                            <p style="color: #718096; margin-bottom: 0;"><i class="fa-solid fa-calendar-plus" style="margin-right: 6px;"></i>参加予定</p>
                        @endif
                    </div>
                @else
                    {{-- Setlist / Analyze / Timeline / Comments のタブで切り替える。Analyze はその公演の stats（初めて聴いた曲・久しぶりに聴いた曲・久しぶりに演奏された曲・初披露の曲）があるときだけ、
                         Timeline は演奏した曲の発売年の年表があるときだけ。Comments は評価の星・投稿日時・コメントの枠ごと --}}
                    @php
                        $hasLiveStats = $liveStats && collect($liveStats)->only(['firstHeard', 'welcomeBack', 'notListenedSince', 'returns', 'debuts'])->contains(fn ($rows) => count($rows));
                        $hasTimeline = !empty($liveStats['releaseYears'] ?? []);
                    @endphp
                    @include('mypage.attendances._live_tabs', [
                        'liveTabsMarginTop' => '12px',
                        'liveTabs' => array_filter(['setlist' => 'Setlists', 'analyze' => $hasLiveStats ? 'Analyze' : null, 'timeline' => $hasTimeline ? 'Timeline' : null, 'comment' => 'Comments']),
                        'liveCommentCount' => $attendance->comments->count(),
                    ])
                    <div class="setlist" data-live-tab-panel="setlist" style="width: 100%;">
                        @if ($isSlPost && !$slSetlistModel)
                            {{-- Yuki's Setlists の公演が消えて、つながりが外れた投稿 --}}
                            <p style="text-align: center; color: #999; padding: 20px 0;">セットリストが見つかりません。</p>
                        @else
                        {{-- 幅は Yuki's Setlists の一覧のカードと同じ（PC は最大 770px で中央に置く） --}}
                        <div class="attendance-setlist-cards">
                        @include('mypage.attendances._setlist_cards', ['setlistModel' => $isSlPost ? $slSetlistModel : ($isOfficial ? $attendance->dbSetlist : $attendance->userSetlist), 'songs' => $songs, 'kind' => $isOfficial ? 'official' : 'user', 'isFromTimeline' => $isFromTimeline, 'posterParam' => $posterParam, 'selectedDailySongs' => $attendance->selected_daily_songs ?? []])
                        </div>
                        @endif
                    </div>
                    @if ($hasLiveStats)
                        <div data-live-tab-panel="analyze" hidden>
                            @include('mypage.attendances._live_stats', ['liveStats' => $liveStats] + array_filter(['liveStatsSongUrl' => $liveStatsSongUrl ?? null, 'liveStatsTourUrl' => $liveStatsTourUrl ?? null]))
                        </div>
                    @endif
                    @if ($hasTimeline)
                        <div data-live-tab-panel="timeline" hidden>
                            @include('mypage.attendances._live_timeline', ['releaseYears' => $liveStats['releaseYears'], 'hikigatariSongIds' => $liveStats['hikigatari'] ?? [], 'hikigatariBothSongIds' => $liveStats['hikigatariBoth'] ?? []] + array_filter(['liveStatsSongUrl' => $liveStatsSongUrl ?? null]))
                        </div>
                    @endif
                @endif

                {{-- 参加予定の記録（タブが無い）は、セトリの欄の下にいつも出す --}}
                <div class="timeline-card timeline-card--plain" @unless ($attendance->is_planned) data-live-tab-panel="comment" hidden @endunless style="margin-top: {{ $attendance->is_planned ? '40px' : '-4px' }};">
                    <div class="timeline-card-footer" style="margin: 20px 0;">
                        <div class="timeline-card-footer-left">
                            <div class="timeline-rating" data-update-url="{{ route('mypage.timeline.update', $attendance) }}">
                                <div class="timeline-stars timeline-stars-display {{ $isOwner ? 'is-editable' : '' }}" data-rating="{{ $attendance->rating ?? 0 }}">
                                    @for ($i = 1; $i <= 5; $i++)
                                        <i class="fa-solid fa-star {{ $i <= ($attendance->rating ?? 0) ? 'is-filled' : '' }}"></i>
                                    @endfor
                                </div>
                            </div>
                        </div>
                        <span class="timeline-card-posted-at">{{ $attendance->created_at->format('Y.m.d H:i') }}</span>
                    </div>

                    <div class="timeline-comments">
                        @forelse ($attendance->comments as $comment)
                            <div class="timeline-comment-item" data-comment-id="{{ $comment->id }}">
                                <span class="timeline-comment-user"><a href="{{ route('mypage.users.show', $comment->external_user_id) }}" class="timeline-comment-user-link">{{ $comment->externalUser->name ?: 'ゲスト' }}</a> <span class="timeline-comment-posted-at">{{ $comment->created_at->format('Y.m.d H:i') }}</span></span>
                                <span class="timeline-comment-body">{{ $comment->body }}</span>
                                <textarea class="form-control timeline-comment-body-input" maxlength="1000" rows="1" hidden>{{ $comment->body }}</textarea>
                                @if ($comment->external_user_id === Auth::guard('external')->id())
                                    <button type="button" class="timeline-comment-edit" data-update-url="{{ route('mypage.timeline.comments.update', $comment) }}" title="編集">
                                        <i class="fa-solid fa-pen"></i>
                                        <span class="timeline-comment-edit-save" hidden>更新</span>
                                    </button>
                                    <button type="button" class="timeline-comment-delete" data-delete-url="{{ route('mypage.timeline.comments.destroy', $comment) }}" title="削除">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                @endif
                            </div>
                        @empty
                            <p class="timeline-no-comments">まだコメントがありません。</p>
                        @endforelse
                    </div>

                    <form class="timeline-comment-form" data-post-url="{{ route('mypage.timeline.comments.store', $attendance) }}">
                        <textarea class="form-control timeline-comment-form-input" placeholder="コメント" maxlength="1000" rows="5"></textarea>
                        <button type="submit" class="timeline-comment-form-submit">送信</button>
                    </form>

                    {{-- 同じ公演（同じツアーの同じ日）に参加したほかの人の記録に付いたコメント（読むだけ。古い順）。押すとその記録へ --}}
                    @php
                        $sameShowComments = $sameShowAttendances
                            ->flatMap(fn ($other) => $other->comments->map(fn ($comment) => ['comment' => $comment, 'record' => $other]))
                            ->sortBy(fn ($row) => $row['comment']->created_at)
                            ->values();
                    @endphp
                    @if ($sameShowComments->isNotEmpty())
                        <div class="same-show-comments">
                            <div class="same-show-comments-label">同じ公演に参加したユーザーのコメント</div>
                            @foreach ($sameShowComments as $row)
                                <a href="{{ route('mypage.attendances.show', $row['record']) }}" class="timeline-comment-item same-show-comment">
                                    <span class="timeline-comment-user"><span class="timeline-comment-user-link" data-nav-url="{{ route('mypage.users.show', $row['comment']->external_user_id) }}">{{ $row['comment']->externalUser->name ?: 'ゲスト' }}</span> <span class="timeline-comment-posted-at">{{ $row['comment']->created_at->format('Y.m.d H:i') }}</span></span>
                                    <span class="timeline-comment-body">{{ $row['comment']->body }}</span>
                                    <span class="same-show-comment-record">{{ $row['record']->externalUser->name ?: 'ゲスト' }}さんの記録</span>
                                </a>
                            @endforeach
                        </div>
                        <style>
                            .same-show-comments { margin-top: 24px; display: flex; flex-direction: column; gap: 8px; }
                            .same-show-comments-label { color: #999; font-size: 0.75rem; letter-spacing: 1px; }
                            a.same-show-comment { display: block; text-decoration: none; color: inherit; }
                            a.same-show-comment:hover { background: #f1eefa; }
                            .same-show-comment-record { display: block; margin-top: 4px; font-size: 0.65rem; color: #999; text-align: right; }
                        </style>
                    @endif
                </div>

                {{-- 前後リンク --}}
                @if (!empty($previous) || !empty($next))
                    <div style="display: flex; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
                        @if (!empty($previous))
                            <a href="{{ route('mypage.attendances.show', ['attendance' => $previous->id] + (request('from') ? ['from' => request('from')] : [])) }}" rel="prev"
                               style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                                <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                                Previous
                            </a>
                        @else
                            <div></div>
                        @endif
                        @if (!empty($next))
                            <a href="{{ route('mypage.attendances.show', ['attendance' => $next->id] + (request('from') ? ['from' => request('from')] : [])) }}" rel="next"
                               style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                                Next
                                <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                            </a>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="container database-year-content" style="padding-top: 0;">
        <div class="row justify-content-center">
            <div class="col-xl-9">
                <div style="text-align: center; margin-top: 1rem;">
                    <a href="{{ $backUrl }}" id="attendanceBackLink" style="color: #888; font-size: 0.9rem;">
                        <i class="fa-solid fa-arrow-left"></i> Back
                    </a>
                </div>
                {{-- Back は、この投稿を開く前に見ていたページ（一覧・Timeline・曲のページなど）へ。Previous / Next で投稿を移っても、その前のページを覚えておく。
                     投稿・追加・編集の画面から来たときは覚えているページのまま。サイトの外から来たとき・覚えていないときは ?from= で決めた戻り先 --}}
                <script>
                (function () {
                    var link = document.getElementById('attendanceBackLink');
                    var ref = document.referrer;
                    var sameSite = ref.indexOf(location.origin + '/') === 0;
                    var path = sameSite ? new URL(ref).pathname : '';
                    var fromPostPages = /^\/mypage\/attendances\/(\d+(\/edit)?|create(\/.*)?)$/.test(path);
                    try {
                        if (sameSite && !fromPostPages) {
                            sessionStorage.setItem('attendanceBackUrl', ref);
                        } else if (!sameSite) {
                            sessionStorage.removeItem('attendanceBackUrl');
                        }
                        var saved = sessionStorage.getItem('attendanceBackUrl');
                        if (saved) link.href = saved;
                    } catch (e) {}
                })();
                </script>
            </div>
        </div>
    </div>

    <script>
    // initTimelineCardはlayouts/app.blade.php側で定義され、@yield('content')より後に
    // レンダリングされるため、DOMContentLoadedまで遅らせて確実に定義済みの状態で呼び出す。
    document.addEventListener('DOMContentLoaded', function () {
        initTimelineCard(document.querySelector('.timeline-card--plain'));
    });
    </script>

    @if ($attendance->cover_image_url)
        @include('mypage.attendances._cover_lightbox')
        <script>
        // 見出しの写真のところ（リンク・ボタン以外）を押すと、カバー写真をポップアップで出す
        document.querySelector('.database-hero.has-cover-image').addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, select, textarea, label')) return;
            openCoverLightbox(@json($attendance->cover_image_url));
        });
        </script>
    @endif
{{-- 曲の詳細から来たとき（?from=song-official-123 / song-user-123）は、その曲名まで移って黄色で目立たせる（ライブのページと同じ） --}}
@if (preg_match('/^song-(official|user)-(\d+)$/', (string) request('from'), $fromSongMatch))
    @include('partials._song_highlight', [
        'highlightPaths' => [($fromSongMatch[1] === 'official' ? '/database/songs/' : '/mypage/songs/') . $fromSongMatch[2]],
        'highlightSongIds' => [$fromSongMatch[1] . '-' . $fromSongMatch[2]],
    ])
@endif
@endsection
