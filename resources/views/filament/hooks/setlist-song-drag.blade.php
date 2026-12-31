{{-- セットリストの入力で、本編とアンコールの間（アンコールのまとまりどうしも）で曲をドラッグで移せるようにする。
     本編・各アンコールの曲の並び替え（Filament の Repeater の x-sortable）を同じグループにし、別の一覧に落としたときは
     Filament の並び替えを止めて、入力の中身を移す（MovesSetlistSongs::moveSetlistSong）。同じ一覧の中の並び替えは今までどおり --}}
<script>
(() => {
    const pathOf = (el) => ((el.getAttribute('wire:end.stop') || '').match(/mountFormComponentAction\('([^']+)'/) || [])[1] || '';
    const isSongList = (el) => /^data\.(setlist|_encore_groups\.[^.]+\.songs)$/.test(pathOf(el));
    const setup = () => document.querySelectorAll('[x-sortable]').forEach((el) => {
        if (!el.sortable || el.dataset.setlistSongDrag || !isSongList(el)) return;
        // 同じ画面の中の一覧だけ（ライブ情報の画面に2つ入っていても混ざらないように）
        const owner = el.closest('[wire\\:id]');
        if (!owner) return;
        el.dataset.setlistSongDrag = '1';
        el.sortable.option('group', 'setlist-songs-' + owner.getAttribute('wire:id'));
    });
    // 別の一覧に落としたとき：落とした行は元に戻し（描き直しで正しい位置に出る）、Filament の並び替えは送らない
    document.addEventListener('end', (event) => {
        const from = event.from, to = event.to;
        if (!from || !to || from === to || !from.dataset.setlistSongDrag || !to.dataset.setlistSongDrag) return;
        event.stopPropagation();
        const uuid = event.item.getAttribute('x-sortable-item');
        const index = event.newDraggableIndex ?? event.newIndex;
        from.insertBefore(event.item, from.children[event.oldIndex] || null);
        const owner = from.closest('[wire\\:id]');
        window.Livewire.find(owner.getAttribute('wire:id')).call('moveSetlistSong', pathOf(from), pathOf(to), uuid, index);
    }, true);
    let timer = null;
    new MutationObserver(() => { clearTimeout(timer); timer = setTimeout(setup, 50); }).observe(document.body, { childList: true, subtree: true });
    document.addEventListener('DOMContentLoaded', () => setTimeout(setup, 0));
    setTimeout(setup, 300);
})();
</script>
