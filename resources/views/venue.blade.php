@extends('layouts.app')
@section('title', 'Yuki Official - Venue : ' . $keyword)
@section('content')
    <div class="database-hero database-hero--nav">
        <div class="container live-list-page" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => "Yuki's Setlists", 'url' => '/setlists'],
                ['label' => $keyword],
            ]])
            <div class="setlists-header-row">
                <div style="flex-shrink: 0;">
                    <h1 class="database-title venue-title">{{ $keyword }}</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">
                        @if ($data->isEmpty())
                            この会場のセットリストはありません
                        @else
                            すべてのセットリスト・全{{ count($data) }}件
                        @endif
                    </p>
                </div>
                {{-- 見出しのアイコンとプルダウン：マイページの会場の一覧と同じ並び（虫眼鏡（スマホ）・Stats・スタンプ帳・地図・表示の切り替え・Live Type・All Artists・All Years）。
                     プルダウンを選ぶと、マイページと同じく Yuki's Setlists のその一覧（すべて・アーティスト・年）へ --}}
                <div class="header-selects" style="display: flex; align-items: center; gap: 10px; flex-wrap: nowrap; overflow-x: auto; max-width: 100%;">
                    <button type="button" id="spSearchButtonVenue" class="sp" onclick="var form = document.getElementById('spSearchFormVenue'); var icon = this.querySelector('i'); if (form.style.display === 'none' || form.style.display === '') { form.style.display='block'; icon.className='fa-solid fa-xmark'; } else { form.style.display='none'; icon.className='fa-solid fa-magnifying-glass'; }" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                    </button>
                    @include('sl_setlists._stats_icons', ['statsUrl' => route('stats.index', ['tab' => 'personal']), 'stampsUrl' => route('stats.index', ['tab' => 'personal', 'stats_tab' => 'stamps', 'only' => 'stamps'])])
                    @include('sl_setlists._view_toggle', ['order' => 'old', 'defaultOrder' => 'old'])
                    <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value;">
                        <option value="" disabled>Live Type</option>
                        @php $postedSelected = \App\Support\YukiSetlistRows::postedOnly(); @endphp
                        <option value="{{ url('/setlists') }}" data-no-posted {{ $postedSelected ? '' : 'selected' }}>All</option>
                        <option value="{{ url('/setlists?type=1') }}" data-no-posted>Live</option>
                        <option value="{{ url('/setlists?type=2') }}" data-no-posted>Fes</option>
                        @if (\App\Support\YukiSetlistRows::viewerIsYuki())
                            <option value="{{ url('/setlists?posted=1') }}" {{ $postedSelected ? 'selected' : '' }}>Posted</option>
                        @endif
                    </select>
                    <select class="year-select" name="select" onChange="if (this.value) location.href=value;">
                        <option value="" selected>All Artists</option>
                        @foreach ($artistGroups as $groupLabel => $groupArtists)
                            @if ($groupArtists->isNotEmpty())
                                <optgroup label="{{ $groupLabel }}">
                                    @foreach ($groupArtists as $artist)
                                        <option value="{{ url('/setlists/artists', $artist->id) }}">{{ $artist->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                    <select class="year-select" name="select" onChange="if (this.value) location.href=value;">
                        <option value="" selected>All Years</option>
                        @foreach ($years as $year)
                            <option value="{{ url('/setlists/years', $year) }}">{{ $year }}</option>
                        @endforeach
                    </select>
                    @include('sl_setlists._posted_filter')
                </div>
                <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0; display: none;">
                    @livewire('venue-search')
                </div>
            </div>

            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormVenue" style="margin-top: 15px; display: none;">
                @livewire('venue-search')
            </div>
        </div>
    </div>

    <div class="container-lg database-year-content live-list-page">
        @if (!$data->isEmpty())
            <div class="live-list-cards">
                @foreach ($data as $result)
                    @include('sl_setlists._card', [
                        'setlistId' => $result->setlist_id ?? null, 'date' => $result->date, 'number' => $loop->iteration,
                        'title' => $result->title, 'url' => $result->url,
                        'artistName' => $result->artist_name, 'artistUrl' => $result->artist_url,
                    ])
                @endforeach
            </div>
            </div>
            <br>
        @endif
        {{-- <div class=”pagination”>
            {!! $data->links() !!}
        </div> --}}
    </div>
@endsection

@section('page-script')
@endsection
