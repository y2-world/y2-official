{{-- ツアーごとにまとめる一覧（一覧の表示でまとめるを選んだときだけ CSS で出す。切り替えは sl_setlists._group_toggle）。
     Yuki's Setlists のアーティストのページと、マイページの参加記録の一覧（アーティストで絞り込んだとき）で使う。
     $tourItems：[['number' => 番号, 'ids' => [まとめる公演（行）の id], 'title' => ツアー名,
                  'card' => 1公演だけのときの sl_setlists._card に渡すもの（2公演以上は null）,
                  'shows' => [['date', 'venue', 'url', 'extra'（投稿の印の HTML。無ければ ''）], …]], …] --}}
@if (!empty($tourItems))
    <div class="live-list-cards live-list-by-tour">
        @foreach ($tourItems as $item)
            @if ($item['card'])
                @include('sl_setlists._card', array_merge($item['card'], [
                    'number' => $item['number'],
                    'cardAttrs' => ' data-setlist-ids="' . implode(',', $item['ids']) . '"' . ($item['card']['cardAttrs'] ?? ''),
                ]))
            @else
                {{-- 2公演以上のツアー：開くと公演ごとの日付と会場（押すとその公演へ） --}}
                <details class="live-list-card live-list-tour" data-setlist-ids="{{ implode(',', $item['ids']) }}">
                    <summary class="live-list-tour-summary">
                        <span class="live-list-card-no">{{ $item['number'] }}</span>
                        {{-- 日付は出さないが、タイトルをほかの行のタイトルとそろえるため、日付の幅だけあける --}}
                        <span class="live-list-card-date live-list-tour-date-space" aria-hidden="true">{{ date('Y.m.d', strtotime($item['shows'][0]['date'])) }}</span>
                        <span class="live-list-card-title">{{ $item['title'] }}</span>
                        <i class="fa-solid fa-chevron-down live-list-tour-icon" aria-hidden="true"></i>
                    </summary>
                    <div class="live-list-tour-shows">
                        @foreach ($item['shows'] as $show)
                            {{-- カード全体でその公演へ。右端に投稿の印（ある時だけ。ほかの行と同じく PC だけ） --}}
                            <div class="live-list-tour-show" style="--i: {{ $loop->index }};">
                                <span class="live-list-card-date">{{ date('Y.m.d', strtotime($show['date'])) }}</span>
                                <a class="live-list-tour-venue" href="{{ $show['url'] }}">{{ $show['venue'] }}</a>
                                @if (($show['extra'] ?? '') !== '')
                                    <span class="live-list-card-extra posted-cell">{!! $show['extra'] !!}</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
        @endforeach
    </div>
@endif
@once
<script>
// ツアーを開くたびに、中のカードを上から順に浮き出させる（class を外して付け直し、動きを最初から）
document.addEventListener('toggle', function (event) {
    var details = event.target;
    if (!details.classList || !details.classList.contains('live-list-tour') || !details.open) return;
    details.querySelectorAll('.live-list-tour-show').forEach(function (show) {
        show.classList.remove('is-rise-in');
        void show.offsetWidth;
        show.classList.add('is-rise-in');
    });
}, true);
</script>
@endonce
