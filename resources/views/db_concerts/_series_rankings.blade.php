{{-- シリーズの Stats の曲のランキング（Most Performed など）。Database の Stats と同じ形：最初は10曲だけ見せて残りは Show More、順位の下にもう一方の数え方（回の数 ⇔ 公演の数）での順位。
     渡すもの：$rankings（['id', 'rows', 'any', 'moreCount', 'icon', 'title', 'descTours', 'descShows', 'countLabel'（任意。見出しの曲数）, 'toggle'（任意。DOUBLE ENCOREを除くのチェックの id）] の並び）、$rankCell、$songLink、$byShows。
     どちらの数え方でも曲が無いランキング（1位が3回未満など）は出さない（片方だけなら、もう片方では「データがありません。」） --}}
@foreach ($rankings as $section)
    @continue(!$section['any'])
    <div class="stats-section visible">
        <div class="section-title-wrapper" style="flex-direction: column; align-items: center; gap: 10px;">
            <h2 class="section-title" style="text-align: center;"><i class="fas {{ $section['icon'] }}"></i> {{ $section['title'] }}@isset($section['countLabel']) (<span id="{{ $section['id'] }}Count">{{ $section['countLabel'] }}</span>)@endisset
                <span class="section-title-desc" data-count-desc-tours="{{ $section['descTours'] }}" data-count-desc-shows="{{ $section['descShows'] }}">{{ $byShows ? $section['descShows'] : $section['descTours'] }}</span></h2>
            @if (!empty($section['toggle']))
            {{-- 福山雅治のシリーズのみ：DOUBLE ENCORE（弾き語り）を除いて数える（その場で表を切り替える） --}}
            <div class="unique-tour-toggle" style="margin-left: 0;">
                <label class="unique-tour-label">
                    <input type="checkbox" id="{{ $section['toggle'] }}" class="unique-tour-checkbox">
                    <span class="unique-tour-text">DOUBLE ENCOREを除く</span>
                </label>
            </div>
            @endif
        </div>
        <div class="stats-table-container">
            <table class="stats-table" id="{{ $section['id'] }}">
                <thead><tr><th class="rank-col">Rank</th><th>Song Title</th><th class="count-col">Times</th></tr></thead>
                <tbody>
                    @forelse ($section['rows'] as $index => $song)
                        <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                            <td class="rank-col">{!! $rankCell($section['rows'], $index) !!}@include('stats._other_rank', ['song' => $song])</td>
                            <td class="song-title">{!! $songLink($song) !!}</td>
                            <td class="count-col"><span class="count-badge">{{ $song['count'] }}</span></td>
                        </tr>
                    @empty
                        <tr class="table-empty-row"><td colspan="3">データがありません。</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{-- 数え方を切り替えると曲数が変わるので、ボタンはいちばん多い一覧の曲数で出す --}}
            @include('stats._show_more', ['count' => $section['moreCount']])
        </div>
    </div>
@endforeach
