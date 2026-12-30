{{-- アーティストのカード（Database のトップ・マイページの Database）を、スマホの幅では横に並べてスワイプで送る。
     1枚ずつ止まり、次のカードの端が右に見える。下にアーティスト名の目次（横にスクロール。今のカードの名前に色が付き、押すとそのカードへ）。パソコンの幅も同じ（カードは 380px）。
     最後に見ていたカード（アーティスト名）をブラウザに覚えておき、次に開いたときはそのカードから（並びは名前順のまま）
     使い方：カードを並べる .row に class="card-slider" を付けて、この部品を読む --}}
@once
<style>
/* パソコンの幅もスマホと同じ（横に送るカード・下に名前の目次・プルダウンなし）。検索だけはパソコンでは見出しの右に常に出す */
/* 位置（offsetLeft）をこの枠の中で測れるように position: relative */
.card-slider {
    position: relative;
    flex-wrap: nowrap !important;
    justify-content: flex-start !important;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
    margin-left: -15px !important;
    margin-right: -15px !important;
    /* 横スクロールの枠ははみ出しを切り取るので、カードがホバーで 8px 上がっても上の辺が切れないよう上を 12px あける（そのぶん上の余白を減らし、位置は同じ） */
    padding: 12px 8vw 16px;
    margin-top: -8px;
    gap: 12px;
    -webkit-overflow-scrolling: touch;
}
.card-slider::-webkit-scrollbar { display: none; }
.card-slider > [class*="col-"] {
    flex: 0 0 84vw;
    max-width: 84vw;
    padding: 0;
    margin-bottom: 0 !important;
    scroll-snap-align: center;
}
.card-slider > [class*="col-"] > .database-card { height: 100%; }
/* 目次があるので、上のアーティストのプルダウンは出さない */
.card-slider-page .timeline-filter-row { display: none !important; }
/* 楽曲の検索は、見出しの右の虫めがねで開く */
.card-slider-page .card-slider-search:not(.is-open) { display: none !important; }
.card-slider-page .card-slider-search.is-open { display: block !important; }
.card-slider-search-toggle { display: inline-flex !important; }
/* パソコン（見出しの右に検索欄が出る幅）は検索欄を常に出す。虫めがねと下の検索は出さない */
@media (min-width: 1200px) {
    .card-slider-search-toggle { display: none !important; }
    .card-slider-page .card-slider-search,
    .card-slider-page .card-slider-search.is-open { display: none !important; }
}
.card-slider-dots { position: relative; display: flex; gap: 6px; margin: 6px -15px 24px; padding: 2px 15px; overflow-x: auto; scrollbar-width: none; }
.card-slider-dots::-webkit-scrollbar { display: none; }
.card-slider-dots button { flex: 0 0 auto; padding: 4px 12px; border: 1px solid transparent; border-radius: 16px; background: none; color: #999; font-size: .8rem; white-space: nowrap; transition: color .2s, background .2s; }
.card-slider-dots button.is-active { color: #667eea; border-color: #667eea; background: #fff; }
/* パソコンの幅：カードは 380px。端のカードも真ん中に止まるよう、左右の余白は (幅 - カード) / 2 */
@media (min-width: 768px) {
    .card-slider { padding: 12px calc(50% - 190px) 16px; }
    .card-slider > [class*="col-"] { flex: 0 0 380px; max-width: 380px; }
}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.card-slider').forEach(function (slider) {
        var cards = Array.prototype.slice.call(slider.children);
        if (cards.length < 2) return;
        var dots = document.createElement('div');
        dots.className = 'card-slider-dots';
        cards.forEach(function (card, i) {
            var dot = document.createElement('button');
            dot.type = 'button';
            dot.textContent = ((card.querySelector('.card-title') || {}).textContent || String(i + 1)).trim();
            dot.addEventListener('click', function () {
                slider.scrollTo({ left: card.offsetLeft - (slider.clientWidth - card.offsetWidth) / 2, behavior: 'smooth' });
            });
            dots.appendChild(dot);
        });
        slider.after(dots);
        var storeKey = 'cardSlider:' + location.pathname;
        var nameOf = function (card) { var t = card.querySelector('.card-title'); return t ? t.textContent.trim() : ''; };
        var isSliding = function () { return getComputedStyle(slider).overflowX === 'auto'; };
        // 前回見ていたカードから始める
        try {
            var saved = localStorage.getItem(storeKey);
            var start = saved && cards.find(function (card) { return nameOf(card) === saved; });
            if (start && isSliding()) {
                slider.scrollLeft = start.offsetLeft - (slider.clientWidth - start.offsetWidth) / 2;
            }
        } catch (e) {}
        // 真ん中にいちばん近いカードの名前に色を付ける
        var currentIndex = 0;
        // 目次の今の名前を真ん中へ。カードを送っている間は動かさず、止まってから1回だけ送る（一緒に動くと不自然なので）
        var centerIndex = function (smooth) {
            var active = dots.children[currentIndex];
            if (active) {
                dots.scrollTo({ left: active.offsetLeft - (dots.clientWidth - active.offsetWidth) / 2, behavior: smooth ? 'smooth' : 'auto' });
            }
        };
        var settleTimer = null;
        var update = function () {
            var center = slider.scrollLeft + slider.clientWidth / 2;
            var current = 0, best = Infinity;
            cards.forEach(function (card, i) {
                var d = Math.abs(card.offsetLeft + card.offsetWidth / 2 - center);
                if (d < best) { best = d; current = i; }
            });
            Array.prototype.forEach.call(dots.children, function (dot, i) { dot.classList.toggle('is-active', i === current); });
            currentIndex = current;
            if (isSliding()) {
                try { localStorage.setItem(storeKey, nameOf(cards[current])); } catch (e) {}
            }
        };
        slider.addEventListener('scroll', function () {
            window.requestAnimationFrame(update);
            clearTimeout(settleTimer);
            settleTimer = setTimeout(function () { centerIndex(true); }, 150);
        }, { passive: true });
        update();
        centerIndex(false);
    });
});
</script>
@endonce
