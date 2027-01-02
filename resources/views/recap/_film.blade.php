{{-- 公演の写真を背景いっぱいに何列も、フィルムのように流す（写真は切り抜かず元の縦横比。Recap のカードのように暗くする）。Recap・Playback の公演数の1枚。
     渡すもの：$covers（写真の URL。公演日の順） --}}
@php
    // 5列に。列ごとに始まりをずらし、少ないときは繰り返して画面の幅より長くする（2回並べて切れ目なく流す）
    $filmRows = [];
    if ($covers) {
        for ($row = 0; $row < 5; $row++) {
            $shift = (int) floor($row * count($covers) / 5);
            $rowCovers = array_merge(array_slice($covers, $shift), array_slice($covers, 0, $shift));
            while (count($rowCovers) < 6) {
                $rowCovers = array_merge($rowCovers, $covers);
            }
            $filmRows[] = $rowCovers;
        }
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
