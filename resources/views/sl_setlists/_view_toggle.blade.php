{{-- Yuki's Setlists の一覧（すべて・年・アーティスト）の表示の切り替え（Stats のアイコンの右）：カード ⇔ 一覧（1公演1行。番号の「#」・写真・会場・投稿の印のアイコンは出さない）。
     ボタンには、今の表示ではない方のアイコンを出す。選んだ表示はこのブラウザに覚えておき、ほかの一覧でも同じにする。
     並び順はそのページのふだんの並び（切り替えのボタンは無い） --}}
<button type="button" class="year-select year-select-link year-select-icon" id="liveListViewToggle" title="List" aria-label="List">
    <i class="fa-solid fa-list"></i>
</button>
<script>
(function () {
    var KEY = 'slListView';
    var root = document.documentElement;
    var button = document.getElementById('liveListViewToggle');
    var apply = function (compact) {
        root.classList.toggle('live-list-compact', compact);
        button.querySelector('i').className = compact ? 'fa-solid fa-table-cells-large' : 'fa-solid fa-list';
        button.title = compact ? 'Card' : 'List';
        button.setAttribute('aria-label', button.title);
    };
    var stored = null;
    try { stored = localStorage.getItem(KEY); } catch (e) {}
    apply(stored === 'compact');
    button.addEventListener('click', function () {
        var compact = !root.classList.contains('live-list-compact');
        apply(compact);
        try { localStorage.setItem(KEY, compact ? 'compact' : 'card'); } catch (e) {}
    });
})();
</script>
