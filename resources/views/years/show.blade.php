@extends('layouts.app')
@section('title', 'Yuki Official - ' . $year->year)

@section('og_title', $year->year . " Yuki's Setlists - Yuki Official")
@section('og_description', 'All setlists from ' . $year->year)
@section('og_type', 'website')

@section('content')
    <div class="database-hero database-hero--nav">
        <div class="container live-list-page">
            <div class="setlists-header-row">
                <div style="flex-shrink: 0;">
                    <h1 class="database-title" style="white-space: nowrap;">{{ $year->year }}</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">すべてのセットリスト</p>
                </div>
                <div class="header-selects" style="display: flex; align-items: center; gap: 10px; flex-wrap: nowrap; overflow-x: auto; max-width: 100%;">
                    {{-- 虫眼鏡アイコン（SP表示のみ） --}}
                    <button type="button" id="spSearchButtonYears" class="sp" onclick="var form = document.getElementById('spSearchFormYears'); var icon = this.querySelector('i'); if (form.style.display === 'none' || form.style.display === '') { form.style.display='block'; icon.className='fa-solid fa-xmark'; } else { form.style.display='none'; icon.className='fa-solid fa-magnifying-glass'; }" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                    </button>
                    {{-- /setlists と同じアイコンと Live Type。Stats のアイコンは、この年の Recap（RecapController::yuki）を開く --}}
                    @php $typeQuery = $filterType ? 'type=' . $filterType : ''; @endphp
                    @include('sl_setlists._stats_icons', ['statsUrl' => route('recap.yuki', $year->year), 'statsLabel' => 'Recap', 'statsIcon' => 'fa-solid fa-clock-rotate-left', 'stampsUrl' => route('stats.index', ['tab' => 'personal', 'stats_tab' => 'stamps', 'only' => 'stamps'])])
                    @include('sl_setlists._view_toggle', ['order' => $order, 'defaultOrder' => 'old'])
                    <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value;">
                        <option value="" disabled>Live Type</option>
                        @php $postedSelected = \App\Support\YukiSetlistRows::postedOnly(); @endphp
                        <option value="{{ url('/setlists/years', $year->year) }}" data-no-posted {{ $filterType || $postedSelected ? '' : 'selected' }}>All</option>
                        <option value="{{ url('/setlists/years', $year->year) }}?type=1" data-no-posted {{ $filterType === '1' && !$postedSelected ? 'selected' : '' }}>Live</option>
                        <option value="{{ url('/setlists/years', $year->year) }}?type=2" data-no-posted {{ $filterType === '2' && !$postedSelected ? 'selected' : '' }}>Fes</option>
                        {{-- Posted：マイページに投稿した公演だけ（Yuki 本人のときだけ） --}}
                        @if (\App\Support\YukiSetlistRows::viewerIsYuki())
                            <option value="{{ url('/setlists/years', $year->year) }}?posted=1" {{ $postedSelected ? 'selected' : '' }}>Posted</option>
                        @endif
                    </select>
                    {{-- アーティストを選ぶと、そのアーティストのこの年のセットリストに絞り込む（候補はこの年にセットリストがあるアーティスト） --}}
                    <select class="year-select" name="select" onChange="location.href=value;">
                        <option value="{{ url('/setlists/years', $year->year) }}{{ $typeQuery ? '?' . $typeQuery : '' }}" selected>All Artists</option>
                        @foreach ($artists->whereIn('id', $yearArtistIds) as $artistItem)
                            <option value="{{ url('/setlists/artists', $artistItem->id) }}?year={{ $year->year }}{{ $typeQuery ? '&' . $typeQuery : '' }}">{{ $artistItem->name }}</option>
                        @endforeach
                    </select>
                    <select class="year-select" name="select" onChange="location.href=value;">
                        <option value="{{ url('/setlists') }}{{ $typeQuery ? '?' . $typeQuery : '' }}">All Years</option>
                        @foreach ($years as $yearItem)
                            <option value="{{ url('/setlists/years', $yearItem->year) }}{{ $typeQuery ? '?' . $typeQuery : '' }}" {{ $yearItem->year == $year->year ? 'selected' : '' }}>{{ $yearItem->year }}</option>
                        @endforeach
                    </select>
                    @include('sl_setlists._posted_filter')
                </div>
                <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0; display: none;">
                    @livewire('song-search')
                </div>
            </div>


            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormYears" style="margin-top: 15px; display: none;">
                @livewire('song-search')
            </div>
        </div>
    </div>

    <div class="container-lg database-year-content live-list-page">
        {{-- Live Type で絞り込んで0件のときは、アーティストのページと同じメッセージ --}}
        @if ($setlists->isEmpty())
            <p style="text-align: center; color: #999; margin-top: 40px;">セットリストがありません。</p>
        @else
        <div class="live-list-cards live-list-venue-pc">
            @foreach ($setlists as $setlist)
                @include('sl_setlists._card', [
                    'setlistId' => $setlist->id, 'date' => $setlist->date, 'number' => $order === 'new' ? $loop->remaining + 1 : $loop->iteration,
                    'title' => $setlist->title, 'url' => route('setlists.show', $setlist->id) . '?from=year',
                    'artistName' => !$setlist->fes && $setlist->artist_id && $setlist->artist ? $setlist->artist->name : null,
                    'artistUrl' => $setlist->artist_id ? url('/setlists/artists', $setlist->artist_id) : null,
                    'venue' => $setlist->venue,
                ])
            @endforeach
        </div>
        @endif
        </div>
    </div>
    <br>
    </div>
    </div>
@endsection

@section('page-script')
@endsection
