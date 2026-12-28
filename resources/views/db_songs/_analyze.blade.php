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
    // リンクに ?from= を付けて、移った先でこの曲の位置へ移る（App\Support\FromSong。$analyzeFromSong：['kind' => official|user, 'id' => 曲ID, 'slsong' => Yuki's Setlists の曲ID]）
    $analyzeFrom = fn ($url) => !empty($analyzeFromSong['id']) ? \App\Support\FromSong::url($url, $analyzeFromSong['kind'], (int) $analyzeFromSong['id'], $analyzeFromSong['slsong'] ?? null) : $url;
    // DOUBLE ENCORE（弾き語り）でだけ演奏した・聴いたツアー・公演は、名前の後にギター（一覧の弾き語りの列と同じ印。$analyzeHikigatariTours：ツアーの id、$analyzeHikigatariShows：公演のページのパス）
    $guitar = ' <i class="fa-solid fa-guitar" title="弾き語り（DOUBLE ENCORE）" style="color: #764ba2;"></i>';
    $tourGuitar = fn ($tour) => isset(($analyzeHikigatariTours ?? [])[$tour['id']]) ? $guitar : '';
    $showGuitar = fn ($show) => $show['url'] && isset(($analyzeHikigatariShows ?? [])[parse_url($show['url'], PHP_URL_PATH)]) ? $guitar : '';
    $tourLink = fn ($tour) => e(substr($tour['date'], 0, 4)) . ' - <a href="' . e($analyzeFrom($analyzeTourUrl($tour['id']))) . '" class="stats-link">' . e($tour['title']) . '</a>' . $tourGuitar($tour);
    $showLink = fn ($show) => e(date('Y.m.d', strtotime($show['date']))) . ' - ' . ($show['url'] ? '<a href="' . e($analyzeFrom($show['url'])) . '" class="stats-link">' . e($show['title']) . '</a>' : e($show['title'])) . $showGuitar($show);
    $years = fn ($value) => number_format($value, 1) . '年';
    // アーティストの曲の中での順位（多いか少ないかが分かるように）
    $rankText = fn ($ranked) => $ranked['rank'] . '/' . $ranked['of'] . '位';

    $overviewRows = $overview ? array_filter([
        'Live Debut' => $tourLink($overview['first']),
        'Last Performed' => $overview['count'] > 1 ? $tourLink($overview['last']) : null,
        'Performances' => e($overview['shows']['count']) . '回 <span style="font-size: 0.8em; color: #888;">(' . e($rankText($overview['shows'])) . ')</span>',
        'Tours / Shows' => e($overview['count']) . '本 <span style="font-size: 0.8em; color: #888;">(' . e($rankText($overview['count_rank'])) . ')</span>',
        // 最後に演奏したライブ（の最終日）から今日まで。1年以上あいているときだけ
        'Not Played For' => $overview['since_years'] >= 1 ? e($years($overview['since_years'])) : null,
    ]) : [];
    $listenRows = $songListens ? array_filter([
        // 順位（Yuki's Listens：アーティストの曲の中で）があれば Performances と同じく添える
        'Times' => e($songListens['count']) . '回' . (isset($songListens['count_rank']) ? ' <span style="font-size: 0.8em; color: #888;">(' . e($rankText($songListens['count_rank'])) . ')</span>' : ''),
        'First Listen' => $showLink($songListens['first']),
        'Last Listen' => $songListens['count'] > 1 ? $showLink($songListens['last']) : null,
        'Not Heard For' => $songListens['since_years'] >= 1 ? e($years($songListens['since_years'])) : null,
    ]) : [];
@endphp
@php
    // General（この曲のライブでの演奏）と Personal（聴いた記録・Stamp）に分ける。両方あるときだけ General / Personal のタブを出す（ライブのページの Analyze と同じ形）
    $listenGaps = $songListens['gaps'] ?? [];
    $hasGeneral = count($overviewRows) || count($songStats['gaps']);
    // Stamp：曲のはんこと、その曲が入っているリストの組。表記のタブの All は、表記ごとの組を並べる（$songStampGroups）
    $stampGroups = collect($songStampGroups ?? [['stamp' => $songStamp ?? null, 'lists' => $songStampLists ?? []]])
        ->filter(fn ($group) => !empty($group['stamp']) || !empty($group['lists']))->values()->all();
    $hasPersonal = count($listenRows) || count($listenGaps) || count($stampGroups);
    $analyzeSplit = $hasGeneral && $hasPersonal;
@endphp
<div class="live-stats song-analyze">

