{{-- 参加した公演のページのタブ。マイページの参加記録のページ（Setlists / Analyze / Timeline / Comments）と、Yuki's Setlists のセットリストのページ（Setlists / Analyze / Timeline）で使う。
     $liveTabs：[キー => 見出し]（最初のタブを開いた状態で出す）。$liveCommentCount（任意）：Comments のタブに出す件数（「Comments (3)」。コメントを書く・消すと増減する）。
     $liveTabsMarginTop（任意）：タブの上の余白。ヒーロー（紫の帯）からタブまでが、どのページもタブの下と同じ 27px になるように渡す（Database のライブの Setlists のタブの下の空き。参加記録・Yuki's Setlists のページは中身の上に 15px あるので 12px）。
     タブの下は 27px。中身の最初の要素にもともと上の余白がある画面は、その分を中身の側で差し引いて、見えるものがタブの 27px 下に来るようにする。
     $liveMobileDefault（任意）：スマホで最初に開くタブ（URL で ?tab= を決めていないとき。Database のライブのページの Summary）。
     中身は data-live-tab-panel="キー" の要素（最初のタブ以外は hidden）。形は曲のページのタブ（Live Performances / My Live Attendances）と同じで、
     文字は中の曲名（stats の表）に合わせて小さめ（0.8rem）。
     $liveTabsStatic（任意）：押せない見出しとして出す（タブが1つだけのとき。Database の会場のページでアーティストが1組だけのとき） --}}
<div class="song-performance-tabs live-tabs" @if (!empty($liveMobileDefault)) data-mobile-default="{{ $liveMobileDefault }}" @endif style="display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin-top: {{ $liveTabsMarginTop ?? '0' }}; margin-bottom: 27px;">
    @foreach ($liveTabs as $key => $label)
        <button type="button" class="live-tab-btn" data-live-tab="{{ $key }}"
            style="padding: 6px 16px; border-radius: 20px; font-size: 0.8rem; font-weight: 500; {{ !empty($liveTabsStatic) ? 'cursor: default; pointer-events: none;' : 'cursor: pointer;' }} {{ $loop->first ? 'border: none; background: #667eea; color: white;' : 'border: 1px solid #667eea; background: white; color: #667eea;' }}">
            {{ $label }}@if ($key === 'comment' && isset($liveCommentCount)) (<span class="live-tab-count">{{ $liveCommentCount }}</span>)@endif
        </button>
    @endforeach
