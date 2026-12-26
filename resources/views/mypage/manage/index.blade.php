@extends('layouts.app')

@section('title', 'Manage My Artists & Setlists')
@section('og_title', 'Manage My Artists & Setlists - Yuki Official')

@section('content')
    <div class="database-hero database-hero--detail manage-page">
        <div class="container">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => 'Manage My Artists & Setlists'],
            ]])
            <h1 class="database-title" style="text-align: center;">Manage My Artists & Setlists</h1>
            <p class="database-subtitle" style="text-align: center;">自分で登録したアーティストの曲やツアーを管理</p>
        </div>
    </div>

    <div class="container database-content">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                @if ($errors->any())
                    <div class="alert alert-danger">
                        <ul style="margin-bottom: 0; padding-left: 20px;">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div style="text-align: center;">
                    <div class="mypage-add-row" style="margin-bottom: 24px;">
                        <span class="mypage-add-row-label">アーティストを追加</span>
                        <a href="#" id="newArtistToggle" class="mypage-add-button" title="アーティストを追加" @if(!$errors->any()) onclick="event.preventDefault(); setNewArtistFormOpen(true);" @else hidden @endif>
                            <i class="fas fa-plus"></i>
                        </a>
                    </div>
                    <form id="newArtistForm" method="POST" action="{{ route('mypage.manage.artists.store') }}" @if(!$errors->any()) hidden @endif class="new-item-form @unless($errors->any()) new-item-form--via-toggle @endunless">
                        @csrf
                        <div class="mb-3">
                            <label for="new_artist_name" class="form-label">アーティスト名</label>
                            <input type="text" class="form-control" id="new_artist_name" name="name" value="{{ old('name') }}" required>
                        </div>
                        <button type="submit" class="btn btn-outline-dark w-100">追加</button>
                        <div style="text-align: center; margin-top: 8px;">
                            <button type="button" onclick="setNewArtistFormOpen(false);" style="background: none; border: none; color: #999; cursor: pointer; padding: 20px;" title="閉じる">
                                <span class="close-x-thin" style="font-size: 30px;"></span>
                            </button>
                        </div>
                    </form>
                </div>

                {{-- 「＋」で追加のフォームを開いている間は、一覧を隠す --}}
                <div data-hide-while-adding @if ($errors->any()) hidden @endif>
                @if ($artists->isEmpty())
                    <p id="noArtistsMessage" style="text-align: center; color: #999;">まだアーティストを登録していません。</p>
                @else
                    <div class="select-card-list">
                        @foreach ($artists as $artist)
                            <div class="manage-artist-row">
                                <a href="{{ route('mypage.manage.artist', $artist->id) }}" class="select-card">
                                    <span class="select-card-body">
                                        <span class="select-card-title">{{ $artist->name }}</span>
                                        <span class="select-card-meta">{{ $artist->songs_count }}曲 / {{ $artist->concerts_count }}ツアー</span>
                                    </span>
                                    {{-- 公開（公式のアーティストと同じ）。外すと自分以外には見せない。押すとその場で保存 --}}
                                    {{-- 行のリンクの中なので、チェック自体は押せないようにし、外側のボタンで切り替える（チェックを直接押すと、リンクを止めたときにブラウザがチェックを元に戻すため） --}}
                                    <button type="button" class="manage-artist-visible" title="オフにすると、自分以外には非公開になります" data-visible-url="{{ route('mypage.manage.artists.visible', $artist->id) }}">
                                        <input type="checkbox" class="form-check-input" tabindex="-1" aria-hidden="true" @if ((int) $artist->visible === 1) checked @endif>
                                        公開
                                    </button>
                                    <button type="button" class="manage-artist-delete" data-delete-url="{{ route('mypage.manage.artists.destroy', $artist->id) }}" data-confirm="このアーティストを削除すると、含まれるツアー・セットリスト・曲もすべて削除されます。よろしいですか？" title="削除">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                    <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                                </a>
                            </div>
                        @endforeach
                    </div>
                @endif
                </div>
            </div>
        </div>
    </div>

    <script>
    document.querySelectorAll('.manage-artist-delete').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (!confirm(btn.dataset.confirm || '削除しますか？')) return;
            const row = btn.closest('.manage-artist-row');
            fetch(btn.dataset.deleteUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
            })
                .then((res) => res.json())
                .then((data) => {
                    row.remove();
                    showAppToast(data.message);
                });
        });
    });
    </script>
    <script>
    // 公開のチェック：行のリンクへ飛ばずに、チェックを切り替えてその場で保存する
    document.querySelectorAll('.manage-artist-visible').forEach((btn) => {
        const box = btn.querySelector('input');
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const next = !box.checked;
            box.checked = next;
            const body = new FormData();
            body.append('visible', next ? '1' : '0');
            fetch(btn.dataset.visibleUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                body,
            })
                .then((res) => { if (!res.ok) throw new Error(); return res.json(); })
                .then((data) => showAppToast(data.message))
                .catch(() => { box.checked = !next; });
        });
    });
    </script>
    <script>
    // 追加のフォームを開いている間は、一覧（data-hide-while-adding を付けたもの）を隠す
    function setNewArtistFormOpen(open) {
        document.getElementById('newArtistForm').hidden = !open;
        document.getElementById('newArtistToggle').hidden = open;
        document.querySelectorAll('[data-hide-while-adding]').forEach((el) => { el.hidden = open; });
    }
    </script>
@endsection
