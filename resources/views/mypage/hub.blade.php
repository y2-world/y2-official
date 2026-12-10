@extends('layouts.app')

@section('title', 'My Page')
@section('og_title', 'My Page - Yuki Official')

@section('content')
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-8">
                <div class="element js-fadein">
                    <div style="text-align: center;">
                        <h1 class="stats-title" style="margin-bottom: 0;">My Page</h1>
                        {{-- 自分のアイコンと名前。押すとプロフィールへ --}}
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
                            .hub-profile-link { display: inline-flex; align-items: center; gap: 8px; margin-top: 8px; font-size: 1.1rem; color: rgba(255, 255, 255, 0.9); text-decoration: none; }
                            .hub-profile-link:hover { color: #fff; text-decoration: none; }
                            .hub-profile-avatar { width: 28px; height: 28px; border-radius: 50%; object-fit: cover; border: 1px solid rgba(255, 255, 255, 0.8); }
                            .hub-profile-avatar--placeholder { display: inline-flex; align-items: center; justify-content: center; background: rgba(255, 255, 255, 0.2); color: #fff; font-size: 0.75rem; }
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
                            <button type="submit" class="stamp-book-link" style="border: none; cursor: pointer;">ログアウト</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
