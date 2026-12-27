<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Yuki Official')</title>

    @php
        $ogTitle = trim($__env->yieldContent('og_title')) ?: (trim($__env->yieldContent('title')) ?: 'Yuki Official');
        $ogDescription = trim($__env->yieldContent('og_description')) ?: 'Yuki Yoshida Official Website - News, Tours, Discography, and Setlists';
        $ogImage = trim($__env->yieldContent('og_image')) ?: asset('/images/top_image.jpg');
        $ogType = trim($__env->yieldContent('og_type')) ?: 'website';
    @endphp

    <!-- OGP Meta Tags -->
    <meta property="og:title" content="{!! str_replace('&#039;', "'", $ogTitle) !!}">
    <meta property="og:description" content="{!! str_replace('&#039;', "'", $ogDescription) !!}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:site_name" content="Yuki Official">

    <!-- Twitter Card Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    {{-- タイトル・説明は yieldContent でもうエスケープ済みなので、og: と同じくそのまま出す（{{ }} だと二重にエスケープされ「&#039;」が文字のまま出る） --}}
    <meta name="twitter:title" content="{!! str_replace('&#039;', "'", $ogTitle) !!}">
    <meta name="twitter:description" content="{!! str_replace('&#039;', "'", $ogDescription) !!}">
    <meta name="twitter:image" content="{{ $ogImage }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Zen+Old+Mincho:wght@400;900&display=swap" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0-beta1/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-giJF6kkoqNQ00vy+HMDP7azOuL0xtbfIcaT9wjKHr8RbDVddVHyTfAAsrekwKmP1" crossorigin="anonymous">
    {{-- アイコン：Font Awesome Free 7.3.1（cdnjs）。キット（kit.fontawesome.com）が 403 で読めなくなったため（2026-12-26） --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css" integrity="sha512-QeR2VH+lsBE5LSAe1Q5EnTBbe7XTBubt8dG93Y7gidSgdMCr8nVqKcfKAMyN96SV8KDbZVTDXChatu5G2KQGzg==" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="{{ asset('/css/main.css?time=' . filemtime(public_path('css/main.css'))) }}">

    @livewireStyles
    {{-- ホーム画面に追加（アプリのように開く）と、ブラウザの通知（Web Push）を受け取る service worker --}}
    <link rel="manifest" href="/manifest.json">
    <link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Yuki Official">
    <meta name="theme-color" content="#667eea">
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
        }
    </script>
</head>
<body>
<div class="container">
    <div class="nav">
        <nav class="navbar navbar-expand-lg navbar-light bg-light fixed-top">
            <a class="navbar-brand" href="{{ url('/') }}">Yuki Official
                <span class="logo">Yuki Yoshida Official Website</span></a>
            @if (auth('external')->check() && request()->query('notice'))
                {{-- ブラウザの通知を押して開いた（?notice=お知らせの key）：そのお知らせを「読んだ」にして、アドレスから ?notice= を外す --}}
                <script>
                (function () {
                    var url = new URL(location.href), key = url.searchParams.get('notice');
                    fetch(@json(route('mypage.notices.read')), { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ key: key }) }).catch(function () {});
                    url.searchParams.delete('notice');
                    history.replaceState(history.state, '', url.pathname + url.search + url.hash);
                })();
                </script>
            @endif
            @auth('external')
                {{-- お知らせ（MyPageNotices）の件数は My Page のボタンに、管理画面のダッシュボードの通知（都道府県が未設定の会場など）は「Admin」に、
                     スマホはメニューのボタンに点も付ける。計算が重いことがあるので、ページを出してから読み込む（2026-12-27） --}}
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        fetch(@json(route('mypage.notices.count')), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                            .then(function (r) { return r.ok ? r.json() : null; })
                            .then(function (data) {
                                if (!data) return;
                                var badge = function (holder, n, label) {
                                    if (!n || holder.querySelector('.mypage-notice-badge')) return;
                                    var el = document.createElement('span');
                                    el.className = 'mypage-notice-badge';
                                    el.textContent = n;
                                    el.setAttribute('aria-label', label + ' ' + n + '件');
                                    holder.appendChild(el);
                                };
                                document.querySelectorAll('.mypage-nav-button').forEach(function (h) { badge(h, data.mypage, 'お知らせ'); });
                                document.querySelectorAll('.admin-nav-link').forEach(function (h) { badge(h, data.admin, '通知'); });
                                if (data.mypage || data.admin) {
                                    document.querySelectorAll('.navbar-toggler').forEach(function (h) {
                                        if (h.querySelector('.mypage-notice-dot')) return;
                                        var dot = document.createElement('span');
                                        dot.className = 'mypage-notice-dot';
                                        h.appendChild(dot);
                                    });
                                }
                            })
                            .catch(function () {});
                    });
                </script>
            @endauth
            <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#navbarSupportedContent"
                aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
                <div class="navbar-toggler-icon"></div>
            </button>
            <div class="sns-nav">
                {{-- <a href="https://www.facebook.com/yuki92496?locale=ja_JP" target="_blank"><i class="fab fa-facebook"></i></a>
            <a href="https://twitter.com/y2_engineer" target="_blank"> <i class="fab fa-twitter"></i></a>
            <a href="https://www.instagram.com/y2_world/" target="_blank"><i class="fab fa-instagram"> </i></a>
            <a href="https://github.com/y2-world" target="_blank"> <i class="fab fa-github"> </i></a> --}}
                <a href="https://music.apple.com/jp/artist/yuki-yoshida/1448865361?itsct=music_box_badge&itscg=30200&ct=artists_yuki_yoshida&app=music&ls=1"
                    target="_blank"><i class="fab fa-apple fa-xl"></i></a>
                <a href="https://open.spotify.com/artist/5x6TjqB9xXXjY4Xn5y2oJm" target="_blank"><i
                        class="fab fa-spotify fa-xl"> </i></a>
                <a href="https://www.youtube.com/user/yuki92496" target="_blank"><i
                        class="fab fa-youtube fa-xl"></i></a>
                <a href="https://open.spotify.com/show/5uQQnvpk9DSuY4rBwptQkZ" target="_blank"><i
                        class="fas fa-podcast fa-xl"></i></a>
                {{-- <a href="https://podcasts.apple.com/us/podcast/y2-radio/id1555086566?uo=4" target="_blank"><i class="fas fa-podcast"></i></a> --}}
            </div>
            <div class="collapse navbar-collapse justify-content-end" id="navbarSupportedContent">
                <ul class="navbar-nav">
                    {{-- <li class="nav-item active">
                    <a class="nav-link" href="{{ url('/') }}">Home</a>
                </li> --}}
                    <li class="nav-item">
                        <a class="nav-link" href="{{ url('/#news') }}">News</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ url('/#music') }}">Music</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ url('/#profile') }}">Profile</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ url('/#radio') }}">Radio</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ url('/setlists') }}">Setlists</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ url('/database') }}">Database</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ url('https://ameblo.jp/y2-world') }}"
                            target="_blank">Blog</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link admin-nav-link" href="{{ url('/admin') }}" target="_blank"><span>Admin</span></a>
                    </li>
                    {{-- <li class="nav-item">
                        <a class="nav-link" href="{{ url('/filament') }}" target="_blank">Admin</a>
                    </li> --}}
                    <li class="nav-item">
                        @auth('external')
                            {{-- お知らせ（MyPageNotices）があれば、右上に件数を付ける（ページを出してから読み込む。上の script） --}}
                            <a class="btn btn-outline-dark mypage-nav-button" href="{{ route('mypage.index') }}">My Page</a>
                        @else
                            <a class="btn btn-outline-dark mypage-nav-button" href="{{ route('mypage.login') }}">Login</a>
                        @endauth
                    </li>
                    <li class="nav-item">
                        <div class="mb-sns-nav">
                            <a href="https://music.apple.com/jp/artist/yuki-yoshida/1448865361?itsct=music_box_badge&itscg=30200&ct=artists_yuki_yoshida&app=music&ls=1"
                                target="_blank"><i class="fab fa-apple fa-2x"></i></a>
                            <a href="https://open.spotify.com/artist/5x6TjqB9xXXjY4Xn5y2oJm" target="_blank"><i
                                    class="fab fa-spotify fa-2x"> </i></a>
                            <a href="https://www.youtube.com/user/yuki92496" target="_blank"><i
                                    class="fab fa-youtube fa-2x"></i></a>
                            <a href="https://open.spotify.com/show/5uQQnvpk9DSuY4rBwptQkZ" target="_blank"><i
                                    class="fas fa-podcast fa-2x"></i></a>
                        </div>
                    </li>
                </ul>
            </div>
        </nav>
        <script src="https://code.jquery.com/jquery-3.3.1.slim.min.js"
            integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossorigin="anonymous">
        </script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.14.3/umd/popper.min.js"
            integrity="sha384-ZMP7rVo3mIykV+2+9J3UJ46jBk0WLaUAdn689aCwoqbBJiSnjAK/l8WvCWPIPm49" crossorigin="anonymous">
        </script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"
            integrity="sha384-MrcW6ZMFYlzcLA8Nl+NtUVF0sA7MsXsP1UyJoMp4YLEuNSfAP+JcXn/tWtIaxVXM" crossorigin="anonymous">
        </script>
    </div>
