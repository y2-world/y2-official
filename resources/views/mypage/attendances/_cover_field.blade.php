{{-- カバー写真の欄（参加記録の登録・編集で使う）。$coverUrl：今のカバー写真（無ければ null）。
     見出し（id="editHero"）があれば、選んだ写真をその場で見出しの背景にも出す --}}
@php $coverUrl = $coverUrl ?? null; @endphp
{{-- カバー写真：投稿ページの見出しの背景に出す（客席から撮った写真など）。選んだ写真はその場で下に出す --}}
<div class="mb-3">
    <label for="cover_image" class="form-label">カバー写真</label>
    {{-- 写真の右上の × で外す（保存は「更新」・「登録」で） --}}
    <div class="attendance-cover-preview" id="coverPreview" @if (!$coverUrl) hidden @endif
        @if ($coverUrl) style="background-image: url('{{ $coverUrl }}');" @endif>
        <button type="button" class="attendance-cover-remove" id="coverRemove" title="カバー写真を外す" aria-label="カバー写真を外す"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <input type="hidden" id="remove_cover_image" name="remove_cover_image" value="0">
    <input type="file" class="form-control" id="cover_image" name="cover_image" accept="image/*">
</div>
@include('mypage.attendances._cover_lightbox')
<script>
(function () {
    var input = document.getElementById('cover_image');
    var preview = document.getElementById('coverPreview');
    var hero = document.getElementById('editHero');
    var remove = document.getElementById('remove_cover_image');
    var current = @json($coverUrl);
    var show = function (url) {
        current = url;
        preview.hidden = !url;
        preview.style.backgroundImage = url ? 'url("' + url + '")' : '';
        if (!hero) return;
        hero.classList.toggle('has-cover-image', !!url);
        if (url) { hero.style.setProperty('--cover-image', 'url("' + url + '")'); } else { hero.style.removeProperty('--cover-image'); }
    };
    // 選んだ写真は、送る前にブラウザで縮めて圧縮する（長い辺 2000px・JPEG。大きな写真でも 5MB を超えないように）。
    // 縮められない形式（ブラウザが読めない画像など）は、そのまま送る
    var compress = function (file) {
        return new Promise(function (resolve) {
            var img = new Image();
            var url = URL.createObjectURL(file);
            img.onload = function () {
                var max = 2000;
                var scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
                var canvas = document.createElement('canvas');
                canvas.width = Math.round(img.naturalWidth * scale);
                canvas.height = Math.round(img.naturalHeight * scale);
                canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
                URL.revokeObjectURL(url);
                canvas.toBlob(function (blob) {
                    if (!blob || (blob.size >= file.size && scale === 1)) { resolve(file); return; }
                    resolve(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
                }, 'image/jpeg', 0.85);
            };
            img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
            img.src = url;
        });
    };
    input.addEventListener('change', function () {
        var submitButton = input.form.querySelector('button[type="submit"]');
        var file = input.files && input.files[0];
        if (!file || !file.type.startsWith('image/')) return;
        remove.value = '0';
        show(URL.createObjectURL(file));
        // 縮めているあいだは「更新」を押せないようにする
        if (submitButton) submitButton.disabled = true;
        compress(file).then(function (small) {
            if (small !== file && window.DataTransfer) {
                var dt = new DataTransfer();
                dt.items.add(small);
                input.files = dt.files;
            }
            if (submitButton) submitButton.disabled = false;
        });
    });
    // 見出しの写真・下のプレビューを押すと、今出ている写真（選び直した写真も）をポップアップで出す
    if (hero) hero.addEventListener('click', function (e) {
        if (e.target.closest('a, button, input, select, textarea, label')) return;
        openCoverLightbox(current);
    });
    preview.addEventListener('click', function () { openCoverLightbox(current); });
    // × を押したら写真なしにする（見出しとプレビューも消す。保存は「更新」で）
    document.getElementById('coverRemove').addEventListener('click', function (e) {
        e.stopPropagation();
        input.value = '';
        remove.value = '1';
        show(null);
    });
})();
</script>
