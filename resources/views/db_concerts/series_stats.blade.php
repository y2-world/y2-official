@extends('layouts.app')
@section('title', $name . ' Statistics')
@section('og_title', $name . ' Statistics - Yuki Official')
@section('content')
{{-- シリーズの Stats のページ（シリーズのページの見出しの Stats のアイコンから）。Database の Stats のページと同じレイアウト。
     項目は Database の Stats と同じもののうち、シリーズで意味のあるものだけ（LiveSeries::dbStats）。タブの振り分けも同じ --}}
@php
    $rankCell = function (array $list, int $index, string $key = 'count') {
        if ($index > 0 && $list[$index - 1][$key] === $list[$index][$key]) {
            return '';
        }
        return [0 => '<span class="rank-badge gold">🏆</span>', 1 => '<span class="rank-badge silver">🥈</span>', 2 => '<span class="rank-badge bronze">🥉</span>'][$index] ?? '<span class="rank-number">' . ($index + 1) . '</span>';
    };
    $songLink = fn ($song) => '<a href="' . e(url('/database/songs/' . $song['song_id'])) . '" class="stats-link">' . e($song['title']) . '</a>';
    $showLink = fn ($row) => e(substr((string) $row['date1'], 0, 4)) . ' - <a href="' . e($row['url']) . '" class="stats-link">' . e($row['title']) . '</a>';
    // PC は「年 - 回」を小さい文字で、スマホは1曲を2〜3段に分ける（Database の Stats と同じ。PC .topic-pc／スマホ .topic-sp）
    $showLine = fn ($row) => '<span style="font-size: 0.85em;">' . $showLink($row) . '</span>';
    $yearsText = fn ($row) => number_format($row['years'], 1) . '年';
    // タブごとの曲のランキング（Database の Stats と同じ振り分け）
    $songRankings = [
        ['rows' => $stats['songs'], 'icon' => 'fa-fire', 'title' => 'Most Performed Songs', 'desc' => '演奏された回の多い曲'],
        ['rows' => $stats['doubleEncore'], 'icon' => 'fa-guitar', 'title' => 'Most Performed DOUBLE ENCORE Songs', 'desc' => 'DOUBLE ENCORE で演奏された回の多い曲'],
    ];
    $setlistRankings = [
        ['rows' => $stats['opening'], 'icon' => 'fa-play', 'title' => 'Most Used Opening Songs', 'desc' => '1曲目に演奏された回の多い曲'],
        ['rows' => $stats['closing'], 'icon' => 'fa-flag-checkered', 'title' => 'Most Used Closing Songs', 'desc' => '本編の最後に演奏された回の多い曲'],
        ['rows' => $stats['encore'], 'icon' => 'fa-star', 'title' => 'Most Performed Encore Songs', 'desc' => 'アンコールで演奏された回の多い曲'],
    ];
    $venueRows = collect($stats['venues'])->map(fn ($count, $venue) => ['venue' => $venue, 'count' => $count])->values()->all();
