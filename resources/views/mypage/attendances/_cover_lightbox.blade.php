{{-- カバー写真のポップアップ（投稿ページ・編集画面）。openCoverLightbox(写真の URL) で開く。背景か ×・Esc で閉じる --}}
<div class="cover-lightbox" id="coverLightbox" hidden role="dialog" aria-modal="true" aria-label="カバー写真">
    <button type="button" class="cover-lightbox-close" aria-label="閉じる"><i class="fa-solid fa-xmark"></i></button>
    <img src="" alt="カバー写真">
</div>
<script>
(function () {
    var box = document.getElementById('coverLightbox');
    var img = box.querySelector('img');
    var close = function () { box.hidden = true; document.body.style.overflow = ''; };
    window.openCoverLightbox = function (url) {
        if (!url) return;
        img.src = url;
        box.hidden = false;
        document.body.style.overflow = 'hidden';
    };
    box.addEventListener('click', function (e) {
        if (e.target !== img) close();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !box.hidden) close();
    });
})();
</script>
