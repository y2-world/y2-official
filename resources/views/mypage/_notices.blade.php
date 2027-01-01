{{-- My Page 右上のベル。押すとお知らせの一覧が開く（いろいろな種類のお知らせをまとめて出す）。お知らせがあればベルに件数を付ける。
     $notices：[['type' => 種類, …種類ごとの中身], …]（MyPageNotices::for）。種類を足すときは、ここに @case を足す。
     お知らせは1件ずつ（右の × で消せる。見た印は MyPageNoticeRead）。
     venue_prefecture：都道府県が未設定の会場（地図に入らない）。都道府県を選ぶとその場で保存してその行を消す。
     海外は国の名前を入れて保存。
     comments：自分の投稿への、ほかの人のコメント。
     posts：ほかの人の新しい投稿。
     today：今日の公演（朝のブラウザの通知と同じ文）。
     live：最近登録したライブでできたこと（First Listens・Complete。MyPageNotices::liveEvents）。押すとその公演のページへ。
     ふつうのアプリと同じ：ベルを開くと件数が消える（一覧には残る）。まだ押して開いていないお知らせは背景に色を付け、押したら色を消して残す（ブラウザの通知を押して開いたときも）。
     × を押したものは一覧から消える。通知の履歴なので期限で消さず、新しい方から通知 MyPageNotices::LIMIT 件 --}}
@php $noticeCount = \App\Support\MyPageNotices::count($notices); @endphp
<div class="hub-notice" id="hubNotice">
    <button type="button" class="hub-notice-bell" id="hubNoticeToggle" aria-label="Notifications" aria-expanded="false" aria-controls="hubNoticeList">
        <i class="fa-solid fa-bell"></i>
        @if ($noticeCount)<span class="hub-notice-count" id="hubNoticeCount">{{ $noticeCount }}</span>@endif
    </button>
    <div class="hub-notice-panel" id="hubNoticeList" hidden>
    <div class="hub-notice-panel-title">Notifications
        {{-- ブラウザの通知のオン・オフ（このブラウザだけ）。iPhone はホーム画面に追加したときだけ使える --}}
        <button type="button" class="hub-notice-push" id="hubNoticePush" hidden aria-pressed="false" aria-label="ブラウザ通知"><i class="fa-solid fa-bell-slash"></i> <span>OFF</span></button>
    </div>
    <div id="hubNoticeEntries">
@include('mypage._notice_entries', ['notices' => $notices])
    </div>
    </div>
</div>
{{-- My Page を開いたときのお誘い（画面の下）。iPhone の Safari では「ホーム画面に追加」の手順、通知が使えてまだ OFF なら「通知を ON」。
     「あとで」「×」で閉じると7日は出さない。通知を許可しなかったブラウザ・ON のブラウザには出さない --}}
<div class="hub-prompt" id="hubPrompt" role="dialog" aria-labelledby="hubPromptTitle" hidden>
    <button type="button" class="hub-prompt-close" data-prompt-later aria-label="閉じる"><i class="fa-solid fa-xmark"></i></button>
    <div class="hub-prompt-head">
        <img src="/images/icon-192.png" alt="" class="hub-prompt-icon" width="44" height="44">
        <p class="hub-prompt-title" id="hubPromptTitle"></p>
    </div>
    <div class="hub-prompt-body" data-prompt="add" hidden>
        <p class="hub-prompt-text">ホーム画面に追加すると、コメントや新しい投稿を通知で受け取れます</p>
        <ol class="hub-prompt-steps">
            <li>下の <i class="fa-solid fa-arrow-up-from-bracket" aria-label="共有"></i> 共有ボタンをタップ</li>
            <li>「ホーム画面に追加」を選択</li>
            <li>ホーム画面のアイコンから起動し、再度ログイン</li>
        </ol>
        <div class="hub-prompt-actions">
            <button type="button" class="hub-prompt-btn" data-prompt-later>OK</button>
        </div>
    </div>
    <div class="hub-prompt-body" data-prompt="push" hidden>
        <p class="hub-prompt-text">コメントや新しい投稿、初めて聴いた曲などを通知で受け取れます</p>
        <div class="hub-prompt-actions">
            <button type="button" class="hub-prompt-btn" data-prompt-later>あとで</button>
            <button type="button" class="hub-prompt-btn is-primary" id="hubPromptPushOn"><i class="fa-solid fa-bell"></i> ON にする</button>
        </div>
    </div>
