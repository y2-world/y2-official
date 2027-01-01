{{-- 1年の Recap（App\Support\YearRecap）。音楽サブスクの年間まとめのように、全画面で1枚ずつめくる。中心は、その年に初めて聴いた曲。
     めくり方：画面の右側を押す・左へスワイプ・→ キーで次、左側を押す・右へスワイプ・← キーで前。押し続けると止まる。数秒で自動で次へ（一覧と最後の1枚は止まる）。
     渡すもの：$recap、$backUrl（× で戻る先）、$otherUrl・$otherLabel（任意。最後の1枚に出すもう一方の Recap へのリンク） --}}
@php
    $r = $recap;
    $y = $r['year'];
    $fmt = fn ($date) => $date ? ltrim(substr($date, 5, 2), '0') . '月' . ltrim(substr($date, 8, 2), '0') . '日' : '';
    $firstCount = count($r['firsts']);
    $maxByArtist = max(array_column($r['firstsByArtist'], 'count') ?: [1]);
    $maxMonth = max($r['months'] ?: [1]) ?: 1;
    $firstOne = $r['firsts'][0] ?? null;
    $lastOne = $firstCount ? $r['firsts'][$firstCount - 1] : null;
    // 一覧の1枚：初めて聴いた曲を月ごとに
    $firstsByMonth = collect($r['firsts'])->groupBy(fn ($row) => (int) substr($row['date'], 5, 2));