</div>
<div class="header_space"></div>
@yield('content')

<script>
// どのページからでも呼べるトースト表示関数。Ajax操作の完了後などに使う。
function showAppToast(message) {
    var toast = document.createElement('div');
    toast.className = 'app-toast';
    toast.innerHTML = '<i class="fa-solid fa-circle-check"></i><span></span>';
    toast.querySelector('span').textContent = message;
    document.body.appendChild(toast);

    requestAnimationFrame(function () {
        toast.classList.add('show');
    });
    setTimeout(function () {
        toast.classList.remove('show');
        setTimeout(function () { toast.remove(); }, 300);
    }, 3000);
}

@if (session('success'))
    document.addEventListener('DOMContentLoaded', function () {
        showAppToast(@json(session('success')));
    });
@endif

// Timelineの星評価編集・コメント投稿/削除。timeline/index.blade.phpとattendances/show.blade.phpで
// 同じ「.timeline-card」構造を共有し、この初期化関数から呼び出す。
// 一覧画面ではカード自体が個別ページへのリンク（<a>）になっているため、
// 星評価やユーザー名などカード内のクリック可能要素は stopPropagation でリンク遷移を防ぐ。
// コメント投稿フォームは個別ページ（attendances/show.blade.php）にしか無いため、
// 要素が無ければその部分の初期化はスキップする。
function initTimelineCard(card) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    const starsDisplay = card.querySelector('.timeline-stars-display');
    const ratingEl = card.querySelector('.timeline-rating');

    // カード自体がリンク（<a>）の一覧画面で、ユーザー名・アーティスト名だけ別ページに
    // 飛ばしたい箇所（data-nav-url）。バブリングでカード本体のリンクへ遷移してしまわないよう
    // ここでpreventDefault/stopPropagationしてから明示的に遷移する。
    card.querySelectorAll('[data-nav-url]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            window.location.href = el.dataset.navUrl;
        });
    });

    function renderStars(container, rating) {
        container.querySelectorAll('i').forEach(function (star, index) {
            star.classList.toggle('is-filled', index < rating);
        });
    }

    // 星評価（投稿者本人のみ編集可）：is-editableな星をクリックすると即座にその評価で保存する
    if (starsDisplay.classList.contains('is-editable')) {
        const updateUrl = ratingEl.dataset.updateUrl;
        const stars = starsDisplay.querySelectorAll('i');

        stars.forEach(function (star, index) {
            star.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const newRating = index + 1;
                renderStars(starsDisplay, newRating);
                starsDisplay.dataset.rating = newRating;

                fetch(updateUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ rating: newRating }),
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        showAppToast(data.message);
                    });
            });
        });
    }

    const commentForm = card.querySelector('.timeline-comment-form');
    const commentFormInput = card.querySelector('.timeline-comment-form-input');
    const commentsContainer = card.querySelector('.timeline-comments');
    const commentCount = card.querySelector('.timeline-card-comment-count');
    let noCommentsMessage = card.querySelector('.timeline-no-comments');

    function updateCommentCount(delta) {
        // 参加記録のページの「Comments (3)」のタブの件数も合わせる
        const tabCount = document.querySelector('.live-tab-count');
        if (tabCount) {
            tabCount.textContent = (parseInt(tabCount.textContent, 10) || 0) + delta;
        }
        if (!commentCount) return;
        const current = parseInt(commentCount.textContent.trim(), 10) || 0;
        commentCount.innerHTML = '<i class="fa-regular fa-comment"></i> ' + (current + delta);
    }

    function setupCommentDelete(btn) {
        if (!btn.dataset.deleteUrl) return;
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (!confirm('このコメントを削除しますか？')) return;
            fetch(btn.dataset.deleteUrl, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    btn.closest('.timeline-comment-item').remove();
                    updateCommentCount(-1);
                    showAppToast(data.message);
                });
        });
    }

    function setupCommentEdit(btn) {
        if (!btn.dataset.updateUrl) return;
        const item = btn.closest('.timeline-comment-item');
        const bodyDisplay = item.querySelector('.timeline-comment-body');
        const bodyInput = item.querySelector('.timeline-comment-body-input');
        const penIcon = btn.querySelector('.fa-pen');
        // 編集中は、鉛筆の印の代わりに入力欄の下の「更新」ボタンになる（item の is-editing）
        const checkIcon = btn.querySelector('.timeline-comment-edit-save');
        let isEditing = false;
        // 編集中だけ、入力欄の下に「キャンセル」「更新」を横に並べる（btn をこの中へ移し、終わったら元の場所へ戻す）
        const btnHome = btn.nextSibling;
        const actions = document.createElement('div');
        actions.className = 'timeline-comment-edit-actions';
        const cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'timeline-comment-edit-cancel';
        cancelBtn.textContent = 'キャンセル';
        actions.appendChild(cancelBtn);

        const endEdit = function () {
            isEditing = false;
            bodyInput.hidden = true;
            bodyDisplay.hidden = false;
            penIcon.hidden = false;
            checkIcon.hidden = true;
            item.classList.remove('is-editing');
            item.insertBefore(btn, btnHome);
            actions.remove();
        };

        const resizeBodyInput = function () {
            bodyInput.style.height = 'auto';
            bodyInput.style.height = bodyInput.scrollHeight + 'px';
        };

        const startEdit = function () {
            isEditing = true;
            bodyDisplay.hidden = true;
            bodyInput.hidden = false;
            resizeBodyInput();
            bodyInput.focus();
            bodyInput.setSelectionRange(bodyInput.value.length, bodyInput.value.length);
            penIcon.hidden = true;
            checkIcon.hidden = false;
            item.classList.add('is-editing');
            bodyInput.after(actions);
            actions.appendChild(btn);
        };

        // キャンセル：書きかけを捨てて、保存してある本文に戻す
        cancelBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            bodyInput.value = bodyDisplay.textContent;
            endEdit();
        });

        const commitEdit = function () {
            const newBody = bodyInput.value.trim();
            if (!newBody) return;

            fetch(btn.dataset.updateUrl, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ body: newBody }),
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    bodyDisplay.textContent = data.body;
                    bodyInput.value = data.body;
                    endEdit();
                    showAppToast(data.message);
                });
        };

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (isEditing) {
                commitEdit();
            } else {
                startEdit();
            }
        });
        bodyInput.addEventListener('click', function (e) { e.stopPropagation(); });
        bodyInput.addEventListener('input', resizeBodyInput);
        // Enter は改行（コメントは何行でも書ける）。保存は「更新」ボタンか、⌘（Ctrl）＋ Enter
        bodyInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && (e.metaKey || e.ctrlKey) && !e.isComposing) { e.preventDefault(); commitEdit(); }
        });
    }

    if (commentForm) {
        commentForm.addEventListener('click', function (e) { e.stopPropagation(); });

        function autoResizeCommentInput() {
            commentFormInput.style.height = 'auto';
            commentFormInput.style.height = commentFormInput.scrollHeight + 'px';
        }
        commentFormInput.addEventListener('input', autoResizeCommentInput);

        commentForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const body = commentFormInput.value.trim();
            if (!body) return;

            fetch(commentForm.dataset.postUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ body: body }),
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (noCommentsMessage) {
                        noCommentsMessage.remove();
                        noCommentsMessage = null;
                    }
                    const item = document.createElement('div');
                    item.className = 'timeline-comment-item';
                    item.dataset.commentId = data.comment.id;
                    item.innerHTML = '<span class="timeline-comment-user"></span>'
                        + '<span class="timeline-comment-body"></span>'
                        + '<textarea class="form-control timeline-comment-body-input" maxlength="1000" rows="1" hidden></textarea>'
                        + '<button type="button" class="timeline-comment-edit" data-update-url="' + data.comment.update_url + '" title="編集"><i class="fa-solid fa-pen"></i><span class="timeline-comment-edit-save" hidden>更新</span></button>'
                        + '<button type="button" class="timeline-comment-delete" data-delete-url="' + data.comment.delete_url + '" title="削除"><i class="fa-solid fa-trash"></i></button>';
                    // 名前はプロフィールへのリンク（ページに最初から出ているコメントと同じ）
                    const userLink = document.createElement('a');
                    userLink.className = 'timeline-comment-user-link';
                    userLink.href = data.comment.user_url;
                    userLink.textContent = data.comment.user_name;
                    item.querySelector('.timeline-comment-user').append(userLink, ' ');
                    // 投稿の日時（名前の右に小さく。ページに最初から出ているコメントと同じ）
                    const postedAt = document.createElement('span');
                    postedAt.className = 'timeline-comment-posted-at';
                    postedAt.textContent = data.comment.posted_at;
                    item.querySelector('.timeline-comment-user').appendChild(postedAt);
                    item.querySelector('.timeline-comment-body').textContent = data.comment.body;
                    item.querySelector('.timeline-comment-body-input').value = data.comment.body;
                    commentsContainer.appendChild(item);
                    setupCommentEdit(item.querySelector('.timeline-comment-edit'));
                    setupCommentDelete(item.querySelector('.timeline-comment-delete'));
                    commentFormInput.value = '';
                    autoResizeCommentInput();
                    updateCommentCount(1);
                    showAppToast(data.message);
                });
        });
    }

    card.querySelectorAll('.timeline-comment-edit').forEach(setupCommentEdit);
    card.querySelectorAll('.timeline-comment-delete').forEach(setupCommentDelete);
}
</script>

