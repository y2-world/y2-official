{{-- Album Progress（アーティストの stats の First Listens タブ）：アルバムごとに、収録曲のうち生で聴いた曲の数（App\Support\ArtistTopics::albumProgress）。
     シングル（表題曲）は上に別枠で出し、その下にアルバムを聴いた割合の高い順のランキング（同じ割合が続くときは順位を出さない）。列は全体の stats の Unique Songs by Artist と同じ（聴いた曲 / 収録曲、%）。
     最初は、発売から1年以内にライブに行っていないアルバムだけのランキング。「全期間」にチェックを付けると、全部のアルバムのランキングに切り替える（両方あって違うときだけチェックを出す）。
     アルバムは最初10枚だけ出し、残りは Show More。
     $albumStampUrl（スタンプ帳のURL）があれば、押すとスタンプ帳をそのシングル・アルバムで絞り込んだ状態で開く（?filter=） --}}
@php
    $topicAlbumProgress = $topicAlbumProgress ?? [];
    $progressSingles = $topicAlbumProgress['singles'] ?? null;
    $progressAlbums = $topicAlbumProgress['albums'] ?? [];
    $albumStampUrl = $albumStampUrl ?? null;
    $progressHref = fn ($row) => $albumStampUrl ? $albumStampUrl . (str_contains($albumStampUrl, '?') ? '&' : '?') . http_build_query(['filter' => $row['filter']]) : null;
    $progressTitle = fn ($row) => ($href = $progressHref($row)) ? '<a href="' . e($href) . '" class="stats-link">' . e($row['title']) . '</a>' : e($row['title']);
    $progressAlbumsBefore = $topicAlbumProgress['albums_before'] ?? [];
    $progressShowBefore = count($progressAlbumsBefore) && count($progressAlbumsBefore) !== count($progressAlbums);
    $albumRank = function (array $list, int $index) {
        if ($index > 0 && $list[$index - 1]['percent'] === $list[$index]['percent']) {
            return '';
        }
        return [0 => '<span class="rank-badge gold">🏆</span>', 1 => '<span class="rank-badge silver">🥈</span>', 2 => '<span class="rank-badge bronze">🥉</span>'][$index]
            ?? '<span class="rank-number">' . ($index + 1) . '</span>';
    };
@endphp
@if ($progressSingles || count($progressAlbums))
<div class="stats-section visible">
    <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
        <h2 class="section-title" style="text-align: center;"><i class="fas fa-compact-disc"></i> Album Progress
        <span class="section-title-desc">シングル・アルバムの収録曲のうち、生で聴いた曲</span></h2>
        @if ($progressShowBefore)
        <div class="unique-tour-toggle" style="margin-left: 0;">
            <label class="unique-tour-label">
                <input type="checkbox" class="unique-tour-checkbox" id="albumProgressBefore" autocomplete="off">
                <span class="unique-tour-text">全期間</span>
            </label>
        </div>
        @endif
    </div>
    <div class="stats-table-container">
        <table class="stats-table has-ratio-count">
            <thead><tr><th class="rank-col">Rank</th><th>Album</th><th class="count-col">Unique Songs</th><th class="percentage-col">%</th></tr></thead>
            @if ($progressSingles)
            {{-- シングルは順位を付けない別枠 --}}
            <tbody>
                <tr>
                    <td class="rank-col"></td>
                    @include('stats._topics_album_progress_row', ['row' => $progressSingles])
                </tr>
            </tbody>
            @endif
            @foreach ($progressShowBefore ? ['all' => $progressAlbums, 'before' => $progressAlbumsBefore] : ['all' => $progressAlbums] as $kind => $list)
            <tbody data-album-progress="{{ $kind }}" @if ($progressShowBefore && $kind === 'all') style="display: none;" data-kind-hidden="1" @endif>
                @foreach ($list as $index => $row)
                <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                    <td class="rank-col">{!! $albumRank($list, $index) !!}</td>
                    @include('stats._topics_album_progress_row', ['row' => $row])
                </tr>
                @endforeach
            </tbody>
            @endforeach
        </table>
        @include('stats._show_more', ['count' => max(count($progressAlbums), $progressShowBefore ? count($progressAlbumsBefore) : 0)])
    </div>
</div>
@if ($progressShowBefore)
<script>
// Show More は、出している一覧が10枚を超えるときだけ出す
function albumProgressMoreButton(section) {
    var container = section.querySelector('.show-more-container');
    if (!container) { return; }
    var body = Array.from(section.querySelectorAll('[data-album-progress]')).find(function (b) { return !b.hasAttribute('data-kind-hidden'); });
    container.style.display = body && body.querySelector('[data-more]') ? '' : 'none';
}
albumProgressMoreButton(document.getElementById('albumProgressBefore').closest('.stats-section'));
document.getElementById('albumProgressBefore').addEventListener('change', function (e) {
    var section = e.target.closest('.stats-section');
    var expanded = !!section.querySelector('.show-more-btn.expanded');
    section.querySelectorAll('[data-album-progress]').forEach(function (body) {
        var shown = (body.dataset.albumProgress === 'all') === e.target.checked;
        body.style.display = shown ? '' : 'none';
        if (shown) { body.removeAttribute('data-kind-hidden'); } else { body.setAttribute('data-kind-hidden', '1'); }
        // Show More を開いているときは、切り替えた一覧の11枚目以降も出す
        body.querySelectorAll('[data-more]').forEach(function (row) { row.style.display = shown && expanded ? '' : 'none'; });
    });
    albumProgressMoreButton(section);
});
</script>
@endif
@endif
