@extends('layouts.app')
@section('title', 'Yuki Official - ' . $artist->name . ' Live')

@section('content')
    <div class="database-hero database-hero--nav">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => $artist->name],
            ]])
            {{-- 公式の Database のライブ一覧と同じく、左に見出し、右に検索窓（スマホは虫眼鏡のボタンで開く） --}}
            <div class="setlists-header-row">
            <div style="flex-shrink: 0;">
                <h1 class="database-title" style="white-space: nowrap;">Live</h1>
                <p class="database-subtitle" style="margin: 4px 0 0;">{{ $artist->name }} — {{ ['1' => 'ツアー・単発ライブ', '6' => 'ツアー', '5' => '単発ライブ', '2' => 'イベント・フェス'][$type] ?? 'すべてのツアー・ライブ情報' }}</p>
            </div>
            {{-- 公式の Database のライブ一覧と同じ、All / Live / Tours / 単発ライブ / Events の切り替え --}}
            <div class="header-selects" style="display: flex; align-items: center; gap: 10px; flex-wrap: nowrap; overflow-x: auto; max-width: 100%;">
                <button type="button" class="sp" onclick="var form = document.getElementById('spSearchFormUserConcerts'); var icon = this.querySelector('i'); if (form.style.display === 'none' || form.style.display === '') { form.style.display='block'; icon.className='fa-solid fa-xmark'; } else { form.style.display='none'; icon.className='fa-solid fa-magnifying-glass'; }" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                    <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                </button>
                <select class="year-select" onchange="location.href=this.value;">
                    <option value="{{ route('mypage.user_artists.live', $artist->id) }}" @if (!$type) selected @endif>All</option>
                    <option value="{{ route('mypage.user_artists.live', [$artist->id, 'type' => 1]) }}" @if ($type === '1') selected @endif>Live</option>
                    <option value="{{ route('mypage.user_artists.live', [$artist->id, 'type' => 6]) }}" @if ($type === '6') selected @endif>Tours</option>
                    <option value="{{ route('mypage.user_artists.live', [$artist->id, 'type' => 5]) }}" @if ($type === '5') selected @endif>単発ライブ</option>
                    <option value="{{ route('mypage.user_artists.live', [$artist->id, 'type' => 2]) }}" @if ($type === '2') selected @endif>Events</option>
                </select>
                @include('mypage.user_artists._years_select')
            </div>
            <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0;">
                @livewire('user-artist-song-search', ['artistId' => $artist->id])
            </div>
            </div>

            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormUserConcerts" style="margin-top: 15px; display: none;">
                @livewire('user-artist-song-search', ['artistId' => $artist->id])
            </div>
        </div>
    </div>

    <div class="container database-year-content">
        {{-- 公式のライブ一覧と同じく、開催日の列は期間が1行で入る幅にする --}}
        <table class="table table-striped fixed-cols">
            <thead>
                <tr>
                    <th class="mobile col-no">#</th>
                    <th class="mobile col-date-range">開催日</th>
                    <th class="mobile">タイトル</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tours as $index => $tour)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>
                            @if ($tour->date1 && $tour->date2)
                                {{ date('Y.m.d', strtotime($tour->date1)) }} - {{ date('Y.m.d', strtotime($tour->date2)) }}
                            @elseif ($tour->date1)
                                {{ date('Y.m.d', strtotime($tour->date1)) }}
                            @endif
                        </td>
                        <td><a href="{{ route('mypage.user_concerts.show', array_filter(['id' => $tour->id, 'from' => $type ? 'type-' . $type : null])) }}">{{ $tour->title }}</a></td>
                    </tr>
                @empty
                    <tr class="table-empty-row">
                        <td colspan="3" class="text-center">ライブ情報がありません</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
