{{-- 参加記録と組み合わせたトピックス（App\Support\ArtistTopics）。Yukiのstatsとマイページのstatsで共通。
     PC（.topic-pc）はアーティスト・ツアーをそれぞれの列に、スマホ（.topic-sp）は崩れないよう段に分けて出す。
     全体のstatsでは $topicArtistUrl（アーティストID => リンク先）を渡すと、曲名の下のアーティスト名をリンクにする。
     First Listens by Year は $showFirstListens = false で出さない（全体のstatsでは出さない）
     $topicPart：'first' なら First Listens（Recent First Listens・First Listens by Year）だけ、'main' ならそれ以外（Welcome Back・Long-Awaited Returns I Heard）だけ。
     渡さなければ全部（アーティストの stats では First Listens を別のタブに出す） --}}
@php
    // 他のランキングと同じ見た目の順位（同じ値が続くときは順位を出さない）
    $topicRank = function (array $list, int $index, string $key) {
        if ($index > 0 && $list[$index - 1][$key] === $list[$index][$key]) {
            return '';
        }
        return [0 => '<span class="rank-badge gold">🏆</span>', 1 => '<span class="rank-badge silver">🥈</span>', 2 => '<span class="rank-badge bronze">🥉</span>'][$index]
            ?? '<span class="rank-number">' . ($index + 1) . '</span>';
    };
    // PC：参加した公演を「2015 / タイトル」の形で（タイトルだけをリンクに）
    $topicShowLink = fn ($date, $title, $url) => e(substr($date, 0, 4)) . ' - ' . ($url ? '<a href="' . e($url) . '" class="stats-link">' . e($title) . '</a>' : e($title));
    // スマホ：参加した公演のタイトル（リンク先があればリンクに）。Recent First Listens は日付を右端に出すのでこちら。
    // Welcome Back・Long-Awaited Returns I Heard はスマホでも「年 - タイトル」（$topicShowLink）
    $topicShowTitle = fn ($title, $url) => $url ? '<a href="' . e($url) . '" class="stats-link">' . e($title) . '</a>' : e($title);
    // DOUBLE ENCORE（弾き語り）で演奏した曲は、公演名・ツアー名の後にギター、通常でも演奏していればギターとマイク（福山雅治だけ。行った公演のセトリ・前のツアーで決めた mark。ライブのページと同じ印）
    $topicMark = fn ($mark) => $mark ? '&nbsp;' . view('songs._hikigatari_icons', ['normal' => $mark === 'both'])->render() : '';
    // 曲・ツアーのリンク先は $topicSongUrl / $topicTourUrl（ID => URL）で変えられる（マイページで作ったアーティストではマイページのページへ）。渡さなければ Database
    $topicSongUrl ??= fn ($id) => url('/database/songs/' . $id);
    $topicTourUrl ??= fn ($id) => route('live.show', $id);
    // 曲名はその公演で聴いた表記。別表記（version）のときは、楽曲ページもその表記で絞り込んだ状態で開く（スタンプ帳と同じ）
    $topicSongHref = function ($row) use ($topicSongUrl) {
        $href = $topicSongUrl($row['song_id']);
        return empty($row['version']) ? $href : $href . (str_contains($href, '?') ? '&' : '?') . http_build_query(['title' => $row['version']]);
    };
    $topicSongLink = fn ($row) => '<a href="' . e($topicSongHref($row)) . '" class="stats-link">' . e($row['title']) . '</a>';
    // 新曲以外（リリースから時間がたってから初めて聴けた曲）は太字にする
    $topicSongLinkMarked = fn ($row) => empty($row['new']) ? '<span style="font-weight: 700;">' . $topicSongLink($row) . '</span>' : $topicSongLink($row);

    // 全体のstatsでは、アーティストをまたいで並ぶので曲名の下にアーティスト名を出す
    $topicWelcomeBack = $topicWelcomeBack ?? [];
    $topicRecentFirst = $topicRecentFirst ?? [];
    $topicRecentFirstAll = $topicRecentFirstAll ?? $topicRecentFirst;
    $topicShowArtist = collect($topicHeardRevivals)->merge($topicWelcomeBack)->merge($topicRecentFirst)->contains(fn ($row) => !empty($row['artist']));
    $topicArtistCell = fn ($row) => isset($topicArtistUrl, $row['artist_id']) && ($artistHref = $topicArtistUrl($row['artist_id']))
        ? '<a href="' . e($artistHref) . '" class="stats-link">' . e($row['artist']) . '</a>' : e($row['artist'] ?? '');
