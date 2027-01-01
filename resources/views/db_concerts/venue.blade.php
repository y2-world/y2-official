@extends('layouts.app')
@section('title', 'Yuki Official - ' . ($artist ? $artist->name . ' ' : '') . 'Venue : ' . $keyword)
@section('content')
    {{-- 1つの会場の公演（スケジュールの1日ずつ）の一覧。新しい順 --}}
    <div class="database-hero database-hero--nav">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'Database', 'url' => '/database'],
                ...($artist ? [['label' => $artist->name, 'url' => route('database.artist', $artist->id)]] : []),
                ['label' => 'Venues', 'url' => $artist ? route('database.venues', $artist->id) : route('database.all_venues')],
                ['label' => $keyword],
            ]])
            <div class="setlists-header-row">
                <div style="flex-shrink: 0;">
                    <h1 class="database-title">{{ $keyword }}</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">
                        @if ($performances->isEmpty())
                            この会場の公演はありません
                        @else
                            <span id="venue-subtitle">{{ $artist ? $artist->name : ($performances->pluck('concert.artist_id')->unique()->count() === 1 ? $performances->first()['concert']->artist?->name : 'All Artists') }} — すべての公演・全{{ count($performances) }}件</span>
                        @endif
                    </p>
                </div>
                <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0;">
                    @livewire('venue-search', ['dbArtistId' => $artist?->id ?? 'all'], key('db-venue-search-pc'))
                </div>
            </div>

            {{-- 見出しブロックの右下の虫眼鏡（SP表示のみ）：押すとフォームが開き、ボタン自体は隠れる（Database の曲のページと同じ） --}}
            <div class="database-hero-icons">
                <button type="button" id="spSearchButtonDbVenue" class="sp" onclick="document.getElementById('spSearchButtonDbVenue').style.display='none'; document.getElementById('spSearchFormDbVenue').style.display='block';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                </button>
            </div>

            {{-- 検索フォーム（SP表示）。最初は閉じておき、虫眼鏡のボタンで開く。閉じるボタンで戻す（Database の曲のページと同じ） --}}
            <div class="sp" id="spSearchFormDbVenue" style="margin-top: 10px; display: none;">
                <div>
                    @livewire('venue-search', ['dbArtistId' => $artist?->id ?? 'all'], key('db-venue-search-sp'))
                    <div style="text-align: center; margin-top: 15px;">
                        <button type="button" onclick="document.getElementById('spSearchFormDbVenue').style.display='none'; document.getElementById('spSearchButtonDbVenue').style.display='flex';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center;">
                            <i class="fa-solid fa-xmark" style="font-size: 16px;"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container database-year-content">
        @if ($performances->isNotEmpty())
            @php($hasOld = $performances->contains(fn ($performance) => $performance['old'] !== null))
            {{-- 全アーティストのときはアーティストごとに分ける（公演の多い順） --}}
            @php($groups = $artist ? collect([$performances]) : $performances->groupBy(fn ($performance) => $performance['concert']->artist_id)
                ->sort(fn ($a, $b) => [$b->count(), $b->max('date')] <=> [$a->count(), $a->max('date')]))
            {{-- 全アーティストのときは、タブで切り替える（最初は All＝全アーティストの公演。アーティストのタブは公演の多い順）。アーティストが1つだけならそのアーティストのタブだけ --}}
            @php($tabbed = !$artist)
            @php($single = $groups->count() === 1)
            @if ($tabbed)
                @include('mypage.attendances._live_tabs', ['liveTabs' => ($single ? [] : ['artist-all' => 'All']) + $groups->mapWithKeys(fn ($group, $artistId) => ['artist-' . $artistId => $group->first()['concert']->artist?->name])->all(), 'liveTabsStatic' => $single])
                @if (!$single)
                    @php($groups = collect(['all' => $performances])->union($groups))
                @endif
            @endif
            @foreach ($groups as $artistId => $group)
                <div @if ($tabbed) data-live-tab-panel="artist-{{ $artistId }}" data-subtitle="{{ ($artistId === 'all' ? 'All Artists' : $group->first()['concert']->artist?->name) . ' — すべての公演・全' . $group->count() . '件' }}" @if (!$loop->first) hidden @endif @endif>
                <table class="table table-striped fixed-cols">
                    <thead>
                        <tr>
                            <th class="mobile col-no">#</th>
                            <th class="mobile col-date">開催日</th>
                            @if ($artistId === 'all')
                                <th class="mobile" style="width: 180px;">アーティスト</th>
                            @endif
                            <th class="mobile">タイトル</th>
                            @if ($hasOld)
                                <th class="mobile">旧会場名</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($group as $performance)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td class="td_date">{{ date('Y.m.d', strtotime($performance['date'])) }}</td>
                                @if ($artistId === 'all')
                                    <td>{{ $performance['concert']->artist?->name }}</td>
                                @endif
                                <td class="td_title"><a href="{{ $performance['url'] }}">{{ $performance['concert']->title }}</a></td>
                                @if ($hasOld)
                                    <td>{{ $performance['old'] }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            @endforeach
        @endif
        <br>
    </div>
    @if (!$artist)
        {{-- タブを変えたら、見出しの下のアーティスト・件数もそのタブのものに --}}
        <script>
            document.addEventListener('live-tab-opened', function (event) {
                var panel = document.querySelector('[data-live-tab-panel="' + event.detail + '"]');
                var subtitle = document.getElementById('venue-subtitle');
                if (panel && subtitle) subtitle.textContent = panel.getAttribute('data-subtitle');
            });
        </script>
    @endif
@endsection
