{{-- 公演1件のカード。Yuki's Setlists の一覧（すべて・年・アーティスト・会場）と、マイページの参加記録の一覧で使う。
     渡すもの：$date（無ければ「-」）、$number（# の番号）、$title・$url（セットリストのページ）、$artistName・$artistUrl（無ければアーティストを出さない）、$venue・$venueUrl（無ければ会場を出さない）。
     マイページだけ：$cardAttrs（カードに付ける属性。「投稿あり」の絞り込み用の data-posted）、$cardExtra（# の左に出す HTML。投稿済みの印。渡さなければ YukiSetlistRows::postedIcon）、
     $setlistId（Yuki's Setlists の公演の id。その公演のカバー写真を出す）、$coverUrl（参加記録のカバー写真。あれば Timeline と同じくカードの背景にする）。
     カード全体でセットリストのページへ。アーティスト・会場・投稿済みの印はそれぞれの行き先へ --}}
@php
    // Yuki's Setlists の一覧（$cardExtra を渡さない）は、Yuki の投稿のカバー写真を背景に（誰にでも）。投稿の印はログインしているときだけ（マイページと同じ）
    if (!isset($cardExtra)) {
        $coverUrl = \App\Support\YukiSetlistRows::coverFor($setlistId ?? null);
    }
    $cardExtra = $cardExtra ?? \App\Support\YukiSetlistRows::postedIcon($date ?? null);
@endphp
<div class="live-list-card{{ !empty($coverUrl) ? ' has-cover' : '' }}"{!! $cardAttrs ?? '' !!} @if (!empty($coverUrl)) style="--cover-image: url('{{ $coverUrl }}');" @endif>
    <div class="live-list-card-top">
        <span class="live-list-card-date">{{ !empty($date) ? date('Y.m.d', strtotime($date)) : '-' }}</span>
        <span class="live-list-card-top-right">
            @if (!empty($cardExtra))
                <span class="live-list-card-extra posted-cell">{!! $cardExtra !!}</span>
            @endif
            <span class="live-list-card-no"><span class="live-list-card-hash">#</span>{{ $number }}</span>
        </span>
    </div>
    @if (!empty($artistName))
        @if (!empty($artistUrl))
            <a class="live-list-card-artist" href="{{ $artistUrl }}">{{ $artistName }}</a>
        @else
            <span class="live-list-card-artist">{{ $artistName }}</span>
        @endif
    @endif
    <a class="live-list-card-title" href="{{ $url }}">{{ $title }}</a>
    @if (!empty($venue))
        <a class="live-list-card-venue" href="{{ $venueUrl ?? url('/venue?keyword=' . urlencode($venue)) }}"><i class="fa-solid fa-location-dot"></i> {{ $venue }}</a>
    @endif
</div>
