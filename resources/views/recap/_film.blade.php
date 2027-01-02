{{-- 公演の写真を背景いっぱいに何列も、フィルムのように流す（写真は切り抜かず元の縦横比。Recap のカードのように暗くする）。Recap・Playback の公演数の1枚。
     渡すもの：$covers（写真の URL。公演日の順） --}}
@php
    // 1列に3枚以上入る分だけ列を増やし（最大5列。2〜5枚は1列、6〜8枚は2列…15枚以上は5列）、1枚ずつ順に別の列へ配る（上下の列に同じ写真が出ないように）。
    // どちらも繰り返して画面の幅より長くする（2回並べて切れ目なく流す）
    $filmRows = [];
    $rowCount = max(1, min(5, intdiv(count($covers), 3)));
    // 写真が1枚だけ（1公演の年など）は流さず、ほかの1枚（最後に行ったライブなど）と同じように、真ん中の背景にする
    for ($row = 0; count($covers) > 1 && $row < $rowCount; $row++) {
        $unique = array_values(array_filter($covers, fn ($i) => $i % $rowCount === $row, ARRAY_FILTER_USE_KEY));
        $rowCovers = $unique;
        while (count($rowCovers) < 6) {
            $rowCovers = array_merge($rowCovers, $unique);
        }
        $filmRows[] = $rowCovers;
    }
@endphp
@if (count($covers) === 1)
    <div class="half-photo is-middle" aria-hidden="true" style="background-image: url('{{ $covers[0] }}');"></div>
@elseif ($filmRows)
    <div class="film-bg" aria-hidden="true">
        @foreach ($filmRows as $rowCovers)
            <div class="film-track" style="--film-time: {{ count($rowCovers) * 8 }}s;">
                @foreach (array_merge($rowCovers, $rowCovers) as $cover)
                    <img src="{{ \App\Support\YearRecap::thumb($cover, 'h_300,c_scale') }}" alt="">
                @endforeach
            </div>
        @endforeach
    </div>
@endif
