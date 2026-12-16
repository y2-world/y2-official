@extends('layouts.app')
@section('title', 'Yuki Official - ' . $artist->name)

@section('og_title', $artist->name . ' - Yuki Official')
@section('og_description', 'All setlists featuring ' . $artist->name)
@section('og_type', 'profile')

@section('content')
    <?php $artist_id = $artist->id; ?>
    <div class="database-hero database-hero--nav">
        <div class="container live-list-page">
            <div class="setlists-header-row">
                <div style="flex-shrink: 0;">
                    {{-- Database にライブか曲が登録されているアーティストは、名前から Database のアーティストページへ --}}
                    <h1 class="database-title" style="white-space: nowrap;">@if ($hasDatabase)<a href="{{ route('database.artist', $artist->id) }}" class="header-link">{{ $artist->name }} <i class="fa-solid fa-chevron-right header-link-arrow" aria-hidden="true"></i></a>@else{{ $artist->name }}@endif</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">すべてのセットリスト</p>
                </div>
                <div class="header-selects" style="display: flex; align-items: center; gap: 10px; flex-wrap: nowrap; overflow-x: auto; max-width: 100%;">
                    {{-- 虫眼鏡アイコン（SP表示のみ） --}}
                    <button type="button" id="spSearchButtonArtist" class="sp" onclick="var form = document.getElementById('spSearchFormArtist'); var icon = this.querySelector('i'); if (form.style.display === 'none' || form.style.display === '') { form.style.display='block'; icon.className='fa-solid fa-xmark'; } else { form.style.display='none'; icon.className='fa-solid fa-magnifying-glass'; }" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                    </button>
                    {{-- /setlists と同じ Stats と Live Type。Stats はこのアーティストの統計、Live Type は選んでいる年を引き継ぐ --}}
                    @php $typeUrl = fn ($type) => url('/setlists/artists', $artist->id) . (($q = http_build_query(array_filter(['year' => $filterYear, 'type' => $type]))) ? '?' . $q : ''); @endphp
                    {{-- スタンプ帳は曲が登録されているアーティストだけ（公式の Database に曲が無ければ、結び付いたマイページのアーティストの曲で） --}}
                    @php $hasStampBook = \App\Models\DbSong::where('artist_id', $artist->id)->exists() || \App\Support\ArtistLink::userArtistFor($artist)?->songs()->exists(); @endphp
                    @include('sl_setlists._stats_icons', ['statsUrl' => route('stats.artist', $artist->id), 'stampsUrl' => $hasStampBook ? route('stats.stamps', $artist->id) : null, 'showMap' => false])
                    @include('sl_setlists._view_toggle', ['order' => $order, 'defaultOrder' => 'old'])
                    {{-- ツアーごとにまとめる切り替え（同じツアーに2公演以上あるときだけ） --}}
                    @if ($tourGroups->contains(fn ($group) => count($group) > 1))
                        @include('sl_setlists._group_toggle')
                    @endif
                    <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value;">
                        <option value="" disabled>Live Type</option>
                        @php $postedSelected = \App\Support\YukiSetlistRows::postedOnly(); @endphp
                        <option value="{{ $typeUrl(null) }}" data-no-posted {{ $filterType || $postedSelected ? '' : 'selected' }}>All</option>
                        <option value="{{ $typeUrl('1') }}" data-no-posted {{ $filterType === '1' && !$postedSelected ? 'selected' : '' }}>Live</option>
                        <option value="{{ $typeUrl('2') }}" data-no-posted {{ $filterType === '2' && !$postedSelected ? 'selected' : '' }}>Fes</option>
                        {{-- Posted：マイページに投稿した公演だけ（Yuki 本人のときだけ） --}}
                        @if (\App\Support\YukiSetlistRows::viewerIsYuki())
                            <option value="{{ url('/setlists/artists', $artist->id) . '?' . http_build_query(array_filter(['year' => $filterYear, 'posted' => 1])) }}" {{ $postedSelected ? 'selected' : '' }}>Posted</option>
                        @endif
                    </select>
                    {{-- アーティストを切り替えるとき、そのアーティストにも選んでいる年のセットリストがあれば年を引き継ぐ（無ければ年は外す）。Live / Fes はいつも引き継ぐ --}}
                    <select class="year-select" name="select" onChange="location.href=value;">
                        {{-- All Artists：年を選んでいればその年のすべて、選んでいなければすべてのセットリストへ --}}
                        <option value="{{ $filterYear ? url('/setlists/years', $filterYear) : url('/setlists') }}{{ $filterType ? '?type=' . $filterType : '' }}">All Artists</option>
                        {{-- Live（単独ライブで見た）/ Fes（フェスでだけ見た）に分ける --}}
                        @foreach ($artistGroups as $groupLabel => $groupArtists)
                            @if ($groupArtists->isNotEmpty())
                                <optgroup label="{{ $groupLabel }}">
                                    @foreach ($groupArtists as $artistItem)
                                        <option value="{{ url('/setlists/artists', $artistItem->id) . (($q = http_build_query(array_filter(['year' => $filterYear && in_array($artistItem->id, $artistIdsInFilterYear) ? $filterYear : null, 'type' => $filterType]))) ? '?' . $q : '') }}" {{ $artistItem->id == $artist->id ? 'selected' : '' }}>{{ $artistItem->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                    {{-- 年はこのアーティストのセットリストがある年だけ。選ぶとこのアーティストのその年に絞り込む --}}
                    <select class="year-select" name="select" onChange="location.href=value;">
                        <option value="{{ url('/setlists/artists', $artist->id) }}{{ $filterType ? '?type=' . $filterType : '' }}" {{ $filterYear ? '' : 'selected' }}>All Years</option>
                        @foreach ($years as $year)
                            <option value="{{ url('/setlists/artists', $artist->id) }}?year={{ $year->year }}{{ $filterType ? '&type=' . $filterType : '' }}" {{ (string) $filterYear === (string) $year->year ? 'selected' : '' }}>{{ $year->year }}</option>
                        @endforeach
                    </select>
                    @include('sl_setlists._posted_filter')
                </div>
                <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0; display: none;">
                    @livewire('song-search', ['artistId' => $artist->id])
                </div>
            </div>


            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormArtist" style="margin-top: 15px; display: none;">
                @livewire('song-search', ['artistId' => $artist->id])
            </div>
        </div>
    </div>

    <div class="container-lg database-year-content live-list-page">
        @if($setlists->isEmpty())
            <p style="text-align: center; color: #999; margin-top: 40px;">セットリストがありません。</p>
        @endif
        @if(!$setlists->isEmpty())
            {{-- ツアーごとにまとめる表示（一覧の表示でまとめるを選んだときだけ CSS で出す。それ以外は下の公演ごとのカード） --}}
            @if ($tourGroups->contains(fn ($group) => count($group) > 1))
            @include('sl_setlists._tour_groups', ['tourItems' => $tourGroups->map(fn ($group, $groupIndex) => [
                'number' => $order === 'old' ? $groupIndex + 1 : count($tourGroups) - $groupIndex,
                'ids' => $group->pluck('id')->all(),
                'title' => $group->first()->dbConcert->title ?? $group->first()->title,
                // 1公演だけのときは公演ごとのカードと同じもの
                'card' => count($group) === 1 ? [
                    'setlistId' => $group->first()->id, 'date' => $group->first()->date,
                    'title' => $group->first()->title, 'url' => route('setlists.show', $group->first()->id) . '?from=artist-' . $artist->id,
                    'venue' => $group->first()->venue,
                ] : null,
                'shows' => $group->map(fn ($setlist) => [
                    'date' => $setlist->date, 'venue' => $setlist->venue,
                    'url' => route('setlists.show', $setlist->id) . '?from=artist-' . $artist->id,
                    'extra' => \App\Support\YukiSetlistRows::postedIcon($setlist->date),
                ])->all(),
            ])->all()])
            @endif
            <div class="live-list-cards live-list-by-show live-list-venue-pc">
                @foreach ($setlists as $setlist)
                    @include('sl_setlists._card', [
                        'cardAttrs' => ' data-setlist-ids="' . $setlist->id . '"',
                        'setlistId' => $setlist->id, 'date' => $setlist->date, 'number' => $order === 'old' ? ($setlists->currentPage() - 1) * $setlists->perPage() + $loop->iteration : $setlists->total() - ($setlists->currentPage() - 1) * $setlists->perPage() - $loop->index,
                        'title' => $setlist->title, 'url' => route('setlists.show', $setlist->id) . '?from=artist-' . $artist->id,
                        'venue' => $setlist->venue,
                    ])
                @endforeach
            </div>
            </div>
        @endif
        <br>
    </div>
@endsection

@section('page-script')
@endsection
