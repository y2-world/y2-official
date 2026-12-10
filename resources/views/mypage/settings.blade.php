@extends('layouts.app')
@section('title', 'Yuki Official - My Page 設定')

@section('content')
    @php $settingsUser = auth('external')->user(); @endphp
    <div class="database-hero database-hero--detail">
        <div class="container">
            <h1 class="database-title" style="text-align: center;">My Page</h1>
            <p class="database-subtitle" style="text-align: center; margin-top: 8px; margin-bottom: 0;">アカウント設定</p>
        </div>
    </div>

    <div class="container database-content">
        <div class="settings-page">
            {{-- プロフィール --}}
            <section class="settings-card">
                <h2 class="settings-card-title"><i class="fa-solid fa-user"></i> プロフィール</h2>

                @if ($errors->profile->any())
                    <div class="settings-error">
                        @foreach ($errors->profile->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('mypage.settings.profile') }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    {{-- プロフィール画像：丸を押すと画像を選べる。選んだ画像はその場で丸の中に出す（保存は「保存する」で） --}}
                    <div class="settings-avatar-wrap">
                        <label for="avatar" class="settings-avatar" aria-label="プロフィール画像を選択">
                            <img id="settingsAvatarPreview" src="{{ $settingsUser->avatar_url }}" alt="" @unless ($settingsUser->avatar_url) hidden @endunless>
                            <span id="settingsAvatarInitial" class="settings-avatar-initial" @if ($settingsUser->avatar_url) hidden @endif>{{ $settingsUser->initial }}</span>
                            <span class="settings-avatar-badge"><i class="fa-solid fa-camera"></i></span>
                        </label>
                        <input type="file" id="avatar" name="avatar" accept="image/*" class="visually-hidden">
                        <div class="settings-avatar-hint">画像を変更</div>
                    </div>

                    <div class="settings-field">
                        <label for="name">ユーザ名</label>
                        <input type="text" id="name" name="name" value="{{ old('name', $settingsUser->name) }}" maxlength="255">
                    </div>
                    <div class="settings-field">
                        <label for="bio">自己紹介</label>
                        <textarea id="bio" name="bio" rows="3" maxlength="500">{{ old('bio', $settingsUser->bio) }}</textarea>
                        <div class="settings-counter"><span id="settingsBioCount">{{ mb_strlen(old('bio', $settingsUser->bio) ?? '') }}</span> / 500</div>
                    </div>
                    <div class="settings-field">
                        <label for="email">メールアドレス</label>
                        <input type="email" id="email" name="email" value="{{ old('email', $settingsUser->email) }}" required autocomplete="email">
                    </div>
                    <button type="submit" class="settings-submit">保存する</button>
                </form>
            </section>

            {{-- パスワード変更 --}}
            <section class="settings-card">
                <h2 class="settings-card-title"><i class="fa-solid fa-lock"></i> パスワード変更</h2>

                @if ($errors->password->any())
                    <div class="settings-error">
                        @foreach ($errors->password->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('mypage.settings.password') }}">
                    @csrf
                    @method('PUT')
                    @foreach ([['current_password', '現在のパスワード', 'current-password'], ['password', '新しいパスワード（8文字以上）', 'new-password'], ['password_confirmation', '新しいパスワード（確認）', 'new-password']] as [$field, $label, $autocomplete])
                        <div class="settings-field">
                            <label for="{{ $field }}">{{ $label }}</label>
                            {{-- 目のボタンで、入力したパスワードを見る・隠す --}}
                            <div class="settings-password">
                                <input type="password" id="{{ $field }}" name="{{ $field }}" required autocomplete="{{ $autocomplete }}" @if ($field !== 'current_password') minlength="8" @endif>
                                <button type="button" class="settings-password-toggle" data-target="{{ $field }}" aria-label="パスワードを表示"><i class="fa-solid fa-eye"></i></button>
                            </div>
                        </div>
                    @endforeach
                    <button type="submit" class="settings-submit">パスワードを変更</button>
                </form>
            </section>

            <div style="text-align: center; margin-top: 8px;">
                <a href="{{ route('mypage.index') }}" class="back-link" style="color: #888; font-size: 0.9rem;">
                    <i class="fa-solid fa-arrow-left"></i> Back to My Page
                </a>
            </div>
        </div>
    </div>

    <style>
        .settings-page { max-width: 480px; margin: 0 auto; display: flex; flex-direction: column; gap: 24px; }
        .settings-card { background: white; border-radius: 20px; padding: 28px 24px; box-shadow: 0 6px 24px rgba(102, 126, 234, 0.12); border: 1px solid rgba(102, 126, 234, 0.08); }
        .settings-card-title { font-size: 1.05rem; font-weight: 500; margin: 0 0 20px; color: #333; display: flex; align-items: center; gap: 10px; }
        .settings-card-title i { width: 32px; height: 32px; border-radius: 50%; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; display: inline-flex; align-items: center; justify-content: center; font-size: 0.8rem; }
        .settings-error { background: #fff1f2; color: #be123c; border-radius: 12px; padding: 10px 14px; font-size: 0.85rem; margin-bottom: 16px; }

        .settings-avatar-wrap { display: flex; flex-direction: column; align-items: center; margin-bottom: 20px; }
        .settings-avatar { position: relative; width: 96px; height: 96px; border-radius: 50%; cursor: pointer; margin: 0; }
        .settings-avatar img, .settings-avatar-initial { width: 96px; height: 96px; border-radius: 50%; object-fit: cover; display: flex; align-items: center; justify-content: center; }
        .settings-avatar img[hidden], .settings-avatar-initial[hidden] { display: none; }
        .settings-avatar-initial { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; font-size: 2.2rem; }
        .settings-avatar-badge { position: absolute; right: 0; bottom: 0; width: 30px; height: 30px; border-radius: 50%; background: white; color: #667eea; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15); }
        .settings-avatar:hover .settings-avatar-badge { background: #667eea; color: white; }
        .settings-avatar-hint { font-size: 0.75rem; color: #999; margin-top: 8px; }

        .settings-field { margin-bottom: 16px; }
        .settings-field label { display: block; font-size: 0.8rem; color: #666; margin-bottom: 6px; }
        .settings-field input, .settings-field textarea { width: 100%; border: 1px solid #e4e7f6; background: #f8f9fe; border-radius: 12px; padding: 11px 14px; font-size: 16px; color: #333; transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease; }
        .settings-field textarea { resize: vertical; min-height: 88px; }
        .settings-field input:focus, .settings-field textarea:focus { outline: none; background: white; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.15); }
        .settings-counter { text-align: right; font-size: 0.7rem; color: #aaa; margin-top: 4px; }
        .settings-password { position: relative; }
        .settings-password input { padding-right: 44px; }
        .settings-password-toggle { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); border: none; background: none; color: #aaa; width: 34px; height: 34px; border-radius: 50%; }
        .settings-password-toggle:hover { color: #667eea; }

        .settings-submit { width: 100%; border: none; border-radius: 999px; padding: 12px; margin-top: 4px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; font-weight: 500; box-shadow: 0 6px 16px rgba(102, 126, 234, 0.3); transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .settings-submit:hover { transform: translateY(-1px); box-shadow: 0 10px 22px rgba(102, 126, 234, 0.35); }

        @media (max-width: 768px) {
            .settings-card { padding: 22px 18px; border-radius: 16px; }
        }
    </style>

    <script>
    (function () {
        // 選んだ画像を丸の中に出す。送る前にブラウザで縮めて圧縮し（カバー写真と同じ：長い辺 2000px・JPEG）、
        // 丸の中にも縮めたあとの画像を出す（元の大きな写真を持ったままだと、iPhone で保存後に戻ったときなどにページが落ちることがある）
        var input = document.getElementById('avatar');
        var preview = document.getElementById('settingsAvatarPreview');
        var initial = document.getElementById('settingsAvatarInitial');
        var submitButton = input.form.querySelector('button[type="submit"]');
        var localUrl = null;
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
                    // 元の大きな写真は、縮めたらすぐ手放す
                    URL.revokeObjectURL(url);
                    img.onload = img.onerror = null;
                    img.src = '';
                    canvas.toBlob(function (blob) {
                        canvas.width = canvas.height = 0;
                        if (!blob || (blob.size >= file.size && scale === 1)) { resolve(file); return; }
                        resolve(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
                    }, 'image/jpeg', 0.85);
                };
                img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
                img.src = url;
            });
        };
        input.addEventListener('change', function () {
            var file = input.files && input.files[0];
            if (!file || !file.type.startsWith('image/')) return;
            // 縮めているあいだは「保存する」を押せないようにする
            if (submitButton) submitButton.disabled = true;
            compress(file).then(function (small) {
                if (small !== file && window.DataTransfer) {
                    var dt = new DataTransfer();
                    dt.items.add(small);
                    input.files = dt.files;
                }
                if (localUrl) URL.revokeObjectURL(localUrl);
                localUrl = URL.createObjectURL(small);
                preview.src = localUrl;
                preview.hidden = false;
                initial.hidden = true;
                if (submitButton) submitButton.disabled = false;
            });
        });
        // ページを離れるときは、選んだ画像をメモリから手放し、ファイル欄も空にする（iPhone の Safari がブラウザバックで選んだ写真を欄に戻そうとして落ちることがあるため）。
        // ブラウザバックでそのまま復元されたときは読み込み直す
        window.addEventListener('pagehide', function () {
            if (!localUrl) return;
            input.value = '';
            preview.removeAttribute('src');
            URL.revokeObjectURL(localUrl);
        });
        window.addEventListener('pageshow', function (e) {
            if (e.persisted && localUrl) location.reload();
        });
        // 自己紹介の文字数
        var bio = document.getElementById('bio');
        var count = document.getElementById('settingsBioCount');
        bio.addEventListener('input', function () { count.textContent = bio.value.length; });
        // パスワードを見る・隠す
        document.querySelectorAll('.settings-password-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var field = document.getElementById(btn.dataset.target);
                var show = field.type === 'password';
                field.type = show ? 'text' : 'password';
                btn.querySelector('i').className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
                btn.setAttribute('aria-label', show ? 'パスワードを隠す' : 'パスワードを表示');
            });
        });
    })();
    </script>
@endsection
