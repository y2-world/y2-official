@extends('layouts.app')
@section('title', 'Yuki Official - ' . $albums->title)
@section('content')
    <div class="database-hero database-hero--detail">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
            ['label' => 'Database', 'url' => '/database'],
            ['label' => $artist->name, 'url' => route('database.artist', $artist->id)],
            ['label' => 'Albums', 'url' => route('database.albums', $artist->id)],
            ['label' => $albums->title],
        ]])
            <p class="database-subtitle" style="">
                <a href="{{ route('database.artist', $artist->id) }}">{{ $artist->name }}</a>
            </p>
            <p class="database-subtitle" style="">
                @if ($albums->best)
                    Best Album
                @elseif ($albums->special)
                    {{-- 企画盤は種類を出さない --}}
                @elseif ($albums->mini && $albums->album_id)
                    {{ ordinal($albums->album_id) }} Mini Album
                @elseif ($albums->mini)
                    Mini Album
                @elseif ($albums->album_id)
                    {{ ordinal($albums->album_id) }} Album
                @endif
            </p>
            <h1 class="database-title" style="">{{ $albums->title }}</h1>
            <p class="database-subtitle" style="">Release: {{ date('Y.m.d', strtotime($albums->date)) }}</p>

            {{-- 見出しブロックの右下：編集（管理画面のこの作品の編集へ。曲のページと同じく Yuki でログインしているときだけ） --}}
            @if (\App\Support\YukiSetlistRows::viewerIsYuki() || (auth('web')->check() && !auth('web')->user()->external_user_id))
                <div class="database-hero-icons">
                    <a href="{{ route('filament.admin.resources.db-albums.edit', ['record' => $albums->id]) }}" class="database-edit-button" target="_blank" rel="noopener" aria-label="管理画面で編集" title="管理画面で編集">
                        <i class="fa-solid fa-pen"></i>
                    </a>
                </div>
            @endif

            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormAlbum" style="margin-top: 10px; display: none;">
                @livewire('database-song-search', ['artistId' => $artist->id])
                <div style="text-align: center; margin-top: 15px;">
                    <button type="button" onclick="document.getElementById('spSearchFormAlbum').style.display='none';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center;">
                        <i class="fa-solid fa-xmark" style="font-size: 16px;"></i>
                    </button>
                </div>
            </div>

            {{-- 検索フォーム（PC表示のみ） --}}
            <div class="database-search pc song-search-top-right">
                @livewire('database-song-search', ['artistId' => $artist->id])
            </div>
        </div>
    </div>

    <div class="container database-year-content">
        @if (isset($albums->tracklist))
            {{-- 曲目は、マイページの参加記録の詳細のセトリと同じカード --}}
            <div class="row justify-content-center">
                <div class="col-xl-9">
                    @include('database._track_cards', ['tracklist' => $albums->tracklist, 'songs' => $songs])
                </div>
            </div>
        @endif

        {{-- 前後リンク --}}
        {{-- 曲目のカードと同じ幅（参加記録の詳細と同じ） --}}
        <div class="row justify-content-center">
        {{-- 前後リンクの幅は、ライブ・曲のページと同じ（PC は最大 770px で中央。左右の余白 12px ずつを足して 794px） --}}
        <div class="col-xl-9" style="display: flex; justify-content: space-between; margin-top: 40px; padding-bottom: 40px; max-width: 794px; margin-left: auto; margin-right: auto;">
            @if (isset($previous))
                <a href="{{ route('albums.show', $previous->id) }}" rel="prev"
                    style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                    Previous
                </a>
            @else
                <div></div>
            @endif
            @if (isset($next))
                <a href="{{ route('albums.show', $next->id) }}" rel="next"
                    style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    Next
                    <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                </a>
            @endif
        </div>
        </div>
    </div>
@endsection
