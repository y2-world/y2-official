{{-- シングル・アルバムの曲目を、マイページの参加記録の詳細のセトリ（mypage.attendances._setlist_cards）と同じカードで出す。
     公式：$tracklist（tracklist の配列）と $songs（id => DbSong）を渡す。ディスク（disc）が変わったら見出しを出し、番号を 1 からに戻す。
     マイページ：$sections（[['label' => 見出し or null, 'tracks' => [['title' => 曲名, 'url' => リンク先 or null], …]], …]）を渡す。
     曲につながっていないもの（インスト等）はリンクなしのカード --}}
@php
    if (!isset($sections)) {
        $sections = [];
        foreach ((array) $tracklist as $data) {
            // シングルはディスク名を出さない（$withDiscs = false）
            $disc = ($withDiscs ?? true) ? ($data['disc'] ?? null) : null;
            if (empty($sections) || ($disc && $disc !== end($sections)['label'])) {
                $sections[] = ['label' => $disc, 'tracks' => []];
            }
            $sections[array_key_last($sections)]['tracks'][] = [
                'title' => isset($data['id']) ? ($data['exception'] ?? ($songs[$data['id']]->title ?? '')) : ($data['exception'] ?? ''),
                'url' => isset($data['id']) ? \App\Models\DbSong::showUrl($data['id'], $data['exception'] ?? null) : null,
            ];
        }
    }
@endphp
{{-- 幅は参加記録の曲リストと同じ（.attendance-setlist-cards） --}}
<div class="attendance-setlist-cards">
@foreach ($sections as $section)
    @if ($section['label'])
        <div class="setlist-card-section-label">{{ $section['label'] }}</div>
    @endif
    <div class="setlist-card-grid">
        @foreach ($section['tracks'] as $track)
            @php $link = $track['url'] ?? null; @endphp
            @if ($link)
                <a href="{{ $link }}" class="setlist-card">
            @else
                <div class="setlist-card">
            @endif
                <span class="setlist-card-number">{{ sprintf('%02d', $loop->iteration) }}</span>
                <span class="setlist-card-title">{{ $track['title'] }}</span>
            @if ($link)
                </a>
            @else
                </div>
            @endif
        @endforeach
    </div>
@endforeach
</div>

{{-- 参加記録の詳細と同じく、カードを上から順に浮き出させる --}}
@once
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    var order = 0;
    document.querySelectorAll('.setlist-card').forEach(function (card) {
        card.style.animationDelay = Math.min(order++, 24) * 40 + 'ms';
        card.classList.add('is-rise-in');
    });
});
</script>
@endonce
