@extends('layouts.app')

@section('title', $artist->name . ' - Statistics')
@section('og_title', $artist->name . ' Statistics - Yuki Official')

@section('content')
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div class="element js-fadein">
                    {{-- 見出しのアーティスト名から、そのアーティストの Yuki's Setlists へ（Stamp Book と同じ） --}}
                    <h1 class="stats-title"><a href="{{ url('/setlists/artists/' . $artist->id) }}" class="header-link">{{ $artist->name }} <i class="fa-solid fa-chevron-right header-link-arrow" aria-hidden="true"></i></a></h1>
                    <p class="stats-subtitle">Artist Analytics</p>

                    {{-- スタンプ帳と、このアーティストの Database（公式の演奏記録）の stats へのリンク --}}
                    @if ($hasStampBook || $hasDatabaseStats)
                    <div class="stamp-book-link-wrapper stats-link-row" style="margin: -18px 0 45px; display: flex; gap: 12px; flex-wrap: wrap; justify-content: center;">
                        @if ($hasStampBook)
                        <a href="{{ route('stats.stamps', $artist->id) }}" class="stamp-book-link">
                            <i class="fas fa-stamp"></i> Stamp Book
                        </a>
                        @endif
                        @if ($hasDatabaseStats)
                        <a href="{{ $databaseStatsUrl }}" class="stamp-book-link">
                            <i class="fas fa-database"></i> Database Stats
                        </a>
                        @endif
                    </div>
                    @endif

                    <!-- Overall Stats Cards -->
                    <div class="row stats-cards">
                        <div class="col-md-6 col-sm-6 mb-4">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-ticket-alt"></i>
                                </div>
                                <div class="stat-value">{{ $totalShows }}</div>
                                <div class="stat-label">Total Shows</div>
                            </div>
                        </div>
                        <div class="col-md-6 col-sm-6 mb-4">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-music"></i>
                                </div>
                                <div class="stat-value">{{ $totalSongs }}</div>
                                <div class="stat-label">Unique Songs</div>
                            </div>
                        </div>
                    </div>

                    {{-- 全体のstatsと同じタブ：Songs（曲）／Data（公演の年・会場）／Artists（ほかのアーティストへ切り替え）。スタンプ帳のボタンは見出しの下 --}}
                    <div class="stats-tab-bar">
                        <button type="button" class="stats-tab-btn is-active" data-stats-tab="songs">Songs</button>
                        {{-- 初めて生で聴いた曲（Recent First Listens・First Listens by Year）は別のタブ --}}
                        @if (isset($topicHeardRevivals) && (count($topicRecentFirst) || count($topicRecentFirstAll) || count($topicFirstHeard) || !empty($topicAlbumProgress['albums']) || !empty($topicAlbumProgress['singles']) || count($topicNotYetHeard ?? [])))
                        <button type="button" class="stats-tab-btn" data-stats-tab="first">First Listens</button>
                        @endif
                        <button type="button" class="stats-tab-btn" data-stats-tab="data">Data</button>
                        @if (count($tabArtists))
                        <select class="stats-tab-btn stats-tab-select" onchange="statsGoToArtist(this)" aria-label="Artists">
                            <option value="{{ url('/stats?tab=personal') }}">All</option>
                            {{-- Yuki's Setlists と同じく Live / Fes に分ける（それぞれ初めてライブに行った順） --}}
                            @foreach (\App\Support\SetlistArtistGroups::split($tabArtists) as $groupLabel => $groupArtists)
                                <optgroup label="{{ $groupLabel }}">
                                    @foreach ($groupArtists as $tabArtist)
                                        <option value="{{ $tabArtist['url'] }}" {{ $tabArtist['current'] ? 'selected' : '' }}>{{ $tabArtist['name'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @endif
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="songs">
                    <!-- Top Songs for Artist -->
                    <div class="stats-section visible">
                        <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
                            <h2 class="section-title" style="text-align: center;">
                                <i class="fas fa-fire"></i> Most Listened Songs (<span id="songCountLabel">{{ count($allSongs) }}</span>)
    <span class="section-title-desc">参加したライブで聴いた回数が多い曲</span></h2>
                            {{-- 同じツアーに2回以上行っていなければ、数え方が変わらないのでチェックを出さない --}}
                            @if ($allSongs != $allSongsUnique)
                            <div class="unique-tour-toggle" style="margin-left: 0;">
                                <label class="unique-tour-label">
                                    <input type="checkbox" id="uniqueTourCheckboxArtist" class="unique-tour-checkbox">
                                    <span class="unique-tour-text">同ツアーを除く</span>
                                </label>
                            </div>
                            @endif
                            {{-- 福山雅治のみ：DOUBLE ENCORE（弾き語り）で聴いた分を除いて数える --}}
                            @if ($isHikigatariArtist && $allSongs != $allSongsNoDoubleEncore)
                            <div class="unique-tour-toggle" style="margin-left: 0;">
                                <label class="unique-tour-label">
                                    <input type="checkbox" id="excludeDoubleEncoreArtist" class="unique-tour-checkbox">
                                    <span class="unique-tour-text">DOUBLE ENCOREを除く</span>
                                </label>
                            </div>
                            @endif
                        </div>
                        <div class="stats-table-container">
                            <table class="stats-table" id="artistSongStatsTable">
                                <thead>
                                    <tr>
                                        <th class="rank-col">Rank</th>
                                        <th>Song Title</th>
                                        <th class="count-col">Times</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($allSongs as $index => $song)
                                    @php
                                        $showRank = $index === 0 || $allSongs[$index - 1]['count'] !== $song['count'];
                                        $actualRank = $index + 1;
                                    @endphp
                                    <tr class="{{ $index >= 10 ? 'hidden-row-top-songs' : '' }}">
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
                                        <td class="count-col">
                                            <span class="count-badge">{{ $song['count'] }}</span>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <div class="show-more-container" id="showMoreContainer" style="{{ count($allSongs) > 10 ? '' : 'display: none;' }}">
                                <button class="show-more-btn" onclick="toggleTopSongRows(this)">
                                    Show More <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    @if ($isHikigatariArtist && count($doubleEncoreSongs))
                    <!-- DOUBLE ENCORE（福山雅治のみ。DOUBLE ENCOREは弾き語り） -->
                    <div class="stats-section visible">
                        <h2 class="section-title">
                            <i class="fas fa-guitar"></i> Most Listened DOUBLE ENCORE Songs ({{ count($doubleEncoreSongs) }})
    <span class="section-title-desc">DOUBLE ENCOREで聴いた回数が多い曲</span></h2>
                        <div class="stats-table-container">
                            <table class="stats-table">
                                <thead>
                                    <tr>
                                        <th class="rank-col">Rank</th>
                                        <th>Song Title</th>
                                        <th class="count-col">Times</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($doubleEncoreSongs as $index => $song)
                                    @php $showRank = $index === 0 || $doubleEncoreSongs[$index - 1]['count'] !== $song['count']; @endphp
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
                                                    <span class="rank-number">{{ $index + 1 }}</span>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="song-title">
                                            <a href="{{ url('/setlists/songs/' . $song['song_id']) }}" class="stats-link">{{ $song['title'] }}</a>
                                        </td>
                                        <td class="count-col">
                                            <span class="count-badge">{{ $song['count'] }}</span>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @endif

                    @includeWhen(isset($topicHeardRevivals), 'stats._topics_listener', ['topicPart' => 'main'])
                    </div>

                    @if (isset($topicHeardRevivals))
                    <div class="stats-tab-panel" data-stats-panel="first" style="display: none;">
                    @include('stats._topics_listener', ['topicPart' => 'first'])
                    @include('stats._topics_album_progress', ['albumStampUrl' => $hasStampBook ? route('stats.stamps', $artist->id) : null])
                    @include('stats._topics_not_heard')
                    </div>
                    @endif

                    <div class="stats-tab-panel" data-stats-panel="data" style="display: none;">
                        {{-- Playback（このアーティストのライブの全期間の振り返り）へのリンク。いちばん上（Map のタブの My Map と同じ形） --}}
                        <a href="{{ route('stats.playback', $artist->id) }}" class="venue-map-banner playback-banner">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                            <span>Playback<small>これまで参加したライブを振り返る</small></span>
                            <i class="fa-solid fa-chevron-right"></i>
                        </a>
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
                                        <th class="count-col">Show Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($yearStats as $yearData)
                                    <tr>
                                        <td class="year-col"><a href="{{ url('/setlists/artists/' . $artist->id) }}?year={{ $yearData->year }}" class="stats-link">{{ $yearData->year }}</a></td>
                                        <td class="count-col">
                                            <div class="year-bar-container">
                                                <div class="year-bar-wrapper">
                                                    <div class="year-bar" style="width: {{ ($yearData->count / $yearStats->max('count')) * 100 }}%"></div>
                                                </div>
                                                <span class="year-count">{{ $yearData->count }}</span>
                                            </div>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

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
                                    @foreach($venueStats as $index => $venue)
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
                                        <td class="song-title">
                                            <a href="{{ url('/setlists/artists/' . $artist->id) }}?venue={{ urlencode($venue->venue) }}" class="stats-link">{{ $venue->venue }}</a>
                                        </td>
                                        <td class="count-col">
                                            <span class="count-badge">{{ $venue->count }}</span>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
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
function toggleTopSongRows(button) {
    const hiddenRows = document.querySelectorAll('.hidden-row-top-songs');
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
const allSongsData = @json($allSongs);
const allSongsUnique = @json($allSongsUnique);
// 福山雅治のみ：DOUBLE ENCOREを除いた版（同ツアーを除くと組み合わせられる）
const allSongsNoDoubleEncore = @json($allSongsNoDoubleEncore);
const allSongsUniqueNoDoubleEncore = @json($allSongsUniqueNoDoubleEncore);
@include('stats._other_rank_script')

function renderArtistSongs() {
    const useUnique = document.getElementById('uniqueTourCheckboxArtist')?.checked || false;
    const excludeDoubleEncore = document.getElementById('excludeDoubleEncoreArtist')?.checked || false;
    const data = excludeDoubleEncore
        ? (useUnique ? allSongsUniqueNoDoubleEncore : allSongsNoDoubleEncore)
        : (useUnique ? allSongsUnique : allSongsData);

    // Update song count label
    document.getElementById('songCountLabel').textContent = data.length;

    // Reset show more button state
    const showMoreBtn = document.querySelector('.show-more-btn');
    if (showMoreBtn) {
        showMoreBtn.classList.remove('expanded');
        showMoreBtn.innerHTML = 'Show More <i class="fas fa-chevron-down"></i>';
    }

    // Update show more container visibility
    const showMoreContainer = document.getElementById('showMoreContainer');
    if (data.length > 10) {
        showMoreContainer.style.display = '';
    } else {
        showMoreContainer.style.display = 'none';
    }

    const tbody = document.querySelector('#artistSongStatsTable tbody');
    tbody.innerHTML = '';

    data.forEach((song, index) => {
        const tr = document.createElement('tr');

        // Hide rows after 10
        if (index >= 10) {
            tr.classList.add('hidden-row-top-songs');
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
            <td class="count-col">
                <span class="count-badge">${song.count}</span>
            </td>
        `;

        tbody.appendChild(tr);
    });
    // 順位の下に、同ツアーを除く／除かないのもう一方での順位（DOUBLE ENCOREを除くはそのまま）。チェックがあるときだけ
    if (document.getElementById('uniqueTourCheckboxArtist')) {
        const other = excludeDoubleEncore
            ? (useUnique ? allSongsNoDoubleEncore : allSongsUniqueNoDoubleEncore)
            : (useUnique ? allSongsData : allSongsUnique);
        statsAddOtherRanks(tbody, data, other);
    }
}

if (document.getElementById('uniqueTourCheckboxArtist')) {
    statsAddOtherRanks(document.querySelector('#artistSongStatsTable tbody'), allSongsData, allSongsUnique);
}
document.getElementById('uniqueTourCheckboxArtist')?.addEventListener('change', renderArtistSongs);
document.getElementById('excludeDoubleEncoreArtist')?.addEventListener('change', renderArtistSongs);
</script>
@endsection
