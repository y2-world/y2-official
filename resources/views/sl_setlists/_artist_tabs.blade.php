{{-- フェスの Analyze / Timeline：アーティストごとのタブ（上の Setlists / Analyze / Timeline のタブと同じ形）。フェスは1組でも出す（フェスでないライブは出さない）。
     選んだアーティストは Analyze と Timeline で共通（片方に無いアーティストなら、その方は最初のアーティストのまま） --}}
@if ($setlists->fes ? $artistTabs->isNotEmpty() : $artistTabs->count() > 1)
    <div class="live-artist-tabs" style="display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin-top: -15px; margin-bottom: 20px;">
        @foreach ($artistTabs as $artistStats)
            <button type="button" class="live-artist-tab-btn" data-artist="{{ $artistStats['artist']->id }}"
                style="padding: 6px 16px; border-radius: 20px; font-size: 0.8rem; font-weight: 500; cursor: pointer; {{ $loop->first ? 'border: none; background: #764ba2; color: white;' : 'border: 1px solid #764ba2; background: white; color: #764ba2;' }}">{{ $artistStats['artist']->name }}</button>
        @endforeach
    </div>
@endif
@once
<style>[data-artist-panel][hidden] { display: none !important; }</style>
<script>
(function () {
    function openArtist(panelRoot, artistId) {
        var btns = panelRoot.querySelectorAll('.live-artist-tab-btn');
        var target = panelRoot.querySelector('.live-artist-tab-btn[data-artist="' + artistId + '"]');
        if (!target) return;
        btns.forEach(function (other) {
            var active = other === target;
            other.style.border = active ? 'none' : '1px solid #764ba2';
            other.style.background = active ? '#764ba2' : 'white';
            other.style.color = active ? 'white' : '#764ba2';
        });
        panelRoot.querySelectorAll('[data-artist-panel]').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-artist-panel') !== artistId;
        });
    }
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.live-artist-tab-btn');
        if (!btn) return;
        var artistId = btn.getAttribute('data-artist');
        document.querySelectorAll('[data-live-tab-panel]').forEach(function (root) { openArtist(root, artistId); });
        // 隠れていた中身を測り直す処理（見出しの折りたたみなど）に知らせる
        document.dispatchEvent(new CustomEvent('live-tab-opened', { detail: 'artist' }));
    });
})();
</script>
@endonce