</div>
<style>
    .hub-notice { position: absolute; top: 4px; right: 0; z-index: 20; text-align: left; }
    .hub-notice-bell { position: relative; width: 42px; height: 42px; border-radius: 50%; border: none; background: rgba(255, 255, 255, 0.15); color: #fff; font-size: 1.15rem; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: background 0.2s ease; }
    .hub-notice-bell:hover, .hub-notice-bell[aria-expanded="true"] { background: rgba(255, 255, 255, 0.28); }
    .hub-notice-bell:focus { outline: none; }
    .hub-notice-bell:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
    .hub-notice-count { position: absolute; top: -3px; right: -5px; box-sizing: border-box; height: 20px; min-width: 20px; padding: 0 4px; border-radius: 999px; background: #e53e3e; color: #fff; font-size: 0.65rem; font-weight: 700; line-height: 16px; text-align: center; border: 2px solid #fff; }
    .hub-notice-panel { position: absolute; top: calc(100% + 8px); right: 0; width: min(360px, calc(100vw - 32px)); background: #fff; border-radius: 14px; padding: 12px 16px; box-shadow: 0 8px 24px rgba(0, 0, 0, 0.18); }
    .hub-notice-panel[hidden] { display: none; }
    .hub-notice-panel-title { font-size: 0.85rem; font-weight: 600; color: #764ba2; padding-bottom: 8px; margin-bottom: 8px; border-bottom: 1px solid #f0f0f5; }
    .hub-notice-panel-title { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .hub-notice-push { border: 1px solid #d5d8ef; border-radius: 999px; background: #fff; color: #718096; font-size: 0.72rem; padding: 2px 10px; cursor: pointer; }
    .hub-notice-push[hidden] { display: none; }
    .hub-notice-push[aria-pressed="true"] { background: #667eea; border-color: #667eea; color: #fff; }
    .hub-notice-push:focus { outline: none; }
    .hub-notice-push:focus-visible { outline: 2px solid #c3c8f6; }
    .hub-notice-empty { margin: 4px 0; font-size: 0.82rem; color: #a0aec0; }
    .hub-notice-empty[hidden] { display: none; }
    /* お知らせ1件ずつ：左にアイコン、まん中に文、右に ×。お知らせの間は線で仕切る */
    .hub-notice-entry { display: flex; align-items: flex-start; gap: 10px; padding: 10px 0; border-top: 1px solid #f0f0f5; transition: opacity 0.3s ease; }
    .hub-notice-empty + .hub-notice-entry { border-top: 0; padding-top: 2px; }
    .hub-notice-icon { flex: none; width: 30px; height: 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; }
    .hub-notice-icon.is-comment { background: #e9ecfb; color: #5a67d8; }
    .hub-notice-icon.is-post { background: #f3e8fb; color: #805ad5; }
    .hub-notice-icon.is-first { background: #e6f6ec; color: #2f855a; }
    .hub-notice-icon.is-complete { background: #fdf3d4; color: #a67c00; }
    .hub-notice-icon.is-today { background: #fde8ec; color: #c53059; }
    .hub-notice-icon.is-welcome { background: #e6f0fb; color: #2b6cb0; }
    .hub-notice-icon.is-recap { background: #fff0e0; color: #dd6b20; }
    .hub-notice-songs.is-welcome { color: #2b6cb0; }
    .hub-notice-icon.is-venue { background: #fdeaea; color: #e53e3e; }
    .hub-notice-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; color: #2d3748; text-decoration: none; overflow-wrap: anywhere; }
    a.hub-notice-main:hover { text-decoration: none; color: #2d3748; }
    a.hub-notice-main:hover .hub-notice-msg { color: #5a67d8; }
    .hub-notice-msg { font-size: 0.84rem; line-height: 1.4; }
    .hub-notice-sub { font-size: 0.8rem; color: #4a5568; }
    .hub-notice-songs { font-size: 0.76rem; color: #2f855a; line-height: 1.5; }
    .hub-notice-meta { font-size: 0.72rem; color: #a0aec0; }
    .hub-notice-venue-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .hub-notice-dismiss { flex: none; width: 24px; height: 24px; border: none; border-radius: 50%; background: none; color: #cbd5e0; font-size: 0.85rem; display: flex; align-items: center; justify-content: center; cursor: pointer; }
    .hub-notice-dismiss:hover { background: #f0f0f5; color: #718096; }
    .hub-notice-dismiss:focus { outline: none; }
    .hub-notice-dismiss:focus-visible { outline: 2px solid #c3c8f6; }
    .hub-notice-panel { max-height: min(70vh, 560px); overflow-y: auto; }
    .hub-notice-inputs { flex: none; display: inline-flex; align-items: center; gap: 6px; }
    .hub-notice-select, .hub-notice-country { font-size: 0.8rem; padding: 4px 8px; border: 1px solid #d5d8ef; border-radius: 8px; background: #fff; color: #2d3748; }
    .hub-notice-country { width: 7em; }
    /* 一番長い都道府県名の幅にならないよう、「選択」に合わせた幅にする（選ぶとすぐ保存して行が消える） */
    .hub-notice-select { width: 3.9em; padding: 4px 0; text-align: center; text-align-last: center; }
    .hub-notice-save { width: 30px; height: 30px; border-radius: 50%; border: none; background: #667eea; color: #fff; font-size: 0.8rem; }
    .hub-notice-country[hidden], .hub-notice-save[hidden] { display: none; }
    /* 新しいお知らせが来たとき：ベルを揺らし、件数をぽんと大きくし、一覧の新しい行をふわっと出す */
    /* 新しいお知らせが来たとき（気づくように長め）：ベルを3回揺らし、ベルを光らせ、件数をぽんと大きくして光の輪を3回広げる。
       一覧の新しい行は、一覧を開くまで色を付けておく（開くとゆっくり消える） */
    .hub-notice-bell.is-new i { animation: hub-notice-ring 0.8s ease 3; transform-origin: 50% 10%; }
    .hub-notice-count.is-new { animation: hub-notice-pop 0.5s ease, hub-notice-halo 0.8s ease-out 0.3s 3; }
    .hub-notice-entry.is-new { background: #f3f0ff; margin: 0 -16px; padding-left: 16px; padding-right: 16px; transition: background 1.5s ease, opacity 0.3s ease; }
    .hub-notice-entry.is-new.is-seen { background: transparent; }
    /* まだ押して開いていないお知らせは、背景に色（押したら消える。都道府県の会場は押して開くものではないので付けない） */
    .hub-notice-entry:not(.is-read):not([data-venue]) { background: #eef2ff; margin: 0 -16px; padding-left: 16px; padding-right: 16px; }
    /* 行の区切り線：色付きの行は左右にはみ出しているので、線は疑似要素で引き、どの行もパネルの内側の同じ幅にする（色付きの行の上でも見える色）。
       いちばん上の色付きの行も、上の余白をほかの行と同じにする（アイコンが色の端にくっつかないように） */
    .hub-notice-entry { position: relative; border-top: 0; }
    .hub-notice-entry::before { content: ''; position: absolute; top: 0; left: 0; right: 0; border-top: 1px solid #e2e5f0; }
    .hub-notice-entry:not(.is-read):not([data-venue])::before, .hub-notice-entry.is-new::before { left: 16px; right: 16px; }
    .hub-notice-empty + .hub-notice-entry::before { display: none; }
    .hub-notice-empty + .hub-notice-entry:not(.is-read):not([data-venue]) { padding-top: 10px; }
    /* 色付きの行がいちばん上・いちばん下に来たときは、見出しの線のすぐ下・パネルの下の端まで色を付ける（白いすき間を残さない） */
    .hub-notice-empty + .hub-notice-entry:not(.is-read):not([data-venue]) { margin-top: -8px; padding-top: 12px; }
    #hubNoticeEntries > .hub-notice-entry:last-child:not(.is-read):not([data-venue]) { margin-bottom: -12px; padding-bottom: 14px; }
    @keyframes hub-notice-ring { 0%, 100% { transform: rotate(0); } 15% { transform: rotate(22deg); } 30% { transform: rotate(-20deg); } 45% { transform: rotate(14deg); } 60% { transform: rotate(-10deg); } 75% { transform: rotate(5deg); } }
    @keyframes hub-notice-pop { 0% { transform: scale(0.3); } 55% { transform: scale(1.5); } 100% { transform: scale(1); } }
    @keyframes hub-notice-halo { 0% { box-shadow: 0 0 0 0 rgba(229, 62, 62, 0.7); } 100% { box-shadow: 0 0 0 12px rgba(229, 62, 62, 0); } }
    /* お誘い（画面の下に出す） */
    .hub-prompt { position: fixed; left: 50%; bottom: calc(16px + env(safe-area-inset-bottom)); z-index: 1050; width: min(420px, calc(100vw - 24px)); transform: translateX(-50%); background: #fff; color: #2d3748; border-radius: 18px; padding: 16px 18px; box-shadow: 0 10px 32px rgba(0, 0, 0, 0.25); text-align: left; animation: hub-prompt-up 0.4s ease; }
    .hub-prompt[hidden], .hub-prompt-body[hidden] { display: none; }
    .hub-prompt-close { position: absolute; top: 8px; right: 8px; width: 30px; height: 30px; border: none; border-radius: 50%; background: none; color: #a0aec0; font-size: 0.95rem; cursor: pointer; }
    .hub-prompt-close:hover { background: #f0f0f5; color: #718096; }
    .hub-prompt-head { display: flex; align-items: center; gap: 12px; padding-right: 28px; }
    .hub-prompt-icon { flex: none; border-radius: 10px; }
    .hub-prompt-title { margin: 0; font-size: 0.98rem; font-weight: 600; color: #4c51bf; }
    .hub-prompt-text { margin: 10px 0 0; font-size: 0.84rem; line-height: 1.6; color: #4a5568; }
    .hub-prompt-steps { margin: 10px 0 0; padding-left: 1.4em; font-size: 0.84rem; line-height: 1.8; color: #2d3748; }
    .hub-prompt-steps i { color: #3182ce; }
    .hub-prompt-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
    .hub-prompt-btn { border: 1px solid #d5d8ef; border-radius: 999px; background: #fff; color: #4a5568; font-size: 0.84rem; padding: 7px 18px; cursor: pointer; }
    .hub-prompt-btn.is-primary { background: #667eea; border-color: #667eea; color: #fff; font-weight: 600; }
    .hub-prompt-btn:disabled { opacity: 0.6; }
    @keyframes hub-prompt-up { from { opacity: 0; transform: translate(-50%, 20px); } to { opacity: 1; transform: translate(-50%, 0); } }
    @media (prefers-reduced-motion: reduce) {
        .hub-prompt { animation: none; }
    }
    @media (prefers-reduced-motion: reduce) {
        /* 動きを減らす設定のときは、揺らさずに光らせるだけ */
        .hub-notice-bell.is-new i, .hub-notice-count.is-new { animation: none; }
    }
</style>
<script>
(function () {
    var box = document.getElementById('hubNotice');
    var token = document.querySelector('meta[name="csrf-token"]').content;
    var toggle = document.getElementById('hubNoticeToggle'), list = document.getElementById('hubNoticeList'), entries = document.getElementById('hubNoticeEntries');
    function countEl() { return document.getElementById('hubNoticeCount'); }
    function setOpen(open) {
        list.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    // ベルを開いたら、今のお知らせを全部「見た」にして件数を消す（一覧には残る）
    var seenUrl = @json(route('mypage.notices.seen'));
    toggle.addEventListener('click', function () {
        setOpen(list.hidden);
        if (list.hidden) return;
        setTimeout(function () { entries.querySelectorAll('.hub-notice-entry.is-new').forEach(function (e) { e.classList.add('is-seen'); }); }, 1200);
        if (countEl()) {
            setCount(0);
            fetch(seenUrl, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token } }).catch(function () {});
        }
    });
    // 一覧の外を押す・Esc で閉じる
    document.addEventListener('click', function (e) { if (!list.hidden && !box.contains(e.target)) setOpen(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !list.hidden) { setOpen(false); toggle.focus(); } });

    // ベルの件数と、ヘッダーの My Page の件数・スマホのメニューのボタンの点を合わせる。増えたときはベルを揺らす
    function setCount(n) {
        var el = countEl(), before = el ? Number(el.textContent) : 0;
        if (n > 0) {
            if (!el) {
                el = document.createElement('span');
                el.className = 'hub-notice-count';
                el.id = 'hubNoticeCount';
                toggle.appendChild(el);
            }
            el.textContent = n;
        } else if (el) {
            el.remove();
        }
        if (n > before) ring();
        var dots = document.querySelectorAll('.mypage-notice-dot');
        if (n > 0 && !dots.length) {
            document.querySelectorAll('.navbar-toggler').forEach(function (holder) {
                var dot = document.createElement('span');
                dot.className = 'mypage-notice-dot';
                holder.appendChild(dot);
            });
        } else if (!n) {
            dots.forEach(function (dot) { dot.remove(); });
        }
        // My Page のボタンは件数
        document.querySelectorAll('.mypage-nav-button').forEach(function (holder) {
            var badge = holder.querySelector('.mypage-notice-badge');
            if (n > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'mypage-notice-badge';
                    holder.appendChild(badge);
                }
                badge.textContent = n;
                badge.setAttribute('aria-label', 'お知らせ ' + n + '件');
            } else if (badge) {
                badge.remove();
            }
        });
    }
    // ベルを揺らし、件数をぽんと大きくする（増えたとき・お知らせがある状態で My Page を開いたとき）
    function ring() {
        [toggle, countEl()].forEach(function (target) {
            if (!target) return;
            target.classList.remove('is-new');
            void target.offsetWidth;
            target.classList.add('is-new');
        });
    }
    if (countEl()) setTimeout(ring, 400);

    // お知らせを1件消す。全部無くなったら「お知らせはありません」を出す（件数は取り直す。見たものは数えていないので）
    function done(entry) {
        entry.style.opacity = '0';
        setTimeout(function () {
            entry.remove();
            if (!entries.querySelector('.hub-notice-entry')) entries.querySelector('.hub-notice-empty').hidden = false;
            refresh();
        }, 300);
    }

    // 開いたままのページで新しいお知らせを出す：ときどき（30秒ごと・ページに戻ったとき・ブラウザ通知が届いたとき）取り直す。
    // 都道府県を選んでいる途中は一覧を書き換えない
    var noticesUrl = @json(route('mypage.notices'));
    var loading = false;
    function refresh() {
        if (loading || document.hidden) return;
        loading = true;
        fetch(noticesUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
            .then(function (res) { if (!res.ok) throw new Error(res.status); return res.json(); })
            .then(function (data) {
                if (entries.contains(document.activeElement) && document.activeElement.matches('select, input')) return;
                var old = Array.prototype.map.call(entries.querySelectorAll('.hub-notice-entry'), function (e) { return e.dataset.key; });
                var oldNew = Array.prototype.map.call(entries.querySelectorAll('.hub-notice-entry.is-new:not(.is-seen)'), function (e) { return e.dataset.key; });
                entries.innerHTML = data.html;
                // 新しく来たお知らせは、ふわっと出す
                entries.querySelectorAll('.hub-notice-entry').forEach(function (e) { if (old.indexOf(e.dataset.key) === -1 || oldNew.indexOf(e.dataset.key) !== -1) e.classList.add('is-new'); });
                setCount(data.count);
            })
            .catch(function () {})
            .finally(function () { loading = false; });
    }
    setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) setTimeout(refresh, 700); });
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', function (e) { if (e.data && e.data.type === 'push') refresh(); });
        navigator.serviceWorker.startMessages();
    }

    // × ：そのお知らせを消して、見た印を付ける（一覧を取り直しても効くよう、箱にまとめて付ける）
    var dismissUrl = @json(route('mypage.notices.dismiss'));
    // お知らせを押してそのページを開いたら、そのお知らせを「読んだ」にする（一覧に残る。ページを移っても送れるよう keepalive）。
    // 背景の色は押した瞬間には消さず、ページを離れるときに消す（次のページが出るまで色が残るように。戻るで戻ったときは消えている）
    var readUrl = @json(route('mypage.notices.read'));
    var opened = [];
    window.addEventListener('pagehide', function () {
        opened.forEach(function (entry) { entry.classList.add('is-read'); });
        opened = [];
    });
    entries.addEventListener('click', function (e) {
        var link = e.target.closest('a.hub-notice-main');
        if (!link) return;
        opened.push(link.closest('.hub-notice-entry'));
        fetch(readUrl, {
            method: 'POST',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ key: link.closest('.hub-notice-entry').dataset.key })
        }).catch(function () {});
    });
    entries.addEventListener('click', function (e) {
        var button = e.target.closest('.hub-notice-dismiss');
        if (!button) return;
        e.stopPropagation();
        var entry = button.closest('.hub-notice-entry');
        fetch(dismissUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ key: entry.dataset.key })
        }).then(function (res) {
            if (!res.ok) throw new Error(res.status);
            done(entry);
        }).catch(function () { alert('削除できませんでした。もう一度お試しください。'); });
    });

    // ブラウザの通知（Web Push）のオン・オフ。使えるブラウザだけボタンを出す。
    // My Page を開いたときのお誘い：iPhone の Safari では「ホーム画面に追加」、通知が使えてまだ OFF なら「通知を ON」
    (function () {
        var button = document.getElementById('hubNoticePush');
        var prompt = document.getElementById('hubPrompt'), promptOn = document.getElementById('hubPromptPushOn');
        var publicKey = @json(config('services.webpush.public_key'));
        var supported = !!publicKey && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
        var isIos = /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
        var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        // 画面に固定して出すので、body の直下に置く（親の動きの影響を受けないように）
        document.body.appendChild(prompt);

        // お誘い：「あとで」「×」で閉じたら7日は出さない
        var LATER_KEY = 'hubPromptLater', LATER_DAYS = 7;
        function laterActive() {
            var at = 0;
            try { at = Number(localStorage.getItem(LATER_KEY)) || 0; } catch (e) {}
            return Date.now() - at < LATER_DAYS * 86400000;
        }
        function openPrompt(kind) {
            if (laterActive()) return;
            prompt.querySelector('.hub-prompt-title').textContent = kind === 'add' ? 'ホーム画面に追加して通知を受け取る' : '通知を ON にしますか？';
            prompt.querySelectorAll('.hub-prompt-body').forEach(function (b) { b.hidden = b.dataset.prompt !== kind; });
            setTimeout(function () { prompt.hidden = false; }, 1000);
        }
        function closePrompt(later) {
            prompt.hidden = true;
            if (later) { try { localStorage.setItem(LATER_KEY, String(Date.now())); } catch (e) {} }
        }
        prompt.querySelectorAll('[data-prompt-later]').forEach(function (b) { b.addEventListener('click', function () { closePrompt(true); }); });

        if (!supported) {
            // iPhone の Safari（ホーム画面から開いていない）だけ、ホーム画面に追加の手順を出す
            if (isIos && !standalone && publicKey) openPrompt('add');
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
            button.hidden = false;
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
            // オフのときは斜線の入ったベル
            button.querySelector('i').className = on ? 'fa-solid fa-bell' : 'fa-solid fa-bell-slash';
            button.querySelector('span').textContent = on ? 'ON' : 'OFF';
            button.title = on ? 'ブラウザ通知：ON' : 'ブラウザ通知：OFF';
        }
        navigator.serviceWorker.register('/sw.js').then(function () { return navigator.serviceWorker.ready; }).then(function (reg) {
            // ON：通知の許可を聞いて、このブラウザの送り先を保存する（ボタンを押したときだけ呼ぶ。ブラウザの決まりで、押さずに許可は聞けない）
            function turnOn() {
                return Notification.requestPermission().then(function (permission) {
                    if (permission !== 'granted') {
                        alert('通知が許可されていません。ブラウザの設定で、このサイトの通知を許可してください。');
                        return false;
                    }
                    return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(publicKey) })
                        .then(function (newSub) { return post(@json(route('mypage.push.subscribe')), newSub.toJSON()); })
                        .then(function () { show(true); return true; });
                });
            }
            reg.pushManager.getSubscription().then(function (sub) {
                var on = !!sub && Notification.permission === 'granted';
                show(on);
                // 前にオンにしたブラウザは、送り先を保存し直す（サーバー側で消えていても戻る）
                if (on) post(@json(route('mypage.push.subscribe')), sub.toJSON()).catch(function () {});
                // まだ聞いていない（許可も拒否もしていない）ときだけお誘いを出す
                if (!on && Notification.permission === 'default') openPrompt('push');
            });
            button.addEventListener('click', function () {
                button.disabled = true;
                reg.pushManager.getSubscription().then(function (sub) {
                    if (sub && Notification.permission === 'granted') {
                        // オフ：このブラウザの送り先を消す
                        return post(@json(route('mypage.push.unsubscribe')), { endpoint: sub.endpoint }).then(function () { return sub.unsubscribe(); }).then(function () { show(false); });
                    }
                    return turnOn().then(function (ok) { if (ok) closePrompt(false); });
                }).catch(function () {
                    alert('ブラウザ通知を切り替えられませんでした。もう一度お試しください。');
                }).finally(function () { button.disabled = false; });
            });
            promptOn.addEventListener('click', function () {
                promptOn.disabled = true;
                // 許可しなかったときも閉じる（もう聞けないので出さない）
                turnOn().then(function (ok) { closePrompt(!ok); }).catch(function () {
                    alert('通知を ON にできませんでした。もう一度お試しください。');
                }).finally(function () { promptOn.disabled = false; });
            });
        });
    })();

    // 都道府県が未設定の会場
    var venueUrl = @json(route('mypage.venue_prefecture'));
    var overseasCode = @json(\App\Models\VenuePrefecture::OVERSEAS);
    function saveVenue(row, prefecture, countryName) {
        var select = row.querySelector('select');
        // 選んだらすぐ保存して行が消えるので、先に確かめる（やめたら選ぶ前に戻す）
        var label = select.options[select.selectedIndex].text + (countryName ? '（' + countryName + '）' : '');
        if (!window.confirm('「' + row.dataset.venue + '」を' + label + 'で登録しますか？')) {
            if (!countryName) select.value = '';
            return;
        }
        select.disabled = true;
        fetch(venueUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ venue: row.dataset.venue, prefecture: prefecture, country: countryName })
        }).then(function (res) {
            if (!res.ok) throw new Error(res.status);
            done(row);
        }).catch(function () {
            select.disabled = false;
            alert('保存できませんでした。もう一度お試しください。');
        });
    }
    function saveCountry(row) {
        var country = row.querySelector('.hub-notice-country');
        if (!country.value.trim()) { country.focus(); return; }
        saveVenue(row, row.querySelector('select').value, country.value.trim());
    }
    entries.addEventListener('change', function (e) {
        var select = e.target.closest('.hub-notice-select');
        if (!select) return;
        var row = select.closest('.hub-notice-entry'), overseas = select.value === overseasCode;
        row.querySelector('.hub-notice-country').hidden = row.querySelector('.hub-notice-save').hidden = !overseas;
        if (overseas) { row.querySelector('.hub-notice-country').focus(); } else { saveVenue(row, select.value, null); }
    });
    entries.addEventListener('click', function (e) {
        var button = e.target.closest('.hub-notice-save');
        if (button) saveCountry(button.closest('.hub-notice-entry'));
    });
    entries.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.classList.contains('hub-notice-country')) saveCountry(e.target.closest('.hub-notice-entry'));
    });
})();
</script>