@endphp
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <title>{{ $r['name'] }}'s {{ $y }} Recap - Yuki Official</title>
    <meta name="robots" content="noindex">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Zen+Old+Mincho:wght@400;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css" integrity="sha512-QeR2VH+lsBE5LSAe1Q5EnTBbe7XTBubt8dG93Y7gidSgdMCr8nVqKcfKAMyN96SV8KDbZVTDXChatu5G2KQGzg==" crossorigin="anonymous" referrerpolicy="no-referrer">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; background: #111; overflow: hidden; }
        body { font-family: 'Zen Old Mincho', serif; color: #fff; -webkit-font-smoothing: antialiased; user-select: none; -webkit-user-select: none; }
        /* 画面の真ん中に縦長の舞台（スマホは全画面、パソコンはスマホの大きさ） */
        .stage { position: fixed; inset: 0; display: flex; align-items: center; justify-content: center; }
        .story { position: relative; width: 100%; height: 100%; max-width: 460px; max-height: 860px; overflow: hidden; background: #222; touch-action: pan-y; }
        @media (min-width: 600px) { .story { border-radius: 24px; box-shadow: 0 20px 60px rgba(0,0,0,.5); height: 92vh; } }
        .bars { position: absolute; top: 12px; left: 12px; right: 12px; display: flex; gap: 4px; z-index: 5; }
        .bar { flex: 1; height: 3px; border-radius: 2px; background: rgba(255,255,255,.3); overflow: hidden; }
        .bar i { display: block; height: 100%; width: 0; background: #fff; }
        .close { position: absolute; top: 24px; right: 14px; z-index: 6; color: #fff; font-size: 22px; text-decoration: none; padding: 6px; opacity: .9; }
        .slide { position: absolute; inset: 0; padding: 70px 28px 40px; display: flex; flex-direction: column; justify-content: center; opacity: 0; visibility: hidden; transition: opacity .5s ease, visibility .5s; }
        .slide.active { opacity: 1; visibility: visible; }
        .label { font-size: .85rem; letter-spacing: .2em; opacity: .8; margin-bottom: 14px; }
        .big { font-size: 5.2rem; font-weight: 900; line-height: 1; letter-spacing: -.02em; }
        .big small { font-size: 1.6rem; margin-left: 4px; }
        .title { font-size: 1.7rem; font-weight: 900; line-height: 1.35; }
        .text { font-size: 1.05rem; line-height: 1.8; opacity: .92; }
        .sub { font-size: .85rem; opacity: .75; line-height: 1.6; }
        /* 入ってくる動き（.active になったら順に） */
        .in { opacity: 0; transform: translateY(24px); transition: opacity .6s ease, transform .6s cubic-bezier(.2,.8,.2,1); }
        .slide.active .in { opacity: 1; transform: none; }
        .slide.active .in.d1 { transition-delay: .25s; } .slide.active .in.d2 { transition-delay: .6s; }
        .slide.active .in.d3 { transition-delay: 1s; } .slide.active .in.d4 { transition-delay: 1.4s; }
        .pop { transform: scale(.6); opacity: 0; transition: transform .7s cubic-bezier(.2,1.4,.3,1), opacity .4s; }
        .slide.active .pop { transform: none; opacity: 1; transition-delay: .3s; }
        /* 背景の色（1枚ずつ変える） */
        .bg-1 { background: linear-gradient(160deg, #667eea 0%, #764ba2 100%); }
        .bg-2 { background: linear-gradient(160deg, #0f2027 0%, #2c5364 100%); }
        .bg-3 { background: linear-gradient(160deg, #1d976c 0%, #0b4f3a 100%); }
        .bg-4 { background: linear-gradient(160deg, #ff5f6d 0%, #a4133c 100%); }
        .bg-5 { background: linear-gradient(160deg, #f7971e 0%, #b3450a 100%); }
        .bg-6 { background: linear-gradient(160deg, #3a1c71 0%, #d76d77 60%, #ffaf7b 100%); }
        .bg-7 { background: linear-gradient(160deg, #141e30 0%, #243b55 100%); }
        .bg-8 { background: linear-gradient(160deg, #11998e 0%, #1a5e63 100%); }
        .bg-9 { background: linear-gradient(160deg, #4b134f 0%, #c94b4b 100%); }
        /* 初めて聴いた曲の数の1枚：後ろを曲名が流れる */
        .float-titles { position: absolute; inset: 0; overflow: hidden; opacity: .18; pointer-events: none; }
        .float-row { white-space: nowrap; font-size: 1.3rem; font-weight: 900; line-height: 2.2; animation: drift 40s linear infinite; }
        .float-row:nth-child(even) { animation-direction: reverse; animation-duration: 55s; }
        @keyframes drift { from { transform: translateX(0); } to { transform: translateX(-50%); } }
        .front { position: relative; }
        /* 棒 */
        .rows { margin-top: 22px; display: flex; flex-direction: column; gap: 10px; }
        .row-line { display: flex; align-items: center; gap: 10px; font-size: .95rem; }
        .row-name { width: 38%; flex-shrink: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .row-bar { flex: 1; height: 14px; background: rgba(255,255,255,.15); border-radius: 7px; overflow: hidden; }
        .row-bar i { display: block; height: 100%; width: 0; background: #fff; border-radius: 7px; transition: width 1.2s cubic-bezier(.2,.8,.2,1); }
        .row-count { width: 2.4em; text-align: right; font-weight: 900; }
        .rank-list { margin-top: 22px; display: flex; flex-direction: column; gap: 16px; }
        .rank-item { display: flex; gap: 14px; align-items: baseline; }
        .rank-no { font-size: 1.8rem; font-weight: 900; width: 1.2em; opacity: .9; }
        .rank-main { font-size: 1.15rem; font-weight: 900; line-height: 1.4; }
        /* 一覧の1枚（スクロールできる） */
        /* スクロールバーは出すが、白くしない（通り道は透明、つまみは背景になじむ暗い半透明） */
        .list-wrap { margin-top: 16px; overflow-y: auto; flex: 1; padding-right: 4px; -webkit-overflow-scrolling: touch; touch-action: pan-y; scrollbar-width: thin; scrollbar-color: rgba(0,0,0,.25) transparent; }
        .list-wrap::-webkit-scrollbar { width: 4px; background: transparent; }
        .list-wrap::-webkit-scrollbar-track { background: transparent; }
        .list-wrap::-webkit-scrollbar-thumb { background: rgba(0,0,0,.25); border-radius: 2px; }
        .slide.is-list { justify-content: flex-start; }
        .month { margin-top: 14px; font-size: .8rem; letter-spacing: .15em; opacity: .7; }
        .song-chip { display: inline-block; margin: 6px 6px 0 0; padding: 6px 12px; border-radius: 999px; background: rgba(255,255,255,.14); font-size: .9rem; }
        .song-chip span { opacity: .65; font-size: .75rem; margin-left: 6px; }
        /* 月ごとの棒 */
        .months { margin-top: 28px; display: flex; align-items: flex-end; gap: 6px; height: 180px; }
        .month-col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; gap: 6px; font-size: .7rem; }
        .month-col i { display: block; width: 100%; height: 0; background: #fff; border-radius: 4px 4px 0 0; transition: height 1s cubic-bezier(.2,.8,.2,1); }
        .month-col b { font-size: .75rem; }
        /* 最後の1枚 */
        .summary { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 24px; }
        .summary div { background: rgba(255,255,255,.12); border-radius: 14px; padding: 14px; }
        .summary b { display: block; font-size: 2rem; font-weight: 900; }
        .summary span { font-size: .75rem; opacity: .8; }
        .summary .wide { grid-column: 1 / -1; }
        .actions { margin-top: 26px; display: flex; flex-wrap: wrap; gap: 10px; }
        .actions a, .actions button { font-family: inherit; font-size: .9rem; color: #fff; text-decoration: none; background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.35); border-radius: 999px; padding: 10px 18px; cursor: pointer; }
        .tap-hint { position: absolute; bottom: 22px; left: 0; right: 0; text-align: center; font-size: .75rem; opacity: .7; animation: blink 2s ease-in-out infinite; }
        @keyframes blink { 50% { opacity: .25; } }
        @media (prefers-reduced-motion: reduce) { .in, .pop, .row-bar i, .month-col i { transition: none !important; } .float-row, .tap-hint { animation: none; } }
    </style>
</head>
<body>
<div class="stage">
    <div class="story" id="story">
        <div class="bars" id="bars"></div>
        <a class="close js-recap-close" href="{{ $backUrl }}" aria-label="閉じる"><i class="fa-solid fa-xmark"></i></a>

        {{-- 1. 表紙 --}}
        <section class="slide bg-1" data-hold="1">
            <p class="label in">RECAP</p>
            <p class="big pop">{{ $y }}</p>
            <p class="title in d2" style="margin-top: 18px;">{{ $r['name'] }}'s Live Recap</p>
            <p class="text in d3" style="margin-top: 10px;">今年、ライブで出会った曲を振り返ろう</p>
            <p class="tap-hint">タップして開始</p>
        </section>

        @if ($r['shows'])
        {{-- 2. 公演数 --}}
        <section class="slide bg-2">
            <p class="label in">{{ $y }}年に参加したライブ</p>
            <p class="big pop"><span data-count="{{ $r['shows'] }}">0</span><small>公演</small></p>
            @if ($r['firstShow'])
                <p class="text in d2" style="margin-top: 26px;">始まりは {{ $fmt($r['firstShow']['date']) }}</p>
                <p class="sub in d2">{{ $r['firstShow']['title'] }}</p>
            @endif
            @if ($r['lastShow'] && $r['shows'] > 1)
                <p class="text in d3" style="margin-top: 14px;">締めくくりは {{ $fmt($r['lastShow']['date']) }}</p>
                <p class="sub in d3">{{ $r['lastShow']['title'] }}</p>
            @endif
        </section>

        {{-- 3. アーティスト・会場 --}}
        <section class="slide bg-7">
            <p class="label in">出会ったアーティスト</p>
            <p class="big pop"><span data-count="{{ $r['artists'] }}">0</span><small>組</small></p>
            <p class="label in d2" style="margin-top: 34px;">訪れた会場</p>
            <p class="big in d2"><span data-count="{{ $r['venues'] }}">0</span><small>か所</small></p>
            @if ($r['topVenue'] && $r['topVenue']['count'] > 1)
                <p class="sub in d3" style="margin-top: 14px;">一番通ったのは {{ $r['topVenue']['venue'] }}（{{ $r['topVenue']['count'] }}回）</p>
            @endif
        </section>
        @endif

        {{-- 4. 聴いた曲 → 初めて聴いた曲へ --}}
        <section class="slide bg-6">
            <p class="label in">{{ $y }}年にライブで聴いた曲</p>
            <p class="big pop"><span data-count="{{ $r['songs'] }}">0</span><small>曲</small></p>
            <p class="title in d3" style="margin-top: 34px;">そのうち、<br>初めて生で聴いた曲は…</p>
        </section>

        {{-- 5. 初めて聴いた曲の数（後ろを曲名が流れる） --}}
        <section class="slide bg-4">
            @if ($firstCount)
                <div class="float-titles" aria-hidden="true">
                    @foreach (collect($r['firsts'])->pluck('title')->chunk((int) max(1, ceil($firstCount / 8))) as $chunk)
                        <div class="float-row">{{ $chunk->implode('　') }}　{{ $chunk->implode('　') }}</div>
                    @endforeach
                </div>
            @endif
            <div class="front">
                <p class="label in">FIRST LISTENS</p>
                <p class="big pop" style="font-size: 6.5rem;"><span data-count="{{ $firstCount }}">0</span><small>曲</small></p>
                <p class="text in d2" style="margin-top: 20px;">
                    @if ($firstCount)
                        {{ $y }}年、{{ $firstCount }}曲と初めて出会いました
                    @else
                        {{ $y }}年は、初めて聴いた曲はありませんでした
                    @endif
                </p>
            </div>
        </section>

        @if ($firstCount)
        {{-- 6. 最初の出会い・最後の出会い --}}
        <section class="slide bg-5">
            <p class="label in">今年最初の出会い</p>
            <p class="title in d1">{{ $firstOne['title'] }}</p>
            <p class="sub in d1">{{ $firstOne['artist'] }} ・ {{ $fmt($firstOne['date']) }}</p>
            <p class="sub in d1">{{ $firstOne['show'] }}</p>
            @if ($firstCount > 1)
                <p class="label in d3" style="margin-top: 40px;">今年最後の出会い</p>
                <p class="title in d3">{{ $lastOne['title'] }}</p>
                <p class="sub in d3">{{ $lastOne['artist'] }} ・ {{ $fmt($lastOne['date']) }}</p>
                <p class="sub in d3">{{ $lastOne['show'] }}</p>
            @endif
        </section>

        {{-- 7. アーティストごとの初めて --}}
        <section class="slide bg-3">
            <p class="label in">初めて聴いた曲が多かったアーティスト</p>
            <p class="title in d1">{{ $r['firstsByArtist'][0]['name'] }}</p>
            <div class="rows">
                @foreach (array_slice($r['firstsByArtist'], 0, 8) as $row)
                    <div class="row-line in d2">
                        <span class="row-name">{{ $row['name'] }}</span>
                        <span class="row-bar"><i data-width="{{ round($row['count'] / $maxByArtist * 100) }}"></i></span>
                        <span class="row-count">{{ $row['count'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        @if ($r['firstsTopShow'] && $r['firstsTopShow']['count'] > 1)
        {{-- 8. 初めてが一番多かった公演 --}}
        <section class="slide bg-9">
            <p class="label in">一番出会いが多かったライブ</p>
            <p class="title in d1">{{ $r['firstsTopShow']['show'] }}</p>
            <p class="sub in d1">{{ $fmt($r['firstsTopShow']['date']) }}</p>
            <p class="big pop" style="margin-top: 30px;"><span data-count="{{ $r['firstsTopShow']['count'] }}">0</span><small>曲</small></p>
            <p class="text in d3">を、この日初めて聴きました</p>
        </section>
        @endif

        {{-- 9. 初めて聴いた曲の一覧（月ごと。スクロールできる。自動では進まない） --}}
        <section class="slide bg-1 is-list" data-hold="1">
            <p class="label in">{{ $y }}年に初めて聴いた {{ $firstCount }}曲</p>
            <div class="list-wrap in d1">
                @foreach ($firstsByMonth as $month => $rows)
                    <p class="month">{{ $month }}月</p>
                    @foreach ($rows as $row)
                        <span class="song-chip">{{ $row['title'] }}<span>{{ $row['artist'] }}</span></span>
                    @endforeach
                @endforeach
            </div>
        </section>
        @endif

        @if (count($r['topArtists']))
        {{-- 10. よく行ったアーティスト --}}
        <section class="slide bg-2">
            <p class="label in">一番会いに行ったアーティスト</p>
            <p class="title in d1" style="font-size: 2.1rem;">{{ $r['topArtists'][0]['name'] }}</p>
            <div class="rank-list">
                @foreach ($r['topArtists'] as $i => $row)
                    <div class="rank-item in d2">
                        <span class="rank-no">{{ $i + 1 }}</span>
                        <div><p class="rank-main">{{ $row['name'] }}</p><p class="sub">{{ $row['shows'] }}公演@if ($row['firsts']) ・ 初めて聴いた曲 {{ $row['firsts'] }}曲@endif</p></div>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        @if (count($r['topSongs']))
        {{-- 11. よく聴いた曲 --}}
        <section class="slide bg-8">
            <p class="label in">今年一番聴いた曲</p>
            <div class="rank-list">
                @foreach ($r['topSongs'] as $i => $row)
                    <div class="rank-item in {{ $i ? 'd2' : 'd1' }}">
                        <span class="rank-no">{{ $i + 1 }}</span>
                        <div><p class="rank-main">{{ $row['title'] }}</p><p class="sub">{{ $row['artist'] }} ・ {{ $row['count'] }}回</p></div>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        @if ($r['welcomeBack'])
        {{-- 12. 久し振りの再会 --}}
        <section class="slide bg-9">
            <p class="label in">一番久し振りの再会</p>
            <p class="title in d1">{{ $r['welcomeBack']['title'] }}</p>
            <p class="sub in d1">{{ $r['welcomeBack']['artist'] }}</p>
            <p class="big pop" style="margin-top: 30px;">{{ number_format($r['welcomeBack']['years'], 1) }}<small>年振り</small></p>
            <p class="sub in d3" style="margin-top: 16px;">{{ substr($r['welcomeBack']['from'], 0, 4) }}年以来、{{ $fmt($r['welcomeBack']['date']) }}の {{ $r['welcomeBack']['show'] }} にて</p>
        </section>
        @endif

        @if (count($r['newVenues']))
        {{-- 13. 初めての会場 --}}
        <section class="slide bg-7">
            <p class="label in">初めて訪れた会場</p>
            <p class="big pop"><span data-count="{{ count($r['newVenues']) }}">0</span><small>か所</small></p>
            <div style="margin-top: 20px;" class="in d2">
                @foreach (array_slice($r['newVenues'], 0, 12) as $venue)
                    <span class="song-chip">{{ $venue['venue'] }}</span>
                @endforeach
                @if (count($r['newVenues']) > 12)<span class="song-chip">他{{ count($r['newVenues']) - 12 }}か所</span>@endif
            </div>
        </section>
        @endif

        @if ($r['shows'])
        {{-- 14. 月ごとの公演数 --}}
        <section class="slide bg-3">
            <p class="label in">月ごとのライブ</p>
            @php $topMonth = array_search(max($r['months']), $r['months']) + 1; @endphp
            <p class="title in d1">一番多かったのは {{ $topMonth }}月</p>
            <div class="months">
                @foreach ($r['months'] as $i => $count)
                    <div class="month-col"><b>{{ $count ?: '' }}</b><i data-height="{{ round($count / $maxMonth * 100) }}"></i><span>{{ $i + 1 }}</span></div>
                @endforeach
            </div>
        </section>
        @endif

        {{-- 15. まとめ --}}
        <section class="slide bg-6" data-hold="1">
            <p class="label in">{{ $r['name'] }}'s {{ $y }} Recap</p>
            <div class="summary in d1">
                <div class="wide"><b>{{ $firstCount }}<small style="font-size: 1rem;">曲</small></b><span>初めて聴いた曲</span></div>
                <div><b>{{ $r['shows'] }}</b><span>公演</span></div>
                <div><b>{{ $r['songs'] }}</b><span>聴いた曲</span></div>
                <div><b>{{ $r['artists'] }}</b><span>アーティスト</span></div>
                <div><b>{{ $r['venues'] }}</b><span>会場</span></div>
                @if ($r['firstsByArtist'])<div class="wide"><span>一番出会いが多かったアーティスト</span><b style="font-size: 1.3rem;">{{ $r['firstsByArtist'][0]['name'] }}</b></div>@endif
            </div>
            <div class="actions in d2">
                <button type="button" id="replay"><i class="fa-solid fa-rotate-left"></i> もう一度</button>
                <a class="js-recap-close" href="{{ $backUrl }}">閉じる</a>
                @if ($otherUrl)<a href="{{ $otherUrl }}">{{ $otherLabel }}</a>@endif
            </div>
        </section>
    </div>
</div>
<script>
(function () {
    var story = document.getElementById('story');
    var slides = Array.prototype.slice.call(story.querySelectorAll('.slide'));
    var bars = document.getElementById('bars');
    var DURATION = 6500;
    var index = 0, start = 0, elapsed = 0, paused = false, frame = null;
    slides.forEach(function () { var b = document.createElement('div'); b.className = 'bar'; b.appendChild(document.createElement('i')); bars.appendChild(b); });
    var fills = Array.prototype.slice.call(bars.querySelectorAll('.bar i'));
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // 数字を 0 から数え上げる
    function countUp(el) {
        var target = parseInt(el.dataset.count, 10) || 0;
        if (reduce || target === 0) { el.textContent = target; return; }
        var t0 = null;
        function step(t) {
            if (!t0) t0 = t;
            var p = Math.min(1, (t - t0) / 1400);
            el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3)));
            if (p < 1) requestAnimationFrame(step);
        }
        el.textContent = 0;
        setTimeout(function () { requestAnimationFrame(step); }, 300);
    }
    function show(i) {
        index = Math.max(0, Math.min(slides.length - 1, i));
        slides.forEach(function (s, n) {
            s.classList.toggle('active', n === index);
            if (n !== index) {
                s.querySelectorAll('.row-bar i').forEach(function (b) { b.style.width = '0'; });
                s.querySelectorAll('.month-col i').forEach(function (b) { b.style.height = '0'; });
            }
        });
        fills.forEach(function (f, n) { f.style.width = n < index ? '100%' : '0'; });
        var slide = slides[index];
        slide.querySelectorAll('[data-count]').forEach(countUp);
        setTimeout(function () {
            slide.querySelectorAll('.row-bar i').forEach(function (b) { b.style.width = b.dataset.width + '%'; });
            slide.querySelectorAll('.month-col i').forEach(function (b) { b.style.height = b.dataset.height + '%'; });
        }, 500);
        var list = slide.querySelector('.list-wrap');
        if (list) list.scrollTop = 0;
        elapsed = 0; start = performance.now();
    }
    // 自動で次へ（data-hold の1枚は止まる。押し続けている間も止まる）
    function tick(now) {
        var slide = slides[index];
        if (!paused && !slide.dataset.hold) {
            elapsed += now - start;
            fills[index].style.width = Math.min(100, elapsed / DURATION * 100) + '%';
            if (elapsed >= DURATION) { if (index < slides.length - 1) show(index + 1); }
        } else if (slide.dataset.hold) {
            fills[index].style.width = '100%';
        }
        start = now;
        frame = requestAnimationFrame(tick);
    }
    // 押す・スワイプ：左 3 割を押すと前、それ以外は次。押し続けると止まる（離しても進まない）
    var downAt = 0, downX = 0, downY = 0, held = false, holdTimer = null;
    story.addEventListener('pointerdown', function (e) {
        if (e.target.closest('a, button')) return;
        downAt = Date.now(); downX = e.clientX; downY = e.clientY; held = false;
        holdTimer = setTimeout(function () { held = true; paused = true; }, 250);
    });
    story.addEventListener('pointerup', function (e) {
        if (e.target.closest('a, button') || !downAt) return;
        clearTimeout(holdTimer);
        paused = false;
        var dx = e.clientX - downX, dy = e.clientY - downY;
        downAt = 0;
        if (held) return;
        // 一覧の1枚で縦にスクロールしたときは進まない
        if (Math.abs(dy) > 20 && Math.abs(dy) > Math.abs(dx)) return;
        if (Math.abs(dx) > 40) { show(index + (dx < 0 ? 1 : -1)); return; }
        var rect = story.getBoundingClientRect();
        show(index + ((e.clientX - rect.left) < rect.width * 0.3 ? -1 : 1));
    });
    story.addEventListener('pointercancel', function () { clearTimeout(holdTimer); paused = false; downAt = 0; });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight' || e.key === ' ') { e.preventDefault(); show(index + 1); }
        if (e.key === 'ArrowLeft') show(index - 1);
        if (e.key === 'Escape') closeRecap();
    });
    document.getElementById('replay').addEventListener('click', function () { show(0); });
    show(0);
    frame = requestAnimationFrame(tick);
})();
    // 閉じる：このサイトのページから開いたときは、開いた元のページへ戻る（Stats のカードなど）。通知などから直接開いたときは $backUrl へ
    function closeRecap() {
        let fromSite = false;
        try { fromSite = document.referrer && new URL(document.referrer).origin === location.origin && history.length > 1; } catch (err) {}
        if (fromSite) history.back(); else location.href = @json($backUrl);
    }
    document.querySelectorAll('.js-recap-close').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); closeRecap(); });
    });
</script>
</body>
</html>
