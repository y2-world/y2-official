@extends('layouts.app')
@section('title', 'Yuki Official - My Page 設定')

@section('content')
    @php
        $settingsUser = auth('external')->user();
        // 項目：キー => [名前, アイコン]
        $settingsSections = ['profile' => ['プロフィール', 'fa-user'], 'notifications' => ['通知', 'fa-bell'], 'password' => ['パスワード変更', 'fa-lock']];
        $section = $section ?? null;
    @endphp
    <div class="database-hero database-hero--detail">
        <div class="container">
            <h1 class="database-title" style="text-align: center;">Settings</h1>
            <p class="database-subtitle" style="text-align: center; margin-top: 8px; margin-bottom: 0;">{{ $section ? $settingsSections[$section][0] : 'アカウント設定' }}</p>
        </div>
    </div>

    <div class="container database-content">
        <div class="settings-page">
            @if (!$section)
            {{-- 項目の一覧（押すとその項目のページ） --}}
            <nav class="settings-card settings-menu">
                @foreach ($settingsSections as $key => [$label, $icon])
                    <a href="{{ route('mypage.settings.section', $key) }}" class="settings-menu-item">
                        <i class="fa-solid {{ $icon }} settings-menu-icon"></i>
                        <span>{{ $label }}</span>
                        <i class="fa-solid fa-chevron-right settings-menu-arrow"></i>
                    </a>
                @endforeach
            </nav>
            @endif

            @if ($section === 'profile')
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
                    {{-- プロフィール画像：丸を押すと画像を選べる。選んだ画像はその場で丸の中に出す（保存は「保存」で） --}}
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
                    <button type="submit" class="settings-submit">保存</button>
                </form>
            </section>
            @endif

            @if ($section === 'notifications')
            {{-- 通知：このブラウザで受け取るか（My Page のベルの横のボタンと同じ）と、種類ごとの ON / OFF --}}
            <section class="settings-card">
                <h2 class="settings-card-title"><i class="fa-solid fa-bell"></i> 通知</h2>

                <div class="settings-push-row">
                    <span class="settings-push-label">このブラウザで受け取る</span>
                    <button type="button" class="settings-switch" id="settingsPush" role="switch" aria-checked="false" disabled><span></span></button>
                </div>
                <div class="settings-push-note" id="settingsPushNote" hidden></div>

                {{-- 「このブラウザで受け取る」がオフの間は、種類ごとのスイッチを薄くして押せないようにする（保存されている設定は変えない） --}}
                <form method="POST" action="{{ route('mypage.settings.notifications') }}" id="settingsPushTypes" class="is-off">
                    @csrf
                    @method('PUT')
                    <div class="settings-types">
                        @foreach (\App\Models\ExternalUser::PUSH_TYPES as $type => $label)
                            <label class="settings-type">
                                <span>{{ $label }}</span>
                                <input type="checkbox" name="on[]" value="{{ $type }}" class="settings-switch-input" @checked(!in_array($type, $settingsUser->push_off ?? [], true))>
                            </label>
                        @endforeach
                    </div>
                    <button type="submit" class="settings-submit" disabled>保存</button>
                </form>
            </section>
            @endif

            @if ($section === 'password')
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
            @endif

            <div style="text-align: center; margin-top: 8px;">
                @if ($section)
                    <a href="{{ route('mypage.settings') }}" class="back-link" style="color: #888; font-size: 0.9rem;">
                        <i class="fa-solid fa-arrow-left"></i> Back
                    </a>
                @else
                    <a href="{{ route('mypage.index') }}" class="back-link" style="color: #888; font-size: 0.9rem;">
                        <i class="fa-solid fa-arrow-left"></i> Back
                    </a>
                @endif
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

        /* 項目の一覧 */
        .settings-menu { padding: 6px 0; }
        .settings-menu-item { display: flex; align-items: center; gap: 14px; padding: 16px 24px; color: #333; text-decoration: none; font-size: 0.95rem; }
        .settings-menu-item + .settings-menu-item { border-top: 1px solid #f0f1f8; }
        .settings-menu-item:hover { background: #f8f9fe; color: #333; }
        .settings-menu-icon { width: 32px; height: 32px; border-radius: 50%; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; display: inline-flex; align-items: center; justify-content: center; font-size: 0.8rem; flex: none; }
        .settings-menu-arrow { margin-left: auto; color: #bbb; font-size: 0.8rem; }

        /* 通知：スイッチ（ボタン・チェックボックスとも同じ見た目） */
        .settings-push-row, .settings-type { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .settings-push-row { padding-bottom: 16px; margin-bottom: 8px; border-bottom: 1px solid #eef0fa; }
        .settings-push-label { font-size: 0.95rem; color: #333; }
        .settings-push-note { font-size: 0.75rem; color: #999; margin: -2px 0 10px; }
        .settings-types { margin-bottom: 16px; }
        #settingsPushTypes.is-off .settings-types, #settingsPushTypes.is-off .settings-submit { opacity: 0.4; pointer-events: none; }
        /* オフの間は、保存されている設定に関係なくスイッチもオフの見た目にする */
        #settingsPushTypes.is-off .settings-switch-input:checked { background: #dcdfee; }
        #settingsPushTypes.is-off .settings-switch-input:checked::after { transform: none; }
        .settings-type { padding: 10px 0; margin: 0; font-size: 0.9rem; color: #444; cursor: pointer; }
        .settings-type + .settings-type { border-top: 1px solid #f3f4fb; }
        .settings-switch, .settings-switch-input { flex: none; position: relative; width: 46px; height: 28px; border-radius: 999px; border: none; background: #dcdfee; transition: background 0.2s ease; cursor: pointer; padding: 0; margin: 0; }
        .settings-switch-input { appearance: none; -webkit-appearance: none; }
        .settings-switch span, .settings-switch-input::after { content: ''; position: absolute; top: 3px; left: 3px; width: 22px; height: 22px; border-radius: 50%; background: white; box-shadow: 0 1px 4px rgba(0, 0, 0, 0.2); transition: transform 0.2s ease; }
        .settings-switch[aria-checked="true"], .settings-switch-input:checked { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .settings-switch[aria-checked="true"] span, .settings-switch-input:checked::after { transform: translateX(18px); }
        .settings-switch:disabled { opacity: 0.5; cursor: default; }

        @media (max-width: 768px) {
            .settings-card { padding: 22px 18px; border-radius: 16px; }
        }
    </style>

    <script>
    // このブラウザで通知を受け取る ON / OFF（My Page のベルの横のボタンと同じ動き）
    (function () {
        var button = document.getElementById('settingsPush');
        if (!button) return;
        var note = document.getElementById('settingsPushNote');
        var types = document.getElementById('settingsPushTypes');
        var publicKey = @json(config('services.webpush.public_key'));
        var token = document.querySelector('meta[name="csrf-token"]').content;
        var isIos = /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
        var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        if (!publicKey || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            note.textContent = isIos && !standalone ? 'iPhone では、ホーム画面に追加したアイコンから起動すると受信できます。' : 'このブラウザは通知に対応していません。';
            note.hidden = false;
            return;
        }
        function keyBytes(base64) {
            var padded = (base64 + '='.repeat((4 - base64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/');
            var raw = atob(padded), out = new Uint8Array(raw.length);
            for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
            return out;
        }
        function post(url, body) {
            return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(body) })
                .then(function (res) { if (!res.ok) throw new Error(res.status); });
        }
        function show(on) {
            button.setAttribute('aria-checked', on ? 'true' : 'false');
            button.disabled = false;
            types.classList.toggle('is-off', !on);
            types.querySelector('.settings-submit').disabled = !on;
        }
        navigator.serviceWorker.register('/sw.js').then(function () { return navigator.serviceWorker.ready; }).then(function (reg) {
            reg.pushManager.getSubscription().then(function (sub) { show(!!sub && Notification.permission === 'granted'); });
            button.addEventListener('click', function () {
                button.disabled = true;
                reg.pushManager.getSubscription().then(function (sub) {
                    if (sub && Notification.permission === 'granted') {
                        return post(@json(route('mypage.push.unsubscribe')), { endpoint: sub.endpoint }).then(function () { return sub.unsubscribe(); }).then(function () { show(false); });
                    }
                    return Notification.requestPermission().then(function (permission) {
                        if (permission !== 'granted') {
                            alert('通知が許可されていません。ブラウザの設定で、このサイトの通知を許可してください。');
                            show(false);
                            return;
                        }
                        return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(publicKey) })
                            .then(function (newSub) { return post(@json(route('mypage.push.subscribe')), newSub.toJSON()); })
                            .then(function () { show(true); });
                    });
                }).catch(function () {
                    alert('通知を切り替えられませんでした。もう一度お試しください。');
                    reg.pushManager.getSubscription().then(function (sub) { show(!!sub && Notification.permission === 'granted'); });
                });
            });
        });
    })();

    (function () {
        // 選んだ画像を丸の中に出す。送る前にブラウザで縮めて圧縮し（カバー写真と同じ：長い辺 2000px・JPEG）、
        // 丸の中にも縮めたあとの画像を出す（元の大きな写真を持ったままだと、iPhone で保存後に戻ったときなどにページが落ちることがある）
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
        // ここから下はプロフィールのページだけ
        var input = document.getElementById('avatar');
        if (!input) return;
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
            // 縮めているあいだは「保存」を押せないようにする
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
    })();
    </script>
@endsection