@endphp
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div class="element js-fadein">
                    {{-- 見出しのシリーズ名から、シリーズのページへ --}}
                    <h1 class="stats-title"><a href="{{ route('database.series', $seriesId) }}" class="header-link">{{ $name }} <i class="fa-solid fa-chevron-right header-link-arrow" aria-hidden="true"></i></a></h1>
                    <p class="stats-subtitle">シリーズセットリスト統計</p>

                    {{-- フェスのシリーズ：アーティストのタブ（そのアーティストの出演分だけで数える。2回以上出たアーティストだけ） --}}
                    @if ($artistTabs)
                        <div class="stats-tab-bar series-artist-tabs">
                            @foreach ($artistTabs as $tab)
                                <a href="{{ $tab['url'] }}" class="stats-tab-btn {{ $tab['current'] ? 'is-active' : '' }}">{{ $tab['name'] }}</a>
                            @endforeach
                        </div>
                    @endif

                    {{-- Total Songs（アーティストの曲の数）はシリーズでは意味が無いので出さない --}}
                    <div class="row stats-cards series-stats-cards">
                        <div class="col-4 mb-4">
                            <div class="stat-card">
                                <div class="stat-icon"><i class="fas fa-guitar"></i></div>
                                <div class="stat-value">{{ $stats['shows'] }}</div>
                                <div class="stat-label">Total Shows</div>
                            </div>
                        </div>
                        <div class="col-4 mb-4">
                            <div class="stat-card">
                                <div class="stat-icon"><i class="fas fa-star"></i></div>
                                <div class="stat-value">{{ $stats['songCount'] }}</div>
                                <div class="stat-label">Songs Performed</div>
                            </div>
                        </div>
                        <div class="col-4 mb-4">
                            <div class="stat-card">
                                <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
                                <div class="stat-value">{{ $stats['avgSongs'] }}</div>
                                <div class="stat-label"><span class="topic-pc">Avg Songs/Show</span><span class="topic-sp">Avg Songs</span></div>
                            </div>
                        </div>
                    </div>

                    {{-- タブ：Songs（曲ごとのランキング・トピックス）／Setlists（セトリの中の位置、セトリの曲数）／Data（会場。会場が入っていないシリーズは出さない） --}}
                    <div class="stats-tab-bar">
                        <button type="button" class="stats-tab-btn is-active" data-stats-tab="songs">Songs</button>
                        <button type="button" class="stats-tab-btn" data-stats-tab="setlist">Setlists</button>
                        @if ($venueRows || $stats['tourShows'])
                            <button type="button" class="stats-tab-btn" data-stats-tab="data">Data</button>
                        @endif
                        {{-- ほかのシリーズの Stats へ（Database の Stats のアーティストの選択と同じ形。アーティストごと、フェスは最後） --}}
                        <select class="stats-tab-btn stats-tab-select series-stats-select" onchange="statsGoToArtist(this)" aria-label="Series">
                            @foreach ($tabSeries->groupBy('group') as $group => $items)
                                <optgroup label="{{ $group }}">
                                    @foreach ($items as $item)
                                        <option value="{{ $item['url'] }}" {{ $item['current'] ? 'selected' : '' }}>{{ $item['name'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="songs">
                        @include('db_concerts._series_rankings', ['rankings' => $songRankings])

                        @if (!empty($stats['returns']))
                        <div class="stats-section visible">
                            <h2 class="section-title"><i class="fas fa-rotate-left"></i> Long-Awaited Returns
                                <span class="section-title-desc">このシリーズで何年ぶりに演奏されたか</span></h2>
                            <div class="stats-table-container">
                                <table class="stats-table topic-pc">
                                    <thead><tr><th class="rank-col">Rank</th><th>Song Title</th><th>Title</th><th class="count-col">Years</th></tr></thead>
                                    <tbody>
                                        @foreach ($stats['returns'] as $index => $row)
                                            <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                                                <td class="rank-col">{!! $rankCell($stats['returns'], $index, 'years') !!}</td>
                                                <td class="song-title">{!! $songLink($row) !!}</td>
                                                <td>{!! $showLine($row['from']) !!}<br>→ {!! $showLine($row['to']) !!}</td>
                                                <td class="count-col"><span class="count-badge">{{ $yearsText($row) }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                <table class="stats-table stats-table-stacked topic-sp">
                                    @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Years', 'showArtist' => false])
                                    @foreach ($stats['returns'] as $index => $row)
                                        @include('stats._stacked_row', ['rank' => $rankCell($stats['returns'], $index, 'years'), 'song' => $songLink($row), 'artist' => null, 'showArtist' => false,
                                            'lines' => [['tour' => $showLink($row['from'])], ['tour' => '→ ' . $showLink($row['to'])]], 'badge' => $yearsText($row), 'more' => $index >= 10])
                                    @endforeach
                                </table>
                                @include('stats._show_more', ['count' => count($stats['returns'])])
                            </div>
                        </div>
                        @endif

                        @if (!empty($stats['dormant']))
                        <div class="stats-section visible">
                            <h2 class="section-title"><i class="fas fa-hourglass-half"></i> Long Time No Play
                                <span class="section-title-desc">このシリーズで長く演奏されていない曲</span></h2>
                            {{-- Database の Stats の Long Time No Play と同じ形（順位・曲・最後に演奏された回・年数）。年数はシリーズの最新の回から --}}
                            <div class="stats-table-container">
                                <table class="stats-table topic-pc">
                                    <thead><tr><th class="rank-col">Rank</th><th>Song Title</th><th>Title</th><th class="count-col">Years</th></tr></thead>
                                    <tbody>
                                        @foreach ($stats['dormant'] as $index => $row)
                                            <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                                                <td class="rank-col">{!! $rankCell($stats['dormant'], $index, 'years') !!}</td>
                                                <td class="song-title">{!! $songLink($row) !!}</td>
                                                <td>{!! $showLine($row['last']) !!}</td>
                                                <td class="count-col"><span class="count-badge">{{ $yearsText($row) }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                <table class="stats-table stats-table-stacked topic-sp">
                                    @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Years', 'showArtist' => false])
                                    @foreach ($stats['dormant'] as $index => $row)
                                        @include('stats._stacked_row', ['rank' => $rankCell($stats['dormant'], $index, 'years'), 'song' => $songLink($row), 'artist' => null, 'showArtist' => false,
                                            'lines' => [['tour' => $showLink($row['last'])]], 'badge' => $yearsText($row), 'more' => $index >= 10])
                                    @endforeach
                                </table>
                                @include('stats._show_more', ['count' => count($stats['dormant'])])
                            </div>
                        </div>
                        @endif

                        @if (!empty($stats['lateDebuts']))
                        <div class="stats-section visible">
                            <h2 class="section-title"><i class="fas fa-hourglass-start"></i> Late Live Debuts
                                <span class="section-title-desc">このシリーズで初めて演奏されたのが、発売から1年以上たっていた曲</span></h2>
                            {{-- Database の Stats の Late Live Debuts と同じ形（順位・曲・発売日 → このシリーズで初めて演奏された回・年数）。最初は10曲 --}}
                            <div class="stats-table-container">
                                <table class="stats-table topic-pc">
                                    <thead><tr><th class="rank-col">Rank</th><th>Song Title</th><th>Title</th><th class="count-col">Years</th></tr></thead>
                                    <tbody>
                                        @foreach ($stats['lateDebuts'] as $index => $row)
                                            <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                                                <td class="rank-col">{!! $rankCell($stats['lateDebuts'], $index, 'years') !!}</td>
                                                <td class="song-title">{!! $songLink($row) !!}</td>
                                                <td><span style="font-size: 0.85em;">{{ date('Y.m.d', strtotime($row['released'])) }}</span><br>→ {!! $showLine($row['first']) !!}</td>
                                                <td class="count-col"><span class="count-badge">{{ $yearsText($row) }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                <table class="stats-table stats-table-stacked topic-sp">
                                    @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Years', 'showArtist' => false])
                                    @foreach ($stats['lateDebuts'] as $index => $row)
                                        @include('stats._stacked_row', ['rank' => $rankCell($stats['lateDebuts'], $index, 'years'), 'song' => $songLink($row), 'artist' => null, 'showArtist' => false,
                                            'lines' => [['tour' => e(date('Y.m.d', strtotime($row['released'])))], ['tour' => '→ ' . $showLink($row['first'])]], 'badge' => $yearsText($row), 'more' => $index >= 10])
                                    @endforeach
                                </table>
                                @include('stats._show_more', ['count' => count($stats['lateDebuts'])])
                            </div>
                        </div>
                        @endif

                        @if (!empty($stats['onlyOnce']))
                        <div class="stats-section visible">
                            <h2 class="section-title"><i class="fas fa-1"></i> Performed Only Once
                                <span class="section-title-desc">このシリーズで1回だけ演奏された曲（回別）</span></h2>
                            {{-- Database の Stats の Performed Only Once と同じ形（回ごとに、その回でしか演奏されていない曲。最初は10回だけ見せる） --}}
                            @php $onlyOnceGroups = collect($stats['onlyOnce'])->groupBy(fn ($row) => $row['row']['url'])->values(); @endphp
                            <div class="stats-table-container">
                                <table class="stats-table topic-pc">
                                    <thead><tr><th>Title</th><th>Song Title</th><th class="count-col">Songs</th></tr></thead>
                                    <tbody>
                                        @foreach ($onlyOnceGroups as $index => $group)
                                            <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                                                <td>{!! $showLink($group->first()['row']) !!}</td>
                                                <td class="song-title">{!! $group->map(fn ($row) => $songLink($row))->implode('<br>') !!}</td>
                                                <td class="count-col"><span class="count-badge">{{ $group->count() }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                <table class="stats-table stats-table-stacked topic-sp">
                                    {{-- スマホ：1段目に回、2段目に曲（Database の Stats と同じ） --}}
                                    <thead><tr><th>Title</th><th class="count-col" rowspan="2">Songs</th></tr><tr><th>Song Title</th></tr></thead>
                                    @foreach ($onlyOnceGroups as $index => $group)
                                        <tbody class="stacked-item" @if ($index >= 10) data-more="1" style="display: none;" @endif>
                                            <tr>
                                                <td class="topic-tour">{!! $showLink($group->first()['row']) !!}</td>
                                                <td class="count-col" rowspan="2"><span class="count-badge">{{ $group->count() }}</span></td>
                                            </tr>
                                            <tr class="stacked-sub">
                                                <td class="song-title only-once-songs">{!! $group->map(fn ($row) => $songLink($row))->implode('<br>') !!}</td>
                                            </tr>
                                        </tbody>
                                    @endforeach
                                </table>
                                @include('stats._show_more', ['count' => $onlyOnceGroups->count()])
                            </div>
                        </div>
                        @endif
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="setlist" style="display: none;">
                        @include('db_concerts._series_rankings', ['rankings' => $setlistRankings])

                        <div class="stats-section visible">
                            <h2 class="section-title"><i class="fas fa-list-ol"></i> Longest Setlists
                                <span class="section-title-desc">1公演の曲数が多いセットリスト</span></h2>
                            <div class="stats-table-container">
                                <table class="stats-table">
                                    <thead><tr><th class="rank-col">Rank</th><th>Tour</th><th class="count-col">Songs</th></tr></thead>
                                    <tbody>
                                        @foreach ($stats['longest'] as $index => $row)
                                            <tr>
                                                <td class="rank-col">{!! $rankCell($stats['longest'], $index) !!}</td>
                                                {{-- Database の Stats と同じく、パターンごと（タイトルの下に公演日・パターンのタイトル）。押すとそのセトリを開く --}}
                                                <td class="song-title"><a href="{{ $row['url'] }}" class="stats-link">{{ $row['title'] }}@if (filled($row['subtitle']))<br><small style="color: #666;">{!! $row['subtitle'] !!}</small>@endif</a></td>
                                                <td class="count-col"><span class="count-badge">{{ $row['count'] }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    @if ($venueRows || $stats['tourShows'])
                    <div class="stats-tab-panel" data-stats-panel="data" style="display: none;">
                        @if ($venueRows)
                        <div class="stats-section visible">
                            <h2 class="section-title"><i class="fas fa-map-marker-alt"></i> Top Venues
                                <span class="section-title-desc">{{ $stats['venuesByShows'] ? '公演の多い会場' : '開催の多い会場' }}</span></h2>
                            <div class="stats-table-container">
                                <table class="stats-table">
                                    <thead><tr><th class="rank-col">Rank</th><th>Venue</th><th class="count-col">Times</th></tr></thead>
                                    <tbody>
                                        @foreach ($venueRows as $index => $row)
                                            <tr @if ($index >= 10) data-more style="display: none;" @endif>
                                                <td class="rank-col">{!! $rankCell($venueRows, $index) !!}</td>
                                                <td class="venue-name">{{ $row['venue'] }}</td>
                                                <td class="count-col"><span class="count-badge">{{ $row['count'] }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @include('stats._show_more', ['count' => count($venueRows)])
                            </div>
                        </div>
                        @endif

                        @if ($stats['tourShows'])
                        <div class="stats-section visible">
                            <h2 class="section-title"><i class="fas fa-route"></i> Most Shows Tours
                                <span class="section-title-desc">公演の多いツアー・ライブ</span></h2>
                            <div class="stats-table-container">
                                <table class="stats-table">
                                    <thead><tr><th class="rank-col">Rank</th><th>Tour / Show</th><th class="count-col">Shows</th></tr></thead>
                                    <tbody>
                                        @foreach ($stats['tourShows'] as $index => $row)
                                            <tr @if ($index >= 10) data-more style="display: none;" @endif>
                                                <td class="rank-col">{!! $rankCell($stats['tourShows'], $index) !!}</td>
                                                <td class="song-title"><a href="{{ $row['url'] }}" class="stats-link">{{ $row['title'] }}</a></td>
                                                <td class="count-col"><span class="count-badge">{{ $row['count'] }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @include('stats._show_more', ['count' => count($stats['tourShows'])])
                            </div>
                        </div>
                        @endif
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@include('stats._tabs_script')
@endsection
