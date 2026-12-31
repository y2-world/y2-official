{{-- 福山雅治の楽曲一覧の弾き語り列。DOUBLE ENCORE（弾き語り）で演奏した公演はギター、
     同じ公演で通常（本編・1つ目のアンコール）でも演奏していればギターとマイクを横に並べて出す（songs._hikigatari_icons）。
     col-icon は見出しの列と同じ余白にするため（スマホ幅では列が狭く、余白が大きいとアイコンが右へはみ出して見出しとずれる） --}}
<td class="mobile col-icon" style="width: 1%; text-align: center; white-space: nowrap;">
    @if ($hikigatari)
        @include('songs._hikigatari_icons', ['normal' => $normal])
    @endif
</td>
