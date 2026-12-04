{{-- 前の画面へ戻る（参加記録の編集画面の Back と同じ見た目）。ブラウザの履歴が無いときは前のページの URL へ --}}
<div style="text-align: center; margin-top: 1.5rem;">
    <a href="{{ url()->previous() }}" onclick="if (history.length > 1) { history.back(); return false; }" style="color: #888; font-size: 0.9rem;">
        <i class="fa-solid fa-arrow-left"></i> Back
    </a>
</div>
