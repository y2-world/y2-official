{{-- ツアーごとにまとめる切り替えのボタン（一覧の表示＝細いカードのときだけ CSS で出す）。Yuki's Setlists のアーティストのページとマイページの参加記録の一覧で使う。
     ページの中で切り替え、選んだ表示はこのブラウザに覚えておく（どのページでも共通）。まとめているときは色を反転。
     公演ごとの一覧（.live-list-by-show）とツアーごとの一覧（.live-list-by-tour、sl_setlists._tour_groups）の両方を出しておき、行には data-setlist-ids（まとめる公演の id）を付けておく。
     押したときは、同じツアーの公演の行が1つの行に重なってまとまる（戻すときはツアーの行から広がる）。ほかの行は位置が変わる分だけ動く --}}
<button type="button" class="year-select year-select-link year-select-icon live-list-group-toggle" id="liveListGroupToggle" title="Tours" aria-label="Tours" aria-pressed="false">
    <i class="fa-solid fa-layer-group"></i>
</button>
<script>
(function () {
    var KEY = 'slArtistGroup';
    var root = document.documentElement;
    var button = document.getElementById('liveListGroupToggle');
    var apply = function (byTour) {
        root.classList.toggle('live-list-group-tour', byTour);
        button.setAttribute('aria-pressed', byTour ? 'true' : 'false');
    };
    var stored = null;
    try { stored = localStorage.getItem(KEY); } catch (e) {}
    apply(stored === 'tour');
    // まとめるアニメ：同じツアーの公演の行が1つの行に重なってまとまる（戻すときはツアーの行から広がる）。ほかの行は位置が変わる分だけ動く
    var rectsOf = function (selector) {
        var rects = {};
        document.querySelectorAll(selector).forEach(function (el) {
            if (!el.offsetParent) return;
            var rect = el.getBoundingClientRect();
            (el.dataset.setlistIds || '').split(',').forEach(function (id) { if (id) rects[id] = rect; });
        });
        return rects;
    };
    var ghost = function (el, rect) {
        var clone = el.cloneNode(true);
        clone.removeAttribute('id');
        clone.setAttribute('aria-hidden', 'true');
        clone.style.cssText += ';position:fixed;margin:0;left:' + rect.left + 'px;top:' + rect.top + 'px;width:' + rect.width + 'px;height:' + rect.height + 'px;pointer-events:none;z-index:0;';
        document.body.appendChild(clone);
        return clone;
    };
    var DURATION = 700;
    var animateGroup = function (byTour, before) {
        if (!root.classList.contains('live-list-compact') || !Element.prototype.animate) return;
        var items = document.querySelectorAll(byTour ? '.live-list-by-tour > [data-setlist-ids]' : '.live-list-by-show > [data-setlist-ids]');
        items.forEach(function (item) {
            var ids = item.dataset.setlistIds.split(',');
            var rect = item.getBoundingClientRect();
            if (rect.bottom < 0 || rect.top > window.innerHeight) return;
            var from = before.items[ids[0]];
            if (!from) return;
            var dy = from.top - rect.top;
            item.style.position = 'relative';
            item.style.zIndex = '1';
            var keyframes = [{ transform: 'translateY(' + dy + 'px)' }, { transform: 'none' }];
            // 戻すとき：ツアーの2公演目からは、ツアーの行の位置から広がりながら出てくる
            if (!byTour && before.firstIds.indexOf(ids[0]) === -1) {
                keyframes = [{ transform: 'translateY(' + dy + 'px)', opacity: 0 }, { transform: 'none', opacity: 1 }];
            }
            item.animate(keyframes, { duration: DURATION, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' }).onfinish = function () {
                item.style.position = '';
                item.style.zIndex = '';
            };
            // まとめるとき：ツアーの2公演目からの行（もう消えている）を元の位置に写して、ツアーの行へ重ねながら消す
            if (byTour) {
                ids.slice(1).forEach(function (id) {
                    var old = before.items[id];
                    var el = before.elements[id];
                    if (!old || !el) return;
                    var clone = ghost(el, old);
                    clone.animate([{ transform: 'none', opacity: 1 }, { transform: 'translateY(' + (rect.top - old.top) + 'px)', opacity: 0 }], { duration: DURATION, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' }).onfinish = function () { clone.remove(); };
                });
            }
        });
    };
    button.addEventListener('click', function () {
        var byTour = !root.classList.contains('live-list-group-tour');
        // 切り替える前の行の位置（公演の id ごと）
        var fromSelector = byTour ? '.live-list-by-show > [data-setlist-ids]' : '.live-list-by-tour > [data-setlist-ids]';
        var before = { items: rectsOf(fromSelector), elements: {}, firstIds: [] };
        document.querySelectorAll(fromSelector).forEach(function (el) {
            var ids = el.dataset.setlistIds.split(',');
            before.firstIds.push(ids[0]);
            ids.forEach(function (id) { before.elements[id] = el; });
        });
        apply(byTour);
        try { localStorage.setItem(KEY, byTour ? 'tour' : 'show'); } catch (e) {}
        animateGroup(byTour, before);
    });
})();
</script>
