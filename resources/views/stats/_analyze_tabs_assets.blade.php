{{-- Analyze の General / Personal のタブの見た目と切り替え（ライブのページと曲のページで共通）。選んだタブはブラウザに覚えておき、ほかのページでも同じタブで開く --}}
@once
<style>
    /* 形・色・下の間は Setlists の段のタブ（.setlist-row-tab-btn）と同じ */
    .live-analyze-tabs { margin: -16px 0 14px !important; } /* 上のタブとの間も段のタブと同じになるよう、Analyze の中身の上の余白の差（4px）を引く */
    .live-analyze-tab-btn { padding: 5px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 500; font-family: inherit; cursor: pointer; border: 1px solid #c3cbf3; background: white; color: #667eea; }
    .live-analyze-tab-btn.is-active { border-color: #667eea; background: #eef0fd; }
    [data-analyze-panel][hidden] { display: none !important; }
    .live-analyze-tabs.is-nested { margin: 0 0 14px !important; } /* 曲のページの表記のタブの下に出すとき */
</style>
<script>
(function () {
    // 選んだタブ（General / Personal）はブラウザに覚えておき、ほかのライブのページでも同じタブで開く
    function openAnalyze(key) {
        var btn = document.querySelector('.live-analyze-tab-btn[data-analyze-tab="' + key + '"]');
        if (!btn) return;
        // 同じページに何組かあるとき（曲のページの表記のタブごと）も、すべての組を同じタブに
        document.querySelectorAll('.live-analyze-tab-btn').forEach(function (other) { other.classList.toggle('is-active', other.getAttribute('data-analyze-tab') === key); });
        document.querySelectorAll('[data-analyze-panel]').forEach(function (panel) { panel.hidden = panel.getAttribute('data-analyze-panel') !== key; });
    }
    // 曲のページは、表記のタブごとの Analyze がこの後にも続くので、ページを読み終えてから開く
    function restore() {
        try { var saved = localStorage.getItem('liveAnalyzeTab'); if (saved) openAnalyze(saved); } catch (e) {}
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', restore); } else { restore(); }
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.live-analyze-tab-btn');
        if (!btn) return;
        var key = btn.getAttribute('data-analyze-tab');
        openAnalyze(key);
        try { localStorage.setItem('liveAnalyzeTab', key); } catch (err) {}
    });
})();
</script>
@endonce
