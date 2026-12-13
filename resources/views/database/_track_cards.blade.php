{{-- シングル・アルバムの曲目を、マイページの参加記録の詳細のセトリ（mypage.attendances._setlist_cards）と同じカードで出す。
     渡すもの：$tracklist（tracklist の配列）、$songs（id => DbSong）。
     ディスク（disc）が変わったら見出しを出し、番号を 1 からに戻す。曲につながっていないもの（インスト等）はリンクなしのカード --}}
@php
    $sections = [];
    foreach ((array) $tracklist as $data) {
        $disc = $data['disc'] ?? null;
        if (empty($sections) || ($disc && $disc !== end($sections)['label'])) {
            $sections[] = ['label' => $disc, 'items' => []];
        }
        $sections[array_key_last($sections)]['items'][] = $data;
    }
@endphp
@foreach ($sections as $section)
    @if ($section['label'])
        <div class="setlist-card-section-label">{{ $section['label'] }}</div>
    @endif
    <div class="setlist-card-grid">
        @foreach ($section['items'] as $data)
            @php
                $link = isset($data['id']) ? \App\Models\DbSong::showUrl($data['id'], $data['exception'] ?? null) : null;
                $title = isset($data['id']) ? ($data['exception'] ?? ($songs[$data['id']]->title ?? '')) : ($data['exception'] ?? '');
            @endphp
            @if ($link)
                <a href="{{ $link }}" class="setlist-card">
            @else
                <div class="setlist-card">
            @endif
                <span class="setlist-card-number">{{ sprintf('%02d', $loop->iteration) }}</span>
                <span class="setlist-card-title">{{ $title }}</span>
            @if ($link)
                </a>
            @else
                </div>
            @endif
        @endforeach
    </div>
@endforeach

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
