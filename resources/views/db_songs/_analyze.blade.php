{{-- Database の曲のページの Analyze のタブ。見た目はライブのページの Analyze（mypage.attendances._live_stats）と同じ（最初は3行ずつ出し、4行目からは Show More）。
     $songStats：ArtistTopics::songStats。$songListens（任意）：ArtistTopics::songListens（ログイン中の人が聴いた記録）。
     $listensLabel：聴いた記録の見出し（Yuki's Listens / My Listens）。中身の無い区切りは出さない。
     Yuki's Setlists の曲のページで Database の曲に結び付いていない曲は、$songStats が空（聴いた記録だけ） --}}
@php
    $shown = 3;
    $songStats = ($songStats ?: []) + ['overview' => null, 'gaps' => []];
    $overview = $songStats['overview'];
    $topicRank = function (array $list, int $index, string $key) {
        if ($index > 0 && $list[$index - 1][$key] === $list[$index][$key]) {
            return '';
        }
        return [0 => '<span class="rank-badge gold">🏆</span>', 1 => '<span class="rank-badge silver">🥈</span>', 2 => '<span class="rank-badge bronze">🥉</span>'][$index]
            ?? '<span class="rank-number">' . ($index + 1) . '</span>';
    };
    // ライブを「2015 - タイトル」の形で（タイトルだけをリンクに）
    // ライブのページ（マイページで作ったアーティストはマイページのライブのページ。$analyzeTourUrl：ライブの id => URL）
    $analyzeTourUrl ??= fn ($id) => route('live.show', $id);
    $tourLink = fn ($tour) => e(substr($tour['date'], 0, 4)) . ' - <a href="' . e($analyzeTourUrl($tour['id'])) . '" class="stats-link">' . e($tour['title']) . '</a>';
    $showLink = fn ($show) => e(date('Y.m.d', strtotime($show['date']))) . ' - ' . ($show['url'] ? '<a href="' . e($show['url']) . '" class="stats-link">' . e($show['title']) . '</a>' : e($show['title']));
    $years = fn ($value) => number_format($value, 1) . '年';
    $percent = fn ($count, $total) => $total ? round($count / $total * 100) . '%' : '';
    // アーティストの曲の中での順位（多いか少ないかが分かるように）
    $rankText = fn ($ranked) => $ranked['rank'] . '/' . $ranked['of'] . '位';

    $overviewRows = $overview ? array_filter([
        'Live Debut' => $tourLink($overview['first']),
        'Last Performed' => $overview['count'] > 1 ? $tourLink($overview['last']) : null,
        'Performances' => e($overview['shows']['count']) . '回 <span style="font-size: 0.8em; color: #888;">(' . e($rankText($overview['shows'])) . ')</span>',
        ($overview['since_debut'] ? 'Since Debut' : 'Since Release') => $overview['own_total'] ? e($overview['own_played'] . ' / ' . $overview['own_total'] . '本') . ' <span style="font-size: 0.8em; color: #888;">(' . e($rankText($overview['own_rank']) . '・' . $percent($overview['own_played'], $overview['own_total'])) . ')</span>' : null,
        // 最後に演奏したライブ（の最終日）から今日まで。1年以上あいているときだけ
        'Not Played For' => $overview['since_years'] >= 1 ? e($years($overview['since_years'])) : null,
    ]) : [];
    $listenRows = $songListens ? array_filter([
        'Times' => e($songListens['count']),
        'First Listen' => $showLink($songListens['first']),
        'Last Listen' => $songListens['count'] > 1 ? $showLink($songListens['last']) : null,
        'Not Heard For' => $songListens['since_years'] >= 1 ? e($years($songListens['since_years'])) : null,
    ]) : [];
@endphp
<div class="live-stats song-analyze">

{{-- 項目と値の2列の表（Overview・聴いた記録） --}}
@foreach ([['rows' => $overviewRows, 'icon' => 'fa-chart-simple', 'title' => 'Overview', 'desc' => 'この曲のライブでの演奏'],
           ['rows' => $listenRows, 'icon' => 'fa-headphones', 'title' => $listensLabel ?? 'My Listens', 'desc' => 'この曲を生で聴いた記録']] as $section)
    @if (count($section['rows']))
    <div class="stats-section visible">
        <h2 class="section-title"><i class="fas {{ $section['icon'] }}"></i> {{ $section['title'] }}
        <span class="section-title-desc">{{ $section['desc'] }}</span></h2>
        <div class="stats-table-container">
            <table class="stats-table">
                <tbody>
                    @foreach ($section['rows'] as $label => $value)
                    <tr>
                        <td style="width: 38%; color: #718096; font-size: 0.85em; white-space: nowrap;">{{ $label }}</td>
                        <td>{!! $value !!}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
@endforeach

@php $listenGaps = $songListens['gaps'] ?? []; @endphp
@if (count($listenGaps))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-hand-sparkles"></i> Welcome Back
    <span class="section-title-desc">前に聴いてから何年ぶりに聴いたか (1年以上)</span></h2>
    <div class="stats-table-container">
        <table class="stats-table">
            <thead><tr><th class="rank-col">Rank</th><th>Tour Title</th><th class="count-col">Years</th></tr></thead>
            <tbody>
                @foreach ($listenGaps as $index => $gap)
                <tr @if ($index >= $shown) data-more="1" style="display: none;" @endif>
                    <td class="rank-col">{!! $topicRank($listenGaps, $index, 'years') !!}</td>
                    <td style="font-size: 0.85em; line-height: 1.8;"><div>{!! $showLink($gap['from']) !!}</div><div>→ {!! $showLink($gap['to']) !!}</div></td>
                    <td class="count-col"><span class="count-badge">{{ $years($gap['years']) }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @include('stats._show_more', ['count' => count($listenGaps), 'limit' => $shown])
    </div>
</div>
@endif

@if (count($songStats['gaps']))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-rotate-left"></i> Long-Awaited Returns
    <span class="section-title-desc">前の演奏から何年ぶりに演奏されたか (1年以上)</span></h2>
    <div class="stats-table-container">
        <table class="stats-table">
            <thead><tr><th class="rank-col">Rank</th><th>Tour Title</th><th class="count-col">Years</th></tr></thead>
            <tbody>
                @foreach ($songStats['gaps'] as $index => $gap)
                <tr @if ($index >= $shown) data-more="1" style="display: none;" @endif>
                    <td class="rank-col">{!! $topicRank($songStats['gaps'], $index, 'years') !!}</td>
                    <td style="font-size: 0.85em; line-height: 1.8;"><div>{!! $tourLink($gap['from']) !!}</div><div>→ {!! $tourLink($gap['to']) !!}</div></td>
                    <td class="count-col"><span class="count-badge">{{ $years($gap['years']) }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @include('stats._show_more', ['count' => count($songStats['gaps']), 'limit' => $shown])
    </div>
</div>
@endif


</div>
