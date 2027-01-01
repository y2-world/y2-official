{{-- Yuki's Setlists の一覧（すべて・年・アーティスト）の見出しのアイコン：Stats・スタンプ帳・地図（Venue Map）。
     マイページのマイセットリストの一覧でも使う（$mapUrl でマイページの地図に）。
     渡すもの：$statsUrl（$statsLabel：任意。アイコンの名前。年のページは Recap。$statsIcon：任意。アイコンの class。年のページは Recap のアイコン）、$stampsUrl（無ければスタンプのアイコンを出さない）、$mapUrl（無ければ Yuki's Map）、$showMap（false なら地図を出さない。アーティストのページは、地図がそのアーティストに絞り込めないので出さない）。
     地図は Yuki's Map（Stats の Map のタブだけのページ。マイページの My Map と同じ ?only=map） --}}
<a class="year-select year-select-link year-select-icon" href="{{ $statsUrl }}" title="{{ $statsLabel ?? 'Stats' }}" aria-label="{{ $statsLabel ?? 'Stats' }}"><i class="{{ $statsIcon ?? 'fa-solid fa-chart-simple' }}"></i></a>
@if (!empty($stampsUrl))
    <a class="year-select year-select-link year-select-icon" href="{{ $stampsUrl }}" title="Stamps" aria-label="Stamps"><i class="fa-solid fa-stamp"></i></a>
@endif
@if ($showMap ?? true)
    <a class="year-select year-select-link year-select-icon" href="{{ $mapUrl ?? route('stats.index', ['tab' => 'personal', 'stats_tab' => 'map', 'only' => 'map']) }}" title="Map" aria-label="Map"><i class="fa-solid fa-map-location-dot"></i></a>
@endif
