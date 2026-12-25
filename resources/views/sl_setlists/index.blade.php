@extends('layouts.app')
@section('title', "Yuki Official - Yuki's Setlists")

@section('og_title', "Yuki's Setlists - Yuki Official")
@section('og_description', 'Browse all setlists from Yuki Yoshida performances')
@section('og_type', 'website')

@section('content')
    <div class="database-hero database-hero--nav">
        <div class="container live-list-page">
            <div class="setlists-header-row">
                <div style="flex-shrink: 0;">
                    <h1 class="database-title" style="white-space: nowrap;">Yuki's Setlists</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">すべてのセットリスト</p>
                 </div>
                <div class="header-selects" style="display: flex; align-items: center; gap: 10px; flex-wrap: nowrap; overflow-x: auto; max-width: 100%;">
                    {{-- 虫眼鏡アイコン（SP表示のみ） --}}
                    <button type="button" id="spSearchButtonSetlists" class="sp" onclick="var form = document.getElementById('spSearchFormSetlists'); var icon = this.querySelector('i'); if (form.style.display === 'none' || form.style.display === '') { form.style.display='block'; icon.className='fa-solid fa-xmark'; } else { form.style.display='none'; icon.className='fa-solid fa-magnifying-glass'; }" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                    </button>
                    @include('sl_setlists._stats_icons', ['statsUrl' => route('stats.index', ['tab' => 'personal']), 'stampsUrl' => route('stats.index', ['tab' => 'personal', 'stats_tab' => 'stamps', 'only' => 'stamps'])])
                    @include('sl_setlists._view_toggle', ['order' => $order, 'defaultOrder' => 'new'])
                    <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value;">
                        <option value="" disabled selected>Live Type</option>
                        @php $postedSelected = \App\Support\YukiSetlistRows::postedOnly(); @endphp
                        <option value="{{ url('/setlists') }}" data-no-posted {{ request('type') || $postedSelected ? '' : 'selected' }}>All</option>
                        <option value="{{ url('/setlists?type=1') }}" data-no-posted {{ request('type') == '1' && !$postedSelected ? 'selected' : '' }}>Live</option>
                        <option value="{{ url('/setlists?type=2') }}" data-no-posted {{ request('type') == '2' && !$postedSelected ? 'selected' : '' }}>Fes</option>
                        {{-- Posted：マイページに投稿した公演だけ（Yuki 本人のときだけ） --}}
                        @if (\App\Support\YukiSetlistRows::viewerIsYuki())
                            <option value="{{ url('/setlists?posted=1') }}" {{ $postedSelected ? 'selected' : '' }}>Posted</option>
                        @endif
                    </select>
                    <select class="year-select" name="select" onChange="location.href=value;">
                        <option value="{{ request()->fullUrl() }}" selected>All Artists</option>
                        @foreach ($artistGroups as $groupLabel => $groupArtists)
                            @if ($groupArtists->isNotEmpty())
                                <optgroup label="{{ $groupLabel }}">
                                    @foreach ($groupArtists as $artist)
                                        <option value="{{ url('/setlists/artists', $artist->id) }}{{ in_array(request('type'), ['1', '2'], true) ? '?type=' . request('type') : '' }}">{{ $artist->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                    <select class="year-select" name="select" onChange="location.href=value;">
                        <option value="{{ request()->fullUrl() }}" selected>All Years</option>
                        @foreach ($years as $year)
                            <option value="{{ url('/setlists/years', $year->year) }}{{ in_array(request('type'), ['1', '2'], true) ? '?type=' . request('type') : '' }}">{{ $year->year }}</option>
                        @endforeach
                    </select>
                    @include('sl_setlists._posted_filter')
                </div>
                <div style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0; display: none;" class="setlists-search-pc">
                    @livewire('song-search')
                </div>
            </div>


            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormSetlists" style="margin-top: 20px; display: none;">
                @livewire('song-search')
            </div>

        </div>
    </div>

    <div class="container-lg database-year-content live-list-page">

        {{-- これからのライブ。見出しを押すと折りたたむ（マイページの一覧と同じ） --}}
        @if($upcomingSetlists->count() > 0)
            <details class="live-list-accordion" open>
            <summary><h3 style="margin-top: 0; margin-bottom: 15px;">Upcoming Shows <i class="fa-solid fa-chevron-down live-list-accordion-icon"></i></h3></summary>
            <div class="live-list-cards live-list-venue-pc">
                @foreach ($upcomingSetlists as $index => $setlist)
                    @include('sl_setlists._card', [
                        'setlistId' => $setlist->id, 'date' => $setlist->date, 'number' => $index + 1,
                        'title' => $setlist->title, 'url' => route('setlists.show', $setlist->id),
                        'artistName' => request('type') != 2 && !$setlist->fes && $setlist->artist_id && $setlist->artist ? $setlist->artist->name : null,
                        'artistUrl' => $setlist->artist_id ? url('/setlists/artists', $setlist->artist_id) : null,
                        'venue' => $setlist->venue,
                    ])
                @endforeach
            </div>
            </details>
        @endif

        {{-- 今までのライブ。見出しを押すと折りたたむ --}}
        <details class="live-list-accordion" open>
        <summary><h3 style="margin-top: {{ $upcomingSetlists->count() > 0 ? '30px' : '0' }}; margin-bottom: 15px;">Past Shows <i class="fa-solid fa-chevron-down live-list-accordion-icon"></i></h3></summary>
        @if ($pastSetlists->isEmpty())
            <p style="color: #718096; text-align: center;">{{ \App\Support\YukiSetlistRows::postedOnly() ? '投稿した公演がありません。' : 'セットリストがありません。' }}</p>
        @endif
        <div class="live-list-cards live-list-venue-pc" id="setlists-container">
            @include('sl_setlists._list', ['setlists' => $pastSetlists, 'totalCount' => $pastTotalCount, 'type' => $type, 'order' => $order])
        </div>
        <div class="pagination" id="pagination-links" style="display: none;">
            {!! $pastSetlists->links() !!}
        </div>
        </details>
        <br>
    </div>
@endsection

@section('page-script')
    <script src="{{ asset('/js/infinite-scroll.js?v=20261207c') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            console.log('DOM loaded');
            console.log('Has more pages: {{ $pastSetlists->hasMorePages() ? "true" : "false" }}');
            console.log('InfiniteScroll class available:', typeof InfiniteScroll);

            @if($pastSetlists->hasMorePages())
                console.log('Initializing InfiniteScroll...');
                let rawUrl = '{!! $pastSetlists->nextPageUrl() !!}';
                // Remove hostname and reconstruct with current location
                let pathname = new URL(rawUrl).pathname + new URL(rawUrl).search;
                let nextUrl = window.location.protocol + '//' + window.location.host + pathname;
                const infiniteScroll = new InfiniteScroll({
                    container: '#setlists-container',
                    nextPageUrl: nextUrl
                });
                console.log('InfiniteScroll instance:', infiniteScroll);
            @else
                console.log('No more pages, skipping InfiniteScroll initialization');
                // ページがない場合はページネーションを表示
                const pagination = document.getElementById('pagination-links');
                if (pagination) {
                    pagination.style.display = 'block';
                }
            @endif
        });
    </script>
@endsection
