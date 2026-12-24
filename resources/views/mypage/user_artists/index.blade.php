@extends('layouts.app')
@section('title', "Database - My Page")
@section('og_title', "Database - Yuki Official")

@section('content')
    {{-- 公式の Database のトップと同じく、PC はタイトルの右にクイック楽曲検索（公式とマイページのアーティストの曲から） --}}
    <div class="database-hero database-hero--nav">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => "Database"],
            ]])
            <div class="setlists-header-row">
                <div style="flex-shrink: 0;">
                    <h1 class="database-title" style="white-space: nowrap;">Database</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">アーティストのライブ・楽曲データベース</p>
                </div>
                <div class="setlists-search-pc card-slider-hero-search" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0;">
                    @livewire('user-artist-song-search', [], key('mypage-database-search-pc'))
                </div>
            </div>
                {{-- スマホ：楽曲の検索を開く虫めがね（カードを横に送る表示のときだけ。見出しの右） --}}
                <button type="button" class="card-slider-search-toggle" aria-label="楽曲を検索" style="display: none; position: absolute; right: 15px; top: 50%; transform: translateY(-50%); background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; border-radius: 50%; width: 36px; height: 36px; align-items: center; justify-content: center;"
                    onclick="var f = document.querySelector('.card-slider-search'); var open = f.classList.toggle('is-open'); this.querySelector('i').className = open ? 'fa-solid fa-xmark' : 'fa-solid fa-magnifying-glass'; if (open) { var i = f.querySelector('input'); if (i) i.focus(); }">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </button>
        </div>
    </div>

    <div class="container database-content card-slider-page">
        @if ($cards->isEmpty())
            <p style="text-align: center; color: #999;">まだ登録されているアーティストがありません。</p>
        @else
            <div class="timeline-filter-row">
                <select class="timeline-user-select" onchange="if (this.value) window.location.href=this.value;">
                    <option value="{{ route('mypage.user_artists.index') }}" selected>すべて</option>
                    {{-- 公式の Database のアーティストも混ぜて名前順に並べる（公式は公式のアーティストのページへ） --}}
                    @foreach ($cards as $card)
                        <option value="{{ $card->show_url }}">{{ $card->name }}</option>
                    @endforeach
                </select>
            </div>
            {{-- スマホはアーティストの選択の下にクイック楽曲検索 --}}
            <div class="sp card-slider-search" style="margin-bottom: 20px;">
                @livewire('user-artist-song-search', [], key('mypage-database-search-sp'))
            </div>
            @include('database._card_slider')
        <div class="row justify-content-center card-slider">
                {{-- 公式の Database のアーティストとマイページで作られたアーティストを、名前順に --}}
                @foreach ($cards as $card)
                    <div class="col-lg-4 mb-4">
                        <div class="database-card">
                            <h3 class="card-title">{{ $card->name }}</h3>
                            {{-- 曲もツアーも無いときは数を出さない（ボタンの位置がほかのカードと同じになるよう、行は空けておく） --}}
                        <p class="card-description">@if ($card->songs_count || $card->concerts_count){{ implode(' / ', array_filter([$card->songs_count ? $card->songs_count . '曲' : null, $card->concerts_count ? $card->concerts_count . 'ツアー' : null])) }}@else&nbsp;@endif</p>
                            {{-- ツアー（ライブ）が無いアーティストは Stats・Live を、曲が無いアーティストは Songs を出さない（公式の Database と同じ） --}}
                            <div class="card-links">
                                @if ($card->concerts_count)
                                <a href="{{ $card->stats_url }}" class="database-link">
                                    <span><i class="fa-solid fa-chart-simple" style="margin-right: 10px;"></i>Stats</span>
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>
                                @endif
                                @if ($card->concerts_count)
                                <a href="{{ $card->live_url }}" class="database-link">
                                    <span><i class="fa-solid fa-guitar" style="margin-right: 10px;"></i>Live</span>
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>
                                @endif
                                @if ($card->songs_count)
                                <a href="{{ $card->songs_url }}" class="database-link">
                                    <span><i class="fa-solid fa-music" style="margin-right: 10px;"></i>Songs</span>
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>
                                @endif
                                <a href="{{ $card->show_url }}" class="database-link">
                                    <span><i class="fa-solid fa-database" style="margin-right: 10px;"></i>View All</span>
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection
