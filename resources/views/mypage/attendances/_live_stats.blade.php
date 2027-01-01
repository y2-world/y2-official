{{-- 参加した公演の stats（セトリの下）。マイページの参加記録のページと、Yuki's Setlists のセットリストのページで使う。
     見た目は stats のトピックス（stats._topics_listener）と同じ（PC は .topic-pc の表、スマホは .topic-sp の段に分けた表、最初は3曲ずつ出し、4曲目からは Show More）。
     $liveStats：ArtistTopics::attendanceSummary の結果（firstHeard・welcomeBack・returns・debuts。releaseYears は Timeline のタブ＝_live_timeline）。
     $showMostListened（任意）：Most Listened Songs を出す（Yuki's Setlists のページ）。
     $liveStatsSongUrl（任意）：曲の id => 曲のページの URL（渡さなければ Database の曲のページ）。$liveStatsTourUrl（任意）：ツアーの id => URL
     曲の無い区切りは出さない --}}
@php
    // 最初に出す曲数（4曲目からは Show More で開く。2026-11-29 ユーザー。stats のページは10曲）
    $liveStatsShown = 3;
    $liveStatsSongUrl ??= fn ($id) => url('/database/songs/' . $id);
    $liveStatsTourUrl ??= fn ($id) => route('live.show', $id);
    // 他のランキングと同じ見た目の順位（同じ値が続くときは順位を出さない）
    $topicRank = function (array $list, int $index, string $key) {
        if ($index > 0 && $list[$index - 1][$key] === $list[$index][$key]) {
            return '';
        }
        return [0 => '<span class="rank-badge gold">🏆</span>', 1 => '<span class="rank-badge silver">🥈</span>', 2 => '<span class="rank-badge bronze">🥉</span>'][$index]
            ?? '<span class="rank-number">' . ($index + 1) . '</span>';
    };
    // 公演・ツアーを「2015 - タイトル」の形で（タイトルだけをリンクに）
    $topicShowLink = fn ($date, $title, $url) => e(substr($date, 0, 4)) . ' - ' . ($url ? '<a href="' . e($url) . '" class="stats-link">' . e($title) . '</a>' : e($title));
    // 曲名はその公演の表記。別表記のときは、曲のページもその表記で絞り込んで開く（stats のトピックスと同じ）
    // このライブで DOUBLE ENCORE（弾き語り）でだけ演奏した曲は、曲名の後にギター（福山雅治だけ。曲のページの Analyze と同じ印）。
    // 通常でも DOUBLE ENCORE でも演奏した曲は、ギターとマイク（曲の一覧の弾き語りの列と同じ）
    $liveHikigatari = $liveStats['hikigatari'] ?? [];
    $liveHikigatariBoth = $liveStats['hikigatariBoth'] ?? [];
    $topicSongLink = function ($row) use ($liveStatsSongUrl, $liveHikigatari, $liveHikigatariBoth) {
        $href = $liveStatsSongUrl($row['song_id']);
        if (!empty($row['version'])) {
            $href .= (str_contains($href, '?') ? '&' : '?') . http_build_query(['title' => $row['version']]);
        }
        $both = !empty($row['here_both']) || isset($liveHikigatariBoth[$row['song_id']]);
        $guitar = $both || !empty($row['here_double_encore']) || isset($liveHikigatari[$row['song_id']])
            ? '&nbsp;' . view('songs._hikigatari_icons', ['normal' => $both])->render() : '';
        return '<a href="' . e($href) . '" class="stats-link">' . e($row['title']) . '</a>' . $guitar;
    };
    // 曲名だけの一覧（Live Debuts）
    $debutsSection = ['rows' => $liveStats['debuts'], 'icon' => 'fa-star', 'title' => 'Live Debuts', 'desc' => 'このツアーで初めて演奏された曲'];
@endphp
{{-- Analyze のタブの中に出すので、タブとの間はあけない（タブの下の余白だけ） --}}
<div class="live-stats">



