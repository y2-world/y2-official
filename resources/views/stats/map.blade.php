@extends('layouts.app')

{{-- Map：行った会場の都道府県を、行ったライブの回数で染めた日本地図。都道府県を押すと、その県の会場の一覧が出る。
     $map は VenueMap::build（prefectures・unassigned）、$shapes は地図の形（resources/data/japan_prefectures.json）。
     $venueUrl は会場のリンク先（null ならリンクにしない） --}}
@section('title', $title)
@section('og_title', $title . ' - Yuki Official')

@section('content')
@php
    $prefectures = $map['prefectures'];
    $levelColors = ['#eceef4', '#c3c8f6', '#8e97ee', '#6a5bd4', '#47298c'];
    // 足あとを付けた場所（ライブで行っていない都道府県・国だけこの色。ライブの回数の色とは別の色）
    // ライブの色より目立たないように、薄い砂色（アイコンの押した色は少し濃く）
    $visitedColor = '#ece0cc';
    $visitedAccent = '#c9a77a';
    $visitedPlaces = array_flip($visitedPlaces ?? []);
    $canEditVisited = $canEditVisited ?? false;
    $venueLink = fn ($venue) => $venueUrl ? '<a href="' . e($venueUrl($venue)) . '" class="stats-link">' . e($venue) . '</a>' : e($venue);
    $selected = request('pref');
    $panelData = collect($prefectures)->map(fn ($p) => [
        'name' => $p['name'],
        'count' => $p['count'],
        'venueCount' => count($p['venues']),
        'venues' => array_map(fn ($v) => ['html' => $venueLink($v['venue']), 'count' => $v['count']], $p['venues']),
    ])->all();
    // 海外：国ごとに「国の名前」の見出しを付けて、会場を並べる
    $overseasList = array_filter($prefectures, fn ($p) => $p['overseas']);
    if ($overseasList) {
        $panelData['overseas'] = [
            'name' => '海外',
            'count' => array_sum(array_column($overseasList, 'count')),
            'venueCount' => array_sum(array_map(fn ($c) => count($c['venues']), $overseasList)),
            'venues' => collect($overseasList)->flatMap(fn ($c) => array_map(
                fn ($v) => ['country' => $c['name'], 'html' => $venueLink($v['venue']), 'count' => $v['count']], $c['venues']
            ))->values()->all(),
        ];
    }
    // 世界地図：海外の会場は国の名前から地図の国を決める。日本は国内の回数の合計で染める（押すと国内の会場の一覧）
    $world = \App\Support\VenueMap::worldShapes();
    $worldCountries = [];
    foreach ($overseasList as $code => $c) {
        $iso = \App\Support\VenueMap::countryCode($c['name'], $world);
        if (!$iso) continue;
        $worldCountries[$iso] ??= ['code' => $code, 'count' => 0];
        $worldCountries[$iso]['count'] += $c['count'];
    }
    $domesticCount = array_sum(array_map(fn ($p) => $p['overseas'] ? 0 : $p['count'], $prefectures));
    if ($domesticCount) {
        $worldCountries['JP'] = ['code' => 'japan', 'count' => $domesticCount];
        // 世界地図で日本を押したときの一覧：国内の会場を回数の多い順に
        $domesticVenues = collect($prefectures)->reject(fn ($p) => $p['overseas'])->flatMap(fn ($p) => $p['venues'])
            ->sortByDesc('count')->values();
        $panelData['japan'] = [
            'name' => '日本',
            'count' => $domesticCount,
            'venueCount' => $domesticVenues->count(),
            'venues' => $domesticVenues->map(fn ($v) => ['html' => $venueLink($v['venue']), 'count' => $v['count']])->all(),
        ];
    }
    foreach ($worldCountries as &$wc) {
        $wc['level'] = \App\Support\VenueMap::level($wc['count']);
    }
    unset($wc);
    $levels = \App\Support\VenueMap::LEVELS;
    // 行った会場の数（都道府県が未設定の会場も入れる）
    $totalVenues = array_sum(array_map(fn ($p) => count($p['venues']), $prefectures)) + count($map['unassigned']);
