@extends('layouts.app')

@section('title', ['map' => 'My Map', 'stamps' => 'My Stamps'][request('only')] ?? 'My Statistics')
@section('og_title', 'My Statistics - Yuki Official')

@section('content')
@php
    // マイページの My Map・My Stamps から（?only=map / ?only=stamps）：そのタブと同じ内容だけを出す（全体の数字とタブは出さない）
    $onlyTab = in_array(request('only'), ['map', 'stamps'], true) ? request('only') : null;
    // プロフィール画面として、本人以外がこの統計を見ることがある（My Statistics を公開しているユーザー）。
    // 参加記録の一覧・詳細などの本人だけが開けるページへのリンクは、本人以外にはDatabaseのページ（公式の曲・アーティスト・ライブ）にし、
    // それが無いもの（自分で登録したアーティストなど）はリンクなしの文字にする。アーティスト別のstats・スタンプ帳は ?user= でその人の分を開く
    $isOwner = $isOwner ?? true;
    $asProfile = $asProfile ?? false;
    $refId = fn ($ref) => (int) substr((string) $ref, strpos((string) $ref, '-') + 1);
    $isOfficialRef = fn ($ref) => str_starts_with((string) $ref, 'official-');
    // マイページで作ったアーティストの曲は、見ている人に見えるアーティスト（公開か、見ている人が作ったもの）ならその曲のページへ
    $visibleUserArtistIds = $isOwner ? [] : \App\Models\UserArtist::where('visible', 1)->orWhere('external_user_id', (int) \Illuminate\Support\Facades\Auth::guard('external')->id())->pluck('id')->all();
    // 本人以外が見るときは、その人の参加記録のタブ（?user=）で開く
    $statsUserParam = ['tab' => 'mine', 'user' => $statsUser->id];
    $songUrl = fn ($ref, $artistRef = null) => $isOwner ? route('mypage.attendances.index', ['song_id' => $ref]) : ($isOfficialRef($ref) ? route('songs.show', ['id' => $refId($ref)] + $statsUserParam)
        : ($artistRef && in_array($refId($artistRef), $visibleUserArtistIds, true) ? route('mypage.user_songs.show', ['id' => $refId($ref)] + $statsUserParam) : null));
    // アーティスト名は、Yuki's Stats（Yuki's Setlists のそのアーティストの一覧へ）と同じく、その人の My Setlists のそのアーティストの一覧へ
    $artistUrl = fn ($ref) => route('mypage.attendances.index', ($isOwner ? [] : ['user_id' => $statsUser->id]) + ['artist_id' => $ref]);
    $artistStatsUrl = fn ($ref) => $isOwner ? route('mypage.stats.artist', $ref) : route('mypage.stats.artist', ['artistId' => $ref, 'user' => $statsUser->id]);
    $stampsUrl = fn ($ref) => $isOwner ? route('mypage.stats.stamps', $ref) : route('mypage.stats.stamps', ['artistId' => $ref, 'user' => $statsUser->id]);
    $link = fn ($url, $text) => $url ? '<a href="' . e($url) . '" class="stats-link">' . e($text) . '</a>' : e($text);