@php
    // First Listens：stats の Recent First Listens と同じく「新曲を除く」（最初は除いた状態）。新曲以外（リリースから時間がたってから初めて聴けた曲）は太字。
    // 新曲があればチェックを出す（最初は除いた状態）。除くと0曲のときは「初めて生で聴いた曲はありません。」
    $firstAll = $liveStats['firstHeard'];
    $firstExclude = array_values(array_filter($firstAll, fn ($row) => empty($row['new'])));
    $firstShowToggle = count($firstExclude) !== count($firstAll);
    $firstDefault = 'exclude';
    $topicSongLinkMarked = fn ($row) => empty($row['new']) ? '<span style="font-weight: 700;">' . $topicSongLink($row) . '</span>' : $topicSongLink($row);
@endphp
@if (count($firstAll))
<div class="stats-section visible">
    <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
        <h2 class="section-title" style="text-align: center;"><i class="fas fa-seedling"></i> First Listens
        <span class="section-title-desc">この公演で初めて生で聴いた曲</span></h2>
        @if ($firstShowToggle)
        <div class="unique-tour-toggle" style="margin-left: 0;">
            <label class="unique-tour-label">
                <input type="checkbox" class="unique-tour-checkbox live-first-exclude-new" checked>
                <span class="unique-tour-text">新曲を除く</span>
            </label>
        </div>
        @endif
    </div>
    <div class="stats-table-container">
        @if (!count($firstExclude))
        {{-- ほかの空の表と同じ出し方（table-empty-row：見出し・枠を消して一文だけ） --}}
        <table class="stats-table" data-show-when="exclude"><tbody><tr class="table-empty-row"><td style="padding-top: 0 !important;">初めて生で聴いた曲はありません。</td></tr></tbody></table>
        @endif
        {{-- 曲名の1列だけなので、スマホも PC と同じ表（スマホ用の段の表は2段の見出しの前提で、1段だと見出しが細くなる） --}}
        <table class="stats-table" @if (!count($firstExclude)) data-show-when="all" style="display: none;" @endif>
            <thead><tr><th>Song Title</th></tr></thead>
            @foreach (['exclude' => $firstExclude, 'all' => $firstAll] as $kind => $rows)
            <tbody data-recent-kind="{{ $kind }}" @if ($kind !== $firstDefault) style="display: none;" data-kind-hidden="1" @endif>
                @foreach ($rows as $index => $row)
                <tr @if ($index >= $liveStatsShown) data-more="1" style="display: none;" @endif>
                    <td class="song-title">{!! $topicSongLinkMarked($row) !!}</td>
                </tr>
                @endforeach
            </tbody>
            @endforeach
        </table>
        {{-- Show More は、今出している一覧（新曲を除く／全部）の曲数が多いときだけ出す（切り替えたら出し直す） --}}
        <div class="live-first-more" data-counts='@json(['exclude' => count($firstExclude), 'all' => count($firstAll)])' data-limit="{{ $liveStatsShown }}"
            @if (count($firstDefault === 'exclude' ? $firstExclude : $firstAll) <= $liveStatsShown) style="display: none;" @endif>
            @include('stats._show_more', ['count' => max(count($firstExclude), count($firstAll)), 'limit' => $liveStatsShown])
        </div>
    </div>
