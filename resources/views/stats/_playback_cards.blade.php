{{-- Playback：アーティストごとのカード（Recap のカードと同じ形。写真はそのアーティストのライブの写真のミックス（幅で枚数を変える））。参加公演の多い順、4枚目から下は Show More。
     $playbackCards：[['name' => アーティスト名, 'count' => 参加公演数, 'covers' => [写真, …], 'url' => Playback のページ], …] --}}
{{-- 1公演だけのアーティストは出さない（Stats と Recap & Playback のページ） --}}
@php $playbackCards = array_values(array_filter($playbackCards ?? [], fn ($card) => $card['count'] > 1)); @endphp
<div class="stats-section visible stats-playback-cards">
    <h2 class="section-title">
        <i class="fa-solid fa-clock-rotate-left"></i> Playback
    <span class="section-title-desc">アーティストごとの振り返り</span></h2>
    @if (empty($playbackCards))
        <p class="table-empty-row">まだ参加したライブが記録されていません。</p>
    @else
        <div class="live-list-cards">
            @foreach ($playbackCards as $card)
                <div class="live-list-card{{ $card['covers'] ? ' has-cover has-cover-mix' : '' }}" @if ($loop->index >= 3) data-playback-more hidden @endif>
                    {{-- 写真の枚数は画面の幅で変える（Recap のカードと同じ） --}}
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
                    <a class="live-list-card-title" href="{{ $card['url'] }}">{{ $card['name'] }}</a>
                </div>
            @endforeach
        </div>
        @if (count($playbackCards) > 3)
            <div class="show-more-container">
                <button type="button" class="show-more-btn js-playback-more">Show More <i class="fas fa-chevron-down"></i></button>
            </div>
        @endif
    @endif
</div>
@once
    <script>
    document.addEventListener('click', function (e) {
        const button = e.target.closest('.js-playback-more');
        if (!button) return;
        const expanded = button.classList.toggle('expanded');
        button.closest('.stats-playback-cards').querySelectorAll('[data-playback-more]').forEach(function (card) { card.hidden = !expanded; });
        button.innerHTML = expanded ? 'Show Less <i class="fas fa-chevron-up"></i>' : 'Show More <i class="fas fa-chevron-down"></i>';
    });
    </script>
@endonce
