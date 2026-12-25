@extends('layouts.app')

@section('title', 'Timeline - My Page')
@section('og_title', 'Timeline - Yuki Official')

@section('content')
    <div id="timelinePullIndicator" class="timeline-pull-indicator">
        <i class="fa-solid fa-arrow-down timeline-pull-arrow"></i>
        <span class="timeline-pull-spinner"></span>
    </div>

    <div class="container database-content" style="padding-top: 24px;">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                @php
                    $myId = \Illuminate\Support\Facades\Auth::guard('external')->id();
                @endphp
                {{-- 上の段（ユーザーの一覧・プルダウン・チェック）は、サイトのヘッダーの下に固定して、投稿だけをスクロールする --}}
                <div class="timeline-sticky-head">
                {{-- ユーザーの一覧：参加記録を投稿したことがある人（最後に投稿した順）。押すとその人のプロフィールへ。多いときは横にスクロール --}}
                @if ($timelineUsers->isNotEmpty())
                <div class="timeline-users">
                    @foreach ($timelineUsers as $timelineUser)
                        @php $isMe = (int) $timelineUser->id === (int) $myId; @endphp
                        {{-- 自分はアイコンの枠をサイトの紫のグラデーションにする --}}
                        <a href="{{ route('mypage.users.show', $timelineUser->id) }}" class="timeline-users-item {{ $isMe ? 'is-me' : '' }}" title="{{ $timelineUser->name }}">
                            <span class="timeline-users-avatar-wrap">
                                @if ($timelineUser->avatar_url)
                                    <img src="{{ $timelineUser->avatar_url }}" alt="" class="timeline-users-avatar">
                                @else
                                    <span class="timeline-users-avatar timeline-users-avatar--placeholder">@if ($timelineUser->initial){{ $timelineUser->initial }}@else<i class="fa-solid fa-user"></i>@endif</span>
                                @endif
                            </span>
                            <span class="timeline-users-name">{{ $timelineUser->name }}</span>
                        </a>
                    @endforeach
                </div>
                @endif
                {{-- 1行に、左からプルダウン、チェック（参加予定・コメントを除く）、右端に「参加記録を追加 ＋」。
                     スマホの幅では「参加記録を追加」の文字を出さず ＋ だけにして、1行に収める。timeline-filter-row はほかのページでは中央寄せのまま --}}
                <div class="timeline-filter-row timeline-head-row">
                    <select class="timeline-user-select" onchange="if (this.value) window.location.href=this.value;">
                        @php $isMine = $filterUser && $filterUser->id === $myId; @endphp
                        <option value="{{ route('mypage.timeline.index', ['user_id' => 'all']) }}" {{ !$filterUser && !$commentsOnly ? 'selected' : '' }}>すべての投稿</option>
                        <option value="{{ route('mypage.timeline.index', ['user_id' => $myId]) }}" {{ $isMine && !$commentsOnly ? 'selected' : '' }}>自分の投稿</option>
                        <option value="{{ route('mypage.timeline.index', ['user_id' => 'all', 'show' => 'comments']) }}" {{ !$filterUser && $commentsOnly ? 'selected' : '' }}>すべてのコメント</option>
                        <option value="{{ route('mypage.timeline.index', ['user_id' => $myId, 'show' => 'comments']) }}" {{ $isMine && $commentsOnly ? 'selected' : '' }}>自分のコメント</option>
                    </select>
                    @unless ($commentsOnly)
                    {{-- 参加予定（セットリストをまだ選んでいない投稿）・コメントを隠すチェック。選んだ状態はブラウザに覚えておく。コメントだけを出しているときは使わないので出さない --}}
                    <div class="timeline-head-checks">
                        <label class="unique-tour-label" style="margin: 0;">
                            <input type="checkbox" id="timelineExcludePlanned" class="unique-tour-checkbox">
                            <span class="unique-tour-text">参加予定を除く</span>
                        </label>
                        <label class="unique-tour-label" style="margin: 0;">
                            <input type="checkbox" id="timelineExcludeComments" class="unique-tour-checkbox">
                            <span class="unique-tour-text">コメントを除く</span>
                        </label>
                    </div>
                    @endunless
                    {{-- 参加記録（セットリスト）の追加 --}}
                    <a href="{{ route('mypage.attendances.create') }}" class="mypage-add-row timeline-add-row" title="参加記録を追加">
                        <span class="mypage-add-row-label">参加記録を追加</span>
                        <span class="mypage-add-button"><i class="fas fa-plus"></i></span>
                    </a>
                </div>
                </div>
                <div id="timelineList">
                    @foreach ($items as $item)
                        @if ($item['type'] === 'comment')
                            {{-- コメント：書いた人・コメント・どの投稿へのコメントか。押すとその投稿のコメントのタブを開く --}}
                            @php
                                $comment = $item['model'];
                                $target = $comment->attendance;
                                $targetTour = $target->attendedTour;
                            @endphp
                            <a href="{{ route('mypage.attendances.show', ['attendance' => $target, 'from' => 'timeline', 'tab' => 'comment']) }}" class="timeline-card timeline-comment-card{{ $target->is_planned ? ' is-planned' : '' }}">
                                <div class="timeline-card-meta">
                                    <span class="timeline-card-user" data-nav-url="{{ route('mypage.users.show', $comment->external_user_id) }}">
                                        @if ($comment->externalUser?->avatar_url)
                                            <img src="{{ $comment->externalUser->avatar_url }}" alt="" class="timeline-card-avatar">
                                        @else
                                            <span class="timeline-card-avatar timeline-card-avatar--placeholder">@if ($comment->externalUser?->initial){{ $comment->externalUser->initial }}@else<i class="fa-solid fa-user"></i>@endif</span>
                                        @endif{{ $comment->externalUser?->name ?: 'ゲスト' }}</span>
                                    <span class="timeline-comment-card-label"><i class="fa-regular fa-comment"></i> {{ $target->externalUser?->name ?: 'ゲスト' }}さんの投稿にコメント</span>
                                </div>
                                {{-- 参加予定の投稿へのコメントも、投稿のカードと同じく右上に「参加予定」のバッジ --}}
                                @if ($target->is_upcoming_plan)
                                    <span class="timeline-planned-badge">参加予定</span>
                                @endif
                                <p class="timeline-comment-card-body">{{ $comment->body }}</p>
                                <div class="timeline-comment-card-target">
                                    @if ($targetTour?->artist)
                                        <span class="timeline-card-artist">{{ $targetTour->artist->name }}</span>
                                    @endif
                                    <span class="timeline-comment-card-title">{{ $targetTour->title ?? '-' }}</span>
                                    <span class="timeline-card-sub">
                                        @if ($target->venue)
                                            {{ $target->venue }} ・
                                        @endif
                                        {{ $target->attended_date?->format('Y.m.d') ?? '-' }}
                                    </span>
                                </div>
                                <div class="timeline-card-footer" style="justify-content: flex-end;">
                                    <span class="timeline-card-posted-at">{{ $comment->created_at->format('Y.m.d H:i') }}</span>
                                </div>
                            </a>
                            @continue
                        @endif
                        @php
                            $attendance = $item['model'];
                            $tour = $attendance->attendedTour;
                            // アーティスト名は常に自分の参加記録一覧（フィルタ済み）へ遷移する。
                            $artistNavUrl = route('mypage.attendances.index', [
                                'artist_id' => $attendance->is_official
                                    ? 'official-' . $tour?->artist_id
                                    : 'user-' . $tour?->user_artist_id,
                            ]);
                            $isOwner = $attendance->external_user_id === \Illuminate\Support\Facades\Auth::guard('external')->id();
                        @endphp
                        <a href="{{ route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'timeline']) }}" class="timeline-card{{ $attendance->is_planned ? ' is-planned' : '' }}{{ $attendance->cover_image_url ? ' has-cover' : '' }}" data-attendance-id="{{ $attendance->id }}"
                            {{-- カバー写真があれば、カードの背景にも出す（文字が読めるように暗く重ねる） --}}
                            @if ($attendance->cover_image_url) style="--cover-image: url('{{ $attendance->cover_image_url }}');" @endif>
                            <div class="timeline-card-header">
                                <div class="timeline-card-meta">
                                    {{-- ユーザー名の左にユーザーの画像（無ければ名前の頭文字。名前も無ければ人のアイコン） --}}
                                    <span class="timeline-card-user" data-nav-url="{{ route('mypage.users.show', $attendance->external_user_id) }}">
                                        @if ($attendance->externalUser->avatar_url)
                                            <img src="{{ $attendance->externalUser->avatar_url }}" alt="" class="timeline-card-avatar">
                                        @else
                                            <span class="timeline-card-avatar timeline-card-avatar--placeholder">@if ($attendance->externalUser->initial){{ $attendance->externalUser->initial }}@else<i class="fa-solid fa-user"></i>@endif</span>
                                        @endif{{ $attendance->externalUser->name ?: 'ゲスト' }}</span>
                                    @if ($tour?->artist)
                                        <span class="timeline-card-artist" data-nav-url="{{ $artistNavUrl }}">{{ $tour->artist->name }}</span>
                                    @endif
                                    <span class="timeline-card-title">{{ $tour->title ?? '-' }}</span>
                                    <span class="timeline-card-sub">
                                        @if ($attendance->venue)
                                            {{ $attendance->venue }} ・
                                        @endif
                                        {{ $attendance->attended_date?->format('Y.m.d') ?? '-' }}
                                    </span>
                                </div>
                                {{-- セットリストをまだ選んでいない参加予定の投稿は、右上に「参加予定」のバッジ。
                                     公演日以降は、本人には代わりにセットリストを追加する「＋」を出す --}}
                                @if ($attendance->is_planned)
                                    @if ($isOwner && $attendance->can_add_setlist)
                                        <span class="mypage-add-row timeline-planned-add" title="セットリストを追加" data-nav-url="{{ route('mypage.attendances.add_setlist', $attendance) }}">
                                            <span class="mypage-add-row-label">セットリストを追加</span>
                                            <span class="mypage-add-button"><i class="fas fa-plus"></i></span>
                                        </span>
                                    @elseif ($attendance->is_upcoming_plan)
                                        <span class="timeline-planned-badge">参加予定</span>
                                    @endif
                                @endif
                            </div>

                            <div class="timeline-card-footer">
                                <div class="timeline-card-footer-left">
                                    <div class="timeline-rating" data-update-url="{{ route('mypage.timeline.update', $attendance) }}">
                                        <div class="timeline-stars timeline-stars-display {{ $isOwner ? 'is-editable' : '' }}" data-rating="{{ $attendance->rating ?? 0 }}">
                                            @for ($i = 1; $i <= 5; $i++)
                                                <i class="fa-solid fa-star {{ $i <= ($attendance->rating ?? 0) ? 'is-filled' : '' }}"></i>
                                            @endfor
                                        </div>
                                    </div>

                                    {{-- コメントの数を押すと、その投稿のコメントのタブを開く --}}
                                    <span class="timeline-card-comment-count" data-nav-url="{{ route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'timeline', 'tab' => 'comment']) }}">
                                        <i class="fa-regular fa-comment"></i> {{ $attendance->comments->count() }}
                                    </span>
                                </div>

                                <span class="timeline-card-posted-at">{{ $attendance->created_at->format('Y.m.d H:i') }}</span>
                            </div>
                        </a>
                    @endforeach
                </div>

                <p id="noAttendancesMessage" style="text-align: center; color: #999;" @if ($items->isNotEmpty()) hidden @endif>まだ参加したライブが記録されていません。</p>
            </div>
        </div>
    </div>

    <style>
    .timeline-pull-indicator {
        display: flex;
        align-items: center;
        justify-content: center;
        height: 0;
        overflow: hidden;
        color: #999;
        transition: height 0.15s ease;
    }
    .timeline-pull-indicator.is-visible {
        height: 40px;
    }
    .timeline-pull-spinner {
        display: none;
        width: 20px;
        height: 20px;
        border: 2px solid #ddd;
        border-top-color: #764ba2;
        border-radius: 50%;
        animation: timeline-spin 0.6s linear infinite;
    }
    .timeline-pull-indicator.is-spinning .timeline-pull-arrow {
        display: none;
    }
    .timeline-pull-indicator.is-spinning .timeline-pull-spinner {
        display: inline-block;
    }
    @keyframes timeline-spin {
        to { transform: rotate(360deg); }
    }
    .timeline-card-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
    }
    .timeline-card-meta {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 2px;
        min-width: 0;
        /* カードの幅いっぱいに取る。中身の幅で縮むと、右上のバッジ・「セットリストを追加 ＋」の分を引いたユーザー名の幅（下の max-width）が
           ツアー名の短いカードで狭くなりすぎ、短い名前でも2行になる */
        flex: 1 1 auto;
    }
    /* 上の段（ユーザーの一覧・プルダウン・チェック）：サイトのヘッダー（高さ 56px）の下に固定。投稿が下を通るので、背景で隠す */
    /* ユーザーの一覧と絞り込みの行。固定はせず、投稿と一緒にスクロールする（Instagram と同じ） */
    .timeline-sticky-head {
        margin: -24px -15px 0;
        /* 下にも間をあけて、最初の投稿と見出しをくっつけない */
        padding: 24px 15px 10px;
        background: var(--timeline-head-bg, #fff);
    }
    /* プルダウン・チェック・「参加記録を追加 ＋」を1行に */
    .timeline-head-row {
        justify-content: flex-start;
        flex-wrap: nowrap;
        gap: 14px;
        margin-bottom: 12px;
    }
    .timeline-head-checks {
        display: flex;
        gap: 12px;
        min-width: 0;
    }
    .timeline-head-row .timeline-add-row {
        margin-left: auto;
        flex-shrink: 0;
    }
    @media (max-width: 575px) {
        .timeline-head-row { gap: 6px; }
        .timeline-head-checks { gap: 6px; }
        .timeline-head-checks .unique-tour-label { gap: 3px; }
        .timeline-head-checks .unique-tour-checkbox { width: 14px; height: 14px; margin: 0; }
        .timeline-head-checks .unique-tour-text { font-size: 0.65rem; letter-spacing: 0; }
        .timeline-head-row .timeline-user-select { flex-shrink: 1; min-width: 0; padding: 5px 22px 5px 10px; font-size: 0.75rem; background-position: right 8px center; }
        .timeline-head-row .timeline-add-row .mypage-add-row-label { display: none; }
    }
    /* iPhone SE などの狭い画面：プルダウンと間隔をさらに詰めて、1行に収める */
    @media (max-width: 389px) {
        .timeline-head-row { gap: 4px; }
        .timeline-head-checks { gap: 4px; }
        .timeline-head-checks .unique-tour-label { gap: 2px; }
        .timeline-head-checks .unique-tour-text { font-size: 0.6rem; }
        .timeline-head-row .timeline-user-select { padding: 5px 18px 5px 8px; font-size: 0.7rem; background-position: right 5px center; }
        .timeline-head-row .mypage-add-button { width: 30px; height: 30px; }
    }
    /* タイムラインの上のユーザーの一覧（アイコンと名前を横に並べる。はみ出す分は横にスクロール） */
    .timeline-users {
        display: flex;
        gap: 14px;
        overflow-x: auto;
        padding: 4px 2px 10px;
        margin-bottom: 12px;
        scrollbar-width: thin;
    }
    .timeline-users-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        width: 60px;
        flex-shrink: 0;
        color: #333;
        text-decoration: none;
    }
    .timeline-users-item:hover {
        color: #764ba2;
        text-decoration: none;
    }
    .timeline-users-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 48px;
        height: 48px;
        border-radius: 50%;
        object-fit: cover;
        box-shadow: none;
        border: 2px solid #ede7f6;
    }
    .timeline-users-item:hover .timeline-users-avatar {
        border-color: #764ba2;
    }
    .timeline-users-avatar-wrap {
        position: relative;
        display: inline-flex;
    }
    /* 自分：外側にグラデーションの輪（2px）、内側に白い線。大きさはほかの人と同じ 48px */
    .timeline-users-item.is-me .timeline-users-avatar-wrap {
        padding: 2px;
        border-radius: 50%;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    }
    .timeline-users-item.is-me .timeline-users-avatar {
        width: 44px;
        height: 44px;
        border-color: #fff;
    }
    /* ホバー：内側の白い線も紫にして、輪を太く濃くする（ほかの人のホバーで枠が濃くなるのと同じ） */
    .timeline-users-item.is-me:hover .timeline-users-avatar {
        border-color: #764ba2;
    }
    .timeline-users-avatar--placeholder {
        background: #ede7f6;
        color: #764ba2;
        font-size: 1.1rem;
        font-weight: 600;
        line-height: 1;
    }
    .timeline-users-name {
        max-width: 100%;
        font-size: 0.7rem;
        line-height: 1.3;
        text-align: center;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    /* 画像と名前の高さをそろえる */
    .timeline-card-user {
        display: inline-flex;
        align-items: center;
        color: #333;
        font-size: 0.9rem;
        font-weight: 400;
        cursor: pointer;
    }
    .timeline-card-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 22px;
        height: 22px;
        margin-right: 6px;
        border-radius: 50%;
        object-fit: cover;
        flex-shrink: 0;
        /* サイト全体の画像の影（img の box-shadow）は付けない */
        box-shadow: none;
    }
    .timeline-card-avatar--placeholder {
        background: #ede7f6;
        color: #764ba2;
        font-size: 0.65rem;
        font-weight: 600;
        line-height: 1;
    }
    .timeline-card-artist {
        display: inline-block;
        color: #764ba2;
        font-size: 0.85rem;
        font-weight: 400;
        cursor: pointer;
    }
    .timeline-card-title {
        display: block;
        color: #333;
        font-size: 1.1rem;
        font-weight: 400;
    }
    .timeline-card-sub {
        color: #999;
        font-size: 0.8rem;
    }
    /* コメントのカード：コメントの本文を大きく、どの投稿へのコメントかを下に小さく */
    .timeline-comment-card-label {
        color: #999;
        font-size: 0.75rem;
    }
    .timeline-comment-card-body {
        margin: 8px 0 10px;
        color: #333;
        font-size: 0.85rem;
        white-space: pre-wrap;
        word-break: break-word;
    }
    .timeline-comment-card-target {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 2px;
        padding-left: 10px;
        border-left: 3px solid #ede7f6;
    }
    .timeline-comment-card-title {
        color: #333;
        font-size: 0.9rem;
    }
    /* セットリストをまだ選んでいない参加予定の投稿のバッジ */
    /* 見出しの横に列を取るとタイトルの幅が狭くなるので、カードの右上に重ねて置く */
    .timeline-planned-badge {
        position: absolute;
        top: 14px;
        right: 14px;
        padding: 2px 10px;
        border-radius: 10px;
        background: #ede7f6;
        color: #764ba2;
        font-size: 0.7rem;
        white-space: nowrap;
    }
    /* いちばん上の「参加記録を追加 ＋」（右端） */
    /* プルダウンの行の右端の「参加記録を追加 ＋」 */
    .timeline-add-row {
        flex-shrink: 0;
        text-decoration: none;
    }
    /* 公演日以降の参加予定（本人）：バッジの代わりに右上に出す「セットリストを追加 ＋」 */
    .timeline-planned-add {
        position: absolute;
        top: 12px;
        right: 12px;
        gap: 6px;
        cursor: pointer;
    }
    .timeline-planned-add .mypage-add-row-label {
        font-size: 0.75rem;
    }
    .timeline-planned-add .mypage-add-button {
        width: 30px;
        height: 30px;
        font-size: 0.8rem;
    }
    /* バッジと重なるのはいちばん上のユーザー名の行だけなので、その行だけバッジの手前で折り返す */
    /* カバー写真のある投稿：カードの背景に写真を敷き、文字を白に */
    .timeline-card.has-cover {
        background: linear-gradient(rgba(0, 0, 0, 0.45), rgba(0, 0, 0, 0.6)), var(--cover-image) center / cover no-repeat;
        border-color: transparent;
    }
    .timeline-card.has-cover .timeline-card-user,
    .timeline-card.has-cover .timeline-card-title,
    .timeline-card.has-cover .timeline-card-artist,
    .timeline-card.has-cover .timeline-card-comment-count {
        color: #fff;
    }
    .timeline-card.has-cover .timeline-card-sub,
    .timeline-card.has-cover .timeline-card-posted-at {
        color: rgba(255, 255, 255, 0.8);
    }
    .timeline-card.has-cover .timeline-stars i:not(.is-filled) {
        color: rgba(255, 255, 255, 0.45);
    }
    .timeline-card.is-planned:has(.timeline-planned-badge) .timeline-card-user {
        max-width: calc(100% - 72px);
    }
    /* 「セットリストを追加 ＋」は幅があるので、その分だけ手前で折り返す */
    .timeline-card.is-planned:has(.timeline-planned-add) .timeline-card-user {
        max-width: calc(100% - 150px);
    }
    </style>

    <script>
    // 「参加予定を除く」「コメントを除く」：チェックした種類のカードを隠す。チェックの状態はブラウザに覚えておく。
    // 参加予定の投稿へのコメント（.timeline-comment-card.is-planned）は、どちらのチェックでも隠す。
    // 片方を外したときにもう片方で隠れているカードを出さないよう、両方のチェックを見て決める
    (function () {
        var filters = [
            { id: 'timelineExcludePlanned', selector: '.timeline-card.is-planned' },
            { id: 'timelineExcludeComments', selector: '.timeline-card.timeline-comment-card' },
        ].filter(function (filter) { return (filter.box = document.getElementById(filter.id)); });
        var apply = function () {
            document.querySelectorAll('.timeline-card').forEach(function (card) {
                var hidden = filters.some(function (filter) { return filter.box.checked && card.matches(filter.selector); });
                card.style.display = hidden ? 'none' : '';
            });
        };
        filters.forEach(function (filter) {
            try { filter.box.checked = localStorage.getItem(filter.id) === '1'; } catch (e) {}
            filter.box.addEventListener('change', function () {
                try { localStorage.setItem(filter.id, filter.box.checked ? '1' : '0'); } catch (e) {}
                apply();
            });
        });
        apply();
    })();
    </script>

    <script>
    // initTimelineCardはlayouts/app.blade.php側の<script>で定義されるが、
    // そちらは@yield('content')より後にレンダリングされるため、ここでの即時実行では
    // 未定義エラーになる。DOMContentLoadedまで遅らせて確実に定義済みの状態で呼び出す。
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.timeline-card:not(.timeline-comment-card)').forEach(initTimelineCard);
        // コメントのカードには星やコメント欄が無いので、書いた人の名前（別ページへ飛ぶ）だけ
        document.querySelectorAll('.timeline-comment-card [data-nav-url]').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                window.location.href = el.dataset.navUrl;
            });
        });
    });

    // ブラウザのbfcacheから復元された場合（投稿詳細でコメントを追加後に「戻る」した時など）、
    // コメント数などがページ離脱時点のまま古くなっているため強制的に再読み込みする。
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            location.reload();
        }
    });

    // --- Pull to Refresh（ページ先頭で下にスワイプするとタイムラインを再読み込みする） ---
    (function () {
        const indicator = document.getElementById('timelinePullIndicator');
        let startY = 0;
        let pulling = false;

        window.addEventListener('touchstart', (e) => {
            if (window.scrollY === 0) {
                startY = e.touches[0].clientY;
                pulling = true;
            }
        }, { passive: true });

        window.addEventListener('touchmove', (e) => {
            if (!pulling) return;
            const diff = e.touches[0].clientY - startY;
            if (diff > 0 && window.scrollY === 0) {
                indicator.classList.add('is-visible');
            }
        }, { passive: true });

        window.addEventListener('touchend', (e) => {
            if (!pulling) return;
            pulling = false;
            if (indicator.classList.contains('is-visible')) {
                indicator.classList.add('is-spinning');
                location.reload();
            } else {
                indicator.classList.remove('is-visible');
            }
        });
    })();
    </script>
@endsection
