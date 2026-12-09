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
    // Previous / Next で移っても同じアーティストで開くよう、前後のリンクと URL に選んだアーティストを付ける（?artist=）
    function keepArtist(artistId) {
        document.querySelectorAll('a[rel="prev"], a[rel="next"]').forEach(function (link) {
            var href = new URL(link.href, window.location.href);
            href.searchParams.set('artist', artistId);
            link.href = href.toString();
        });
    }
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.live-artist-tab-btn');
        if (!btn) return;
        var artistId = btn.getAttribute('data-artist');
        document.querySelectorAll('[data-live-tab-panel]').forEach(function (root) { openArtist(root, artistId); });
        keepArtist(artistId);
        var url = new URL(window.location.href);
        url.searchParams.set('artist', artistId);
        history.replaceState(history.state, '', url);
        // 隠れていた中身を測り直す処理（見出しの折りたたみなど）に知らせる
        document.dispatchEvent(new CustomEvent('live-tab-opened', { detail: 'artist' }));
    });
    // 前のページで選んでいたアーティスト（?artist=）、なければアーティストのページから来たときのそのアーティスト（from=artist-{ID}）で開く。
    // そのアーティストが出ていない公演は最初のアーティストのまま（次の公演へは引き継ぐ）
    document.addEventListener('DOMContentLoaded', function () {
        var params = new URLSearchParams(window.location.search);
        var fromArtist = (params.get('from') || '').match(/^artist-(\d+)$/);
        var artistId = (params.get('artist') || '').replace(/[^0-9]/g, '') || (fromArtist ? fromArtist[1] : '');
        if (!artistId) return;
        document.querySelectorAll('[data-live-tab-panel]').forEach(function (root) { openArtist(root, artistId); });
        if (params.get('artist')) keepArtist(artistId);
    });
})();
</script>
@endonce