</div>
@once
<style>
/* 開いていないタブの中身は隠す（.timeline-card などの display の指定より強く） */
[data-live-tab-panel][hidden] { display: none !important; }
/* タブのすぐ下の枠は、上の余白を詰める（タブと見出しの間が空きすぎないよう） */
[data-live-tab-panel] .live-stats > div.stats-section:first-of-type { padding-top: 16px; }
</style>
<script>
(function () {
    function openLiveTab(btn) {
        document.querySelectorAll('.live-tab-btn').forEach(function (other) {
            var active = other === btn;
            other.style.border = active ? 'none' : '1px solid #667eea';
            other.style.background = active ? '#667eea' : 'white';
            other.style.color = active ? 'white' : '#667eea';
        });
        document.querySelectorAll('[data-live-tab-panel]').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-live-tab-panel') !== btn.getAttribute('data-live-tab');
        });
        // 隠れていた中身は高さが測れていないので、開いたあとに測り直す処理（見出しの折りたたみなど）に知らせる
        document.dispatchEvent(new CustomEvent('live-tab-opened', { detail: btn.getAttribute('data-live-tab') }));
        // Previous / Next で移っても同じタブで開くよう、前後のリンクにも開いているタブを付ける（最初のタブなら外す）
        var isFirst = btn === document.querySelector('.live-tab-btn');
        document.querySelectorAll('a[rel="prev"], a[rel="next"]').forEach(function (link) {
            var href = new URL(link.href, window.location.href);
            if (isFirst) {
                href.searchParams.delete('tab');
            } else {
                href.searchParams.set('tab', btn.getAttribute('data-live-tab'));
            }
            link.href = href.toString();
        });
    }
    // Setlists と Summary の行き来のアニメ。Setlists → Summary：パターンの列が真ん中に寄って1つになり、そこから Summary が出る。
    // Summary → Setlists：Summary が真ん中に縮んで、そこから列が分かれて元の位置へ
    var merging = false;
    function patternColumns(panel) {
        return Array.prototype.filter.call(panel.querySelectorAll('.setlist-pattern-wrap'), function (el) {
            return el.offsetParent !== null && el.getBoundingClientRect().height > 0;
        });
    }
    // 寄せる先：列ぜんたいの横の真ん中、縦は上から少し（長いセトリでも画面の中で寄るように）
    function meetPoint(cols, panel) {
        var rects = (cols.length ? cols : [panel]).map(function (el) { return el.getBoundingClientRect(); });
        var left = Math.min.apply(null, rects.map(function (r) { return r.left; }));
        var right = Math.max.apply(null, rects.map(function (r) { return r.right; }));
        var top = Math.min.apply(null, rects.map(function (r) { return r.top; }));
        return { x: (left + right) / 2, y: top + 120 };
    }
    function toPoint(el, point) {
        var r = el.getBoundingClientRect();
        return { origin: '50% 120px', transform: 'translate(' + (point.x - (r.left + r.width / 2)) + 'px,' + (point.y - (r.top + 120)) + 'px) scale(0.4)' };
    }
    function mergeSwitch(fromPanel, toPanel, btn, done) {
        merging = true;
        var toSummary = toPanel.getAttribute('data-live-tab-panel') === 'summary';
        var finish = function () { merging = false; done(); };
        if (toSummary) {
            var cols = patternColumns(fromPanel);
            var point = meetPoint(cols, fromPanel);
            var targets = cols.length ? cols : [fromPanel];
            var outs = targets.map(function (el) {
                var to = toPoint(el, point);
                el.style.transformOrigin = to.origin;
                return el.animate([{ transform: 'none', opacity: 1 }, { transform: to.transform, opacity: 0 }], { duration: 380, easing: 'cubic-bezier(.5,0,.75,0)', fill: 'forwards' });
            });
            outs[0].finished.then(function () {
                openLiveTab(btn);
                outs.forEach(function (a) { a.cancel(); });
                targets.forEach(function (el) { el.style.transformOrigin = ''; });
                toPanel.style.transformOrigin = '50% 120px';
                toPanel.animate([{ transform: 'scale(0.4)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 360, easing: 'cubic-bezier(.2,.8,.3,1)' })
                    .finished.then(function () { toPanel.style.transformOrigin = ''; finish(); });
            });
        } else {
            fromPanel.style.transformOrigin = '50% 120px';
            var out = fromPanel.animate([{ transform: 'none', opacity: 1 }, { transform: 'scale(0.4)', opacity: 0 }], { duration: 300, easing: 'cubic-bezier(.5,0,.75,0)', fill: 'forwards' });
            out.finished.then(function () {
                openLiveTab(btn);
                out.cancel();
                fromPanel.style.transformOrigin = '';
                var cols = patternColumns(toPanel);
                var targets = cols.length ? cols : [toPanel];
                var point = meetPoint(cols, toPanel);
                var ins = targets.map(function (el, i) {
                    var from = toPoint(el, point);
                    el.style.transformOrigin = from.origin;
                    return el.animate([{ transform: from.transform, opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 420, delay: Math.min(i, 6) * 40, easing: 'cubic-bezier(.2,.8,.3,1)', fill: 'backwards' });
                });
                Promise.all(ins.map(function (a) { return a.finished; })).then(function () {
                    targets.forEach(function (el) { el.style.transformOrigin = ''; });
                    finish();
                });
            });
        }
    }
    // 開いたタブは URL（?tab=analyze など）に残す。更新しても同じタブで開く（最初のタブのときは消す）
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.live-tab-btn');
        if (!btn) return;
        if (merging) return;
        var key = btn.getAttribute('data-live-tab');
        var fromPanel = document.querySelector('[data-live-tab-panel]:not([hidden])');
        var toPanel = document.querySelector('[data-live-tab-panel="' + key + '"]');
        var fromKey = fromPanel && fromPanel.getAttribute('data-live-tab-panel');
        var pair = (fromKey === 'setlist' && key === 'summary') || (fromKey === 'summary' && key === 'setlist');
        if (pair && toPanel && fromPanel.animate && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            mergeSwitch(fromPanel, toPanel, btn, function () {});
        } else {
            openLiveTab(btn);
        }
        var url = new URL(window.location.href);
        if (btn === document.querySelector('.live-tab-btn')) {
            url.searchParams.delete('tab');
        } else {
            url.searchParams.set('tab', btn.getAttribute('data-live-tab'));
        }
        history.replaceState(history.state, '', url);
    });
    // タブの中身はこの script より後ろにあるので、ページを読み終えてから開く
    document.addEventListener('DOMContentLoaded', function () {
        var wanted = new URLSearchParams(window.location.search).get('tab');
        // URL でタブを決めていなければ、スマホでは決めてあるタブ（Summary）を最初に開く
        var tabs = document.querySelector('.live-tabs[data-mobile-default]');
        if (!wanted && tabs && window.matchMedia('(max-width: 767px)').matches) {
            wanted = tabs.getAttribute('data-mobile-default');
        }
        var wantedBtn = wanted && document.querySelector('.live-tab-btn[data-live-tab="' + wanted.replace(/[^a-z]/g, '') + '"]');
        if (wantedBtn) {
            openLiveTab(wantedBtn);
        }
    });
})();
</script>
@endonce