@if ($analyzeSplit)
    {{-- 表記のタブ（songs._analyze_titles）の中では、表記のタブの下に出す --}}
    <div class="live-analyze-tabs {{ !empty($analyzeInTitles) ? 'is-nested' : '' }}" style="display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin-bottom: 20px;">
        @foreach (['general' => 'General', 'personal' => 'Personal'] as $analyzeKey => $analyzeLabel)
            <button type="button" class="live-analyze-tab-btn{{ $analyzeKey === 'general' ? ' is-active' : '' }}" data-analyze-tab="{{ $analyzeKey }}">{{ $analyzeLabel }}</button>
        @endforeach
    </div>
    @include('stats._analyze_tabs_assets')
@endif

<div @if ($analyzeSplit) data-analyze-panel="general" @endif>
{{-- Overview（項目と値の2列の表） --}}
@foreach ([['rows' => $overviewRows, 'icon' => 'fa-chart-simple', 'title' => 'Overview', 'desc' => 'この曲のライブでの演奏']] as $section)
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

@if (count($songStats['gaps']))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-rotate-left"></i> Long-Awaited Returns
    <span class="section-title-desc">前の演奏から何年ぶりに演奏されたか (1年以上)</span></h2>
    <div class="stats-table-container">
        <table class="stats-table">
            <thead><tr><th class="rank-col">Rank</th><th>Title</th><th class="count-col">Years</th></tr></thead>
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

<div @if ($analyzeSplit) data-analyze-panel="personal" hidden @endif>
{{-- 聴いた記録（項目と値の2列の表） --}}
@foreach ([['rows' => $listenRows, 'icon' => 'fa-headphones', 'title' => $listensLabel ?? 'My Listens', 'desc' => 'この曲を生で聴いた記録']] as $section)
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

{{-- Stamp：この曲が入っているスタンプ帳のリスト（Singles・アルバム・Themes）。リストの曲をすべて聴いていたら、Hanko のはんこを押す（DbSongController の $songStampLists。Yuki のときだけ） --}}
@if (count($stampGroups))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-stamp"></i> Stamp
    <span class="section-title-desc">この曲が入っているスタンプリスト</span></h2>
    <div class="stamp-book is-hanko song-stamp-mini">
        @foreach ($stampGroups as $group)
        <div class="song-stamp-group">
        {{-- 曲のはんこ：表の上に、表とは別に出す（スタンプ帳と同じはんこ。聴いていなければ空欄） --}}
        @if (!empty($group['stamp']))
            @php $stamp = $group['stamp']; @endphp
            <div class="stamp-slot song-stamp-self {{ $stamp['done'] ? 'is-stamped' : '' }} {{ $stamp['never_performed'] ? 'is-never-performed' : '' }} {{ $stamp['fes_only'] ? 'is-fes-only' : '' }} {{ !empty($stamp['hikigatari_only']) ? 'is-hikigatari-only' : '' }} {{ !empty($stamp['stamp_layers']) ? 'is-first-' . $stamp['stamp_layers'][0]['kind'] : '' }}"
                data-color-id="{{ $stamp['color_id'] ?? '' }}" @if (!empty($stamp['color'])) style="--stamp-deco: {{ $stamp['color'] }};" @endif>
                <div class="stamp-slot-frame js-stamp-tap" @if ($stamp['never_performed']) title="ライブで演奏されたことがない曲です" @endif>
                    @if ($stamp['done'])
                        @include('stats._stamp_marks')
                    @endif
                </div>
                <span class="stamp-slot-title">{{ $stamp['base_title'] ?? $stamp['title'] }}</span>
            </div>
        @endif
        @if (!empty($group['lists']))
            <div class="stamp-hanko-head" aria-hidden="true"><span>印</span><span>タイトル</span></div>
        @endif
        @foreach ($group['lists'] as $list)
            @php $completed = $list['total'] > 0 && $list['done'] === $list['total']; @endphp
            <div class="stamp-slot {{ $completed ? 'is-stamped' : '' }}" @if (!empty($list['color'])) style="--stamp-deco: {{ $list['color'] }};" @endif>
                <div class="stamp-slot-frame js-stamp-tap">
                    @if ($completed)
                        <div class="stamp-mark is-complete-mark"><span class="stamp-mark-text">済</span></div>
                    @endif
                </div>
                <a href="{{ $list['url'] }}" class="stamp-slot-title">{{ $list['title'] }}</a><span class="stamp-slot-credit">{{ $list['done'] }} / {{ $list['total'] }}</span>
            </div>
        @endforeach
        </div>
        @endforeach
    </div>
</div>
@endif
@if (count($listenGaps))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-hand-sparkles"></i> Welcome Back
    <span class="section-title-desc">前に聴いてから何年ぶりに聴いたか (1年以上)</span></h2>
    <div class="stats-table-container">
        <table class="stats-table">
            <thead><tr><th class="rank-col">Rank</th><th>Title</th><th class="count-col">Years</th></tr></thead>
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
</div>

</div>
