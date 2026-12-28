{{-- 曲のページのタブ（Database の曲のページと Yuki's Setlists の曲のページで共通）。ボタンと、押したときの切り替え。
     $songTabs：[['key' => タブの名前, 'target' => 中身の要素の id, 'label' => 見出し, 'query' => URL の ?tab= の値（null ならクエリを外す＝最初のタブ）,
                  'number' => このタブで出す #（曲番）の要素のクラス, 'nav' => このタブで出す Previous/Next の要素のクラス,
                  'keepTab' => true なら、その Previous/Next のリンクにもこのタブの ?tab= を付ける（同じ Previous/Next を使うタブどうしで、移った先も同じタブで開くため）,
                  'filters' => false なら表記・DOUBLE ENCORE の絞り込み（.song-list-filters）を隠す,
                  'doubleEncore' => false なら「DOUBLE ENCOREを除く」だけ隠す（参加記録が無いタブ）], ...]
     $openTab：開いているタブの key。中身・#・Previous/Next の最初の表示は、ページの側で開いているタブに合わせておく --}}
{{-- 大きさ・位置はライブのページのタブ（mypage.attendances._live_tabs）と同じ：文字 0.8rem・余白 上下6px 左右16px、真ん中、紫の帯から 27px 下、下も 27px --}}
<div class="song-performance-tabs song-tabs-bar" data-song-tabs='@json($songTabs)' style="display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin-top: 12px; margin-bottom: 27px;">
    @foreach ($songTabs as $tab)
        <button type="button" class="song-performance-tab-btn @if($openTab === $tab['key']) is-active @endif" data-tab-key="{{ $tab['key'] }}" data-tab-target="{{ $tab['target'] }}"
            style="padding: 6px 16px; border-radius: 20px; font-size: 0.8rem; font-weight: 500; cursor: pointer; {{ $openTab === $tab['key'] ? 'border: none; background: #667eea; color: white;' : 'border: 1px solid #667eea; background: white; color: #667eea;' }}">
            {{ $tab['label'] }}
        </button>
    @endforeach
</div>
@once
<style>
/* スマホでは、タブを1行に収める（文字と余白を小さくし、折り返さない。名前が長くて入りきらないときだけ横にスクロール） */
@media (max-width: 768px) {
    .song-tabs-bar {
        flex-wrap: nowrap !important;
        gap: 6px !important;
        justify-content: safe center;
        overflow-x: auto;
        scrollbar-width: none;
        /* 横スクロールの段ははみ出しを切り取るので、ボタンの上下の枠線が切れないよう上下に 2px あける（そのぶん外の余白を減らし、位置は同じ。Stats のタブと同じ） */
        padding: 2px 0;
        margin-top: 10px !important;
        margin-bottom: 25px !important;
    }
    .song-tabs-bar::-webkit-scrollbar { display: none; }
    /* 大きさは PC と同じ（ライブのページのタブと同じ） */
    .song-tabs-bar .song-performance-tab-btn {
        flex: 0 0 auto;
        white-space: nowrap;
    }
}
</style>
<script>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('.song-performance-tab-btn');
    var bar = btn && btn.closest('[data-song-tabs]');
    if (!bar) return;
    var tabs = JSON.parse(bar.dataset.songTabs);
    var tab = tabs.find(function (t) { return t.key === btn.dataset.tabKey; });

    bar.querySelectorAll('.song-performance-tab-btn').forEach(function (b) {
        var active = b === btn;
        b.classList.toggle('is-active', active);
        b.style.background = active ? '#667eea' : 'white';
        b.style.color = active ? 'white' : '#667eea';
        b.style.border = active ? 'none' : '1px solid #667eea';
    });
    // 中身・#（曲番）・Previous/Next は、ほかのタブのものを隠してから、このタブのものを出す（同じものを使うタブもある）
    var show = function (selector, display) {
        if (selector) document.querySelectorAll(selector).forEach(function (el) { el.style.display = display; });
    };
    tabs.forEach(function (t) {
        show('#' + t.target, 'none');
        show(t.number && '.' + t.number, 'none');
        show(t.nav && '.' + t.nav, 'none');
    });
    show('#' + tab.target, 'block');
    show(tab.number && '.' + tab.number, '');
    show(tab.nav && '.' + tab.nav, 'flex');
    show('.song-list-filters', tab.filters === false ? 'none' : '');
    show('.double-encore-toggle', tab.doubleEncore === false ? 'none' : 'flex');

    var withTab = function (href) {
        var url = new URL(href, window.location.href);
        tab.query ? url.searchParams.set('tab', tab.query) : url.searchParams.delete('tab');
        return url;
    };
    if (tab.keepTab && tab.nav) {
        document.querySelectorAll('.' + tab.nav + ' a[rel]').forEach(function (link) { link.href = withTab(link.href).toString(); });
    }
    // 開いたタブは URL に残す（更新しても、Previous/Next で移っても同じタブで開く）
    history.replaceState(null, '', withTab(window.location.href));
});
</script>
@endonce
