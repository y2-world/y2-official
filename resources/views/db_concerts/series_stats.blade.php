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
    // 「公演数統計に切替」（?count=shows で開けば最初から公演数）。画面のチェックで、読み込み直さずにパネルとランキングを描き直す（Database の Stats と同じ）
    $byShows = request('count') === 'shows';
    $modes = $stats['modes'];
    $current = $modes[$byShows ? 'shows' : 'tours'];
    // ランキング：どちらの数え方（DOUBLE ENCORE を除いた版も）でも曲が無ければ出さない。Show More はいちばん多い一覧の曲数で
    $section = function (string $id, array $lists, array $extra) use ($modes, $current) {
        $all = collect(['tours', 'shows'])->flatMap(fn ($mode) => array_map(fn ($list) => $modes[$mode][$list], $lists));
        return ['id' => $id, 'rows' => $current[$lists[0]], 'any' => $all->contains(fn ($rows) => $rows !== []), 'moreCount' => $all->map(fn ($rows) => count($rows))->max()] + $extra;
    };
    $doubleToggle = $stats['hikigatari'];
    // タブごとの曲のランキング（Database の Stats と同じ振り分け。説明の「回」は、公演数統計では「公演」）
    $songRankings = [
        $section('seriesSongTable', $doubleToggle ? ['songs', 'songsNoDoubleEncore'] : ['songs'], ['icon' => 'fa-fire', 'title' => 'Most Performed Songs', 'countLabel' => $current['songCount'],
            'descTours' => '演奏された回の多い曲', 'descShows' => '演奏された公演の数が多い曲', 'toggle' => $doubleToggle ? 'excludeDoubleEncoreSongs' : null]),
        $section('seriesDoubleEncoreTable', ['doubleEncore'], ['icon' => 'fa-guitar', 'title' => 'Most Performed DOUBLE ENCORE Songs',
            'descTours' => 'DOUBLE ENCOREで演奏された回の多い曲', 'descShows' => 'DOUBLE ENCOREで演奏された公演の数が多い曲']),
    ];
    $setlistRankings = [
        $section('seriesOpeningTable', ['opening'], ['icon' => 'fa-play', 'title' => 'Most Used Opening Songs', 'descTours' => '1曲目に演奏された回の多い曲', 'descShows' => '1曲目に演奏された公演の数が多い曲']),
        $section('seriesClosingTable', ['closing'], ['icon' => 'fa-flag-checkered', 'title' => 'Most Used Closing Songs', 'descTours' => '本編の最後に演奏された回の多い曲', 'descShows' => '本編の最後に演奏された公演の数が多い曲']),
        $section('seriesEncoreTable', $doubleToggle ? ['encore', 'encoreNoDoubleEncore'] : ['encore'], ['icon' => 'fa-star', 'title' => 'Most Performed Encore Songs',
            'descTours' => 'アンコールで演奏された回の多い曲', 'descShows' => 'アンコールで演奏された公演の数が多い曲', 'toggle' => $doubleToggle ? 'excludeDoubleEncoreEncore' : null]),
    ];
    $venueRows = collect($stats['venues'])->map(fn ($count, $venue) => ['venue' => $venue, 'count' => $count])->values()->all();
