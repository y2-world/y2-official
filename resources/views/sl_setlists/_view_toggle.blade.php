{{-- Yuki's Setlists の一覧（すべて・年・アーティスト）の表示設定（Stats のアイコンの右）。押すと小さいメニュー（英語の表記）を開き、表示（View）と並び順（Sort）を選ぶ。
     表示：カード ⇔ 一覧（1公演1行。番号の「#」・写真・会場・投稿の印のアイコンは出さない）。選んだ表示はこのブラウザに覚えておき、ほかの一覧でも同じにする。
     並び順：新しい順・古い順（URL の ?order=。$order：今の並び、$defaultOrder：そのページのふだんの並び。ふだんの並びのときは ?order= を付けない。$defaultOrder が null のときはいつも付ける）
     アーティストのページは ?order= がなければ表示で並びが決まる（一覧＝古い順、カード＝新しい順。$orderFollowsView）。サーバーが表示を知れるよう cookie にも書き、表示を替えたら読み直す --}}
@php
    $orderUrl = function (string $value) use ($defaultOrder) {
        $query = request()->except(['order', 'page']);
        if ($value !== $defaultOrder) {
            $query['order'] = $value;
        }

        return url()->current() . ($query ? '?' . http_build_query($query) : '');
    };
@endphp
<button type="button" class="year-select year-select-link year-select-icon" id="liveListSettingsButton" title="View" aria-label="View" aria-haspopup="true" aria-expanded="false">
    <i class="fa-solid fa-sliders"></i>
</button>
<div class="live-list-settings" id="liveListSettings" hidden>
    <div class="live-list-settings-label">View</div>
    <div class="live-list-settings-options">
        <button type="button" data-view="card"><i class="fa-solid fa-table-cells-large"></i> Card</button>
        <button type="button" data-view="compact"><i class="fa-solid fa-list"></i> List</button>
    </div>
    <div class="live-list-settings-label">Sort</div>
    <div class="live-list-settings-options">
        <a href="{{ $orderUrl('new') }}" class="{{ $order === 'new' ? 'is-active' : '' }}">Newest</a>
        <a href="{{ $orderUrl('old') }}" class="{{ $order === 'old' ? 'is-active' : '' }}">Oldest</a>
    </div>
</div>
<script>
(function () {
    var KEY = 'slListView';
    var followsView = @json($orderFollowsView ?? false);
    var renderedOrder = @json($order);
    var setCookie = function (view) { document.cookie = KEY + '=' + view + '; path=/; max-age=31536000; SameSite=Lax'; };
    var orderFor = function (compact) { return compact ? 'old' : 'new'; };
    var root = document.documentElement;
    var button = document.getElementById('liveListSettingsButton');
    var menu = document.getElementById('liveListSettings');
    // プルダウンの並びは横にスクロールする枠の中なので、メニューはページ直下に移して、ボタンの下に出す
    document.body.appendChild(menu);
    var viewButtons = menu.querySelectorAll('[data-view]');
    var apply = function (compact) {
        root.classList.toggle('live-list-compact', compact);
        viewButtons.forEach(function (b) { b.classList.toggle('is-active', (b.dataset.view === 'compact') === compact); });
    };
    var stored = null;
    try { stored = localStorage.getItem(KEY); } catch (e) {}
    apply(stored === 'compact');
    setCookie(stored === 'compact' ? 'compact' : 'card');
    // cookie がまだ無かったときなど、表示と並びが合っていなければ読み直す
    if (followsView && orderFor(stored === 'compact') !== renderedOrder) { location.replace(location.href); return; }
    viewButtons.forEach(function (b) {
        b.addEventListener('click', function () {
            var compact = b.dataset.view === 'compact';
            apply(compact);
            try { localStorage.setItem(KEY, compact ? 'compact' : 'card'); } catch (e) {}
            setCookie(compact ? 'compact' : 'card');
            if (followsView && orderFor(compact) !== renderedOrder) { location.reload(); }
        });
    });
    var close = function () { menu.hidden = true; button.setAttribute('aria-expanded', 'false'); };
    button.addEventListener('click', function (e) {
        e.stopPropagation();
        if (!menu.hidden) { close(); return; }
        menu.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        var r = button.getBoundingClientRect();
        var left = Math.min(r.left + window.scrollX, window.scrollX + document.documentElement.clientWidth - menu.offsetWidth - 8);
        menu.style.top = (r.bottom + window.scrollY + 8) + 'px';
        menu.style.left = Math.max(8, left) + 'px';
    });
    // メニューの外を押す・Esc で閉じる
    document.addEventListener('click', function (e) { if (!menu.hidden && !menu.contains(e.target)) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    window.addEventListener('resize', close);
})();
</script>
