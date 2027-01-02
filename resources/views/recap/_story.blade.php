{{-- 全画面で1枚ずつめくる画面の枠（1年の Recap・アーティストの Playback で共通）。音楽サブスクの年間まとめのように。
     めくり方：画面の右側を押す・左へスワイプ・→ キーで次、左側を押す・右へスワイプ・← キーで前。押し続けると止まる。数秒で自動で次へ（data-hold の1枚は止まる）。
     使い方：@extends('recap._story')、@section('title')、@section('slides')（.slide を並べる。最後の1枚に id="replay" のボタンを置く）、$backUrl（× で戻る先） --}}
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <title>@yield('title') - Yuki Official</title>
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
        /* ライブタイトルの上に小さく出すアーティスト名 */
        .live-artist { font-size: .7rem; opacity: .7; line-height: 1.5; }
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
        /* 画面の幅より短い行は、画面の中で左右に往復（fitFloatRows） */
        .float-row.is-short { animation: float-sway 20s ease-in-out infinite alternate; }
        .float-row.is-short:nth-child(even) { animation-direction: alternate-reverse; animation-duration: 26s; }
        @keyframes float-sway { from { transform: translateX(0); } to { transform: translateX(var(--float-shift, 0)); } }
        .front { position: relative; }
        /* 公演の写真を上半分・下半分の背景に（Playback の最後に行ったライブ、Recap の今年最初の出会い・最後の出会い） */
        .half-photo { position: absolute; left: 0; right: 0; height: 50%; background: center / cover no-repeat; filter: brightness(.45); pointer-events: none; }
        .half-photo.is-top { top: 0; -webkit-mask-image: linear-gradient(to top, transparent, #000 40%); mask-image: linear-gradient(to top, transparent, #000 40%); }
        .half-photo.is-bottom { bottom: 0; -webkit-mask-image: linear-gradient(to bottom, transparent, #000 40%); mask-image: linear-gradient(to bottom, transparent, #000 40%); }
        .half-photo.is-middle { top: 25%; -webkit-mask-image: linear-gradient(to bottom, transparent, #000 30%, #000 70%, transparent); mask-image: linear-gradient(to bottom, transparent, #000 30%, #000 70%, transparent); }
        /* 公演の写真を背景に流す（recap._film） */
        .film-bg { position: absolute; inset: 0; display: flex; flex-direction: column; justify-content: center; gap: 8px; overflow: hidden; pointer-events: none; }
        .film-bg::after { content: ''; position: absolute; inset: 0; background: rgba(0,0,0,.55); }
        .film-track { display: flex; gap: 8px; width: max-content; animation: film-roll var(--film-time, 40s) linear infinite; }
        .film-track:nth-child(even) { animation-direction: reverse; }
        .film-track img { flex-shrink: 0; height: 150px; width: auto; border-radius: 4px; background: #333; }
        @keyframes film-roll { from { transform: translateX(0); } to { transform: translateX(-50%); } }
        @media (prefers-reduced-motion: reduce) { .film-track { animation: none; } }
        /* 棒 */
        .rows { margin-top: 22px; display: flex; flex-direction: column; gap: 10px; }
        .row-line { display: flex; align-items: center; gap: 10px; font-size: .95rem; }
        .row-name { width: 38%; flex-shrink: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .row-bar { flex: 1; height: 14px; background: rgba(255,255,255,.15); border-radius: 7px; overflow: hidden; }
        .row-bar i { display: block; height: 100%; width: 0; background: #fff; border-radius: 7px; transition: width 1.2s cubic-bezier(.2,.8,.2,1); }
        .row-count { width: 2.4em; text-align: right; font-weight: 900; }
        .rank-list { margin-top: 22px; display: flex; flex-direction: column; gap: 16px; }
        .rank-item { display: flex; gap: 14px; align-items: baseline; }
        .rank-no { flex-shrink: 0; font-size: 1.8rem; font-weight: 900; width: 1.2em; opacity: .9; }
        .rank-main { font-size: 1.15rem; font-weight: 900; line-height: 1.4; }
        .rank-artist { margin-left: 6px; font-size: .7rem; font-weight: 400; opacity: .75; }
        .rank-group-artist { font-size: .75rem; opacity: .75; }
        .rank-group-artist:not(:first-child) { margin-top: 8px; }
        /* 上に小さいアーティスト名がある行は、順位の数字を最初の曲名の高さにそろえる */
        .rank-item.has-group-label { align-items: flex-start; }
        .rank-item.has-group-label .rank-no { margin-top: 12px; line-height: 41px; }
        /* 一覧の1枚（スクロールできる） */
        /* スクロールバーは出すが、白くしない（通り道は透明、つまみは背景になじむ暗い半透明） */
        .list-wrap { margin-top: 16px; overflow-y: auto; flex: 1; padding-right: 4px; -webkit-overflow-scrolling: touch; touch-action: pan-y; scrollbar-width: thin; scrollbar-color: rgba(0,0,0,.25) transparent; }
        .list-wrap::-webkit-scrollbar { width: 4px; background: transparent; }
        .list-wrap::-webkit-scrollbar-track { background: transparent; }
        .list-wrap::-webkit-scrollbar-thumb { background: rgba(0,0,0,.25); border-radius: 2px; }
        .slide.is-list { justify-content: flex-start; }
        /* 一覧の1枚でも、短いときは上下の中央に（長いときは今までどおり一覧の部分をスクロール） */
        .slide.is-list.is-center { justify-content: center; }
        .slide.is-center .list-wrap { flex: 0 1 auto; }
        .rank-list.list-wrap > * { flex-shrink: 0; }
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

@yield('slides')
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
    // 画面に入りきらないか
    function overflows(s) {
        var cs = getComputedStyle(s);
        var avail = s.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
        var used = 0;
        Array.prototype.forEach.call(s.children, function (c) {
            var st = getComputedStyle(c);
            if (st.position === 'absolute') return;
            used += c.offsetHeight + parseFloat(st.marginTop) + parseFloat(st.marginBottom);
        });
        return used > avail;
    }
    // ランキング（.rank-list）が画面に入りきらないときは、入る順位までにする（同じ順位の途中では切らない）。切って1位しか残らなかったら、その1枚は出さない。
    // 1位だけでも入りきらないとき・久し振りの同率の曲（.fit-list）が入りきらないときは、一覧の1枚と同じくその部分をスクロールできるようにし、自動では進まないようにする
    function fitLists() {
        slides.slice().forEach(function (s) {
            var list = s.querySelector('.rank-list, .fit-list');
            if (!list || list.classList.contains('list-wrap')) return;
            // data-scroll のランキング（Recap の今年一番聴いた曲）は切らずに、入りきらなければスクロール
            if (list.classList.contains('rank-list') && !list.dataset.scroll) {
                var items = list.querySelectorAll(':scope > .rank-item');
                var cut = false;
                for (var n = items.length - 1; n > 0 && overflows(s); n--) { items[n].remove(); cut = true; }
                if (cut && list.querySelectorAll(':scope > .rank-item').length < 2) {
                    var k = slides.indexOf(s);
                    s.remove(); slides.splice(k, 1);
                    bars.removeChild(bars.children[k]); fills.splice(k, 1);
                    if (k < index) index--;
                    return;
                }
            }
            if (overflows(s)) { list.classList.add('list-wrap'); s.classList.add('is-list'); s.dataset.hold = '1'; }
        });
    }
    // 後ろを流れる曲名（曲が少ないとき＝.is-few だけ）：1行は同じ文を2回つなげて作ってあるが、曲が少ないと行が画面の幅より短く、
    // 左へ流すと文字が画面の外に出て見えなくなり、同じ曲も並ぶ。そこで、曲名1回分が画面の幅より短い行は、
    // 曲名を1回だけにして、画面の中で左右にゆっくり往復させる（動く幅は画面の幅から文字の長さを引いた分）。曲が多いときは何もしない
    function fitFloatRows() {
        document.querySelectorAll('.float-titles.is-few').forEach(function (box) {
            if (box.dataset.fitted) return;
            box.dataset.fitted = '1';
            box.querySelectorAll('.float-row').forEach(function (row) {
                var text = row.textContent.trim();
                var half = text.slice(0, (text.length - 1) / 2);
                if (text.length % 2 !== 1 || text !== half + '　' + half) return;
                // 文字の長さは、幅を文字に合わせたときの幅で測る（ふだんの幅は画面の幅なので）
                var full = row.clientWidth, original = row.textContent;
                row.textContent = half;
                row.style.width = 'max-content';
                var shift = full - row.offsetWidth;
                row.style.width = '';
                if (shift <= 0) { row.textContent = original; return; }
                row.style.setProperty('--float-shift', shift + 'px');
                row.classList.add('is-short');
            });
        });
    }
    fitFloatRows();
    window.addEventListener('load', fitFloatRows);
    fitLists();
    window.addEventListener('load', fitLists);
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

