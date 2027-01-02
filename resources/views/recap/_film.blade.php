{{-- 公演の写真を背景いっぱいに何列も、フィルムのように流す（写真は切り抜かず元の縦横比。Recap のカードのように暗くする）。Recap・Playback の公演数の1枚。
     渡すもの：$covers（写真の URL。公演日の順） --}}
@php
    // 写真が15枚以上なら5列にして、1枚ずつ順に別の列へ配る（上下の列に同じ写真が出ないように）。少ないときは1列に全部。
    // どちらも繰り返して画面の幅より長くする（2回並べて切れ目なく流す）
    $filmRows = [];
    $rowCount = count($covers) >= 15 ? 5 : 1;
    for ($row = 0; $covers && $row < $rowCount; $row++) {
        $unique = array_values(array_filter($covers, fn ($i) => $i % $rowCount === $row, ARRAY_FILTER_USE_KEY));
        $rowCovers = $unique;
        while (count($rowCovers) < 6) {
            $rowCovers = array_merge($rowCovers, $unique);
        }
        $filmRows[] = $rowCovers;
    }
@endphp
@if ($filmRows)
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