@endphp
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div class="element js-fadein">
                    @if ($asProfile)
                        <div class="profile-header">
                            @if ($statsUser->avatar_url)
                                <img src="{{ $statsUser->avatar_url }}" alt="" class="profile-avatar">
                            @else
                                <div class="profile-avatar profile-avatar--placeholder">@if ($statsUser->initial)<span class="profile-avatar-initial">{{ $statsUser->initial }}</span>@else<i class="fa-solid fa-user"></i>@endif</div>
                            @endif
                            <h1 class="stats-title" style="margin: 12px 0 0; font-size: 1.8rem;">{{ $statsUser->name ?: 'ゲスト' }}</h1>
                            @if ($statsUser->bio)
                                <p class="profile-bio">{{ $statsUser->bio }}</p>
                            @endif
                        </div>
                        <p class="stats-subtitle" style="margin-top: 20px;">参加したライブの記録</p>
                    @else
                    <div style="text-align: center;">
                        <h1 class="stats-title" style="margin-bottom: 0;">{{ ['map' => 'My Map', 'stamps' => 'My Stamps'][$onlyTab] ?? 'My Statistics' }}</h1>
                    </div>
                    <p class="stats-subtitle" style="margin-top: 10px;">{{ ['map' => '訪れた場所を探索', 'stamps' => '参加したライブのアーティストごとに、演奏された曲を集めよう'][$onlyTab] ?? '参加したライブの記録' }}</p>
                    @endif

                    <!-- Overall Stats Cards -->
                                        <div class="row stats-cards{{ $onlyTab ? ' is-only-tab-hidden' : '' }}">
                        <div class="col-md-3 col-sm-6 mb-4">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-ticket-alt"></i>
                                </div>
                                <div class="stat-value">{{ $overallStats['total_shows'] }}</div>
                                <div class="stat-label">Total Shows</div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-4">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="stat-value">{{ $overallStats['total_artists'] }}</div>
                                <div class="stat-label">Total Artists</div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-4">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-music"></i>
                                </div>
                                <div class="stat-value">{{ $overallStats['total_songs'] }}</div>
                                <div class="stat-label">Total Songs</div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-4">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-map-marker-alt"></i>
                                </div>
                                <div class="stat-value">{{ $overallStats['total_venues'] }}</div>
                                <div class="stat-label">Total Venues</div>
                            </div>
                        </div>
                    </div>

                    {{-- 全体のstatsと同じく、タブで分ける：Songs（曲）／Data（参加記録・アーティスト・時期）／Stamps（スタンプ帳）／Map（会場・都道府県）／Artists（アーティスト別のstatsへ移動） --}}
                    <div class="stats-tab-bar" @if ($onlyTab) style="display: none;" @endif>
                        <button type="button" class="stats-tab-btn is-active" data-stats-tab="songs">Songs</button>
                        <button type="button" class="stats-tab-btn" data-stats-tab="data">Data</button>
                        <button type="button" class="stats-tab-btn" data-stats-tab="stamps">Stamps</button>
                        <button type="button" class="stats-tab-btn" data-stats-tab="map">Map</button>
                        {{-- Artists：選んだアーティストのstatsに移動する --}}
                        @if (count($artistStats))
                        <select class="stats-tab-btn stats-tab-select" onchange="statsGoToArtist(this)">
                            <option value="" selected>All</option>
                            {{-- 初めてライブに行った順 --}}
                            @foreach ($tabArtistStats as $tabArtist)
                                <option value="{{ $artistStatsUrl($tabArtist['id']) }}">{{ $tabArtist['name'] }}</option>
                            @endforeach
                        </select>
                        @endif
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="songs">
                    <!-- Most Listened Songs Section -->
                    <div class="stats-section visible">
                        <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
                            <h2 class="section-title" style="text-align: center;">
                                <i class="fas fa-fire"></i> Most Listened Songs (<span id="mypageSongCountLabel">{{ count($topSongs) }}</span>)
    <span class="section-title-desc">参加したライブで聴いた回数が多い曲</span></h2>
                            {{-- 同じツアーに2回以上行っていなければ、数え方が変わらないのでチェックを出さない --}}
                            @if ($topSongs != $topSongsUnique)
                            <div class="unique-tour-toggle" style="margin-left: 0;">
                                <label class="unique-tour-label">
                                    <input type="checkbox" id="mypageUniqueTourCheckbox" class="unique-tour-checkbox">
                                    <span class="unique-tour-text">同ツアーを除く</span>
                                </label>
                            </div>
                            @endif
                        </div>
                        <div class="stats-table-container">
                            <table class="stats-table" id="mypageSongStatsTable">
                                <thead>
                                    <tr>
                                        <th class="rank-col">Rank</th>
                                        <th class="title-col">Song Title</th>
                                        <th>Artist</th>
                                        <th class="count-col">Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($topSongs as $index => $song)
                                        @php
                                            $showRank = $index === 0 || $topSongs[$index - 1]['count'] !== $song['count'];
                                            $actualRank = $index + 1;
                                        @endphp
                                        <tr class="{{ $index >= 10 ? 'hidden-row-songs' : '' }}">
                                            <td class="rank-col">
                                                @if ($showRank)
                                                    @if ($index === 0)
                                                        <span class="rank-badge gold">🏆</span>
                                                    @elseif ($index === 1)
                                                        <span class="rank-badge silver">🥈</span>
                                                    @elseif ($index === 2)
                                                        <span class="rank-badge bronze">🥉</span>
                                                    @else
                                                        <span class="rank-number">{{ $actualRank }}</span>
                                                    @endif
                                                @endif
                                            </td>
                                            <td class="song-title">
                                                {!! $link($songUrl($song['song_id'], $song['artist_id'] ?? null), $song['title']) !!}
                                            </td>
                                            <td class="artist-name">
                                                @if ($song['artist_id'])
                                                    {!! $link($artistUrl($song['artist_id']), $song['artist_name']) !!}
                                                @else
                                                    {{ $song['artist_name'] }}
                                                @endif
                                            </td>
                                            <td class="count-col">
                                                <span class="count-badge">{{ $song['count'] }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr class="table-empty-row">
                                            <td colspan="4">まだ参加したライブが記録されていません。</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                            <div class="show-more-container" id="mypageSongShowMoreContainer" style="{{ count($topSongs) > 10 ? '' : 'display: none;' }}">
                                <button class="show-more-btn" onclick="toggleSongRows(this)">
                                    Show More <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    @includeWhen(isset($topicHeardRevivals), 'stats._topics_listener', ['showFirstListens' => false, 'topicArtistUrl' => fn ($id) => $artistUrl('official-' . $id)]
                        + ($isOwner ? [] : ['topicSongUrl' => fn ($id) => route('songs.show', ['id' => $id] + $statsUserParam)]))
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="data" style="display: none;">
                    <!-- Artist Statistics Section -->
                    <div class="stats-section visible">
                        <div class="section-title-wrapper">
                            <h2 class="section-title">
                                <i class="fas fa-microphone"></i> Artist Statistics
    <span class="section-title-desc">参加したライブが多いアーティスト</span></h2>
                        </div>
                        <div class="stats-table-container">
                            <table class="stats-table">
                                <thead>
                                    <tr>
                                        <th class="rank-col">Rank</th>
                                        <th>Artist Name</th>
                                        <th class="count-col">Shows</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($artistStats as $index => $artist)
                                        @php
                                            $showRank = $index === 0 || $artistStats[$index - 1]['show_count'] !== $artist['show_count'];
                                            $actualRank = $index + 1;
                                        @endphp
                                        <tr class="{{ $index >= 10 ? 'hidden-row-artist' : '' }}">
                                            <td class="rank-col">
                                                @if ($showRank)
                                                    @if ($index === 0)
                                                        <span class="rank-badge gold">🏆</span>
                                                    @elseif ($index === 1)
                                                        <span class="rank-badge silver">🥈</span>
                                                    @elseif ($index === 2)
                                                        <span class="rank-badge bronze">🥉</span>
                                                    @else
                                                        <span class="rank-number">{{ $actualRank }}</span>
                                                    @endif
                                                @endif
                                            </td>
                                            <td class="artist-name">
                                                {!! $link($artistUrl($artist['id']), $artist['name']) !!}
                                            </td>
                                            <td class="count-col">
                                                <span class="count-badge">{{ $artist['show_count'] }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr class="table-empty-row">
                                            <td colspan="3">まだ参加したライブが記録されていません。</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                            @if (count($artistStats) > 10)
                                <div class="show-more-container">
                                    <button class="show-more-btn" onclick="toggleArtistStatsRows(this)">
                                        Show More <i class="fas fa-chevron-down"></i>
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Shows by Year Section -->
                    <div class="stats-section visible">
                        <h2 class="section-title">
                            <i class="fas fa-calendar-alt"></i> Shows by Year
    <span class="section-title-desc">参加したライブが多かった年</span></h2>
                        <div class="stats-table-container">
                            <table class="stats-table has-bar-indicator">
                                <thead>
                                    <tr>
                                        <th>Year</th>
                                        <th class="count-col">Shows</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($yearStats as $yearStat)
                                        <tr>
                                            <td class="year-col">{!! $link($isOwner ? route('mypage.attendances.index', ['year' => $yearStat->year]) : null, $yearStat->year) !!}</td>
                                            <td class="count-col">
                                                <div class="year-bar-container">
                                                    <div class="year-bar-wrapper">
                                                        <div class="year-bar" style="width: {{ ($yearStat->count / $yearStats->max('count')) * 100 }}%"></div>
                                                    </div>
                                                    <span class="year-count">{{ $yearStat->count }}</span>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr class="table-empty-row">
                                            <td colspan="2">まだ参加したライブが記録されていません。</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    </div>

                    {{-- Map：会場と都道府県のランキング。地図のページへのリンク --}}
                    <div class="stats-tab-panel" data-stats-panel="map" style="display: none;">
                        {{-- 地図のページへのリンク（いちばん上） --}}
                        <a href="{{ ($isOwner ? route('mypage.stats.map') : route('mypage.users.stats.map', ['user' => $statsUser])) }}" class="venue-map-banner">
                            <i class="fa-solid fa-map-location-dot"></i>
                            <span>{{ $isOwner ? 'My' : $statsUser->name . "'s" }} Map<small>あなただけの世界地図</small></span>
                            <i class="fa-solid fa-chevron-right"></i>
                        </a>
                    <!-- Top Venues Section -->
                    <div class="stats-section visible">
                        <h2 class="section-title">
                            <i class="fas fa-map-marker-alt"></i> Top Venues
    <span class="section-title-desc">よく行った会場</span></h2>
                        <div class="stats-table-container">
                            <table class="stats-table">
                                <thead>
                                    <tr>
                                        <th class="rank-col">Rank</th>
                                        <th>Venue</th>
                                        <th class="count-col">Visits</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($venueStats as $index => $venue)
                                        @php
                                            $showRank = $index === 0 || $venueStats[$index - 1]->count !== $venue->count;
                                            $actualRank = $index + 1;
                                        @endphp
                                        <tr>
                                            <td class="rank-col">
                                                @if ($showRank)
                                                    @if ($index === 0)
                                                        <span class="rank-badge gold">🏆</span>
                                                    @elseif ($index === 1)
                                                        <span class="rank-badge silver">🥈</span>
                                                    @elseif ($index === 2)
                                                        <span class="rank-badge bronze">🥉</span>
                                                    @else
                                                        <span class="rank-number">{{ $actualRank }}</span>
                                                    @endif
                                                @endif
                                            </td>
                                            <td class="venue-name">
                                                {!! $link(route('mypage.attendances.index', ($isOwner ? [] : ['user_id' => $statsUser->id]) + ['venue' => $venue->venue]), $venue->venue) !!}
                                            </td>
                                            <td class="count-col">
                                                <span class="count-badge">{{ $venue->count }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr class="table-empty-row">
                                            <td colspan="3">まだ参加したライブが記録されていません。</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @include('stats._prefecture_ranking', ['prefectureStats' => $prefectureStats, 'mapUrl' => ($isOwner ? route('mypage.stats.map') : route('mypage.users.stats.map', ['user' => $statsUser]))])
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="stamps" style="display: none;">
                    {{-- 参加記録が無くても、ほかのタブと同じく見出しと「まだ参加したライブが記録されていません。」を出す --}}
                        <!-- Live Stamp Book Section -->
                        <div class="stats-section visible">
                            <div class="section-title-wrapper">
                                <h2 class="section-title">
                                    <i class="fas fa-stamp"></i> Live Stamp Book
    <span class="section-title-desc">アーティストごとの、聴いた曲のスタンプ帳</span></h2>
                            </div>
                            <style>
                                @media (max-width: 768px) {
                                    .stamp-book-link-wrapper {
                                        justify-content: center !important;
                                    }
                                }
                            </style>
                            @if ($stampBookArtists->isEmpty())
                                <table class="stats-table"><tbody><tr class="table-empty-row"><td>まだ参加したライブが記録されていません。</td></tr></tbody></table>
                            @else
                            {{-- スタンプ帳のボタン（無いときは出さない。下の余白 30px が残って、文が上に寄って見えるため） --}}
                            <div class="stamp-book-link-wrapper" style="display: flex; gap: 12px; flex-wrap: wrap; justify-content: center;">
                                @foreach ($stampBookArtists as $artistStat)
                                    <a href="{{ $stampsUrl($artistStat['id']) }}" class="stamp-book-link">
                                        <i class="fas fa-stamp"></i> {{ $artistStat['name'] }}
                                    </a>
                                @endforeach
                            </div>
                            @endif
                        </div>

                        <!-- Unique Songs by Artist Section -->
                        <div class="stats-section visible">
                            {{-- 「演奏曲のみ」：スタンプ帳と同じく、ライブで演奏されたことがない曲を全曲から外した表に切り替える（変わるアーティストが無ければ出さない） --}}
                            @php $hasUnperformedArtist = $artistSongStats->contains(fn ($stat) => $stat['performed_total'] !== $stat['total_songs']); @endphp
                            <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
                            <h2 class="section-title">
                                <i class="fas fa-music"></i> Unique Songs by Artist
    <span class="section-title-desc">アーティストごとの、聴いた曲の数と全曲に対する割合</span></h2>
                            @if ($hasUnperformedArtist)
                            <div class="unique-tour-toggle" style="margin-left: 0;">
                                <label class="unique-tour-label">
                                    <input type="checkbox" id="artistSongStatsPerformedCheckbox" class="unique-tour-checkbox" autocomplete="off">
                                    <span class="unique-tour-text">演奏曲のみ</span>
                                </label>
                            </div>
                            @endif
                            </div>
                            <div class="stats-table-container">
                                @foreach ($hasUnperformedArtist ? ['all' => $artistSongStats, 'performed' => $artistSongStatsPerformed] : ['all' => $artistSongStats] as $statsKind => $artistSongStats)
                                <table class="stats-table has-ratio-count" data-artist-song-stats="{{ $statsKind }}" @if ($statsKind === 'performed') style="display: none;" @endif>
                                    <thead>
                                        <tr>
                                            <th class="rank-col">Rank</th>
                                            <th>Artist Name</th>
                                            <th class="count-col">Unique Songs</th>
                                            <th class="percentage-col">%</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($artistSongStats as $index => $artistStat)
                                        @php
                                            $showRank = $index === 0 || $artistSongStats[$index - 1]['percentage'] !== $artistStat['percentage'];
                                            $actualRank = $index + 1;
                                        @endphp
                                        <tr class="{{ $index >= 10 ? 'hidden-row-artist-song-stats' : '' }}">
                                            <td class="rank-col">
                                                @if ($showRank)
                                                    @if ($index === 0)
                                                        <span class="rank-badge gold">🏆</span>
                                                    @elseif ($index === 1)
                                                        <span class="rank-badge silver">🥈</span>
                                                    @elseif ($index === 2)
                                                        <span class="rank-badge bronze">🥉</span>
                                                    @else
                                                        <span class="rank-number">{{ $actualRank }}</span>
                                                    @endif
                                                @endif
                                            </td>
                                            <td class="artist-name">
                                                {!! $link($stampsUrl($artistStat['id']), $artistStat['name']) !!}
                                            </td>
                                            <td class="count-col">{{ $artistStat['unique_songs'] }} / {{ $artistStat['total_songs'] }}</td>
                                            <td class="percentage-col">
                                                <span class="count-badge">{{ $artistStat['percentage'] }}%</span>
                                            </td>
                                        </tr>
                                        @empty
                                        <tr class="table-empty-row">
                                            <td colspan="4">まだ参加したライブが記録されていません。</td>
                                        </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                                @endforeach
                                @if (count($artistSongStats) > 10)
                                <div class="show-more-container">
                                    <button class="show-more-btn" onclick="toggleArtistSongStatsRows(this)">
                                        Show More <i class="fas fa-chevron-down"></i>
                                    </button>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

@include('stats._tabs_script')
<script>
function toggleSongRows(button) {
    const hiddenRows = document.querySelectorAll('.hidden-row-songs');
    const isExpanded = button.classList.contains('expanded');

    hiddenRows.forEach(row => {
        row.style.display = isExpanded ? 'none' : 'table-row';
    });

    button.classList.toggle('expanded');
    button.innerHTML = isExpanded
        ? 'Show More <i class="fas fa-chevron-down"></i>'
        : 'Show Less <i class="fas fa-chevron-up"></i>';
}

function toggleArtistStatsRows(button) {
    const hiddenRows = document.querySelectorAll('.hidden-row-artist');
    const isExpanded = button.classList.contains('expanded');

    hiddenRows.forEach(row => {
        row.style.display = isExpanded ? 'none' : 'table-row';
    });

    button.classList.toggle('expanded');
    button.innerHTML = isExpanded
        ? 'Show More <i class="fas fa-chevron-down"></i>'
        : 'Show Less <i class="fas fa-chevron-up"></i>';
}

// Unique Songs by Artist - 演奏曲のみ（未演奏の曲を全曲から外した表に切り替える）
document.getElementById('artistSongStatsPerformedCheckbox')?.addEventListener('change', function () {
    document.querySelector('[data-artist-song-stats="all"]').style.display = this.checked ? 'none' : '';
    document.querySelector('[data-artist-song-stats="performed"]').style.display = this.checked ? '' : 'none';
});

function toggleArtistSongStatsRows(button) {
    const hiddenRows = document.querySelectorAll('.hidden-row-artist-song-stats');
    const isExpanded = button.classList.contains('expanded');

    hiddenRows.forEach(row => {
        row.style.display = isExpanded ? 'none' : 'table-row';
    });

    button.classList.toggle('expanded');
    button.innerHTML = isExpanded
        ? 'Show More <i class="fas fa-chevron-down"></i>'
        : 'Show Less <i class="fas fa-chevron-up"></i>';
}

// Most Listened Songs - Unique Tour Toggle
const mypageSongStatsData = @json($topSongs);
const mypageSongStatsUnique = @json($topSongsUnique);
@include('stats._other_rank_script')
// 順位の下に、同ツアーを除く／除かないのもう一方での順位（チェックがあるときだけ）
if (document.getElementById('mypageUniqueTourCheckbox')) {
    statsAddOtherRanks(document.querySelector('#mypageSongStatsTable tbody'), mypageSongStatsData, mypageSongStatsUnique);
}

document.getElementById('mypageUniqueTourCheckbox')?.addEventListener('change', function(e) {
    const useUnique = e.target.checked;
    const data = useUnique ? mypageSongStatsUnique : mypageSongStatsData;

    document.getElementById('mypageSongCountLabel').textContent = data.length;

    const showMoreBtn = document.querySelector('#mypageSongShowMoreContainer .show-more-btn');
    if (showMoreBtn) {
        showMoreBtn.classList.remove('expanded');
        showMoreBtn.innerHTML = 'Show More <i class="fas fa-chevron-down"></i>';
    }

    const showMoreContainer = document.getElementById('mypageSongShowMoreContainer');
    showMoreContainer.style.display = data.length > 10 ? '' : 'none';

    const tbody = document.querySelector('#mypageSongStatsTable tbody');
    tbody.innerHTML = '';

    if (data.length === 0) {
        tbody.innerHTML = '<tr class="table-empty-row"><td colspan="4">まだ参加したライブが記録されていません。</td></tr>';
        return;
    }

    data.forEach((song, index) => {
        const tr = document.createElement('tr');

        if (index >= 10) {
            tr.classList.add('hidden-row-songs');
        }

        const showRank = index === 0 || data[index - 1].count !== song.count;
        const actualRank = index + 1;

        let rankBadge = '';
        if (showRank) {
            if (index === 0) {
                rankBadge = '<span class="rank-badge gold">🏆</span>';
            } else if (index === 1) {
                rankBadge = '<span class="rank-badge silver">🥈</span>';
            } else if (index === 2) {
                rankBadge = '<span class="rank-badge bronze">🥉</span>';
            } else {
                rankBadge = '<span class="rank-number">' + actualRank + '</span>';
            }
        }

        // 本人以外が見るときは、公式の曲はDatabaseのページ、マイページで作ったアーティストの曲は見えるアーティストならその曲のページへ（上の表と同じ）
        const isOwner = @json($isOwner);
        const visibleUserArtistIds = @json($visibleUserArtistIds);
        const officialId = ref => String(ref).startsWith('official-') ? String(ref).slice(9) : null;
        const userId = ref => String(ref).startsWith('user-') ? Number(String(ref).slice(5)) : null;
        const statsUserQuery = '?tab=mine&user=' + @json($statsUser->id);
        const songHref = isOwner ? '/mypage/attendances?song_id=' + song.song_id : (officialId(song.song_id) ? '/database/songs/' + officialId(song.song_id) + statsUserQuery
            : (song.artist_id && visibleUserArtistIds.includes(userId(song.artist_id)) ? @json(url('/mypage/songs')) + '/' + userId(song.song_id) + statsUserQuery : null));
        const artistHref = !song.artist_id ? null : @json(route('mypage.attendances.index')) + '?' + (isOwner ? '' : 'user_id=' + @json($statsUser->id) + '&') + 'artist_id=' + encodeURIComponent(song.artist_id);
        const artistCell = artistHref ? '<a href="' + artistHref + '" class="stats-link">' + song.artist_name + '</a>' : song.artist_name;
        const songCell = songHref ? '<a href="' + songHref + '" class="stats-link">' + song.title + '</a>' : song.title;

        tr.innerHTML = `
            <td class="rank-col">${rankBadge}</td>
            <td class="song-title">
                ${songCell}
            </td>
            <td class="artist-name">${artistCell}</td>
            <td class="count-col">
                <span class="count-badge">${song.count}</span>
            </td>
        `;

        tbody.appendChild(tr);
    });
    statsAddOtherRanks(tbody, data, useUnique ? mypageSongStatsData : mypageSongStatsUnique);
});
</script>
@endsection
