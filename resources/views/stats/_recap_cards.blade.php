{{-- Recap：年ごとのカード（マイページの Recent Shows と同じ形。写真はその年の公演の写真のミックス（幅で枚数を変える））。新しい年から、4枚目から下は Show More。
     $recapYears：[年 => ['count' => 公演数, 'covers' => [写真, …]]]（YearRecap::cardYears）、$recapUrl：年 => Recap のページ（null ならリンクにしない） --}}
{{-- 1公演だけの年は出さない（Stats と Recap & Playback のページ） --}}
@php $recapYears = array_filter($recapYears ?? [], fn ($card) => $card['count'] > 1); @endphp
<div class="stats-section visible stats-recap-cards">
    <h2 class="section-title">
        <i class="fa-solid fa-clock-rotate-left"></i> Recap
    <span class="section-title-desc">1年の振り返り</span></h2>
    @if (empty($recapYears))
        <p class="table-empty-row">まだ参加したライブが記録されていません。</p>
    @else
        <div class="live-list-cards">
            @foreach ($recapYears as $recapYear => $card)
                <div class="live-list-card{{ $card['covers'] ? ' has-cover has-cover-mix' : '' }}" @if ($loop->index >= 3) data-recap-more hidden @endif>
                    {{-- 写真の枚数は画面の幅で変える（スマホ4枚・タブレット6枚・PC 8枚。写真1枚がほぼ正方形になるように）。出していない方の写真は読み込まれない --}}
                    @foreach (\App\Support\YearRecap::CARD_COVERS as $coverCount)
                        @if ($card['covers'])
                            <div class="recap-card-mix is-{{ $coverCount }}" aria-hidden="true">
                                @foreach (\App\Support\YearRecap::spread($card['covers'], $coverCount) as $cover)
                                    <span style="background-image: url('{{ \App\Support\YearRecap::thumb($cover) }}');"></span>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                    <div class="live-list-card-top">
                        <span class="live-list-card-date">{{ $card['count'] }} Shows</span>
                    </div>
                    @if ($recapUrl)
                        <a class="live-list-card-title" href="{{ $recapUrl($recapYear) }}">{{ $recapYear }}</a>
                    @else
                        <span class="live-list-card-title">{{ $recapYear }}</span>
                    @endif
                </div>
            @endforeach
        </div>
        @if (count($recapYears) > 3)
            <div class="show-more-container">
                <button type="button" class="show-more-btn js-recap-more">Show More <i class="fas fa-chevron-down"></i></button>
            </div>
        @endif
    @endif
</div>
@once
    <script>
    document.addEventListener('click', function (e) {
        const button = e.target.closest('.js-recap-more');
        if (!button) return;
        const expanded = button.classList.toggle('expanded');
        button.closest('.stats-recap-cards').querySelectorAll('[data-recap-more]').forEach(function (card) { card.hidden = !expanded; });
        button.innerHTML = expanded ? 'Show Less <i class="fas fa-chevron-up"></i>' : 'Show More <i class="fas fa-chevron-down"></i>';
    });
    </script>
@endonce
