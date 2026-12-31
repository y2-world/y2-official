{{-- 弾き語り（DOUBLE ENCORE）の印。ギター、$normal（通常＝本編・1つ目のアンコールでも演奏）ならその横にマイク。
     曲の一覧の弾き語りの列（songs._hikigatari_cell）と、ライブのページの Analyze・Timeline の曲名の後で使う。
     マイクは斜めのハンドマイクで、Font Awesome（無料版）に無いのでSVGで描く --}}
<span style="display: inline-flex; align-items: center; gap: 5px; white-space: nowrap;">
    <i class="fa-solid fa-guitar" title="弾き語り（DOUBLE ENCORE）" style="color: #764ba2;"></i>
    @if (!empty($normal))
        <svg viewBox="0 0 16 16" width="1em" height="1em" fill="#764ba2" style="flex-shrink: 0;" role="img" aria-label="通常">
            <title>通常</title>
            {{-- マイクのヘッド（右上） --}}
            <circle cx="10.5" cy="5.5" r="4.3" />
            {{-- 持ち手（左下へ斜め） --}}
            <path d="M6.5 7.3 L8.7 9.5 L3.2 14.6 A1.05 1.05 0 0 1 1.4 12.8 Z" />
        </svg>
    @endif
</span>
