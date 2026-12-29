{{-- シリーズの Stats の曲のランキング（Most Performed など）。渡すもの：$rankings（['rows', 'icon', 'title', 'desc'] の並び）、$rankCell、$songLink。
     曲が無いランキング（1位が3回未満など）は出さない。Database の Stats と同じく最初は10曲だけ見せ、残りは Show More で開く --}}
@foreach ($rankings as $section)
    @continue(empty($section['rows']))
    <div class="stats-section visible">
        <h2 class="section-title"><i class="fas {{ $section['icon'] }}"></i> {{ $section['title'] }}
            <span class="section-title-desc">{{ $section['desc'] }}</span></h2>
        <div class="stats-table-container">
            <table class="stats-table">
                <thead><tr><th class="rank-col">Rank</th><th>Song Title</th><th class="count-col">Times</th></tr></thead>
                <tbody>
                    @foreach ($section['rows'] as $index => $song)
                        <tr @if ($index >= 10) data-more="1" style="display: none;" @endif>
                            <td class="rank-col">{!! $rankCell($section['rows'], $index) !!}</td>
                            <td class="song-title">{!! $songLink($song) !!}</td>
                            <td class="count-col"><span class="count-badge">{{ $song['count'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('stats._show_more', ['count' => count($section['rows'])])
        </div>
    </div>
@endforeach