<!-- JS -->
<script src='https://code.jquery.com/jquery-3.6.4.min.js'></script>
<script src="{{ asset('/js/main.js?v=20261018') }}"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.14.7/umd/popper.min.js"></script>
<script src="https://stackpath.bootstrapcdn.com/bootstrap/4.3.1/js/bootstrap.min.js"></script>

<!-- ページごとのスクリプト -->
{{-- 見出しの右上の検索窓がタイトルに重なるときは、虫眼鏡アイコンに切り替える --}}
<script src="{{ asset('/js/search-collapse.js?time=' . filemtime(public_path('js/search-collapse.js'))) }}"></script>
<script>
// スマホのハンバーガーメニュー：同じページの中へ移るリンク（トップページの「Music」など）を押したときだけ閉じる。
// 別のページへ移るリンクでは閉じない（次のページが出るまでメニューが先に消えてしまうので）
document.querySelectorAll('#navbarSupportedContent a').forEach(function (link) {
    link.addEventListener('click', function () {
        var menu = document.getElementById('navbarSupportedContent');
        if (!menu.classList.contains('show')) return;
        var url = new window.URL(link.href, location.href);
        if (!url.hash || url.origin + url.pathname !== location.origin + location.pathname) return;
        menu.classList.remove('show');
        var toggler = document.querySelector('.navbar-toggler');
        if (toggler) {
            toggler.classList.add('collapsed');
            toggler.setAttribute('aria-expanded', 'false');
        }
    });
});
// Upcoming Shows / Past Shows の折りたたみ：開け閉めをページごとに覚えて、別のページから戻ったときも同じ状態にする
document.querySelectorAll('details.live-list-accordion').forEach(function (details, i) {
    var key = 'accordion:' + location.pathname + location.search + ':' + i;
    try {
        var saved = sessionStorage.getItem(key);
        if (saved !== null) details.open = saved === '1';
    } catch (e) {}
    details.addEventListener('toggle', function () {
        try { sessionStorage.setItem(key, details.open ? '1' : '0'); } catch (e) {}
    });
});
</script>
@yield('page-script')