@endphp

@php $topicPart = $topicPart ?? null; @endphp
@if ($topicPart !== 'main' && (count($topicRecentFirst) || count($topicRecentFirstAll)))
@php
    // 新曲を除くと0曲になる・除いても変わらないときは、チェックを出さずに全部を出す
    $recentShowToggle = count($topicRecentFirst) && $topicRecentFirst != $topicRecentFirstAll;
    $recentDefault = count($topicRecentFirst) ? 'exclude' : 'all';
@endphp
<div class="stats-section visible">
    <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
        <h2 class="section-title" style="text-align: center;"><i class="fas fa-seedling"></i> Recent First Listens
        <span class="section-title-desc">最近、初めて生で聴いた曲</span></h2>
        {{-- 新曲（そのライブの1年前以降に発売された曲と、発売前だった曲）を除いて見る。最初は除いた状態 --}}
        @if ($recentShowToggle)
        <div class="unique-tour-toggle" style="margin-left: 0;">
            <label class="unique-tour-label">
                <input type="checkbox" class="unique-tour-checkbox" id="recentFirstExcludeNew" checked>
                <span class="unique-tour-text">新曲を除く</span>
            </label>
        </div>
        @endif
    </div>
    <div class="stats-table-container">
        <table class="stats-table topic-pc">
            <thead><tr><th>Song Title</th>@if ($topicShowArtist)<th>Artist</th>@endif<th class="topic-tour-col">Title</th><th class="count-col">Date</th></tr></thead>
            @foreach (['exclude' => $topicRecentFirst, 'all' => $topicRecentFirstAll] as $kind => $rows)
            <tbody data-recent-kind="{{ $kind }}" @if ($kind !== $recentDefault) style="display: none;" data-kind-hidden="1" @endif>
                @foreach ($rows as $index => $row)
                <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                    <td class="song-title">{!! $topicSongLinkMarked($row) !!}</td>
                    @if ($topicShowArtist)<td class="topic-artist">{!! $topicArtistCell($row) !!}</td>@endif
                    <td style="font-size: 0.85em;">@if (!empty($row['show_url']))<a href="{{ $row['show_url'] }}" class="stats-link">{{ $row['show'] }}</a>@else{{ $row['show'] }}@endif{!! $topicMark($row['show_mark'] ?? null) !!}</td>
                    <td class="count-col"><span class="count-badge">{{ date('Y.m.d', strtotime($row['date'])) }}</span></td>
                </tr>
                @endforeach
            </tbody>
            @endforeach
        </table>
        <table class="stats-table stats-table-stacked topic-sp">
            @include('stats._stacked_head', ['hasRank' => false, 'badgeLabel' => 'Date', 'showArtist' => $topicShowArtist])
            @foreach (['exclude' => $topicRecentFirst, 'all' => $topicRecentFirstAll] as $kind => $rows)
                @foreach ($rows as $index => $row)
                    {{-- 日付はバッジに入りきらないので、右端に小さく出す --}}
                    @include('stats._stacked_row', ['rank' => null, 'song' => $topicSongLinkMarked($row), 'artist' => $topicShowArtist ? $topicArtistCell($row) : null, 'showArtist' => $topicShowArtist,
                        'lines' => [['tour' => $topicShowTitle($row['show'], $row['show_url'] ?? null) . $topicMark($row['show_mark'] ?? null)]], 'badge' => null, 'rightText' => date('Y.m.d', strtotime($row['date'])),
                        'kind' => 'recent-' . $kind, 'hidden' => $kind !== $recentDefault, 'more' => $index >= 10, 'kindHidden' => $kind !== $recentDefault])
                @endforeach
            @endforeach
        </table>
        @include('stats._show_more', ['count' => max(count($topicRecentFirst), count($topicRecentFirstAll))])
    </div>