@endphp
<div class="stats-wrapper venue-map-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div class="element js-fadein venue-map-page">
                    @php
                        $overseas = array_filter($prefectures, fn ($p) => $p['overseas']);
                        // 数にはライブ以外で行った所（足あと）も入れる。数え方は下の countTotals() と同じ
                        $livePrefCodes = array_map('strval', array_keys(array_diff_key($prefectures, $overseas)));
                        $liveIsos = array_values(array_diff(array_keys($worldCountries), ['JP']));
                        $visitedKeys = array_map('strval', array_keys($visitedPlaces));
                        $prefTotal = count(array_unique(array_merge($livePrefCodes, array_filter($visitedKeys, fn ($k) => !str_starts_with($k, 'world:')))));
                        $overseasTotal = count($overseas) + count(array_filter($visitedKeys, fn ($k) => str_starts_with($k, 'world:') && $k !== 'world:JP' && !in_array(substr($k, 6), $liveIsos, true)));
                        $countryTotal = $overseasTotal + ($prefTotal ? 1 : 0);
                    @endphp
                    {{-- PC：左に地図、右上にタイトル、その下に会場の一覧（スクロールせずに見えるように）。スマホ：タイトル・地図・一覧の順 --}}
                    <div class="venue-map-layout">
                        <div class="venue-map-head">
                            <h1 class="stats-title venue-map-title">{{ $title }}</h1>
                            <p class="stats-subtitle venue-map-subtitle venue-map-japan-only"><strong class="venue-map-total"><b id="venueMapPrefTotal">{{ $prefTotal }}</b><span>/ 47</span></strong> 都道府県<span class="venue-map-extra"><small class="venue-map-count">{{ $totalVenues }}会場</small></span></p>
                            {{-- 世界地図のとき：行った国の数（日本も入れる）。「/ 196」は世界の国の数（日本が承認している195カ国＋日本） --}}
                            <p class="stats-subtitle venue-map-subtitle venue-map-world-only"><strong class="venue-map-total"><b id="venueMapCountryTotal">{{ $countryTotal }}</b><span>/ 196</span></strong> カ国<span class="venue-map-extra"><small class="venue-map-count">{{ $totalVenues }}会場</small></span></p>
                        </div>
                        <div class="venue-map-figure">
                            <div class="venue-map-canvas">
                            <svg viewBox="{{ implode(' ', $shapes['viewBox']) }}" role="img" aria-label="日本地図" class="venue-map-svg">
                                <g id="venueMapShapes">
                                <path d="{{ $shapes['divider'] }}" fill="none" stroke="#c8c8d0" stroke-width="0.8"/>
                                @foreach ($shapes['paths'] as $code => $d)
                                    @php $p = $prefectures[$code] ?? null; $other = !$p && isset($visitedPlaces[$code]); @endphp
                                    <path d="{{ $d }}" data-pref="{{ $code }}"
                                        class="venue-map-pref{{ $p ? ' is-visited' : '' }}{{ $other ? ' is-visited-other' : '' }}"
                                        fill="{{ $other ? $visitedColor : $levelColors[$p['level'] ?? 0] }}">
                                        {{-- 行っていない都道府県は名前だけ --}}
                                        <title>{{ \App\Models\VenuePrefecture::NAMES[$code] }}@if ($p['count'] ?? 0) {{ $p['count'] }}回@endif</title>
                                    </path>
                                @endforeach
                                </g>
                                {{-- 世界地図（右下のボタンで日本地図と切り替える） --}}
                                <g id="venueMapWorld" style="display: none;">
                                @foreach ($world['paths'] as $iso => $d)
                                    @php $wc = $worldCountries[$iso] ?? null; $other = !$wc && isset($visitedPlaces['world:' . $iso]); @endphp
                                    <path d="{{ $d }}" data-pref="{{ $wc['code'] ?? 'world:' . $iso }}"
                                        class="venue-map-pref{{ $wc ? ' is-visited' : '' }}{{ $other ? ' is-visited-other' : '' }}"
                                        fill="{{ $other ? $visitedColor : $levelColors[$wc['level'] ?? 0] }}">
                                        <title>{{ $world['names'][$iso] }}@if ($wc['count'] ?? 0) {{ $wc['count'] }}回@endif</title>
                                    </path>
                                @endforeach
                                {{-- 小さくて見えない国は、行っていれば点で示す --}}
                                @foreach ($worldCountries as $iso => $wc)
                                    @if (isset($world['small'][$iso]))
                                        <circle cx="{{ $world['small'][$iso][0] }}" cy="{{ $world['small'][$iso][1] }}" r="4" data-pref="{{ $wc['code'] }}"
                                            class="venue-map-pref is-visited" fill="{{ $levelColors[$wc['level']] }}">
                                            <title>{{ $world['names'][$iso] }} {{ $wc['count'] }}回</title>
                                        </circle>
                                    @endif
                                @endforeach
                                </g>
                            </svg>
                            {{-- スマホ：地図の拡大・縮小（拡大中は指でなぞって動かせる。2本指でも拡大・縮小できる） --}}
                            <div class="venue-map-zoom">
                                <button type="button" data-zoom="in" aria-label="拡大"><i class="fa-solid fa-magnifying-glass-plus"></i></button>
                                <button type="button" data-zoom="out" aria-label="縮小"><i class="fa-solid fa-magnifying-glass-minus"></i></button>
                                <button type="button" data-zoom="reset" aria-label="元に戻す" hidden><i class="fa-solid fa-expand"></i></button>
                            </div>
                                {{-- 右下：足あと（ライブ以外で行った所）を地図と数に入れるかの切り替え ＋ 世界地図と日本地図の切り替え --}}
                                <div class="venue-map-buttons">
                                    {{-- 足あとが無い人の地図でも、ボタンの並びをそろえるためいつも出す --}}
                                    <button type="button" class="venue-map-mode" id="venueMapMode" aria-pressed="true" aria-label="足あとも表示"><i class="fa-solid fa-shoe-prints"></i></button>
                                    <button type="button" class="venue-map-switch" id="venueMapSwitch">
                                        <span class="venue-map-japan-only" aria-label="世界地図"><i class="fa-solid fa-earth-asia"></i></span>
                                        <span class="venue-map-world-only">日本</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- 会場の一覧のカード：都道府県を押したときに出す --}}
                        <div class="venue-map-panel stats-section visible" id="venueMapPanel" style="display: none;">
                            <h2 class="section-title" id="venueMapPanelTitle"></h2>
                            {{-- ライブで行っていない都道府県・国：足あとのアイコンを押すと、行った場所としてその色で塗る（地図の持ち主だけ。文字は出さない） --}}
                            @if ($canEditVisited)
                                <button type="button" class="venue-map-visited" id="venueMapVisited" aria-pressed="false" aria-label="行った" hidden><i class="fa-solid fa-shoe-prints"></i></button>
                            @endif
                            <div class="stats-table-container">
                                <table class="stats-table">
                                    <thead>
                                        <tr>
                                            {{-- 海外のときだけ国の列を出す --}}
                                            <th id="venueMapCountryHead" style="display: none;">Country</th>
                                            <th>Venue</th>
                                            <th class="count-col">Visits</th>
                                        </tr>
                                    </thead>
                                    <tbody id="venueMapPanelRows">
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        {{-- 色の見本と地図の出典（カードの下。カードが出ていなくても見せる） --}}
                        <div class="venue-map-foot">
                            <div class="venue-map-legend">
                                <span><i style="background: {{ $levelColors[0] }}"></i>0</span>
                                @foreach ($levels as $i => $min)
                                    <span><i style="background: {{ $levelColors[$i + 1] }}"></i>{{ $min }}{{ isset($levels[$i + 1]) ? ($levels[$i + 1] - 1 > $min ? '〜' . ($levels[$i + 1] - 1) : '') : '〜' }}回</span>
                                @endforeach
                            </div>
                            <p class="venue-map-credit venue-map-world-only">世界地図：Natural Earth（パブリックドメイン）をもとにした world-atlas（ISC, © 2013-2019 Michael Bostock）を加工して作成</p>
                            <p class="venue-map-credit venue-map-japan-only">地図：国土地理院「地球地図日本」をもとにした jpn-atlas（BSD-3-Clause, © 2018 Dan Henri）を加工して作成</p>
                        </div>
                    </div>


                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .venue-map-page { padding-top: 16px !important; }
    /* 紫の背景（グラデーション）は紫の枠に付ける。高さはヘッダーを除いた 100vh（ふつうの Statistics の「画面の高さ以上」だとヘッダーの分だけ長くなる）。
       iPhone の 100vh はアドレスバーの裏まで含むので、裏まで紫になる。dvh（見えている高さ）にすると、アドレスバーの手前で切れて下が紫でなくなる */
    .venue-map-wrapper { padding-bottom: 16px; min-height: calc(100vh - 56px); }
    /* iPhone・iPad の Safari は 100vh が画面のいちばん下（ホームバーの所）まで届かず、そこにページの地の白が見えるので、
       紫の枠を 100px 長くして画面の下の端まで届かせる（グラデーションは枠に付いたまま、下まで1枚で続く） */
    @supports (-webkit-touch-callout: none) {
        .venue-map-wrapper { min-height: calc(100vh - 56px + 100px); }
    }
    /* スマホで地図・ボタンを続けてタップしたときに、ページが拡大されないようにする（スクロールはそのまま） */
    .venue-map-wrapper, .venue-map-wrapper button { touch-action: manipulation; }
    .venue-map-layout { display: grid; grid-template-columns: minmax(0, 1fr); grid-template-areas: "head" "map" "panel" "foot"; gap: 16px; margin-top: 8px; }
    .venue-map-foot { grid-area: foot; }
    .venue-map-head { grid-area: head; }
    .venue-map-figure { grid-area: map; position: relative; min-width: 0; }
    /* 会場の一覧のカード：高さは会場の数に合わせる。多いときは 324px で止めて、カードの中でスクロール（スマホも PC も） */
    .venue-map-panel { grid-area: panel; min-width: 0; margin: 0 !important; padding: 16px !important; max-height: 324px; }
    /* カードの中でスクロールするのは表だけ。見出しはスクロールの外、表の見出しはスクロールの中で上に止める */
    #venueMapPanel:not([style*="none"]) { display: flex; flex-direction: column; }
    /* カードの見出しは下の紫の線なし */
    .venue-map-panel .section-title { flex: none; margin-bottom: 8px !important; border-bottom: none; padding-bottom: 0; }
    .venue-map-panel .stats-table-container { flex: 0 1 auto; min-height: 0; margin-bottom: 0; overflow-y: auto; -webkit-overflow-scrolling: touch; }
    /* 表の overflow: hidden（角を丸めるため）があると止まらないので外し、角は見出しのセルで丸める */
    .venue-map-panel .stats-table { overflow: visible; }
    .venue-map-panel .stats-table thead th { position: sticky; top: 0; z-index: 1; background: #6f72dc; }
    .venue-map-panel .stats-table thead th:first-child { border-top-left-radius: 15px; }
    /* 海外のときだけ出す Country の見出しを隠しているときは、そのとなりの Venue の角を丸める */
    #venueMapCountryHead[style*="none"] + th { border-top-left-radius: 15px; padding-left: 24px !important; }
    @media (max-width: 768px) { #venueMapCountryHead[style*="none"] + th { padding-left: 12px !important; } }
    .venue-map-panel .stats-table thead th:last-child { border-top-right-radius: 15px; }
    /* スマホ：見出しは地図の左上（日本海の上）に重ね、地図は画面のぎりぎり上まで上げる。地図とカードが一緒に見えるように */
    @media (max-width: 991.98px) {
        .venue-map-page { padding-top: 0 !important; }
        .venue-map-layout { position: relative; grid-template-areas: "map" "panel" "foot"; margin-top: 0; gap: 12px; }
        /* 見出しは地図と同じ場所に重ねる（地図と一緒に動く） */
        .venue-map-head { grid-area: map; align-self: start; justify-self: start; position: relative; z-index: 4; margin-top: 4px; pointer-events: none; text-align: left; }
        /* 都道府県を選ぶ前は、地図と色の見本を画面の上下の真ん中に置く */
        /* iPhone の Safari の 100vh はアドレスバーなどを含む高さなので、真ん中の計算は見えている高さ（dvh）で（使えないブラウザは vh） */
        /* ホーム画面のアプリで開いた直後は dvh が見えている高さと合わないことがあるので、JS で測った高さ（--map-view-h）を使う */
        .venue-map-layout:not(.has-selection) { min-height: calc(100vh - 56px - 36px); min-height: calc(100dvh - 56px - 36px); min-height: calc(var(--map-view-h, 100dvh) - 56px - 36px); align-content: center; }
        .venue-map-head .venue-map-title, .venue-map-head .venue-map-subtitle { text-align: left; }
        .venue-map-title { font-size: 1.15rem; margin-bottom: 2px; }
        .venue-map-subtitle { font-size: 0.8rem; }
        .venue-map-layout.is-zoomed .venue-map-head { display: none; }
        /* 世界地図は横長で見出しを重ねる海が無いので、見出しは地図の上に置く */
        .venue-map-layout.is-world { grid-template-areas: "head" "map" "panel" "foot"; }
        .venue-map-layout.is-world .venue-map-head { grid-area: head; }
        /* 世界地図は横長すぎるので、枠は 4:3 にする。拡大中は見出しを隠し、上の空いた所も使って縦長（3:4）にする */
        /* 高さは JS（apply の frameHeight）で決める。拡大中は地図をヘッダーのすぐ下から出す（見出しは隠れる） */
        .venue-map-layout.is-world.is-zoomed { min-height: 0 !important; align-content: start; }
        /* 「78会場」は2行目に */
        .venue-map-extra { display: block; margin-top: 2px; }
        .venue-map-extra .venue-map-count { font-size: 0.75rem; }
        .venue-map-extra .venue-map-count:first-child { margin-left: 0; }
    }
    .venue-map-title { font-size: 1.6rem; margin-bottom: 4px; }
    /* 行った都道府県の数を目立たせる */
    .venue-map-total { font-size: 2em; font-weight: 700; color: #fff; line-height: 1; margin-right: 4px; }
    /* 「/ 47」：数字と「/」の間も、「/」と 47 の間と同じくらい空ける（小さい字の先頭の空白だと詰まって見える） */
    .venue-map-total span { font-size: 0.55em; font-weight: 500; opacity: 0.85; margin-left: 0.3em; }
    .venue-map-total b { font-weight: inherit; }
    .venue-map-extra .venue-map-count[hidden] { display: none; }
    /* タイトルの下の文字と一覧のカードの間を詰める */
    .venue-map-subtitle { margin-bottom: 0 !important; }
    .venue-map-svg { width: 100%; height: auto; display: block; }
    /* PC：スクロールせずに見えるように、地図と一覧を画面の高さに収める（一覧が長いときは一覧の中だけスクロール） */
    @media (min-width: 992px) {
        .venue-map-layout {
            grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr);
            /* 右の列：見出しとカードをひとまとまりにして、上下の真ん中に置く */
            grid-template-rows: 1fr auto auto auto 1fr;
            grid-template-areas: "map ." "map head" "map panel" "map foot" "map .";
            row-gap: 0;
            column-gap: 32px;
            /* 画面の高さ − ヘッダー(56) − 上の余白(16) − 下の余白(16) − ゆとり(8) */
            height: calc(100vh - 56px - 16px - 16px - 8px);
            height: calc(100dvh - 56px - 16px - 16px - 8px);
        }
        .venue-map-head { text-align: left; }
        .venue-map-title { font-size: 2.2rem; }
        .venue-map-title, .venue-map-subtitle { text-align: left; }
        .venue-map-figure { display: flex; flex-direction: column; justify-content: center; height: 100%; }
        .venue-map-svg { height: auto; max-height: calc(100% - 40px); width: auto; max-width: 100%; margin: 0 auto; }
        .venue-map-foot { margin-top: 12px; }
        .venue-map-foot .venue-map-legend, .venue-map-foot .venue-map-credit { justify-content: flex-start; text-align: left; }
        /* カードの高さは会場の数に合わせる（多いときは会場5件ぐらいの高さで止めて、中でスクロール） */
        .venue-map-panel { padding: 24px !important; margin-top: 16px !important; max-height: 324px; }
        /* 世界地図は横長なので、地図の列を広くする */
        .venue-map-layout.is-world { grid-template-columns: minmax(0, 3fr) minmax(0, 1fr); }
        /* 世界地図のときは、ページの横幅いっぱいまで使う */
        .venue-map-wrapper:has(.is-world) > .container { max-width: none; }
        .venue-map-wrapper:has(.is-world) .col-xl-10 { flex: 0 0 100%; max-width: 100%; }
        .venue-map-layout.is-world .venue-map-svg { cursor: grab; }
    }
    /* 境目は、白い県どうしでも分かるように色を付ける（世界地図も同じ色） */
    .venue-map-pref { stroke: #a9aedd; stroke-width: 0.6; stroke-linejoin: round; }
    .venue-map-pref { cursor: pointer; }
    .venue-map-pref.is-visited:hover, .venue-map-pref.is-visited-other:hover { filter: brightness(0.92); }
    /* マウスを乗せたところ：行っていない都道府県・国も色を少し濃くし、名前と回数をすぐ出す（PCだけ） */
    @media (hover: hover) {
        .venue-map-pref:hover { filter: brightness(0.92); }
    }
    .venue-map-tip { position: fixed; z-index: 1000; pointer-events: none; padding: 4px 10px; border-radius: 8px; background: rgba(45, 55, 72, 0.92); color: #fff; font-size: 0.8rem; font-weight: normal; white-space: nowrap; transform: translate(-50%, calc(-100% - 12px)); }
    .venue-map-tip[hidden] { display: none; }
    /* パネルの「行った」 */
    .venue-map-panel { position: relative; }
    .venue-map-visited { position: absolute; top: 14px; right: 14px; z-index: 2; width: 36px; height: 36px; border-radius: 50%; border: 1px solid #e2e4f0; background: #fff; color: #c3c6d6; display: flex; align-items: center; justify-content: center; font-size: 15px; cursor: pointer; transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease, transform 0.15s ease; }
    .venue-map-visited[hidden] { display: none; }
    .venue-map-visited:hover { color: {{ $visitedAccent }}; border-color: {{ $visitedAccent }}; }
    .venue-map-visited[aria-pressed="true"] { background: {{ $visitedAccent }}; border-color: {{ $visitedAccent }}; color: #fff; }
    .venue-map-visited:active { transform: scale(0.9); }
    /* 塗ったとき、その都道府県・国を少しはねさせる */
    @keyframes venueMapPop { 0% { filter: brightness(1); } 40% { filter: brightness(1.25) drop-shadow(0 0 6px {{ $visitedColor }}); } 100% { filter: brightness(1); } }
    .venue-map-pref.is-popping { animation: venueMapPop 0.6s ease; }
    .venue-map-pref.is-selected { stroke: #ffb703; stroke-width: 1; }
    .venue-map-legend { display: flex; flex-wrap: wrap; gap: 6px 14px; justify-content: center; margin-top: 8px; font-size: 0.8rem; color: #fff; }
    .venue-map-legend i { display: inline-block; width: 14px; height: 14px; border-radius: 3px; margin-right: 4px; vertical-align: -2px; }
    /* 世界地図と日本地図の切り替えのボタンは、地図の右下に重ねる */
    .venue-map-buttons { position: absolute; right: 0; bottom: 2%; z-index: 5; display: flex; align-items: center; gap: 8px; }
    .venue-map-mode { width: 32px; height: 32px; border-radius: 50%; border: 1px solid #d5d8ef; background: #fff; color: #a0a4bc; display: flex; align-items: center; justify-content: center; font-size: 0.85rem; cursor: pointer; transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease; }
    .venue-map-mode[aria-pressed="true"] { background: {{ $visitedAccent }}; border-color: {{ $visitedAccent }}; color: #fff; }
    .venue-map-mode:focus, .venue-map-switch:focus { outline: none; }
    .venue-map-mode:focus-visible, .venue-map-switch:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
    /* 足あとを表示しないとき：足あとの所は色を付けず、パネルの足あとのボタンも出さない */
    .venue-map-layout.is-live-only .venue-map-pref.is-visited-other { fill: {{ $levelColors[0] }}; }
    .venue-map-layout.is-live-only .venue-map-visited { display: none; }
    .venue-map-switch { background: #fff; border: 1px solid #d5d8ef; border-radius: 999px; padding: 4px 12px; font-size: 0.8rem; color: #555; cursor: pointer; }
    .venue-map-switch:hover { border-color: #667eea; color: #667eea; }
    .venue-map-layout:not(.is-world) .venue-map-world-only, .venue-map-layout.is-world .venue-map-japan-only { display: none !important; }
    /* 世界地図の国の境目は、白い国どうしでも分かるように色を付ける */
    #venueMapWorld .venue-map-pref { stroke: #a9aedd; stroke-width: 0.6; }
    #venueMapWorld .venue-map-pref.is-selected { stroke: #ffb703; stroke-width: 1.2; }
    .venue-map-svg { -webkit-touch-callout: none; -webkit-user-select: none; user-select: none; }
    .venue-map-canvas { position: relative; }
    /* 拡大のボタンは、北海道の下（東北の右の海の上）に縦に並べる */
    .venue-map-zoom { position: absolute; right: 3%; top: 38%; display: flex; flex-direction: column; gap: 8px; z-index: 5; }
    .venue-map-zoom button { width: 34px; height: 34px; border-radius: 50%; border: 1px solid rgba(255, 255, 255, 0.5); background: rgba(255, 255, 255, 0.2); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 14px; }
    .venue-map-zoom button[hidden] { display: none; }
    /* 世界地図では、拡大のボタンは左下（南大西洋の上）に横に並べる */
    .venue-map-layout.is-world .venue-map-zoom { top: auto; right: auto; left: 0; bottom: 2%; flex-direction: row; }
    /* PC は地図が大きいので、拡大のボタンは出さない */
    @media (min-width: 992px) { .venue-map-layout:not(.is-world) .venue-map-zoom { display: none; } }
    .venue-map-count { font-size: 0.6em; margin-left: 0.5em; opacity: 0.85; }
    /* パネルの見出し：回数・会場数は都道府県名の下に */
    #venueMapPanelTitle .venue-map-count { display: block; margin-left: 0; margin-top: 2px; font-size: 0.7rem; color: #8a8f9c; opacity: 1; }
    /* 一覧は詰めて出す（Statistics の表より行を細く） */
    .venue-map-panel .section-title { font-size: 1.3rem; margin-bottom: 12px; padding-bottom: 8px; }
    .venue-map-panel .stats-table th { padding: 8px 12px; font-size: 0.62rem; }
    .venue-map-panel .stats-table td { padding: 6px 12px; font-size: 0.75rem; }
    .venue-map-panel .count-badge { min-width: 0; padding: 1px 9px; font-size: 0.72rem; }
    .venue-map-credit { margin: 6px 0 0; font-size: 0.55rem; color: rgba(255, 255, 255, 0.7); text-align: center; }
</style>

<script>
(function () {
    var data = @json($panelData);
    // 行っていない都道府県も押せる
    var prefNames = @json(\App\Models\VenuePrefecture::NAMES);
    var worldNames = @json($world['names']);
    var title = document.getElementById('venueMapPanelTitle');
    var rows = document.getElementById('venueMapPanelRows');
    // ライブ以外で行った場所（足あとのアイコンで付け外し。押したらすぐ地図の色を変えて保存し、保存できなければ元に戻す）
    var visited = new Set(@json(array_map('strval', array_keys($visitedPlaces))));
    var visitedBtn = document.getElementById('venueMapVisited');
    var visitedColor = @json($visitedColor), emptyColor = @json($levelColors[0]);
    // 会場が無くて、ライブ以外で行った所（黄色）は「まだ訪れていません」ではなく「訪れました」
    function syncEmptyTable() {
        var place = visitedBtn ? visitedBtn.dataset.place : document.getElementById('venueMapPanel').dataset.place;
        var empty = rows.querySelector('.table-empty-row td');
        if (empty) empty.textContent = visited.has(place) && showVisited() ? '訪れました' : 'まだ訪れていません';
    }
    function paintVisited(place, on) {
        if (on) visited.add(place); else visited.delete(place);
        document.querySelectorAll('.venue-map-pref[data-pref="' + place + '"]').forEach(function (el) {
            el.classList.toggle('is-visited-other', on);
            el.setAttribute('fill', on ? visitedColor : emptyColor);
            el.classList.remove('is-popping'); el.getBoundingClientRect();
            if (on) el.classList.add('is-popping');
        });
        if (visitedBtn && visitedBtn.dataset.place === place) visitedBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        syncEmptyTable();
        countTotals();
    }
    // 見出しの数（都道府県・海外・国）：ライブで行った所（足あとを表示するときは足あとの所も足す）
    var livePrefCodes = @json($livePrefCodes), liveIsos = @json($liveIsos);
    function showVisited() { return !document.querySelector('.venue-map-layout').classList.contains('is-live-only'); }
    function countTotals() {
        var prefs = new Set(livePrefCodes), overseas = @json(count($overseas));
        if (showVisited()) visited.forEach(function (k) {
            if (k.indexOf('world:') !== 0) prefs.add(k);
            else if (k !== 'world:JP' && liveIsos.indexOf(k.slice(6)) === -1) overseas++;
        });
        document.getElementById('venueMapPrefTotal').textContent = prefs.size;
        document.getElementById('venueMapCountryTotal').textContent = overseas + (prefs.size ? 1 : 0);
    }
    // 足あとの表示の切り替え（地図の色と数をまとめて替える）。開いたときはいつも両方（ライブ＋足あと）
    var modeBtn = document.getElementById('venueMapMode');
    function setShowVisited(on) {
        document.querySelector('.venue-map-layout').classList.toggle('is-live-only', !on);
        if (modeBtn) {
            modeBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            modeBtn.setAttribute('aria-label', on ? '足あとも表示' : 'ライブだけ表示');
            modeBtn.title = on ? '足あとも表示中' : 'ライブだけ表示中';
        }
        countTotals();
        syncEmptyTable();
    }
    if (modeBtn) modeBtn.addEventListener('click', function () { setShowVisited(!showVisited()); });
    if (visitedBtn) visitedBtn.addEventListener('click', function () {
        var place = visitedBtn.dataset.place, on = !visited.has(place);
        paintVisited(place, on);
        fetch(@json($canEditVisited ? route('mypage.stats.map.visited') : ''), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ place: place, visited: on })
        }).then(function (res) {
            if (!res.ok) throw new Error(res.status);
        }).catch(function () {
            paintVisited(place, !on);
            alert('保存できませんでした。もう一度お試しください。');
        });
    });

    function show(code) {
        var empty = function (name) { return { name: name, count: 0, venueCount: 0, venues: [] }; };
        var pref = data[code]
            || (prefNames[code] && code !== 'overseas' ? empty(prefNames[code]) : null)
            || (code.indexOf('world:') === 0 && worldNames[code.slice(6)] ? empty(worldNames[code.slice(6)]) : null);
        if (!pref) return;
        // 選んでいる都道府県・国をもう一度押したら、カードをふわっと消して閉じる（地図を切り替えたときと同じ動き）
        var selectedNow = document.querySelector('.venue-map-pref.is-selected');
        if (selectedNow && (selectedNow.dataset.pref || selectedNow.dataset.prefLink) === code && document.querySelector('.venue-map-layout').classList.contains('has-selection')) {
            var openPanel = document.getElementById('venueMapPanel');
            if (openPanel.dataset.closing) return;
            openPanel.dataset.closing = '1';
            openPanel.style.transition = 'opacity 0.25s ease';
            openPanel.style.opacity = '0';
            setTimeout(function () {
                delete openPanel.dataset.closing;
                hidePanel(true);
                var url = new URL(window.location.href);
                url.searchParams.delete('pref');
                history.replaceState(null, '', url);
            }, 250);
            return;
        }
        document.querySelectorAll('.venue-map-pref').forEach(function (el) { el.classList.toggle('is-selected', (el.dataset.pref || el.dataset.prefLink) === code); });
        var layout = document.querySelector('.venue-map-layout');
        var first = !layout.classList.contains('has-selection');
        var panel = document.getElementById('venueMapPanel');
        // はじめて選んだときは、カードが出て動く部品（スマホは地図と見出し、PC は右の列の見出しと色の見本）を、
        // 元の位置から 0.6 秒かけてゆっくり動かし、カードはふわっと出す
        var parts = Array.prototype.slice.call(layout.querySelectorAll('.venue-map-head, .venue-map-figure, .venue-map-foot'));
        var before = parts.map(function (el) { return el.getBoundingClientRect().top; });
        panel.style.display = '';
        layout.classList.add('has-selection');
        if (first) {
            var moves = parts.map(function (el, i) { return [el, before[i] - el.getBoundingClientRect().top]; });
            // カードは、スマホでは地図と一緒に、PC では見出しと一緒に動かす
            var with_ = layout.querySelector(window.innerWidth < 992 ? '.venue-map-figure' : '.venue-map-head');
            moves.push([panel, moves.filter(function (m) { return m[0] === with_; })[0][1]]);
            moves.forEach(function (m) { m[0].style.transition = 'none'; m[0].style.transform = 'translateY(' + m[1] + 'px)'; });
            panel.style.opacity = '0';
            layout.getBoundingClientRect();
            moves.forEach(function (m) {
                m[0].style.transition = 'transform 0.6s ease, opacity 0.6s ease';
                m[0].style.transform = '';
            });
            panel.style.opacity = '';
            setTimeout(function () { moves.forEach(function (m) { m[0].style.transition = ''; }); }, 650);
        }
        title.textContent = pref.name;
        // 行っていない所は「0回 0会場」を出さない（地図が白いので分かる。下の表も「まだ訪れていません」）
        if (pref.count) {
            var count = document.createElement('small');
            count.className = 'venue-map-count';
            count.textContent = pref.count + '回 ' + pref.venueCount + '会場';
            title.appendChild(count);
        }
        document.querySelector('#venueMapPanel .stats-table-container').scrollTop = 0;
        var hasCountry = pref.venues.some(function (v) { return v.country; });
        document.getElementById('venueMapCountryHead').style.display = hasCountry ? '' : 'none';
        // ライブで行っていない都道府県・国（日本全体・海外のまとめは除く）：足あとのアイコンを出す（地図の持ち主だけ）
        if (visitedBtn) {
            visitedBtn.hidden = !(!pref.count && code !== 'japan' && code !== 'overseas');
            visitedBtn.dataset.place = code;
            visitedBtn.setAttribute('aria-pressed', visited.has(code) ? 'true' : 'false');
        }
        rows.innerHTML = pref.venues.length ? '' : '<tr class="table-empty-row"><td colspan="3" style="color: #999; text-align: center;">まだ訪れていません</td></tr>';
        rows.innerHTML += pref.venues.map(function (v) {
            var country = document.createElement('td');
            country.textContent = v.country || '';
            return '<tr>' + (hasCountry ? country.outerHTML : '') + '<td class="venue-name">' + v.html + '</td><td class="count-col"><span class="count-badge">' + v.count + '</span></td></tr>';
        }).join('');
        document.getElementById('venueMapPanel').dataset.place = code;
        syncEmptyTable();
        var url = new URL(window.location.href);
        url.searchParams.set('pref', code);
        history.replaceState(null, '', url);
    }

    document.querySelectorAll('.venue-map-pref').forEach(function (el) {
        el.addEventListener('click', function () { show(el.dataset.pref); });
    });
    document.querySelectorAll('[data-pref-link]').forEach(function (el) {
        el.addEventListener('click', function (e) { e.preventDefault(); show(el.dataset.prefLink); });
    });

    // スマホ：地図の拡大・縮小。拡大中は指でなぞって動かし、2本指で広げる・つまむでも拡大・縮小する。
    // 地図を動かしただけのときは、都道府県を押したことにしない
    var svg = document.querySelector('.venue-map-svg');
    var base = svg.viewBox.baseVal;
    var B = { x: base.x, y: base.y, w: base.width, h: base.height };
    var view = { s: 1, cx: B.x + B.w / 2, cy: B.y + B.h / 2 };
    var MAX = 6, STEP = 1.6;
    // 日本地図と世界地図の切り替え。地図の範囲を入れ替えて、拡大は元に戻す
    var boxes = { japan: B, world: (function (v) { return { x: v[0], y: v[1], w: v[2], h: v[3] }; })(@json($world['viewBox'])) };
    var layoutEl = document.querySelector('.venue-map-layout');
    // カードを閉じて、選んでいない状態に戻す。animate のときは、カードを出したときの逆に、動いた部品を 0.6 秒かけて元の位置へ戻す
    //（カードは呼ぶ前にふわっと消しておく）
    function hidePanel(animate) {
        document.querySelectorAll('.venue-map-pref.is-selected').forEach(function (el) { el.classList.remove('is-selected'); });
        var parts = Array.prototype.slice.call(layoutEl.querySelectorAll('.venue-map-head, .venue-map-figure, .venue-map-foot'));
        var before = parts.map(function (el) { return el.getBoundingClientRect().top; });
        var panel = document.getElementById('venueMapPanel');
        panel.style.display = 'none';
        panel.style.transition = '';
        panel.style.opacity = '';
        layoutEl.classList.remove('has-selection');
        if (animate) {
            var moves = parts.map(function (el, i) { return [el, before[i] - el.getBoundingClientRect().top]; });
            moves.forEach(function (m) { m[0].style.transition = 'none'; m[0].style.transform = 'translateY(' + m[1] + 'px)'; });
            layoutEl.getBoundingClientRect();
            moves.forEach(function (m) { m[0].style.transition = 'transform 0.6s ease'; m[0].style.transform = ''; });
            setTimeout(function () { moves.forEach(function (m) { m[0].style.transition = ''; }); }, 650);
        }
    }
    // 切り替えた先の地図に、選んでいた都道府県・国が無いか（カードを閉じるか）
    function willClose(mode) {
        var selected = document.querySelector('.venue-map-pref.is-selected');
        return !!selected && !document.getElementById(mode === 'world' ? 'venueMapWorld' : 'venueMapShapes').contains(selected);
    }
    function switchTo(mode, animate) {
        var isWorld = mode === 'world';
        layoutEl.classList.toggle('is-world', isWorld);
        document.getElementById('venueMapShapes').style.display = isWorld ? 'none' : '';
        document.getElementById('venueMapWorld').style.display = isWorld ? '' : 'none';
        svg.setAttribute('aria-label', isWorld ? '世界地図' : '日本地図');
        B = boxes[mode]; MAX = isWorld ? 12 : 6;
        view = { s: 1, cx: B.x + B.w / 2, cy: B.y + B.h / 2 };
        apply();
        var url = new URL(window.location.href);
        if (isWorld) url.searchParams.set('view', 'world'); else url.searchParams.delete('view');
        // 選んでいた都道府県・国が切り替えた先の地図に無ければ、カードを閉じて選んでいない状態に戻す
        var selected = document.querySelector('.venue-map-pref.is-selected');
        var group = document.getElementById(isWorld ? 'venueMapWorld' : 'venueMapShapes');
        if (selected && !group.contains(selected)) {
            hidePanel(animate);
            url.searchParams.delete('pref');
        }
        history.replaceState(null, '', url);
    }
    // 世界地図の中の日本のまわり（切り替えのアニメーションで、ここから広げる・ここへ寄る）
    function japanBox() {
        var el = document.querySelector('#venueMapWorld [data-pref="japan"], #venueMapWorld [data-pref="world:JP"]');
        var bb = el.getBBox(), W = boxes.world, ar = W.w / W.h;
        var h = Math.max(bb.height, bb.width / ar) * 1.3, w = h * ar;
        return { x: bb.x + bb.width / 2 - w / 2, y: bb.y + bb.height / 2 - h / 2, w: w, h: h };
    }
    // 地図の範囲を from から to へ、ms ミリ秒かけてなめらかに動かす
    function tween(from, to, ms, done) {
        var t0 = performance.now();
        (function step(now) {
            var t = Math.min(1, (now - t0) / ms), e = t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2;
            svg.setAttribute('viewBox', ['x', 'y', 'w', 'h'].map(function (k) { return from[k] + (to[k] - from[k]) * e; }).join(' '));
            if (t < 1) requestAnimationFrame(step); else if (done) done();
        })(t0);
    }
    // 切り替え。animate のときは、世界へは日本から広がるように、日本へは日本に寄ってから日本地図がふわっと出るようにする
    var animating = false;
    function setMode(mode, animate) {
        if (!animate) { switchTo(mode); return; }
        if (animating) return;
        animating = true;
        // 選んでいた都道府県・国が切り替えた先に無ければ、カードは地図と一緒にふわっと消す
        if (willClose(mode)) {
            var panel = document.getElementById('venueMapPanel');
            panel.style.transition = 'opacity 0.25s ease';
            panel.style.opacity = '0';
        }
        svg.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
        if (mode === 'world') {
            svg.style.opacity = '0';
            svg.style.transform = 'scale(0.96)';
            setTimeout(function () {
                switchTo('world', true);
                var from = japanBox();
                svg.setAttribute('viewBox', from.x + ' ' + from.y + ' ' + from.w + ' ' + from.h);
                svg.style.opacity = '';
                svg.style.transform = '';
                tween(from, boxes.world, 900, function () { apply(); animating = false; });
            }, 250);
        } else {
            var v = svg.viewBox.baseVal;
            tween({ x: v.x, y: v.y, w: v.width, h: v.height }, japanBox(), 700, function () {
                svg.style.opacity = '0';
                setTimeout(function () {
                    switchTo('japan', true);
                    svg.style.transform = 'scale(0.96)';
                    svg.getBoundingClientRect();
                    svg.style.opacity = '';
                    svg.style.transform = '';
                    animating = false;
                }, 250);
            });
        }
    }
    document.getElementById('venueMapSwitch').addEventListener('click', function () {
        setMode(layoutEl.classList.contains('is-world') ? 'japan' : 'world', true);
    });
    var resetBtn = document.querySelector('[data-zoom="reset"]');

    // 見えている範囲の大きさ。地図の枠の縦横の比に合わせる（スマホの世界地図は枠が地図より縦長なので、拡大すると枠いっぱいに広がる）
    function mobileWorld() {
        return layoutEl.classList.contains('is-world') && window.innerWidth < 992;
    }
    // スマホの世界地図の枠の高さ：ふだんは幅の 3/4。拡大中はヘッダーのすぐ下から、色の見本の上まで（画面の高さいっぱい）
    // 見えている画面の高さを測って、地図を上下の真ん中に置く高さに使う（開いた直後・向きを変えた・戻ってきたとき）
    function setViewHeight() {
        layoutEl.style.setProperty('--map-view-h', window.innerHeight + 'px');
    }
    setViewHeight();
    window.addEventListener('resize', setViewHeight);
    window.addEventListener('orientationchange', function () { setTimeout(setViewHeight, 300); });
    window.addEventListener('pageshow', setViewHeight);
    window.addEventListener('load', setViewHeight);
    if (window.visualViewport) window.visualViewport.addEventListener('resize', setViewHeight);
    function frameHeight() {
        var w = svg.getBoundingClientRect().width;
        return view.s > 1 ? Math.max(w * 3 / 4, window.innerHeight - 56 - 110) : w * 3 / 4;
    }
    function viewSize() {
        // 枠の比：スマホの世界地図は frameHeight の高さ、ほかは地図の比のまま
        var ar = mobileWorld() ? svg.getBoundingClientRect().width / frameHeight() : B.w / B.h;
        var w0 = Math.max(B.w, B.h * ar);
        return { w: w0 / view.s, h: w0 / ar / view.s };
    }
    function apply() {
        view.s = Math.min(MAX, Math.max(1, view.s));
        var size = viewSize(), w = size.w, h = size.h;
        svg.style.height = mobileWorld() ? frameHeight() + 'px' : '';
        // 地図より広く見えている向きは真ん中に置き、狭いときは地図の外へ出ないようにする
        view.cx = w >= B.w ? B.x + B.w / 2 : Math.min(B.x + B.w - w / 2, Math.max(B.x + w / 2, view.cx));
        view.cy = h >= B.h ? B.y + B.h / 2 : Math.min(B.y + B.h - h / 2, Math.max(B.y + h / 2, view.cy));
        svg.setAttribute('viewBox', (view.cx - w / 2) + ' ' + (view.cy - h / 2) + ' ' + w + ' ' + h);
        // 拡大していないときは、地図の上でもページをスクロールできるようにする
        svg.style.touchAction = view.s > 1 ? 'none' : 'pan-y';
        resetBtn.hidden = view.s <= 1;
        // 拡大中は、地図に重ねた見出し（スマホ）を隠す
        document.querySelector('.venue-map-layout').classList.toggle('is-zoomed', view.s > 1);
    }
    function toSvg(x, y) {
        var pt = svg.createSVGPoint(); pt.x = x; pt.y = y;
        return pt.matrixTransform(svg.getScreenCTM().inverse());
    }
    // 画面の (x, y) の地点を動かさずに、倍率を factor 倍にする
    function zoomAt(factor, x, y) {
        var before = toSvg(x, y);
        var s = Math.min(MAX, Math.max(1, view.s * factor));
        var k = view.s / s;
        view.cx = before.x + (view.cx - before.x) * k;
        view.cy = before.y + (view.cy - before.y) * k;
        view.s = s;
        apply();
    }
    document.querySelectorAll('[data-zoom]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var r = svg.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height / 2;
            if (btn.dataset.zoom === 'in') zoomAt(STEP, x, y);
            else if (btn.dataset.zoom === 'out') zoomAt(1 / STEP, x, y);
            else { view.s = 1; apply(); }
        });
    });

    var drag = null, pinch = null, moved = false;
    svg.addEventListener('touchstart', function (e) {
        moved = false;
        if (e.touches.length === 2) {
            var a = e.touches[0], b = e.touches[1];
            pinch = { d: Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY) };
            drag = null;
        } else if (e.touches.length === 1 && view.s > 1) {
            drag = { x: e.touches[0].clientX, y: e.touches[0].clientY };
        }
    }, { passive: true });
    svg.addEventListener('touchmove', function (e) {
        if (pinch && e.touches.length === 2) {
            e.preventDefault();
            var a = e.touches[0], b = e.touches[1];
            var d = Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);
            zoomAt(d / pinch.d, (a.clientX + b.clientX) / 2, (a.clientY + b.clientY) / 2);
            pinch.d = d; moved = true;
        } else if (drag && e.touches.length === 1) {
            e.preventDefault();
            var t = e.touches[0];
            var scale = viewSize().w / svg.getBoundingClientRect().width;
            view.cx -= (t.clientX - drag.x) * scale;
            view.cy -= (t.clientY - drag.y) * scale;
            if (Math.hypot(t.clientX - drag.x, t.clientY - drag.y) > 2) moved = true;
            drag = { x: t.clientX, y: t.clientY };
            apply();
        }
    }, { passive: false });
    svg.addEventListener('touchend', function (e) {
        if (e.touches.length < 2) pinch = null;
        if (e.touches.length === 0) drag = null;
    });
    // PC：マウスのホイールで拡大・縮小、拡大中はドラッグで動かす
    svg.addEventListener('wheel', function (e) {
        if (!layoutEl.classList.contains('is-world')) return;
        e.preventDefault();
        zoomAt(e.deltaY < 0 ? 1.25 : 1 / 1.25, e.clientX, e.clientY);
    }, { passive: false });
    var mouse = null;
    svg.addEventListener('mousedown', function (e) {
        moved = false;
        if (view.s > 1) { mouse = { x: e.clientX, y: e.clientY }; e.preventDefault(); }
    });
    window.addEventListener('mousemove', function (e) {
        if (!mouse) return;
        var scale = viewSize().w / svg.getBoundingClientRect().width;
        view.cx -= (e.clientX - mouse.x) * scale;
        view.cy -= (e.clientY - mouse.y) * scale;
        if (Math.hypot(e.clientX - mouse.x, e.clientY - mouse.y) > 2) moved = true;
        mouse = { x: e.clientX, y: e.clientY };
        apply();
    });
    window.addEventListener('mouseup', function () { mouse = null; });
    // 動かしたあとのタップは、都道府県を選ばない
    svg.addEventListener('click', function (e) {
        if (moved) { e.stopPropagation(); e.preventDefault(); moved = false; }
    }, true);
    apply();

    // マウスを乗せたら、都道府県・国の名前と回数をすぐ出す（ブラウザの遅い吹き出しの代わり。<title> の文を使う）
    if (window.matchMedia('(hover: hover)').matches) {
        var tip = document.createElement('div');
        tip.className = 'venue-map-tip';
        tip.hidden = true;
        document.body.appendChild(tip);
        svg.querySelectorAll('.venue-map-pref').forEach(function (el) {
            var t = el.querySelector('title');
            if (!t) return;
            el.dataset.tip = t.textContent.trim();
            el.setAttribute('aria-label', el.dataset.tip);
            t.remove();
        });
        svg.addEventListener('mousemove', function (e) {
            var el = e.target.closest('.venue-map-pref');
            if (!el || !el.dataset.tip || mouse) { tip.hidden = true; return; }
            tip.textContent = el.dataset.tip;
            tip.style.left = e.clientX + 'px';
            tip.style.top = e.clientY + 'px';
            tip.hidden = false;
        });
        svg.addEventListener('mouseleave', function () { tip.hidden = true; });
    }

    // ランキングから来たとき（?pref=13）は、その都道府県を開いておく
    var initial = @json($selected);
    // 世界地図で見ていたとき（?view=world）や、国を選んでいたときは、世界地図で開く
    // 前に覚えていた切り替え（もう使わない）を消す
    try { localStorage.removeItem('venueMapShowVisited'); } catch (e) {}
    if (@json(request('view') === 'world') || (initial && /^(country:|world:|japan$)/.test(initial))) setMode('world');
    if (initial) show(initial);
})();
</script>
@endsection
