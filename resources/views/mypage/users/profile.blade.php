@extends('layouts.app')

@section('title', ($user->name ?: 'ゲスト') . ' - Profile')
@section('og_title', ($user->name ?: 'ゲスト') . ' - Yuki Official')

@section('content')
<div class="stats-wrapper profile-page">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-8">
                <div class="element js-fadein">
                    <div class="profile-header">
                        @if ($user->avatar_url)
                            <img src="{{ $user->avatar_url }}" alt="" class="profile-avatar">
                        @else
                            <div class="profile-avatar profile-avatar--placeholder">
                                <i class="fa-solid fa-user"></i>
                            </div>
                        @endif
                        <h1 class="stats-title profile-page-name">{{ $user->name ?: 'ゲスト' }}</h1>
                        @if ($user->bio)
                            <p class="profile-bio">{{ $user->bio }}</p>
                        @endif
                        <div class="profile-page-links">
                            <a href="{{ $statsUrl }}" class="profile-page-button"><i class="fa-solid fa-chart-simple"></i> Stats</a>
                            @if ($isOwner)
                                <a href="{{ route('mypage.settings.section', 'profile') }}" class="profile-page-button is-sub"><i class="fa-solid fa-pen"></i> プロフィールを編集</a>
                            @endif
                        </div>
                    </div>

                    <div class="row stats-cards" style="margin-top: 30px;">
                        <div class="col-4">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-ticket-alt"></i>
                                </div>
                                <div class="stat-value">{{ $overallStats['total_shows'] }}</div>
                                <div class="stat-label">Shows</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="stat-value">{{ $overallStats['total_artists'] }}</div>
                                <div class="stat-label">Artists</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-map-marker-alt"></i>
                                </div>
                                <div class="stat-value">{{ $overallStats['total_venues'] }}</div>
                                <div class="stat-label">Venues</div>
                            </div>
                        </div>
                    </div>

                    @if ($recentShows->isNotEmpty())
                        <div class="stats-section visible" style="margin-top: 20px;">
                            <h2 class="section-title">
                                <i class="fas fa-calendar-check"></i> Recent Shows
                                <span class="section-title-desc">最近の参加記録</span></h2>
                            <div class="live-list-cards">
                                @foreach ($recentShows as $show)
                                    <div class="live-list-card{{ !empty($show['cover_image_url']) ? ' has-cover' : '' }}" @if ($loop->index >= 3) data-read-more hidden @endif
                                        @if (!empty($show['cover_image_url'])) style="--cover-image: url('{{ $show['cover_image_url'] }}');" @endif>
                                        <div class="live-list-card-top">
                                            <span class="live-list-card-date">{{ $show['date'] }}</span>
                                        </div>
                                        @if ($show['artist_name'])
                                            <span class="live-list-card-artist">{{ $show['artist_name'] }}</span>
                                        @endif
                                        <a class="live-list-card-title" href="{{ $show['url'] }}">{{ $show['title'] }}</a>
                                        @if ($show['venue'])
                                            <span class="live-list-card-venue"><i class="fa-solid fa-location-dot"></i> {{ $show['venue'] }}</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            @if ($recentShows->count() > 3)
                                <div class="show-more-container">
                                    <button type="button" class="show-more-btn js-read-more">Show More <i class="fas fa-chevron-down"></i></button>
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($recentComments->isNotEmpty())
                        <div class="stats-section visible" style="margin-top: 20px;">
                            <h2 class="section-title">
                                <i class="fa-regular fa-comment"></i> Recent Comments
                                <span class="section-title-desc">最近のコメント</span></h2>
                            <div class="live-list-cards">
                                @foreach ($recentComments as $comment)
                                    @php
                                        $target = $comment->attendance;
                                        $targetTour = $target->attendedTour;
                                    @endphp
                                    <div class="live-list-card" @if ($loop->index >= 3) data-read-more hidden @endif>
                                        <div class="live-list-card-top">
                                            <span class="profile-page-comment-to"><i class="fa-regular fa-comment"></i> {{ $target->externalUser?->name ?: 'ゲスト' }}さんの投稿にコメント</span>
                                            <span>{{ $comment->created_at->format('Y.m.d H:i') }}</span>
                                        </div>
                                        <p class="profile-page-comment-body">{{ $comment->body }}</p>
                                        {{-- コメント先の投稿は引用の線（Timeline のコメントと同じ） --}}
                                        <div class="profile-page-comment-target">
                                            <span class="live-list-card-artist">{{ $targetTour->artist->name }}</span>
                                            <a class="live-list-card-title" href="{{ route('mypage.attendances.show', $target) }}">{{ $targetTour->title ?? '-' }}</a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @if ($recentComments->count() > 3)
                                <div class="show-more-container">
                                    <button type="button" class="show-more-btn js-read-more">Show More <i class="fas fa-chevron-down"></i></button>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.profile-header {
    text-align: center;
}
.profile-avatar {
    display: block;
    width: 96px;
    height: 96px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid rgba(255, 255, 255, 0.4);
    margin: 0 auto;
}
.profile-avatar--placeholder {
    width: 96px;
    height: 96px;
    border-radius: 50%;
    border: 3px solid rgba(255, 255, 255, 0.4);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto;
    background: rgba(255, 255, 255, 0.15);
    color: rgba(255, 255, 255, 0.7);
    font-size: 2.2rem;
}
.profile-bio {
    color: rgba(255, 255, 255, 0.85);
    font-size: 0.9rem;
    margin-top: 10px;
    max-width: 480px;
    margin-left: auto;
    margin-right: auto;
    white-space: pre-wrap;
}
.profile-page-links {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 16px;
}
.profile-page-button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 18px;
    border: 1px solid #fff;
    border-radius: 20px;
    background: #fff;
    color: #764ba2;
    font-size: 0.85rem;
    text-decoration: none;
}
.profile-page-button:hover {
    color: #764ba2;
    opacity: 0.85;
    text-decoration: none;
}
.profile-page-button.is-sub {
    background: transparent;
    color: #fff;
}
.profile-page-button.is-sub:hover {
    color: #fff;
}
/* Show More で開くまで隠しておくカード（カードの display: flex より優先） */
.live-list-card[hidden] {
    display: none;
}
.profile-page-comment-to {
    color: #888;
}
.profile-page-comment-target {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    padding-left: 10px;
    border-left: 3px solid #ede7f6;
}
.profile-page-comment-body {
    margin: 2px 0 4px;
    color: #333;
    font-size: 0.9rem;
    white-space: pre-line;
    overflow-wrap: anywhere;
}
.profile-page .profile-page-name {
    margin: 12px 0 0;
    font-size: 1.8rem;
}
/* スマホ：名前は Stats のタイトルと同じ大きさ、3つの数字のパネルの間は Stats と同じ 10px */
@media (max-width: 767px) {
    .profile-page .profile-page-name {
        font-size: 1.6rem;
    }
    .profile-page .stats-cards {
        margin-left: -5px;
        margin-right: -5px;
    }
    .profile-page .stats-cards > .col-4 {
        padding-left: 5px;
        padding-right: 5px;
    }
}
/* カードの文字は Timeline の投稿・コメントのカードと同じ大きさ（スマホも PC も） */
.profile-page .live-list-card-top {
    font-size: 0.7rem;
}
.profile-page .profile-page-comment-to {
    font-size: 0.75rem;
}
.profile-page .live-list-card-artist {
    font-size: 0.85rem;
}
.profile-page .live-list-card-title {
    font-size: 1.1rem;
}
.profile-page .live-list-card-venue {
    font-size: 0.8rem;
}
.profile-page .profile-page-comment-body {
    font-size: 0.85rem;
}
.profile-page .profile-page-comment-target .live-list-card-title {
    font-size: 0.9rem;
}
</style>

<script>
// 最近の参加記録・最近のコメント：4件目から下を開く・閉じる
document.querySelectorAll('.js-read-more').forEach(function (button) {
    button.addEventListener('click', function () {
        const section = button.closest('.stats-section');
        const expanded = button.classList.toggle('expanded');
        section.querySelectorAll('[data-read-more]').forEach(function (card) { card.hidden = !expanded; });
        button.innerHTML = expanded ? 'Show Less <i class="fas fa-chevron-up"></i>' : 'Show More <i class="fas fa-chevron-down"></i>';
    });
});
</script>
@endsection
