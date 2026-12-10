@extends('layouts.app')

@section('title', "Yuki's Statistics")
@section('og_title', "Yuki's Statistics - Yuki Official")
@section('og_description', 'Live attendance statistics and analytics')

@section('content')
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div class="element js-fadein">
                    {{-- Yuki's Map・Yuki's Stamps（マイページの My Map・My Stamps から ?only=map / ?only=stamps）：そのタブと同じ内容だけを出す（全体の数字とタブは出さない） --}}
                    @php $onlyTab = in_array(request('only'), ['map', 'stamps'], true) ? request('only') : null; @endphp
                    <h1 class="stats-title">{{ ['map' => "Yuki's Map", 'stamps' => "Yuki's Stamps"][$onlyTab] ?? "Yuki's Statistics" }}</h1>
                    <p class="stats-subtitle">{{ ['map' => '訪れた場所を探索', 'stamps' => '参加したライブのアーティストごとに、演奏された曲を集めよう'][$onlyTab] ?? 'ライブ参加履歴とデータ分析' }}</p>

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

                    {{-- 集計をタブで分ける：Songs（曲）／Data（アーティスト・時期）／Stamps（スタンプ帳）／Map（会場・都道府県）／Artists（アーティスト別のstatsへ移動） --}}
                    <div class="stats-tab-bar" @if ($onlyTab) style="display: none;" @endif>
                        <button type="button" class="stats-tab-btn is-active" data-stats-tab="songs">Songs</button>
                        <button type="button" class="stats-tab-btn" data-stats-tab="data">Data</button>
                        <button type="button" class="stats-tab-btn" data-stats-tab="stamps">Stamps</button>
                        <button type="button" class="stats-tab-btn" data-stats-tab="map">Map</button>
                        {{-- Artists：選んだアーティストのstatsに移動する --}}
                        @if (count($artistStats))
                        <select class="stats-tab-btn stats-tab-select" onchange="statsGoToArtist(this)">
                            <option value="" selected>All</option>
                            {{-- Yuki's Setlists と同じく Live / Fes に分け、それぞれ初めてライブに行った順 --}}
                            @foreach (\App\Support\SetlistArtistGroups::split(collect($artistStats)->sortBy('first_date')) as $groupLabel => $groupArtists)
                                <optgroup label="{{ $groupLabel }}">
                                    @foreach ($groupArtists as $tabArtist)
                                        <option value="{{ route('stats.artist', $tabArtist['id']) }}">{{ $tabArtist['name'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @endif
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="songs">
                    <!-- Most Listened Songs Section -->
                    <div class="stats-section visible">
                        <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
                            <h2 class="section-title" style="text-align: center;">
                                <i class="fas fa-fire"></i> Most Listened Songs
    <span class="section-title-desc">参加したライブで聴いた回数が多い曲</span></h2>
                            {{-- 同じツアーに2回以上行っていなければ、数え方が変わらないのでチェックを出さない --}}
                            @if ($songStats != $songStatsUnique)
                            <div class="unique-tour-toggle" style="margin-left: 0;">
                                <label class="unique-tour-label">
                                    <input type="checkbox" id="uniqueTourCheckbox" class="unique-tour-checkbox">
                                    <span class="unique-tour-text">同ツアーを除く</span>
                                </label>
                            </div>
                            @endif
                        </div>
                        <div class="stats-table-container">
                            <table class="stats-table" id="songStatsTable">
                                <thead>
                                    <tr>
                                        <th class="rank-col">Rank</th>
                                        <th class="title-col">Song Title</th>
                                        <th>Artist</th>
                                        <th class="count-col">Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($songStats as $index => $song)
                                    @php
                                        $showRank = $index === 0 || $songStats[$index - 1]['count'] !== $song['count'];
                                        $actualRank = $index + 1;
                                    @endphp
                                    <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                                        <td class="rank-col">
                                            @if($showRank)
                                                @if($index === 0)
                                                    <span class="rank-badge gold">🏆</span>
                                                @elseif($index === 1)
                                                    <span class="rank-badge silver">🥈</span>
                                                @elseif($index === 2)
                                                    <span class="rank-badge bronze">🥉</span>
                                                @else
                                                    <span class="rank-number">{{ $actualRank }}</span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="song-title">
                                            <a href="{{ url('/setlists/songs/' . $song['song_id']) }}" class="stats-link">{{ $song['title'] }}</a>
                                        </td>
                                        <td class="artist-name">
                                            <a href="{{ url('/setlists/artists/' . $song['artist_id']) }}" class="stats-link">{{ $song['artist_name'] }}</a>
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
                            @include('stats._show_more', ['count' => max(count($songStats), count($songStatsUnique))])
                        </div>
                    </div>

                    @includeWhen(isset($topicHeardRevivals), 'stats._topics_listener', ['showFirstListens' => false, 'topicArtistUrl' => fn ($id) => url('/setlists/artists/' . $id)])
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="data" style="display: none;">
                    <!-- Artist Statistics Section -->
                    <div class="stats-section visible">
                        <h2 class="section-title">
                            <i class="fas fa-microphone"></i> Artist Statistics
    <span class="section-title-desc">参加したライブが多いアーティスト</span></h2>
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
                                    @forelse($artistStats as $index => $artist)
                                    @php
                                        $showRank = $index === 0 || $artistStats[$index - 1]['show_count'] !== $artist['show_count'];
                                        $actualRank = $index + 1;
                                    @endphp
                                    <tr class="{{ $index >= 10 ? 'hidden-row' : '' }}">
                                        <td class="rank-col">
                                            @if($showRank)
                                                @if($index === 0)
                                                    <span class="rank-badge gold">🏆</span>
                                                @elseif($index === 1)
                                                    <span class="rank-badge silver">🥈</span>
                                                @elseif($index === 2)
                                                    <span class="rank-badge bronze">🥉</span>
                                                @else
                                                    <span class="rank-number">{{ $actualRank }}</span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="artist-name">
                                            <a href="{{ url('/setlists/artists/' . $artist['id']) }}" class="stats-link">{{ $artist['name'] }}</a>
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
                            @if(count($artistStats) > 10)
                            <div class="show-more-container">
                                <button class="show-more-btn" onclick="toggleArtistRows(this)">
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
                                    @forelse($yearStats as $yearStat)
                                    <tr>
                                        <td class="year-col"><a href="{{ url('/setlists/years/' . $yearStat->year) }}" class="stats-link">{{ $yearStat->year }}</a></td>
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

                    <!-- Shows by Month Section -->
                    <div class="stats-section visible">
                        <h2 class="section-title">
                            <i class="fas fa-chart-bar"></i> Shows by Month
    <span class="section-title-desc">参加したライブが多かった月</span></h2>
                        <div class="stats-table-container">
                            <table class="stats-table has-bar-indicator">
                                <thead>
                                    <tr>
                                        <th>Month</th>
                                        <th class="count-col">Shows</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($monthStats as $monthStat)
                                    <tr>
                                        <td class="year-col">{{ $monthStat->month }}</td>
                                        <td class="count-col">
                                            <div class="year-bar-container">
                                                <div class="year-bar-wrapper">
                                                    <div class="year-bar" style="width: {{ $monthStats->max('count') > 0 ? ($monthStat->count / $monthStats->max('count')) * 100 : 0 }}%"></div>
                                                </div>
                                                <span class="year-count">{{ $monthStat->count }}</span>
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
                        <a href="{{ route('stats.map') }}" class="venue-map-banner">
                            <i class="fa-solid fa-map-location-dot"></i>
                            <span>Venue Map<small>行った会場の都道府県の日本地図</small></span>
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
                                    @forelse($venueStats as $index => $venue)
                                    @php
                                        $showRank = $index === 0 || $venueStats[$index - 1]->count !== $venue->count;
                                        $actualRank = $index + 1;
                                    @endphp
                                    <tr>
                                        <td class="rank-col">
                                            @if($showRank)
                                                @if($index === 0)
                                                    <span class="rank-badge gold">🏆</span>
                                                @elseif($index === 1)
                                                    <span class="rank-badge silver">🥈</span>
                                                @elseif($index === 2)
                                                    <span class="rank-badge bronze">🥉</span>
                                                @else
                                                    <span class="rank-number">{{ $actualRank }}</span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="venue-name">
                                            <a href="{{ url('/venue') }}?keyword={{ urlencode($venue->venue) }}" class="stats-link">{{ $venue->venue }}</a>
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

                    @include('stats._prefecture_ranking', ['prefectureStats' => $prefectureStats, 'mapUrl' => route('stats.map')])
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="stamps" style="display: none;">
                    @php
                        $stampBookArtists = collect($artistStats)->filter(fn($a) => isset($artistIdsWithDbSongs[$a['id']]));
                    @endphp
                    @if ($stampBookArtists->isNotEmpty())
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
                            <div class="stamp-book-link-wrapper" style="display: flex; gap: 12px; flex-wrap: wrap; justify-content: center;">
                                @foreach ($stampBookArtists as $artistStat)
                                    <a href="{{ route('stats.stamps', $artistStat['id']) }}" class="stamp-book-link">
                                        <i class="fas fa-stamp"></i> {{ $artistStat['name'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if (isset($stampBookSongStats) && $stampBookSongStats->isNotEmpty())
                        <!-- Unique Songs by Artist Section -->
                        <div class="stats-section visible">
                            {{-- 「演奏曲のみ」：スタンプ帳と同じく、ライブで演奏されたことがない曲を全曲から外した表に切り替える（変わるアーティストが無ければ出さない） --}}
                            @php $hasUnperformedArtist = $stampBookSongStats->contains(fn ($stat) => $stat['performed_total'] !== $stat['total_count']); @endphp
                            <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
                            <h2 class="section-title">
                                <i class="fas fa-music"></i> Unique Songs by Artist
    <span class="section-title-desc">アーティストごとの、聴いた曲の数と全曲に対する割合</span></h2>
                            @if ($hasUnperformedArtist)
                            <div class="unique-tour-toggle" style="margin-left: 0;">
                                <label class="unique-tour-label">
                                    <input type="checkbox" id="stampSongStatsPerformedCheckbox" class="unique-tour-checkbox" autocomplete="off">
                                    <span class="unique-tour-text">演奏曲のみ</span>
                                </label>
                            </div>
                            @endif
                            </div>
                            <div class="stats-table-container">
                                @foreach ($hasUnperformedArtist ? ['all' => $stampBookSongStats, 'performed' => $stampBookSongStatsPerformed] : ['all' => $stampBookSongStats] as $statsKind => $stampBookSongStats)
                                <table class="stats-table has-ratio-count" data-stamp-song-stats="{{ $statsKind }}" @if ($statsKind === 'performed') style="display: none;" @endif>
                                    <thead>
                                        <tr>
                                            <th class="rank-col">Rank</th>
                                            <th>Artist Name</th>
                                            <th class="count-col">Unique Songs</th>
                                            <th class="percentage-col">%</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($stampBookSongStats as $index => $artistStat)
                                        @php
                                            $showRank = $index === 0 || $stampBookSongStats[$index - 1]['percentage'] !== $artistStat['percentage'];
                                            $actualRank = $index + 1;
                                        @endphp
                                        <tr class="{{ $index >= 10 ? 'hidden-row-song-stats' : '' }}">
                                            <td class="rank-col">
                                                @if($showRank)
                                                    @if($index === 0)
                                                        <span class="rank-badge gold">🏆</span>
                                                    @elseif($index === 1)
                                                        <span class="rank-badge silver">🥈</span>
                                                    @elseif($index === 2)
                                                        <span class="rank-badge bronze">🥉</span>
                                                    @else
                                                        <span class="rank-number">{{ $actualRank }}</span>
                                                    @endif
                                                @endif
                                            </td>
                                            <td class="artist-name">
                                                <a href="{{ url('/setlists/artists/' . $artistStat['id']) }}" class="stats-link">{{ $artistStat['name'] }}</a>
                                            </td>
                                            <td class="count-col">{{ $artistStat['done_count'] }} / {{ $artistStat['total_count'] }}</td>
                                            <td class="percentage-col">
                                                <span class="count-badge">{{ $artistStat['percentage'] }}%</span>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @endforeach
                                @if(count($stampBookSongStats) > 10)
                                <div class="show-more-container">
                                    <button class="show-more-btn" onclick="toggleStampBookSongStatsRows(this)">
                                        Show More <i class="fas fa-chevron-down"></i>
                                    </button>
                                </div>
                                @endif
                            </div>
                        </div>
                    @endif
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

<!-- Footer -->
<div class="footer-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-9">
                <div class="footer">
                    <div class="footer-title">
                        Yuki Yoshida Official Website
                    </div>
                    <a href="{{ url('/#news') }}">News</a>・
                    <a href="{{ url('/#music') }}">Music</a>・
                    <a href="{{ url('/#profile') }}">Profile</a>・
                    <a href="{{ url('/#radio') }}">Radio</a>・
                    <a href="https://ameblo.jp/y2-world" target="_blank">Blog</a>・
                    <a href="{{ url('/admin') }}" target="_blank">Admin</a>
                    <br>
                    <div class="footer-copyright">©2024 y2 records inc.</div>
                </div>
            </div>
            <br>
        </div>
    </div>
</div>

@include('stats._tabs_script')
<script>
function toggleArtistRows(button) {
    const hiddenRows = document.querySelectorAll('.hidden-row');
    const isExpanded = button.classList.contains('expanded');

    hiddenRows.forEach(row => {
        row.style.display = isExpanded ? 'none' : 'table-row';
    });

    button.classList.toggle('expanded');
    button.innerHTML = isExpanded
        ? 'Show More <i class="fas fa-chevron-down"></i>'
        : 'Show Less <i class="fas fa-chevron-up"></i>';
}

function toggleStampBookSongStatsRows(button) {
    const hiddenRows = document.querySelectorAll('.hidden-row-song-stats');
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
document.getElementById('stampSongStatsPerformedCheckbox')?.addEventListener('change', function () {
    document.querySelector('[data-stamp-song-stats="all"]').style.display = this.checked ? 'none' : '';
    document.querySelector('[data-stamp-song-stats="performed"]').style.display = this.checked ? '' : 'none';
});

// Most Listened Songs - Unique Tour Toggle
@include('stats._other_rank_script')
const songStatsData = @json($songStats);
const songStatsUnique = @json($songStatsUnique);
// 順位の下に、同ツアーを除く／除かないのもう一方での順位（チェックがあるときだけ）
// 表は25曲までなので、順位は全曲の回数（songRankCounts）で決める
const songRankCounts = @json($songRankCounts);
if (document.getElementById('uniqueTourCheckbox')) {
    statsAddOtherRanks(document.querySelector('#songStatsTable tbody'), songRankCounts.normal, songRankCounts.unique);
}

document.getElementById('uniqueTourCheckbox')?.addEventListener('change', function(e) {
    const useUnique = e.target.checked;
    const data = useUnique ? songStatsUnique : songStatsData;

    const tbody = document.querySelector('#songStatsTable tbody');
    tbody.innerHTML = '';

    // 11曲目からは Show More で開く行（開いていれば出したまま）
    const expanded = document.querySelector('#songStatsTable')?.closest('.stats-section')?.querySelector('.show-more-btn')?.classList.contains('expanded');
    data.forEach((song, index) => {
        const tr = document.createElement('tr');
        if (index >= 10) {
            tr.setAttribute('data-more', '1');
            if (!expanded) tr.style.display = 'none';
        }

        // Check if we should show rank (first item or count different from previous)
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

        tr.innerHTML = `
            <td class="rank-col">${rankBadge}</td>
            <td class="song-title">
                <a href="/setlists/songs/${song.song_id}" class="stats-link">${song.title}</a>
            </td>
            <td class="artist-name">
                <a href="/setlists/artists/${song.artist_id}" class="stats-link">${song.artist_name}</a>
            </td>
            <td class="count-col">
                <span class="count-badge">${song.count}</span>
            </td>
        `;

        tbody.appendChild(tr);
    });
    statsAddOtherRanks(tbody, useUnique ? songRankCounts.unique : songRankCounts.normal, useUnique ? songRankCounts.normal : songRankCounts.unique);
});
</script>
@endsection