@endphp
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                {{-- アーティストのタブを押したら、この中だけを入れ替える（ページは読み込み直さない） --}}
                <div class="element js-fadein" id="seriesStatsBody">
                    <script type="application/json" id="seriesCountModesData">@json($modes)</script>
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
                                {{-- 回の数（Database の Stats の Total Tours/Shows）。公演数統計では公演の数。スマホは短く --}}
                                <div class="stat-value" id="statTotalValue">{{ $current['overall']['total'] }}</div>
                                <div class="stat-label" id="statTotalLabel">@if ($byShows)Total Shows @else<span class="topic-pc">Total Tours/Shows</span><span class="topic-sp">Total Tours</span>@endif</div>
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
                                <div class="stat-value" id="statAvgValue">{{ $current['overall']['avg'] }}</div>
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

                    {{-- Songs・Data のボタンの下。パネルと曲のランキングを、回の数ではなく公演の数で出す（Database の Stats と同じ。読み込み直さずに切り替える） --}}
                    <div class="unique-tour-toggle" style="margin: -10px 0 24px; display: flex; justify-content: center;">
                        {{-- 紫の背景の上なので白い文字 --}}
                        <label class="unique-tour-label" style="color: #fff;">
                            <input type="checkbox" id="countByShows" class="unique-tour-checkbox" {{ $byShows ? 'checked' : '' }}>
                            <span class="unique-tour-text">公演数統計に切替</span>
                        </label>
                    </div>

                    <div class="stats-tab-panel" data-stats-panel="songs">
                        @include('db_concerts._series_rankings', ['rankings' => $songRankings, 'byShows' => $byShows])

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
                        {{-- Database の Stats の Long Time No Play と同じ形（順位・曲・最後に演奏された回・年数。50曲まで、最初は10曲。シングルのみの切り替えもその場で）。年数はシリーズの最新の回から --}}
                        @php $dormantShown = 10; @endphp
                        <div class="stats-section visible" id="seriesDormantSection">
                            <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
                                <h2 class="section-title" style="text-align: center;"><i class="fas fa-hourglass-half"></i> Long Time No Play
                                    <span class="section-title-desc">このシリーズで長く演奏されていない曲</span></h2>
                                {{-- シングルの表題曲だけにする（ページを読み込み直さずにその場で切り替える） --}}
                                @if (count($stats['dormantSingles']))
                                <div class="unique-tour-toggle" style="margin-left: 0;">
                                    <label class="unique-tour-label">
                                        <input type="checkbox" class="unique-tour-checkbox" id="seriesDormantSinglesOnly">
                                        <span class="unique-tour-text">シングルのみ</span>
                                    </label>
                                </div>
                                @endif
                            </div>
                            <div class="stats-table-container">
                                <table class="stats-table topic-pc">
                                    <thead><tr><th class="rank-col">Rank</th><th>Song Title</th><th>Title</th><th class="count-col">Years</th></tr></thead>
                                    @foreach (['all' => $stats['dormant'], 'singles' => $stats['dormantSingles']] as $kind => $rows)
                                    <tbody data-kind="{{ $kind }}" @if ($kind === 'singles') style="display: none;" @endif>
                                        @foreach ($rows as $index => $row)
                                            <tr @if ($index >= $dormantShown) data-more="1" style="display: none;" @endif>
                                                <td class="rank-col">{!! $rankCell($rows, $index, 'years') !!}</td>
                                                <td class="song-title">{!! $songLink($row) !!}</td>
                                                <td>{!! $showLine($row['last']) !!}</td>
                                                <td class="count-col"><span class="count-badge">{{ $yearsText($row) }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    @endforeach
                                </table>
                                <table class="stats-table stats-table-stacked topic-sp">
                                    @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Years', 'showArtist' => false])
                                    @foreach (['all' => $stats['dormant'], 'singles' => $stats['dormantSingles']] as $kind => $rows)
                                        @foreach ($rows as $index => $row)
                                            @include('stats._stacked_row', ['rank' => $rankCell($rows, $index, 'years'), 'song' => $songLink($row), 'artist' => null, 'showArtist' => false,
                                                'lines' => [['tour' => $showLink($row['last'])]], 'badge' => $yearsText($row), 'kind' => $kind, 'hidden' => $kind === 'singles', 'more' => $index >= $dormantShown])
                                        @endforeach
                                    @endforeach
                                </table>
                                @if (max(count($stats['dormant']), count($stats['dormantSingles'])) > $dormantShown)
                                <div class="show-more-container" id="seriesDormantShowMoreContainer">
                                    <button type="button" class="show-more-btn" id="seriesDormantShowMore">
                                        Show More <i class="fas fa-chevron-down"></i>
                                    </button>
                                </div>
                                @endif
                            </div>
                        </div>
                        <script>
                        (function () {
                            var section = document.getElementById('seriesDormantSection');
                            var singles = document.getElementById('seriesDormantSinglesOnly');
                            var button = document.getElementById('seriesDormantShowMore');
                            var expanded = false;
                            var counts = { all: {{ count($stats['dormant']) }}, singles: {{ count($stats['dormantSingles']) }} };
                            // 選んでいる一覧（全曲 / シングルのみ）と、開いているかどうかに合わせて、PCの表とスマホの表の両方を出し分ける（Database の Stats と同じ）
                            function render() {
                                var kind = singles && singles.checked ? 'singles' : 'all';
                                section.querySelectorAll('.topic-pc tbody[data-kind]').forEach(function (tbody) {
                                    tbody.style.display = tbody.dataset.kind === kind ? '' : 'none';
                                    tbody.querySelectorAll('tr[data-more]').forEach(function (tr) { tr.style.display = expanded ? '' : 'none'; });
                                });
                                section.querySelectorAll('.topic-sp tbody.stacked-item[data-kind]').forEach(function (tbody) {
                                    tbody.style.display = tbody.dataset.kind === kind && (expanded || !tbody.dataset.more) ? '' : 'none';
                                });
                                if (button) {
                                    document.getElementById('seriesDormantShowMoreContainer').style.display = counts[kind] > {{ $dormantShown }} ? '' : 'none';
                                    button.classList.toggle('expanded', expanded);
                                    button.innerHTML = expanded ? 'Show Less <i class="fas fa-chevron-up"></i>' : 'Show More <i class="fas fa-chevron-down"></i>';
                                }
                            }
                            if (singles) singles.addEventListener('change', render);
                            if (button) button.addEventListener('click', function () { expanded = !expanded; render(); });
                            render();
                        })();
                        </script>
                        @endif

                        @if (!empty($stats['lateDebuts']))
                        <div class="stats-section visible">
                            <h2 class="section-title"><i class="fas fa-hourglass-start"></i> Late Live Series Debuts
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
                        @include('db_concerts._series_rankings', ['rankings' => $setlistRankings, 'byShows' => $byShows])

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
<script>
// 「公演数統計に切替」「DOUBLE ENCOREを除く」（福山雅治のシリーズのみ）で、ページを読み込み直さずにパネルと表を描き直す（Database の Stats と同じ動き）
// 数え方ごとのデータは表と一緒に入れ替わるので、そのつど読む（アーティストのタブ）
function seriesCountModes() {
    return JSON.parse(document.getElementById('seriesCountModesData').textContent);
}

// もう一方の数え方での順位（stats/_other_rank と同じ形）。上がった ↑・下がった ↓・同じなら矢印なし、もう一方で演奏されていなければ（-）
function seriesOtherRankHtml(song) {
    if (!song.rank) return '';
    if (!song.other_rank) return '<div class="rank-other">(-)</div>';
    const arrow = song.other_rank > song.rank ? '<span class="rank-other-up">↑</span>' : song.other_rank < song.rank ? '<span class="rank-other-down">↓</span>' : '';
    return '<div class="rank-other">(' + arrow + song.other_rank + ')</div>';
}

// 表を描き直す。11曲目からは Show More で開く行（開いていれば出したまま）
function seriesRenderRanking(tableId, data) {
    const table = document.getElementById(tableId);
    if (!table) return;
    const tbody = table.querySelector('tbody');
    const expanded = table.closest('.stats-section')?.querySelector('.show-more-btn')?.classList.contains('expanded');
    tbody.innerHTML = '';
    if (!data.length) {
        tbody.innerHTML = '<tr class="table-empty-row"><td colspan="3">データがありません。</td></tr>';
        return;
    }
    data.forEach((song, index) => {
        const tr = document.createElement('tr');
        if (index >= 10) {
            tr.setAttribute('data-more', '1');
            if (!expanded) tr.style.display = 'none';
        }
        const showRank = index === 0 || data[index - 1].count !== song.count;
        let rankBadge = '';
        if (showRank) {
            rankBadge = index === 0 ? '<span class="rank-badge gold">🏆</span>'
                : index === 1 ? '<span class="rank-badge silver">🥈</span>'
                : index === 2 ? '<span class="rank-badge bronze">🥉</span>'
                : '<span class="rank-number">' + (index + 1) + '</span>';
        }
        const link = document.createElement('a');
        link.href = '/database/songs/' + song.song_id;
        link.className = 'stats-link';
        link.textContent = song.title;
        tr.innerHTML = `<td class="rank-col">${rankBadge}${seriesOtherRankHtml(song)}</td><td class="song-title"></td><td class="count-col"><span class="count-badge">${song.count}</span></td>`;
        tr.querySelector('.song-title').appendChild(link);
        tbody.appendChild(tr);
    });
}

function seriesUpdateCountMode() {
    const mode = document.getElementById('countByShows')?.checked ? 'shows' : 'tours';
    const stats = seriesCountModes()[mode];
    const noDoubleEncoreSongs = document.getElementById('excludeDoubleEncoreSongs')?.checked;
    const noDoubleEncoreEncore = document.getElementById('excludeDoubleEncoreEncore')?.checked;
    seriesRenderRanking('seriesSongTable', noDoubleEncoreSongs ? stats.songsNoDoubleEncore : stats.songs);
    const songCount = document.getElementById('seriesSongTableCount');
    if (songCount) songCount.textContent = noDoubleEncoreSongs ? stats.songCountNoDoubleEncore : stats.songCount;
    seriesRenderRanking('seriesEncoreTable', noDoubleEncoreEncore ? stats.encoreNoDoubleEncore : stats.encore);
    seriesRenderRanking('seriesDoubleEncoreTable', stats.doubleEncore);
    seriesRenderRanking('seriesOpeningTable', stats.opening);
    seriesRenderRanking('seriesClosingTable', stats.closing);
    document.getElementById('statTotalValue').textContent = stats.overall.total;
    document.getElementById('statTotalLabel').innerHTML = mode === 'shows' ? 'Total Shows' : '<span class="topic-pc">Total Tours/Shows</span><span class="topic-sp">Total Tours</span>';
    document.getElementById('statAvgValue').textContent = stats.overall.avg;
    document.querySelectorAll('[data-count-desc-tours]').forEach(el => {
        el.textContent = el.getAttribute(mode === 'shows' ? 'data-count-desc-shows' : 'data-count-desc-tours');
    });
    // 読み込み直したり共有したりしても同じ数え方になるよう、URL の ?count=shows も変える（ページは読み込み直さない）
    const url = new URL(window.location.href);
    if (mode === 'shows') url.searchParams.set('count', 'shows'); else url.searchParams.delete('count');
    history.replaceState(history.state, '', url.toString());
}
// チェックは入れ替わっても効くように、ページ全体で受ける
document.addEventListener('change', function (event) {
    if (['countByShows', 'excludeDoubleEncoreSongs', 'excludeDoubleEncoreEncore'].includes(event.target.id)) seriesUpdateCountMode();
});

// フェスのシリーズのアーティストのタブ：ページを読み込み直さずに、そのアーティストの Stats に入れ替える。
// 開いているタブ（?stats_tab=）と公演数統計（?count=shows）はそのまま。うまく取れなければ普通に開く
async function seriesLoadArtist(href, push) {
    const body = document.getElementById('seriesStatsBody');
    const current = new URL(window.location.href);
    const next = new URL(href, window.location.origin);
    ['stats_tab', 'count'].forEach(function (key) {
        const value = current.searchParams.get(key);
        if (value) next.searchParams.set(key, value); else next.searchParams.delete(key);
    });
    body.style.opacity = '0.5';
    try {
        const response = await fetch(next.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const fresh = response.ok && response.url.split('?')[0] === next.toString().split('?')[0]
            ? new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('seriesStatsBody') : null;
        if (!fresh) { window.location.href = next.toString(); return; }
        body.innerHTML = fresh.innerHTML;
        // 中のスクリプト（休眠曲の切り替えなど）を動かし直す
        body.querySelectorAll('script:not([type="application/json"])').forEach(function (old) {
            const script = document.createElement('script');
            script.textContent = old.textContent;
            old.replaceWith(script);
        });
        body.querySelectorAll('button.stats-tab-btn').forEach(function (btn) {
            btn.addEventListener('click', function () { showStatsTab(btn.dataset.statsTab); });
        });
        if (push) history.pushState(null, '', next.toString());
        const tab = next.searchParams.get('stats_tab');
        if (tab && body.querySelector('button.stats-tab-btn[data-stats-tab="' + tab + '"]')) showStatsTab(tab);
    } catch (error) {
        window.location.href = next.toString();
    } finally {
        body.style.opacity = '';
    }
}
document.addEventListener('click', function (event) {
    const link = event.target.closest('.series-artist-tabs a');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
    event.preventDefault();
    if (!link.classList.contains('is-active')) seriesLoadArtist(link.href, true);
});
// 戻る・進むでも、そのアーティストに入れ替える
window.addEventListener('popstate', function () {
    if (document.querySelector('.series-artist-tabs')) seriesLoadArtist(window.location.href, false);
});
</script>
@endsection
