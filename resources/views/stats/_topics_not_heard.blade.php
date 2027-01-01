{{-- Yet to Hear（アーティストの stats の First Listens タブ）：ライブで演奏されたことがあるのに、まだ生で聴いていない曲（App\Support\ArtistTopics::notYetHeard）。
     演奏されたツアーの数が多い順のランキング（同じ数が続くときは順位を出さない）。最初は10曲、残りは Show More。PC は列に、スマホは段に分けて出す（_topics_listener と同じ見た目）。
     曲のリンクは楽曲ページの Live Performances のタブ（まだ聴いていないので、参加記録のタブ ?tab= では開かない）。
     福山雅治（$topicNotYetHeardNoDoubleEncore がある）は、最初は DOUBLE ENCORE（弾き語り）で演奏した公演を数えない一覧。「DOUBLE ENCOREを含める」にチェックを付けると含めた一覧に切り替え、
     最後のツアーで DOUBLE ENCORE だけだった曲はツアー名の後にギター、通常でも演奏していればギターとマイク（ライブのページの Yet to Hear と同じ印） --}}
@php
    $topicNotYetHeard = $topicNotYetHeard ?? [];
    // 一覧は「DOUBLE ENCORE を含めるか（include / exclude）-イベントを数えるか（ev / noev）」ごと
    $notHeardHasDoubleEncore = isset($topicNotYetHeardNoDoubleEncore);
    $notHeardHasEvent = isset($topicNotYetHeardNoEvent);
    $notHeardLists = [];
    foreach ($notHeardHasDoubleEncore ? ['exclude', 'include'] : ['include'] as $doubleEncoreKind) {
        foreach ($notHeardHasEvent ? ['ev', 'noev'] : ['ev'] as $eventKind) {
            $notHeardLists[$doubleEncoreKind . '-' . $eventKind] = $doubleEncoreKind === 'exclude'
                ? ($eventKind === 'noev' ? ($topicNotYetHeardNoDoubleEncoreNoEvent ?? []) : $topicNotYetHeardNoDoubleEncore)
                : ($eventKind === 'noev' ? $topicNotYetHeardNoEvent : $topicNotYetHeard);
        }
    }
    $notHeardToggle = count($notHeardLists) > 1;
    // 最初は「イベントを除く」をオン（DOUBLE ENCORE は含めない）
    $notHeardDefault = ($notHeardHasDoubleEncore ? 'exclude' : 'include') . '-' . ($notHeardHasEvent ? 'noev' : 'ev');
    // マイページで自分の stats を見ているときは $topicSongUrl が無い（Database の曲のページへ）
    $notHeardBaseSongUrl = $topicSongUrl ?? null;
    $notHeardSongUrl = function ($id) use ($notHeardBaseSongUrl) {
        $url = $notHeardBaseSongUrl ? $notHeardBaseSongUrl($id) : url('/database/songs/' . $id);
        // 参加記録のタブ（tab=mine、ほかの人の stats の user=）を外して、Live Performances のタブで開く
        [$path, $query] = array_pad(explode('?', $url, 2), 2, '');
        parse_str($query, $params);
        unset($params['tab'], $params['user']);
        return $path . ($params ? '?' . http_build_query($params) : '');
    };
    $notHeardTourUrl = $topicTourUrl ?? fn ($id) => route('live.show', $id);
    $notHeardSong = fn ($row) => '<a href="' . e($notHeardSongUrl($row['song_id'])) . '" class="stats-link">' . e($row['title']) . '</a>';
    $notHeardLast = fn ($row) => e(substr($row['last']['date'], 0, 4)) . ' - <a href="' . e($notHeardTourUrl($row['last']['id'])) . '" class="stats-link">' . e($row['last']['title']) . '</a>'
        . (!empty($row['last_double_encore']) || !empty($row['last_both']) ? '&nbsp;' . view('songs._hikigatari_icons', ['normal' => !empty($row['last_both'])])->render() : '');
    $notHeardRank = function (array $list, int $index) {
        if ($index > 0 && $list[$index - 1]['count'] === $list[$index]['count']) {
            return '';
        }
        return [0 => '<span class="rank-badge gold">🏆</span>', 1 => '<span class="rank-badge silver">🥈</span>', 2 => '<span class="rank-badge bronze">🥉</span>'][$index]
            ?? '<span class="rank-number">' . ($index + 1) . '</span>';
    };
