@extends('layouts.app')

@section('title', 'My Page')
@section('og_title', 'My Page - Yuki Official')

@section('content')
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-9">
                {{-- 幅は参加記録のページの曲リストと同じ（PC は最大 770px で中央に置く）。右上のお知らせのベル・「参加記録を追加」もこの幅の中 --}}
                <div class="element js-fadein mypage-hub-content">
                    <div style="text-align: center; position: relative;">
                        {{-- 右上：お知らせのベル --}}
                        @include('mypage._notices', ['notices' => $notices])
                        {{-- 見出しの代わりに、自分のアイコンと名前（メニューが増えたので「My Page」の見出しは出さず上を詰める）。押すとプロフィールへ --}}
                        <h1 class="visually-hidden">My Page</h1>
                        @php $me = Auth::guard('external')->user(); @endphp
                        <a href="{{ route('mypage.users.show', $me->id) }}" class="hub-profile-link">
                            @if ($me->avatar_url)
                                <img src="{{ $me->avatar_url }}" alt="" class="hub-profile-avatar">
                            @else
                                <span class="hub-profile-avatar hub-profile-avatar--placeholder">@if ($me->initial){{ $me->initial }}@else<i class="fa-solid fa-user"></i>@endif</span>
                            @endif
                            <span>{{ $me->name ?: 'ゲスト' }}</span>
                        </a>
                        <style>
                            .hub-profile-link { display: inline-flex; align-items: center; gap: 10px; padding: 6px 16px 6px 6px; border-radius: 30px; font-size: 1.4rem; color: #fff; text-decoration: none; transition: background 0.2s ease, transform 0.2s ease; }
                            /* ホバー：メニューのカードと同じく少し浮かせ、うすい白の背景を敷く。アイコンの枠を白くする */
                            .hub-profile-link:hover { color: #fff; text-decoration: none; background: rgba(255, 255, 255, 0.15); transform: translateY(-2px); }
                            .hub-profile-avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; border: 2px solid rgba(255, 255, 255, 0.85); transition: border-color 0.2s ease; }
                            .hub-profile-link:hover .hub-profile-avatar { border-color: #fff; }
                            .hub-profile-avatar--placeholder { display: inline-flex; align-items: center; justify-content: center; background: rgba(255, 255, 255, 0.2); color: #fff; font-size: 1rem; }
                        </style>
                    </div>

                    <div style="display: flex; align-items: center; justify-content: flex-end; gap: 8px; margin-top: 32px;">
                        <span style="color: rgba(255, 255, 255, 0.9); font-size: 0.85rem;">参加記録を追加</span>
                        <a href="{{ route('mypage.attendances.create') }}" class="mypage-add-button" title="参加記録を追加" style="background: white; color: #764ba2;">
                            <i class="fas fa-plus"></i>
                        </a>
                    </div>

                    <div class="select-card-list" style="margin-top: 12px;">
                        <a href="{{ route('mypage.timeline.index') }}" class="select-card">
                            <span class="select-card-body">
                                <span class="select-card-title"><i class="fa-solid fa-stream" style="margin-right: 10px;"></i> Timeline</span>
                            </span>
                            <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                        </a>

                        <a href="{{ route('mypage.user_artists.index') }}" class="select-card">
                            <span class="select-card-body">
                                <span class="select-card-title"><i class="fa-solid fa-database" style="margin-right: 10px;"></i> Database</span>
                            </span>
                            <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                        </a>

                        <a href="{{ route('mypage.attendances.index') }}" class="select-card">
                            <span class="select-card-body">
                                <span class="select-card-title"><i class="fa-solid fa-list" style="margin-right: 10px;"></i> My Setlists</span>
                            </span>
                            <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                        </a>

                        <a href="{{ route('mypage.stats') }}" class="select-card">
                            <span class="select-card-body">
                                <span class="select-card-title"><i class="fa-solid fa-chart-simple" style="margin-right: 10px;"></i> My Statistics</span>
                            </span>
                            <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                        </a>

                        <a href="{{ route('mypage.stats', ['stats_tab' => 'stamps', 'only' => 'stamps']) }}" class="select-card">
                            <span class="select-card-body">
                                <span class="select-card-title"><i class="fa-solid fa-stamp" style="margin-right: 10px;"></i> My Stamps</span>
                            </span>
                            <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                        </a>

                        <a href="{{ route('mypage.stats', ['stats_tab' => 'map', 'only' => 'map']) }}" class="select-card">
                            <span class="select-card-body">
                                <span class="select-card-title"><i class="fa-solid fa-map-location-dot" style="margin-right: 10px;"></i> My Map</span>
                            </span>
                            <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                        </a>

                        {{-- Recap & Playback（Yuki は公開の Yuki's Recap & Playback へ移る） --}}
                        <a href="{{ route('mypage.stats.recapPlayback') }}" class="select-card">
                            <span class="select-card-body">
                                <span class="select-card-title"><i class="fa-solid fa-clock-rotate-left" style="margin-right: 10px;"></i> My Recap & Playback</span>
                            </span>
                            <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                        </a>

                        <a href="{{ route('mypage.settings') }}" class="select-card">
                            <span class="select-card-body">
                                <span class="select-card-title"><i class="fa-solid fa-gear" style="margin-right: 10px;"></i> Settings</span>
                            </span>
                            <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                        </a>
                    </div>

                    <div style="text-align: center; margin-top: 40px;">
                        <form method="POST" action="{{ route('mypage.logout') }}">
                            @csrf
                            <button type="submit" class="stamp-book-link" style="border: none; cursor: pointer;">Logout</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