</div>
@endif
@once
<script>
// 「新曲を除く」の切り替え（stats の Recent First Listens と同じ動き。フェスではアーティストごとにあるので、そのセクションの中だけ）
document.addEventListener('change', function (e) {
    if (!e.target.classList.contains('live-first-exclude-new')) return;
    var shown = e.target.checked ? 'exclude' : 'all';
    var section = e.target.closest('.stats-section');
    var expanded = !!section.querySelector('.show-more-btn.expanded');
    section.querySelectorAll('tbody[data-recent-kind]').forEach(function (t) {
        var on = t.dataset.recentKind === shown;
        t.style.display = on ? '' : 'none';
        on ? t.removeAttribute('data-kind-hidden') : t.setAttribute('data-kind-hidden', '1');
        t.querySelectorAll('tr[data-more]').forEach(function (tr) { tr.style.display = on && expanded ? '' : 'none'; });
    });
    section.querySelectorAll('tbody[data-kind^="recent-"]').forEach(function (t) {
        var on = t.dataset.kind === 'recent-' + shown;
        on ? t.removeAttribute('data-kind-hidden') : t.setAttribute('data-kind-hidden', '1');
        t.style.display = on && (expanded || !t.dataset.more) ? '' : 'none';
    });
    // 新曲を除くと0曲のとき：除いている間は表の代わりに一文を出す
    section.querySelectorAll('[data-show-when]').forEach(function (el) { el.style.display = el.dataset.showWhen === shown ? '' : 'none'; });
    // 切り替えた一覧が最初に出す曲数以下なら、Show More を隠す
    var more = section.querySelector('.live-first-more');
    if (more) {
        more.style.display = JSON.parse(more.dataset.counts)[shown] > Number(more.dataset.limit) ? '' : 'none';
    }
});
</script>
@endonce

@php
    // Welcome Back のあいた期間：1年以上は「x.x年」、1年未満は「Nヶ月」、1ヶ月未満は「N日」
    $welcomeBackBadge = fn ($row) => $row['years'] >= 1 ? number_format($row['years'], 1) . '年' : ($row['months'] >= 1 ? $row['months'] . 'ヶ月' : $row['days'] . '日');
    // Welcome Back・Long-Awaited Returns は、前の公演・ツアーが同じ曲は年数も同じなので、Timeline のように1つの段にまとめる。
    // 段の並び・順位は今までと同じ（長い順）。段の値（順位に使う）は最初の曲のもの。$key：行 => まとめる単位
    $groupByPrevious = function (array $rows, callable $key) {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$key($row)] ??= $row + ['songs' => []];
            $groups[$key($row)]['songs'][] = $row;
        }
        return array_values($groups);
    };
    $groupSongs = fn ($group) => implode('', array_map(fn ($row) => '<div class="topic-group-song">' . $topicSongLink($row) . '</div>', $group['songs']));
    $welcomeBackGroups = $groupByPrevious($liveStats['welcomeBack'], fn ($row) => $row['from']['date'] . '|' . $row['from']['title']);
