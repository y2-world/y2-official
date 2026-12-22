@extends('layouts.app')
@section('title', 'Yuki Official - ' . $artist->name . ' Database')
@section('og_title', $artist->name . ' Database - Yuki Official')

{{-- ユーザーが登録したアーティストのトップ。Databaseのアーティストのトップ（database/artist）と同じ形・同じ文言（Live・Discography・Biography） --}}
@section('content')
    <div class="database-hero database-hero--nav">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => 'Database', 'url' => route('mypage.user_artists.index')],
                ['label' => $artist->name],
            ]])
            <div class="setlists-header-row">
                {{-- アーティスト名の下に小さく Database --}}
                <div style="flex-shrink: 0;">
                    <h1 class="database-title" style="white-space: nowrap;">{{ $artist->name }}</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">Database</p>
                </div>
                <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0;">
                    @livewire('user-artist-song-search', ['artistId' => $artist->id])
                </div>
            </div>

            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormDatabase" style="margin-top: 15px;">
                @livewire('user-artist-song-search', ['artistId' => $artist->id])
            </div>
        </div>
    </div>

    <div class="container database-content">
        <div class="row justify-content-center">
            <!-- Live Card -->
            <div class="col-lg-4 mb-4">
                <div class="database-card">
                    <div class="card-icon">
                        <i class="fa-solid fa-guitar"></i>
                    </div>
                    <h3 class="card-title">Live</h3>
                    <p class="card-description">セットリスト統計、すべてのツアー、イベント情報</p>
                    <div class="card-links">
                        <a href="{{ route('mypage.user_artists.stats', $artist->id) }}" class="database-link">
                            <span><i class="fa-solid fa-chart-simple" style="margin-right: 10px;"></i>Stats</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                        <a href="{{ route('mypage.user_artists.live', $artist->id) }}" class="database-link">
                            <span><i class="fa-solid fa-list" style="margin-right: 10px;"></i>All</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                        {{-- 公式の Database のアーティストのページと同じく、Live（ツアーと単発ライブ）・Tours・Events に分けて見る --}}
                        <a href="{{ route('mypage.user_artists.live', [$artist->id, 'type' => 1]) }}" class="database-link">
                            <span><i class="fa-solid fa-ticket" style="margin-right: 10px;"></i>Live</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                        <a href="{{ route('mypage.user_artists.live', [$artist->id, 'type' => 6]) }}" class="database-link">
                            <span><i class="fa-solid fa-route" style="margin-right: 10px;"></i>Tours</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                        <a href="{{ route('mypage.user_artists.live', [$artist->id, 'type' => 2]) }}" class="database-link">
                            <span><i class="fa-solid fa-calendar-day" style="margin-right: 10px;"></i>Events</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Discography Card -->
            <div class="col-lg-4 mb-4">
                <div class="database-card">
                    <div class="card-icon">
                        <i class="fa-solid fa-music"></i>
                    </div>
                    <h3 class="card-title">Discography</h3>
                    <p class="card-description">すべての楽曲、シングル、アルバムを閲覧</p>
                    <div class="card-links">
                        <a href="{{ route('mypage.user_artists.songs', $artist->id) }}" class="database-link">
                            <span><i class="fa-solid fa-music" style="margin-right: 10px;"></i>Songs</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                        <a href="{{ route('mypage.user_artists.singles', $artist->id) }}" class="database-link">
                            <span><i class="fa-solid fa-compact-disc" style="margin-right: 10px;"></i>Singles</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                        <a href="{{ route('mypage.user_artists.albums', $artist->id) }}" class="database-link">
                            <span><i class="fa-solid fa-record-vinyl" style="margin-right: 10px;"></i>Albums</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Biography Card（公式の Database と同じ） -->
            @if ($bios->isNotEmpty())
                <div class="col-lg-4 mb-4">
                    <div class="database-card">
                        <div class="card-icon">
                            <i class="fa-solid fa-book"></i>
                        </div>
                        <h3 class="card-title">Biography</h3>
                        <p class="card-description">年代ごとの歴史を探索</p>
                        <div class="card-links card-links-grid">
                            @foreach ($bios as $bio)
                                <a href="{{ route('mypage.user_artists.biography.year', [$artist->id, $bio->year]) }}" class="database-link-year">
                                    {{ $bio->year }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div style="text-align: center; margin-top: 1rem;">
            <a href="{{ route('mypage.user_artists.index') }}" style="color: #888; font-size: 0.9rem;">
                <i class="fa-solid fa-arrow-left"></i> アーティスト一覧に戻る
            </a>
        </div>
    </div>
@endsection