</div>
<script>
document.getElementById('recentFirstExcludeNew')?.addEventListener('change', function (e) {
    var shown = e.target.checked ? 'exclude' : 'all';
    var section = e.target.closest('.stats-section');
    var expanded = !!section.querySelector('.show-more-btn.expanded');
    // 切り替えた一覧だけを出す。Show More を開いていないときは、11曲目からは隠したまま
    section.querySelectorAll('tbody[data-recent-kind]').forEach(function (t) {
        var on = t.dataset.recentKind === shown;
        t.style.display = on ? '' : 'none';
        on ? t.removeAttribute('data-kind-hidden') : t.setAttribute('data-kind-hidden', '1');
    });
    section.querySelectorAll('tbody[data-kind^="recent-"]').forEach(function (t) {
        var on = t.dataset.kind === 'recent-' + shown;
        on ? t.removeAttribute('data-kind-hidden') : t.setAttribute('data-kind-hidden', '1');
        t.style.display = on && (expanded || !t.dataset.more) ? '' : 'none';
    });
});
</script>
@endif

@if ($topicPart !== 'first' && count($topicWelcomeBack))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-hand-sparkles"></i> Welcome Back
    <span class="section-title-desc">自分が聴いた中で、前に聴いてから久しぶりに聴いた曲</span></h2>
    <div class="stats-table-container">
        <table class="stats-table topic-pc">
            <thead><tr><th class="rank-col">Rank</th><th>Song Title</th>@if ($topicShowArtist)<th>Artist</th>@endif<th class="topic-tour-col">Title</th><th class="count-col">Years</th></tr></thead>
            <tbody>
                @foreach ($topicWelcomeBack as $index => $row)
                <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                    <td class="rank-col">{!! $topicRank($topicWelcomeBack, $index, 'years') !!}</td>
                    <td class="song-title">{!! $topicSongLink($row) !!}</td>
                    @if ($topicShowArtist)<td class="topic-artist">{!! $topicArtistCell($row) !!}</td>@endif
                    <td style="font-size: 0.85em;">{!! $topicShowLink($row['from']['date'], $row['from']['title'], $row['from']['url'] ?? null) . $topicMark($row['from']['mark'] ?? null) !!}<br>→ {!! $topicShowLink($row['to']['date'], $row['to']['title'], $row['to']['url'] ?? null) . $topicMark($row['to']['mark'] ?? null) !!}</td>
                    <td class="count-col"><span class="count-badge">{{ number_format($row['years'], 1) }}年</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <table class="stats-table stats-table-stacked topic-sp">
            @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Years', 'showArtist' => $topicShowArtist])
            @foreach ($topicWelcomeBack as $index => $row)
                @include('stats._stacked_row', ['rank' => $topicRank($topicWelcomeBack, $index, 'years'), 'song' => $topicSongLink($row), 'artist' => $topicShowArtist ? $topicArtistCell($row) : null, 'showArtist' => $topicShowArtist,
                    'lines' => [['tour' => $topicShowLink($row['from']['date'], $row['from']['title'], $row['from']['url'] ?? null) . $topicMark($row['from']['mark'] ?? null)], ['tour' => '→ ' . $topicShowLink($row['to']['date'], $row['to']['title'], $row['to']['url'] ?? null) . $topicMark($row['to']['mark'] ?? null)]], 'badge' => number_format($row['years'], 1) . '年', 'more' => $index >= 10])
            @endforeach
        </table>
        @include('stats._show_more', ['count' => count($topicWelcomeBack)])
    </div>
</div>
@endif

