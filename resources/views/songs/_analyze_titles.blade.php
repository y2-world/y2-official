{{-- 曲のページの Analyze の表記のタブ（別曲として扱う表記がある曲：All / 曲名 / 表記）。Database の曲のページと Yuki's Setlists の曲のページで共通。
     必要な変数: $analyzeTitles（[['label', 'songStats', 'songListens'], ...]。先頭は All）、$initialTitle（?title= の表記）、$listensLabel --}}
{{-- 別曲として扱う表記がある曲：All（まとめた数字）／曲名／表記のタブ。見た目は表記の絞り込み（songs._title_filter）と同じ。Stamp は表記ごとのスタンプ（All は表記ごとに、はんことリストの組を並べる） --}}
@php $analyzeTitleKeys = collect($analyzeTitles)->map(fn ($t, $i) => $i === 0 ? null : \App\Support\PerformanceTitles::normalize($t['label']))->values()->all(); @endphp
@php $analyzeOpen = $initialTitle === null ? 0 : (collect($analyzeTitles)->keys()->first(fn ($i) => $i > 0 && \App\Support\PerformanceTitles::normalize($analyzeTitles[$i]['label']) === \App\Support\PerformanceTitles::normalize($initialTitle)) ?? 0); @endphp
<div class="song-performance-tabs" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; margin: -16px 0 14px;">
    @foreach ($analyzeTitles as $i => $analyzeTitle)
        <button type="button" class="song-analyze-title-btn" data-analyze-title="{{ $i }}"
            style="padding: 5px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 500; cursor: pointer; {{ $i === $analyzeOpen ? 'border: none; background: #764ba2; color: white;' : 'border: 1px solid #764ba2; background: white; color: #764ba2;' }}">
            {{ $analyzeTitle['label'] }}
        </button>
    @endforeach
</div>
@foreach ($analyzeTitles as $i => $analyzeTitle)
    <div data-analyze-title-panel="{{ $i }}" style="display: {{ $i === $analyzeOpen ? 'block' : 'none' }};">
        @include('db_songs._analyze', ['songStats' => $analyzeTitle['songStats'], 'songListens' => $analyzeTitle['songListens'], 'listensLabel' => $listensLabel, 'analyzeInTitles' => true, 'songStamp' => $analyzeTitle['songStamp'] ?? null, 'songStampGroups' => $analyzeTitle['songStampGroups'] ?? null, 'songStampLists' => $analyzeTitle['songStampLists'] ?? []])
    </div>
@endforeach
<script>
    (function () {
        // 選んだ表記はほかのタブ（Live Performances など）の表記の絞り込みと同じにする（URL の ?title= も）
        var titles = @json($analyzeTitleKeys);
        function show(index) {
            document.querySelectorAll('.song-analyze-title-btn').forEach(function (b) {
                var active = Number(b.dataset.analyzeTitle) === index;
                b.style.background = active ? '#764ba2' : 'white';
                b.style.color = active ? 'white' : '#764ba2';
                b.style.border = active ? 'none' : '1px solid #764ba2';
            });
            document.querySelectorAll('[data-analyze-title-panel]').forEach(function (panel) {
                panel.style.display = Number(panel.dataset.analyzeTitlePanel) === index ? 'block' : 'none';
            });
        }
        document.querySelectorAll('.song-analyze-title-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var index = Number(btn.dataset.analyzeTitle);
                show(index);
                if (document.querySelector('.song-title-filter-btn')) {
                    document.dispatchEvent(new CustomEvent('song-title-pick', { detail: titles[index] }));
                } else {
                    var url = new URL(window.location.href);
                    if (titles[index]) { url.searchParams.set('title', titles[index]); } else { url.searchParams.delete('title'); }
                    history.replaceState(null, '', url);
                }
            });
        });
        // ほかのタブで表記を選んだとき：同じ表記のタブ（無ければ All）
        document.addEventListener('song-title-change', function (e) {
            var index = titles.indexOf(e.detail || null);
            show(index === -1 ? 0 : index);
        });
    })();
</script>