@endphp
@if (collect($notHeardLists)->contains(fn ($rows) => count($rows)))
<div class="stats-section visible">
    <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
        <h2 class="section-title" style="text-align: center;"><i class="fas fa-seedling"></i> Yet to Hear
        <span class="section-title-desc">ライブで演奏されているのに、まだ生で聴いていない曲</span></h2>
        @if ($notHeardToggle)
        <div class="unique-tour-toggle" style="margin-left: 0; display: flex; flex-wrap: wrap; justify-content: center; gap: 4px 16px;">
            @if ($notHeardHasDoubleEncore)
            <label class="unique-tour-label">
                <input type="checkbox" class="unique-tour-checkbox" id="notHeardIncludeDoubleEncore" autocomplete="off">
                <span class="unique-tour-text">DOUBLE ENCOREを含める</span>
            </label>
            @endif
            @if ($notHeardHasEvent)
            <label class="unique-tour-label">
                <input type="checkbox" class="unique-tour-checkbox" id="notHeardExcludeEvent" autocomplete="off" checked>
                <span class="unique-tour-text">イベントを除く</span>
            </label>
            @endif
        </div>
        @endif
    </div>
    <div class="stats-table-container">
        <table class="stats-table topic-pc">
            <thead><tr><th class="rank-col">Rank</th><th>Song Title</th><th class="topic-tour-col">Last Performed</th><th class="count-col">Tours</th></tr></thead>
            @foreach ($notHeardLists as $kind => $rows)
            <tbody data-not-heard="{{ $kind }}" @if ($kind !== $notHeardDefault) style="display: none;" data-kind-hidden="1" @endif>
                @foreach ($rows as $index => $row)
                <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                    <td class="rank-col">{!! $notHeardRank($rows, $index) !!}</td>
                    <td class="song-title">{!! $notHeardSong($row) !!}</td>
                    <td style="font-size: 0.75em;">{!! $notHeardLast($row) !!}</td>
                    <td class="count-col"><span class="count-badge">{{ $row['count'] }}</span></td>
                </tr>
                @endforeach
            </tbody>
            @endforeach
        </table>
        <table class="stats-table stats-table-stacked topic-sp">
            @include('stats._stacked_head', ['hasRank' => true, 'badgeLabel' => 'Tours', 'showArtist' => false])
            @foreach ($notHeardLists as $kind => $rows)
                @foreach ($rows as $index => $row)
                    @include('stats._stacked_row', ['rank' => $notHeardRank($rows, $index), 'song' => $notHeardSong($row), 'artist' => null, 'kind' => $kind,
                        'lines' => [['tour' => $notHeardLast($row)]], 'badge' => $row['count'], 'more' => $index >= 10, 'hidden' => $kind !== $notHeardDefault, 'kindHidden' => $kind !== $notHeardDefault])
                @endforeach
            @endforeach
        </table>
        @include('stats._show_more', ['count' => max(array_map('count', $notHeardLists))])
    </div>
</div>
@if ($notHeardToggle)
<script>
// 「DOUBLE ENCOREを含める」「イベントを除く」の切り替え。PC は一覧ごとの tbody、スマホは1曲ずつの tbody（data-kind）を出し分ける。Show More を開いていれば11曲目以降も出す
(function () {
    var doubleEncore = document.getElementById('notHeardIncludeDoubleEncore');
    var noEvent = document.getElementById('notHeardExcludeEvent');
    var section = (doubleEncore || noEvent).closest('.stats-section');
    var currentKind = function () {
        return (doubleEncore ? (doubleEncore.checked ? 'include' : 'exclude') : 'include') + '-' + (noEvent && noEvent.checked ? 'noev' : 'ev');
    };
    var moreButton = function (kind) {
        var container = section.querySelector('.show-more-container');
        if (container) {
            container.style.display = section.querySelector('[data-not-heard="' + kind + '"] [data-more]') ? '' : 'none';
        }
    };
    moreButton(currentKind());
    var update = function () {
        var kind = currentKind();
        var expanded = !!section.querySelector('.show-more-btn.expanded');
        section.querySelectorAll('[data-not-heard], .topic-sp [data-kind]').forEach(function (body) {
            var shown = (body.dataset.notHeard || body.dataset.kind) === kind;
            if (shown) { body.removeAttribute('data-kind-hidden'); } else { body.setAttribute('data-kind-hidden', '1'); }
            if (body.dataset.notHeard) {
                body.style.display = shown ? '' : 'none';
                body.querySelectorAll('[data-more]').forEach(function (row) { row.style.display = shown && expanded ? '' : 'none'; });
            } else {
                body.style.display = shown && (expanded || !body.hasAttribute('data-more')) ? '' : 'none';
            }
        });
        moreButton(kind);
    };
    [doubleEncore, noEvent].forEach(function (box) { if (box) box.addEventListener('change', update); });
})();
</script>
@endif
@endif