@if ($topicPart !== 'first' && count($topicHeardRevivals))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-rotate-left"></i> Long-Awaited Returns I Heard
    <span class="section-title-desc">参加したライブで聴いた曲が、前のツアーから何年ぶりの演奏だったか</span></h2>
    <div class="stats-table-container">
        <table class="stats-table topic-pc">
            <thead><tr><th class="rank-col">Rank</th><th>Song Title</th>@if ($topicShowArtist)<th>Artist</th>@endif<th class="topic-tour-col">Title</th><th class="count-col">Years</th></tr></thead>
            <tbody>
                @foreach ($topicHeardRevivals as $index => $row)
                <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                    <td class="rank-col">{!! $topicRank($topicHeardRevivals, $index, 'years') !!}</td>
                    <td class="song-title">{!! $topicSongLink($row) !!}</td>
                    @if ($topicShowArtist)<td class="topic-artist">@if (isset($topicArtistUrl, $row['artist_id']))<a href="{{ $topicArtistUrl($row['artist_id']) }}" class="stats-link">{{ $row['artist'] }}</a>@else{{ $row['artist'] ?? '' }}@endif</td>@endif
                    <td style="font-size: 0.85em;">{{ substr($row['previous']['date'], 0, 4) }} / <a href="{{ $topicTourUrl($row['previous']['id']) }}" class="stats-link">{{ $row['previous']['title'] }}</a>{!! $topicMark($row['previous']['mark'] ?? null) !!}<br>
                        → {!! $topicShowLink($row['date'], $row['show'], $row['show_url'] ?? null) . $topicMark($row['show_mark'] ?? null) !!}</td>
                    <td class="count-col"><span class="count-badge">{{ number_format($row['years'], 1) }}年</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <table class="stats-table stats-table-stacked topic-sp">
            @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Years', 'showArtist' => $topicShowArtist])
            @foreach ($topicHeardRevivals as $index => $row)
                @include('stats._stacked_row', ['rank' => $topicRank($topicHeardRevivals, $index, 'years'), 'song' => $topicSongLink($row), 'artist' => $topicShowArtist ? $topicArtistCell($row) : null, 'showArtist' => $topicShowArtist,
                    'lines' => [['tour' => $topicShowLink($row['previous']['date'], $row['previous']['title'], $topicTourUrl($row['previous']['id'])) . $topicMark($row['previous']['mark'] ?? null)], ['tour' => '→ ' . $topicShowLink($row['date'], $row['show'], $row['show_url'] ?? null) . $topicMark($row['show_mark'] ?? null)]], 'badge' => number_format($row['years'], 1) . '年', 'more' => $index >= 10])
            @endforeach
        </table>
        @include('stats._show_more', ['count' => count($topicHeardRevivals)])
    </div>
</div>
@endif


@if ($topicPart !== 'first' && !empty($topicPersonalDormant))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-hourglass-half"></i> Long Time No Play
    <span class="section-title-desc">自分が聴いた曲で、最後に聴いてからいちばん長い間聴いていない曲</span></h2>
    <div class="stats-table-container">
        <table class="stats-table topic-pc">
            <thead><tr><th class="rank-col">Rank</th><th>Song Title</th>@if ($topicShowArtist)<th>Artist</th>@endif<th class="topic-tour-col">Title</th><th class="count-col">Years</th></tr></thead>
            <tbody>
                @foreach ($topicPersonalDormant as $index => $row)
                <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                    <td class="rank-col">{!! $topicRank($topicPersonalDormant, $index, 'years') !!}</td>
                    <td class="song-title">{!! $topicSongLink($row) !!}</td>
                    @if ($topicShowArtist)<td class="topic-artist">{!! $topicArtistCell($row) !!}</td>@endif
                    <td style="font-size: 0.85em;">{!! $topicShowLink($row['last']['date'], $row['last']['title'], $row['last']['url'] ?? null) . $topicMark($row['last']['mark'] ?? null) !!}</td>
                    <td class="count-col"><span class="count-badge">{{ number_format($row['years'], 1) }}年</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <table class="stats-table stats-table-stacked topic-sp">
            @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Years', 'showArtist' => $topicShowArtist])
            @foreach ($topicPersonalDormant as $index => $row)
                @include('stats._stacked_row', ['rank' => $topicRank($topicPersonalDormant, $index, 'years'), 'song' => $topicSongLink($row), 'artist' => $topicShowArtist ? $topicArtistCell($row) : null, 'showArtist' => $topicShowArtist,
                    'lines' => [['tour' => $topicShowLink($row['last']['date'], $row['last']['title'], $row['last']['url'] ?? null) . $topicMark($row['last']['mark'] ?? null)]], 'badge' => number_format($row['years'], 1) . '年', 'more' => $index >= 10])
            @endforeach
        </table>
        @include('stats._show_more', ['count' => count($topicPersonalDormant)])
    </div>