<!-- Typeahead.js -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/typeahead.js/0.11.1/typeahead.bundle.min.js"></script>

<!-- Bootstrap scripts -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.14.3/umd/popper.min.js"
    integrity="sha384-ZMP7rVo3mIykV+2+9J3UJ46jBk0WLaUAdn689aCwoqbBJiSnjAK/l8WvCWPIPm49" crossorigin="anonymous">
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"
    integrity="sha384-MrcW6ZMFYlzcLA8Nl+NtUVF0sA7MsXsP1UyJoMp4YLEuNSfAP+JcXn/tWtIaxVXM" crossorigin="anonymous">
</script>
@livewireScripts
<script src="{{ asset('js/app.js') }}"></script>
<script>
// 見出しのタイトル（.database-title）と stats の表の中身（.stats-table td。曲名・ツアー名）を、日本語も単語の切れ目で折り返す。
// CSS（word-break: keep-all）だけだと、空白なしで続く日本語が1行に入らないときに単語の途中で切れるので、
// ブラウザの単語の区切り（Intl.Segmenter）で単語と単語の間にだけ改行してよい印（<wbr>）を入れる。
// 単語の前に付いた記号（「～」「-」「→」「'」「「」など）は単語とつなげ（改行しない span）、改行するときは記号の前で改行する。
// 閉じる記号（「!」「」」「”」など）と、間をつなぐ記号（「☆」「・」など）は今までどおり（閉じる記号だけが次の行に行かないように）。
// カギカッコ（「…」『…』）の前後にも改行してよい印を入れる（中をひとかたまりにはしない。CSS の .title-bracket は一覧の会場名だけ）。
// 一覧の表示の会場名は、空白で区切られたまとまりをひとかたまりにする
(function () {
    if (!window.Intl || !Intl.Segmenter) return;
    var segmenter = new Intl.Segmenter('ja', { granularity: 'word' });
    var closing = /^[)）\]］}｝」』】〕〉》”’!！?？、。，,.．:：;；…‥]+$/;
    var joining = /^[☆★・♪♥]+$/;
    var brackets = /「[^「」]*」|『[^『』]*』/g;
    // 一覧の表示の会場名（PC は2行まで折り返す。.live-list-card-venue・ツアーの中のカードの .live-list-tour-venue）も
    document.querySelectorAll('.database-title, .stats-table td, .live-list-card-venue, .live-list-tour-venue').forEach(function (title) {
        var walker = document.createTreeWalker(title, NodeFilter.SHOW_TEXT);
        var nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        nodes.forEach(function (node) {
            var text = node.nodeValue;
            var quotes = {};
            // 文字を単語に分けて <wbr> を入れたものを into に足す
            var addWords = function (into, part) {
                // 英数字を「-」でつないだ語（「2019-2020」「LIVE-GYM」「KOI-GOKORO」）は1語にして、改行しないかたまりにする（ブラウザは「-」の後で改行するので）
                var segments = [];
                var all = Array.from(segmenter.segment(part));
                for (var k = 0; k < all.length; k++) {
                    var last = segments[segments.length - 1], following = all[k + 1];
                    if (/^[-‐]$/.test(all[k].segment) && last && /[A-Za-z0-9]$/.test(last.segment) && following && /^[A-Za-z0-9]/.test(following.segment)) {
                        last.segment += all[k].segment + following.segment;
                        last.joined = true;
                        k++;
                        continue;
                    }
                    // 「・」などでつないだ語（「デラックス・ドラゴン」）も1語にする（「・」で行が始まらないように）
                    if (joining.test(all[k].segment) && last && last.isWordLike && following && following.isWordLike) {
                        last.segment += all[k].segment + following.segment;
                        last.joined = true;
                        k++;
                        continue;
                    }
                    segments.push({ segment: all[k].segment, isWordLike: all[k].isWordLike });
                }
                var hold = null, lastWord = null;
                segments.forEach(function (segment, i) {
                    var prev = segments[i - 1], next = segments[i + 1];
                    // まっすぐな引用符（" '）は、同じ引用符がそれまでに偶数個なら開き（単語の前）、奇数個なら閉じ
                    var straight = /^["']$/.test(segment.segment);
                    var isClosing = straight ? (quotes[segment.segment] || 0) % 2 === 1 : closing.test(segment.segment);
                    if (straight) quotes[segment.segment] = (quotes[segment.segment] || 0) + 1;
                    var leading = !segment.isWordLike && !/\s/.test(segment.segment) && !isClosing && !joining.test(segment.segment) && next && next.isWordLike;
                    if (prev && prev.isWordLike && (segment.isWordLike || leading)) into.appendChild(document.createElement('wbr'));
                    // 単語の前の記号は、次の単語と一緒に改行しないかたまりにする
                    // （WORD JOINER だと iPhone の Safari で記号のあとで改行されることがあった）
                    if (leading) {
                        hold = document.createElement('span');
                        hold.style.whiteSpace = 'nowrap';
                        hold.textContent = segment.segment;
                        into.appendChild(hold);
                        return;
                    }
                    var text = document.createTextNode(segment.segment);
                    // 日本語の単語（「デラックス」など）は途中で折り返さない（「デラック／ス」にならないように）。長すぎる語（13文字から）は今までどおり
                    var japaneseWord = segment.isWordLike && /[^\x00-\x7F]/.test(segment.segment) && Array.from(segment.segment).length > 1 && Array.from(segment.segment).length <= 12;
                    if (segment.joined || japaneseWord) {
                        var box = document.createElement('span');
                        box.style.whiteSpace = 'nowrap';
                        box.appendChild(text);
                        text = box;
                    }
                    // 単語のすぐ後ろに付いた記号（「-HINOTORI-」の最後の「-」など）は、前の単語と一緒に改行しないかたまりにする（記号だけが次の行に残らないように）
                    var trailing = !segment.isWordLike && !/\s/.test(segment.segment) && !isClosing && !joining.test(segment.segment) && prev && prev.isWordLike && lastWord && lastWord.parentNode === into;
                    if (trailing) {
                        var tail = document.createElement('span');
                        tail.style.whiteSpace = 'nowrap';
                        into.insertBefore(tail, lastWord);
                        tail.appendChild(lastWord);
                        tail.appendChild(text);
                        lastWord = tail;
                        return;
                    }
                    (hold || into).appendChild(text);
                    lastWord = hold || text;
                    hold = null;
                });
            };
            // 会場名：空白で区切られたまとまり（「メインアリーナ」「大ホール」）をひとかたまりにして、空白のところで改行する（1行に入らないときは中でも単語の切れ目で改行する）
            if (title.matches('.live-list-card-venue, .live-list-tour-venue')) {
                if (!/\S\s+\S/.test(text) && Array.from(segmenter.segment(text)).length < 2) return;
                var venueFragment = document.createDocumentFragment();
                text.split(/(\s+)/).forEach(function (chunk) {
                    if (chunk === '') return;
                    if (/^\s+$/.test(chunk)) { venueFragment.appendChild(document.createTextNode(chunk)); return; }
                    // 長いまとまり（1行の半分を超えるくらい。13文字から）は、かたまりにすると前後で改行されて3行になるので、今までどおり単語の切れ目で改行する
                    if (Array.from(chunk).length > 12) { addWords(venueFragment, chunk); return; }
                    var chunkBox = document.createElement('span');
                    chunkBox.className = 'title-bracket';
                    addWords(chunkBox, chunk);
                    venueFragment.appendChild(chunkBox);
                });
                node.parentNode.replaceChild(venueFragment, node);
                return;
            }
            brackets.lastIndex = 0;
            if (!brackets.test(text) && Array.from(segmenter.segment(text)).length < 2) return;
            var fragment = document.createDocumentFragment();
            var pos = 0, match;
            brackets.lastIndex = 0;
            while ((match = brackets.exec(text))) {
                var before = text.slice(pos, match.index);
                addWords(fragment, before);
                // カッコの前に空白が無ければ、カッコの前で改行してよい印
                if (before && !/\s$/.test(before)) fragment.appendChild(document.createElement('wbr'));
                var box = document.createElement('span');
                box.className = 'title-bracket';
                addWords(box, match[0]);
                fragment.appendChild(box);
                pos = match.index + match[0].length;
                // カッコのすぐ後に文字・数字が続くなら、カッコの後で改行してよい印（「〜」などの記号は前とつなげたまま）
                if (/^[\p{L}\p{N}]/u.test(text.slice(pos))) fragment.appendChild(document.createElement('wbr'));
            }
            addWords(fragment, text.slice(pos));
            node.parentNode.replaceChild(fragment, node);
        });
    });
})();
</script>
    {{-- ページを開いたときにブラウザが測った時間を送る（実際の表示の速さを見るため。PageTimingController・timings:report）。
         送るのはパスと時間だけ（? 以降は送らない）。Yuki のときは Server-Timing（サーバーの中の時間）も一緒に --}}
    <script>
        window.addEventListener('load', function () {
            setTimeout(function () {
                try {
                    var nav = performance.getEntriesByType('navigation')[0];
                    if (!nav || !navigator.sendBeacon || nav.responseStart <= 0) return;
                    var data = new FormData();
                    var server = {};
                    (nav.serverTiming || []).forEach(function (t) { server[t.name] = Math.round(t.duration); });
                    data.append('_token', document.querySelector('meta[name="csrf-token"]').content);
                    data.append('path', location.pathname);
                    data.append('nav_type', nav.type || '');
                    data.append('ttfb', Math.round(nav.responseStart));
                    data.append('download', Math.round(nav.responseEnd - nav.responseStart));
                    if (nav.domContentLoadedEventEnd > 0) data.append('dom', Math.round(nav.domContentLoadedEventEnd));
                    if (nav.loadEventEnd > 0) data.append('load', Math.round(nav.loadEventEnd));
                    if (nav.transferSize > 0) data.append('bytes', nav.transferSize);
                    ['app', 'db', 'queries'].forEach(function (k) { if (server[k] !== undefined) data.append(k === 'app' ? 'app_ms' : (k === 'db' ? 'db_ms' : 'queries'), server[k]); });
                    navigator.sendBeacon(@json(route('page_timings.store')), data);
                } catch (e) {}
            }, 0);
        });
    </script>