@endphp
@if (count($welcomeBackGroups))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-hand-sparkles"></i> Welcome Back
    <span class="section-title-desc">前に聴いてから何年ぶりに、この公演で聴いたか</span></h2>
    <div class="stats-table-container">
        <table class="stats-table topic-pc">
            <thead><tr><th class="rank-col">Rank</th><th>Song Title</th><th>Title</th><th class="count-col">Years</th></tr></thead>
            <tbody>
                @foreach ($welcomeBackGroups as $index => $group)
                <tr @if ($index >= $liveStatsShown) data-more="1" style="display: none;" @endif>
                    <td class="rank-col">{!! $topicRank($welcomeBackGroups, $index, 'days') !!}</td>
                    <td class="song-title" style="line-height: 1.8;">{!! $groupSongs($group) !!}</td>
                    {{-- 前に聴いた公演だけ（「→ この公演」はこのページそのものなので出さない） --}}
                    <td style="font-size: 0.85em;">{!! $topicShowLink($group['from']['date'], $group['from']['title'], $group['from']['url'] ?? null) !!}</td>
                    <td class="count-col"><span class="count-badge">{{ $welcomeBackBadge($group) }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <table class="stats-table stats-table-stacked topic-sp">
            @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Years', 'showArtist' => false])
            @foreach ($welcomeBackGroups as $index => $group)
                @include('stats._stacked_row', ['rank' => $topicRank($welcomeBackGroups, $index, 'days'), 'song' => $groupSongs($group), 'artist' => null, 'showArtist' => false,
                    'lines' => [['tour' => $topicShowLink($group['from']['date'], $group['from']['title'], $group['from']['url'] ?? null)]], 'badge' => $welcomeBackBadge($group), 'more' => $index >= $liveStatsShown])
            @endforeach
        </table>
        @include('stats._show_more', ['count' => count($welcomeBackGroups), 'limit' => $liveStatsShown])
    </div>
</div>
@endif

{{-- Not Listened Since（参加記録のページ・Yuki's Setlists のページ。Not Played Since の自分の版）：この公演のあと参加した公演で聴いていない曲 --}}
@include('mypage.attendances._live_stats_since', ['rows' => $liveStats['notListenedSince'] ?? [], 'icon' => 'fa-hourglass-half', 'title' => 'Not Listened Since',
    'desc' => 'この公演のあと聴いていない曲 (3年以上)', 'topicSongLink' => $topicSongLink])

@php
    // 前のツアーが同じ曲は1つの段。前のツアーで DOUBLE ENCORE（弾き語り）だった曲は、ツアー名の後にギター（通常でも演奏していればギターとマイク）。
    // 段の中で印が違う曲は、印ごとのまとまり（曲名とツアー名）に分けて縦に並べる（parts。段の中の最初に出てきた順）
    $returnsIcon = fn ($row) => (!empty($row['prev_double']) || !empty($row['prev_both'])) ? '&nbsp;' . view('songs._hikigatari_icons', ['normal' => !empty($row['prev_both'])])->render() : '';
    $returnsGroupsOf = function (array $rows) use ($groupByPrevious) {
        return array_map(function ($group) {
            $parts = [];
            foreach ($group['songs'] as $row) {
                $state = !empty($row['prev_both']) ? 'both' : (!empty($row['prev_double']) ? 'double' : '');
                $parts[$state] ??= ['icon' => $row, 'songs' => []];
                $parts[$state]['songs'][] = $row;
            }
            return $group + ['parts' => array_values($parts)];
        }, $groupByPrevious($rows, fn ($row) => $row['previous']['id']));
    };
    $returnsGroups = $returnsGroupsOf($liveStats['returns']);
    // 「DOUBLE ENCOREを除く」（福山雅治だけ）：この公演で DOUBLE ENCORE でだけ演奏した曲を外し、前のツアーも DOUBLE ENCORE の回を数えずに決めた一覧。
    // 除かない一覧と違うときだけチェックを出す（最初は除かない）。福山雅治以外は returnsNoDouble が null なので出さない
    $returnsKinds = ['all' => $returnsGroups];
    if (isset($liveStats['returnsNoDouble'])) {
        $returnsKey = fn ($rows) => array_map(fn ($row) => $row['song_id'] . '|' . $row['previous']['id'], $rows);
        if ($returnsKey($liveStats['returnsNoDouble']) !== $returnsKey($liveStats['returns'])) {
            $returnsKinds['nodouble'] = $returnsGroupsOf($liveStats['returnsNoDouble']);
        }
    }
@endphp
@if (count($returnsGroups) || count($returnsKinds['nodouble'] ?? []))
<div class="stats-section visible">
    <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
        <h2 class="section-title" style="text-align: center;"><i class="fas fa-rotate-left"></i> Long-Awaited Returns
        <span class="section-title-desc">この公演で演奏された曲が、前のツアーから何年ぶりの演奏だったか</span></h2>
        @if (isset($returnsKinds['nodouble']))
        <div class="unique-tour-toggle" style="margin-left: 0;">
            <label class="unique-tour-label">
                <input type="checkbox" class="unique-tour-checkbox js-returns-no-double" autocomplete="off">
                <span class="unique-tour-text">DOUBLE ENCOREを除く</span>
            </label>
        </div>
        @endif
    </div>
    @foreach ($returnsKinds as $kind => $groups)
    <div class="stats-table-container" data-returns-kind="{{ $kind }}" @if ($kind !== 'all') style="display: none;" data-kind-hidden="1" @endif>
        @if (!count($groups))
        <table class="stats-table"><tbody><tr class="table-empty-row"><td>データがありません。</td></tr></tbody></table>
        @else
        <table class="stats-table topic-pc">
            <thead><tr><th class="rank-col">Rank</th><th>Song Title</th><th>Title</th><th class="count-col">Years</th></tr></thead>
            {{-- 1つの段（tbody）に、印ごとのまとまりを1行ずつ。順位と年数は段で1つ --}}
            @foreach ($groups as $index => $group)
            <tbody class="topic-multi" @if ($index >= $liveStatsShown) data-more="1" style="display: none;" @endif>
                @foreach ($group['parts'] as $p => $part)
                <tr>
                    @if ($p === 0)<td class="rank-col" rowspan="{{ count($group['parts']) }}">{!! $topicRank($groups, $index, 'years') !!}</td>@endif
                    <td class="song-title" style="line-height: 1.8;">{!! $groupSongs($part) !!}</td>
                    {{-- 前回のツアーだけ（「→ この公演・ライブ」はこのページそのものなので出さない） --}}
                    <td style="font-size: 0.85em;">{{ substr($group['previous']['date'], 0, 4) }} / <a href="{{ $liveStatsTourUrl($group['previous']['id']) }}" class="stats-link">{{ $group['previous']['title'] }}</a>{!! $returnsIcon($part['icon']) !!}</td>
                    @if ($p === 0)<td class="count-col" rowspan="{{ count($group['parts']) }}"><span class="count-badge">{{ number_format($group['years'], 1) }}年</span></td>@endif
                </tr>
                @endforeach
            </tbody>
            @endforeach
        </table>
        <table class="stats-table stats-table-stacked topic-sp">
            @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Years', 'showArtist' => false])
            {{-- stats._stacked_row と同じ形で、印ごとのまとまり（曲名・ツアー名）を縦に続ける --}}
            @foreach ($groups as $index => $group)
            @php $span = count($group['parts']) * 2; @endphp
            <tbody class="stacked-item" @if ($index >= $liveStatsShown) data-more="1" style="display: none;" @endif>
                @foreach ($group['parts'] as $p => $part)
                <tr>
                    @if ($p === 0)<td class="rank-col" rowspan="{{ $span }}">{!! $topicRank($groups, $index, 'years') !!}</td>@endif
                    <td class="song-title @if ($p > 0) topic-multi-song @endif">{!! $groupSongs($part) !!}</td>
                    @if ($p === 0)<td class="count-col" rowspan="{{ $span }}"><span class="count-badge">{{ number_format($group['years'], 1) }}年</span></td>@endif
                </tr>
                <tr class="stacked-sub">
                    <td class="topic-tour">{!! $topicShowLink($group['previous']['date'], $group['previous']['title'], $liveStatsTourUrl($group['previous']['id'])) . $returnsIcon($part['icon']) !!}</td>
                </tr>
                @endforeach
            </tbody>
            @endforeach
        </table>
        @include('stats._show_more', ['count' => count($groups), 'limit' => $liveStatsShown])
        @endif
    </div>
    @endforeach
</div>
@endif
@once
<script>
// Long-Awaited Returns の「DOUBLE ENCOREを除く」：一覧を切り替える。Show More で開いていれば、切り替えた一覧も開いたまま
document.addEventListener('change', function (e) {
    if (!e.target.classList.contains('js-returns-no-double')) return;
    var shown = e.target.checked ? 'nodouble' : 'all';
    var section = e.target.closest('.stats-section');
    // 開いているかは覚えておく（Show More の無い一覧を通っても、次に Show More のある一覧で開いたまま）
    var current = section.querySelector('[data-returns-kind]:not([data-kind-hidden]) .show-more-btn');
    if (current) section.dataset.returnsExpanded = current.classList.contains('expanded') ? '1' : '';
    var expanded = section.dataset.returnsExpanded === '1';
    section.querySelectorAll('[data-returns-kind]').forEach(function (box) {
        var on = box.dataset.returnsKind === shown;
        box.style.display = on ? '' : 'none';
        on ? box.removeAttribute('data-kind-hidden') : box.setAttribute('data-kind-hidden', '1');
        box.querySelectorAll('[data-more]').forEach(function (el) { el.style.display = on && expanded ? '' : 'none'; });
        box.querySelectorAll('.show-more-btn').forEach(function (button) {
            button.classList.toggle('expanded', expanded);
            button.innerHTML = expanded ? 'Show Less <i class="fas fa-chevron-up"></i>' : 'Show More <i class="fas fa-chevron-down"></i>';
        });
    });
});
</script>
@endonce

{{-- Not Played Since（Database のライブのページだけ。stats の Long Time No Play の位置） --}}
@include('mypage.attendances._live_stats_since', ['rows' => $liveStats['notPlayedSince'] ?? [], 'icon' => 'fa-hourglass-half', 'title' => 'Not Played Since',
    'desc' => 'このライブのあと演奏されていない曲 (3年以上)', 'topicSongLink' => $topicSongLink])

@include('mypage.attendances._live_stats_songs', ['section' => $debutsSection, 'topicSongLink' => $topicSongLink, 'shown' => $liveStatsShown])

{{-- Late Live Debuts・Performed Only Once（Database のライブのページだけ。並びは stats と同じ） --}}
@include('mypage.attendances._live_stats_badges', ['shown' => $liveStatsShown, 'section' => ['rows' => $liveStats['lateDebuts'] ?? [], 'icon' => 'fa-hourglass-start', 'title' => 'Late Live Debuts',
    'desc' => 'このライブが初演で、発売から1年以上たっていた曲', 'label' => 'Years', 'badge' => fn ($row) => number_format($row['years'], 1) . '年', 'rankKey' => 'years',
    'detail' => fn ($row) => date('Y.m.d', strtotime($row['released']))]])
@include('mypage.attendances._live_stats_songs', ['section' => ['rows' => $liveStats['onlyHere'] ?? [], 'icon' => 'fa-1', 'title' => 'Performed Only Once', 'desc' => 'このライブでしか演奏されていない曲 (3年以上)'], 'topicSongLink' => $topicSongLink, 'shown' => $liveStatsShown])

{{-- Yet to Hear（ライブのページだけ）：このライブで演奏された曲のうち、まだ生で聴いていない曲と、最後に演奏したツアー --}}
@if (!empty($liveStats['yetToHear']))
@php
    // 「DOUBLE ENCOREを除く」：このライブで DOUBLE ENCORE（弾き語り）でだけ演奏した曲を外した一覧（福山雅治のライブで、そういう曲があるときだけチェックを出す）
    $yetLists = ['all' => array_values($liveStats['yetToHear']), 'nodouble' => array_values(array_filter($liveStats['yetToHear'], fn ($row) => empty($row['here_double_encore'])))];
    $yetHasDouble = count($yetLists['nodouble']) < count($yetLists['all']);
@endphp
<div class="stats-section visible" data-yet-count-all="{{ count($yetLists['all']) }}" data-yet-count-nodouble="{{ count($yetLists['nodouble']) }}">
    <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
        <h2 class="section-title" style="text-align: center;"><i class="fas fa-seedling"></i> Yet to Hear
        <span class="section-title-desc">このライブで演奏された曲のうち、まだ生で聴いていない曲</span></h2>
        @if ($yetHasDouble)
        <div class="unique-tour-toggle" style="margin-left: 0;">
            <label class="unique-tour-label">
                <input type="checkbox" class="unique-tour-checkbox js-yet-no-double" autocomplete="off">
                <span class="unique-tour-text">DOUBLE ENCOREを除く</span>
            </label>
        </div>
        @endif
    </div>
    <div class="stats-table-container">
        <table class="stats-table yet-to-hear-table">
            <thead><tr><th>Song Title</th><th>Last Performed</th></tr></thead>
            @foreach ($yetHasDouble ? $yetLists : ['all' => $yetLists['all']] as $kind => $rows)
            <tbody data-yet-kind="{{ $kind }}" @if ($kind !== 'all') style="display: none;" data-kind-hidden="1" @endif>
                {{-- DOUBLE ENCORE を除くと1曲も残らないとき --}}
                @if (!$rows)
                <tr class="table-empty-row"><td colspan="2">データがありません。</td></tr>
                @endif
                @foreach ($rows as $index => $row)
                <tr @if ($index >= $liveStatsShown) data-more="1" style="display: none;" @endif>
                    {{-- このライブで DOUBLE ENCORE（弾き語り）でだけ演奏した曲は、曲名の後にギター（$topicSongLink の中で付ける） --}}
                    <td class="song-title">{!! $topicSongLink($row) !!}</td>
                    {{-- 最後に演奏したツアーで DOUBLE ENCORE（弾き語り）だけだった曲はツアー名の後にギター、通常でも演奏していればギターとマイク（曲の一覧と同じ印） --}}
                    <td style="font-size: 0.85em;">{!! $topicShowLink($row['last']['date'], $row['last']['title'], $liveStatsTourUrl($row['last']['id'])) !!}@if (!empty($row['last_double_encore']) || !empty($row['last_both']))&nbsp;@include('songs._hikigatari_icons', ['normal' => !empty($row['last_both'])])@endif</td>
                </tr>
                @endforeach
            </tbody>
            @endforeach
        </table>
        @include('stats._show_more', ['count' => count($yetLists['all']), 'limit' => $liveStatsShown])
    </div>
</div>
@if ($yetHasDouble)
@once
<script>
// Yet to Hear の「DOUBLE ENCOREを除く」：一覧を切り替える。Show More を開いていなければ4曲目からは隠したまま、見えている一覧が少なければ Show More を隠す
document.querySelectorAll('.js-yet-no-double').forEach(function (box) {
    box.addEventListener('change', function () {
        var section = box.closest('.stats-section');
        var shown = box.checked ? 'nodouble' : 'all';
        var button = section.querySelector('.show-more-btn');
        var expanded = !!(button && button.classList.contains('expanded'));
        section.querySelectorAll('tbody[data-yet-kind]').forEach(function (tbody) {
            var on = tbody.dataset.yetKind === shown;
            tbody.style.display = on ? '' : 'none';
            on ? tbody.removeAttribute('data-kind-hidden') : tbody.setAttribute('data-kind-hidden', '1');
            tbody.querySelectorAll('tr[data-more]').forEach(function (tr) { tr.style.display = on && expanded ? '' : 'none'; });
        });
        var more = section.querySelector('.show-more-container');
        if (more) more.style.display = Number(section.dataset[shown === 'nodouble' ? 'yetCountNodouble' : 'yetCountAll']) > {{ $liveStatsShown }} ? '' : 'none';
    });
});
</script>
@endonce
@endif
@endif



{{-- Most Listened Songs（Yuki's Setlists のページだけ。$showMostListened）：この公演で聴いた曲を、この公演までに聴いた回数の多い順。いちばん下 --}}
@if (!empty($showMostListened))
    @include('mypage.attendances._live_stats_badges', ['shown' => $liveStatsShown, 'section' => ['rows' => $liveStats['mostListened'] ?? [], 'icon' => 'fa-fire', 'title' => 'Most Listened Songs',
        'desc' => 'この公演までに聴いた回数', 'label' => 'Times', 'badge' => fn ($row) => $row['count'], 'rankKey' => 'count']])
@endif

</div>