</div>
@endif
@if ($topicPart !== 'main' && ($showFirstListens ?? true) && count($topicFirstHeard))
<div class="stats-section visible">
    <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
        <h2 class="section-title" style="text-align: center;"><i class="fas fa-seedling"></i> First Listens by Year
        <span class="section-title-desc">その年に初めて生で聴いた曲</span></h2>
        {{-- 新曲（そのライブの1年前以降に発売された曲と、発売前だった曲）を除いて見る。ページを読み込み直さずにその場で切り替える。
             新曲とそれ以外の両方があるときだけ出す（片方しか無いと、除くと空になる・除いても変わらない） --}}
        @php $firstHeardSongs = collect($topicFirstHeard)->flatten(1); @endphp
        @if ($firstHeardSongs->contains('new', true) && $firstHeardSongs->contains('new', false))
        <div class="unique-tour-toggle" style="margin-left: 0;">
            <label class="unique-tour-label">
                <input type="checkbox" class="unique-tour-checkbox" id="firstListensExcludeNew" checked>
                <span class="unique-tour-text">新曲を除く</span>
            </label>
        </div>
        @endif
    </div>
    {{-- 横にはスクロールさせない。曲名は、入らないときは途中でも折り返して表の中に収める --}}
    <div class="stats-table-container" style="overflow-x: hidden;">
        {{-- 列の幅は固定（table-layout: fixed）。スマホは Year・Count を細く --}}
        <style>
            #firstListensTable th.first-listens-year { width: 80px; }
            #firstListensTable th.count-col { width: 90px; }
            @media (max-width: 768px) {
                #firstListensTable th.first-listens-year { width: 52px; }
                #firstListensTable th.count-col { width: 50px; }
            }
        </style>
        <table class="stats-table" id="firstListensTable" style="table-layout: fixed;">
            <thead><tr><th class="first-listens-year" style="white-space: nowrap;">Year</th><th>Songs</th><th class="count-col">Count</th></tr></thead>
            <tbody>
                @foreach ($topicFirstHeard as $year => $songsOfYear)
                <tr class="first-listens-row">
                    <td style="white-space: nowrap;">{{ $year }}</td>
                    <td class="song-title" style="line-height: 1.8; overflow-wrap: anywhere;">@foreach ($songsOfYear as $song)<span class="first-listen" style="display: inline;{{ $song['new'] ? '' : ' font-weight: 700;' }}" @if ($song['new']) data-new="1" @endif><span class="first-listen-sep" style="display: inline;">{{ $loop->first ? '' : ' / ' }}</span>{!! $topicSongLink($song) !!}</span>@endforeach</td>
                    <td class="count-col"><span class="count-badge first-listens-count">{{ count($songsOfYear) }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
<script>
// 「新曲を除く」は最初からオン。ページを開いたときにも同じ絞り込みをする
function applyFirstListensFilter(excludeNew) {
    document.querySelectorAll('#firstListensTable .first-listens-row').forEach(function (row) {
        var visible = 0;
        row.querySelectorAll('.first-listen').forEach(function (song) {
            var show = !(excludeNew && song.dataset.new === '1');
            song.style.display = show ? 'inline' : 'none';
            // 区切りの「 / 」は、見えている曲の2曲目以降にだけ付ける
            song.querySelector('.first-listen-sep').style.display = show && visible > 0 ? 'inline' : 'none';
            if (show) visible++;
        });
        row.querySelector('.first-listens-count').textContent = visible;
        row.style.display = visible ? '' : 'none';
    });
}
var firstListensToggle = document.getElementById('firstListensExcludeNew');
if (firstListensToggle) {
    firstListensToggle.addEventListener('change', function (e) { applyFirstListensFilter(e.target.checked); });
    applyFirstListensFilter(firstListensToggle.checked);
}
</script>
@endif