</body>
</html>
{{-- <footer id='footer'>
    <footer class="text-left bg-dark text-white">
        <div class="footer-main">
            <div class="container">
                <br>
                <div class="sns">
                    <a href="https://www.facebook.com/yuki92496?locale=ja_JP" target="_blank"><i class="fab fa-facebook fa-lg"></i></a>
                    <a href="https://twitter.com/y2_engineer" target="_blank"> <i class="fab fa-twitter fa-lg"></i></a>
                    <a href="https://www.instagram.com/y2_world/" target="_blank"><i class="fab fa-instagram fa-lg"> </i></a>
                    <a href="https://github.com/y2-world" target="_blank"> <i class="fab fa-github fa-lg"> </i></a>
                    <a href="https://music.apple.com/jp/artist/yuki-yoshida/1448865361?itsct=music_box_badge&itscg=30200&ct=artists_yuki_yoshida&app=music&ls=1" target="_blank"><i class="fab fa-apple fa-lg"></i></a>
                    <a href="https://open.spotify.com/artist/5x6TjqB9xXXjY4Xn5y2oJm" target="_blank"><i class="fab fa-spotify fa-lg"> </i></a>
                    <a href="https://www.youtube.com/user/yuki92496" target="_blank"><i class="fab fa-youtube fa-lg"></i></a>
                    <a href="https://podcasts.apple.com/us/podcast/y2-radio/id1555086566?uo=4" target="_blank"><i class="fas fa-podcast fa-lg"></i></a>
                </div>
                <br>
                <div class="hour">Yuki Yoshida Official Website</div>
            </div> 
        </div>
    </footer>  
</footer> --}}
