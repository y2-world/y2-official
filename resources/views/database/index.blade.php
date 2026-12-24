@extends('layouts.app')
@section('title', 'Yuki Official - Database')
@section('content')
    {{-- アーティストの Database のページと同じく、PC はタイトルの右にクイック楽曲検索（全アーティストの曲から） --}}
    <div class="database-hero database-hero--nav">
        <div class="container" style="position: relative;">
            <div class="setlists-header-row">
                <div style="flex-shrink: 0;">
                    <h1 class="database-title" style="white-space: nowrap;">Database</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">アーティストのライブ・楽曲データベース</p>
                </div>
                <div class="setlists-search-pc card-slider-hero-search" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0;">
                    @livewire('database-song-search')
                </div>
            </div>
                {{-- スマホ：楽曲の検索を開く虫めがね（カードを横に送る表示のときだけ。見出しの右） --}}
                <button type="button" class="card-slider-search-toggle" aria-label="楽曲を検索" style="display: none; position: absolute; right: 15px; top: 50%; transform: translateY(-50%); background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; border-radius: 50%; width: 36px; height: 36px; align-items: center; justify-content: center;"
                    onclick="var f = document.querySelector('.card-slider-search'); var open = f.classList.toggle('is-open'); this.querySelector('i').className = open ? 'fa-solid fa-xmark' : 'fa-solid fa-magnifying-glass'; if (open) { var i = f.querySelector('input'); if (i) i.focus(); }">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </button>
        </div>
    </div>

    <div class="container database-content sp-pt-24 card-slider-page">
        <div class="timeline-filter-row">
            <select class="timeline-user-select" onchange="if (this.value) window.location.href=this.value;">
                <option value="{{ url('/database') }}" selected>すべて</option>
                @foreach ($artists as $artist)
                    <option value="{{ route('database.artist', $artist->id) }}">{{ $artist->name }}</option>
                @endforeach
            </select>
        </div>
        {{-- スマホはアーティストの選択の下にクイック楽曲検索 --}}
        <div class="sp card-slider-search" style="margin-bottom: 20px;">
            @livewire('database-song-search')
        </div>
        @include('database._card_slider')
        <div class="row justify-content-center card-slider">
            @foreach ($artists as $artist)
                <div class="col-lg-4 mb-4">
                    <div class="database-card">
                        <h3 class="card-title">{{ $artist->name }}</h3>
                        @if ($artist->kana)
                            <p class="card-description">{{ $artist->kana }}</p>
                        @endif
                        {{-- 曲もツアーも無いときは数を出さない（ボタンの位置がほかのカードと同じになるよう、行は空けておく） --}}
                        <p class="card-description">@if ($artist->songs_count || $artist->tours_count){{ implode(' / ', array_filter([$artist->songs_count ? $artist->songs_count . '曲' : null, $artist->tours_count ? $artist->tours_count . 'ツアー' : null])) }}@else&nbsp;@endif</p>
                        {{-- ツアー（ライブ）が無いアーティストは Stats・Live を、曲が無いアーティストは Songs を出さない --}}
                        {{-- リンクの名前の前にアイコン（Stats は setlists の Stats ボタンと同じ棒グラフ、Live はアーティストの Database のページの Live と同じギター） --}}
                        <div class="card-links">
                            @if ($artist->tours_count)
                            <a href="{{ route('stats.index', ['tab' => 'database', 'artist_id' => $artist->id]) }}" class="database-link">
                                <span><i class="fa-solid fa-chart-simple" style="margin-right: 10px;"></i>Stats</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                            @endif
                            @if ($artist->tours_count)
                            <a href="{{ route('database.live', $artist->id) }}" class="database-link">
                                <span><i class="fa-solid fa-guitar" style="margin-right: 10px;"></i>Live</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                            @endif
                            @if ($artist->songs_count)
                            <a href="{{ route('database.songs', $artist->id) }}" class="database-link">
                                <span><i class="fa-solid fa-music" style="margin-right: 10px;"></i>Songs</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                            @endif
                            <a href="{{ route('database.artist', $artist->id) }}" class="database-link">
                                <span><i class="fa-solid fa-database" style="margin-right: 10px;"></i>View All</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endsection
