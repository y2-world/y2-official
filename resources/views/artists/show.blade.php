@extends('layouts.app')
@section('title', 'Yuki Official - ' . $artist->name)

@section('og_title', $artist->name . ' - Yuki Official')
@section('og_description', 'All setlists featuring ' . $artist->name)
@section('og_type', 'profile')

@section('content')
    <?php $artist_id = $artist->id; ?>
    <div class="database-hero database-hero--nav">
        <div class="container">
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
                    <a class="year-select year-select-link year-select-icon" href="{{ route('stats.artist', $artist->id) }}" title="Stats" aria-label="Stats"><i class="fa-solid fa-chart-simple"></i></a>
                    <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value;">
                        <option value="" disabled>Live Type</option>
                        <option value="{{ $typeUrl(null) }}" {{ $filterType ? '' : 'selected' }}>All</option>
                        <option value="{{ $typeUrl('1') }}" {{ $filterType === '1' ? 'selected' : '' }}>Live</option>
                        <option value="{{ $typeUrl('2') }}" {{ $filterType === '2' ? 'selected' : '' }}>Fes</option>
                    </select>
                    {{-- アーティストを切り替えるとき、そのアーティストにも選んでいる年のセットリストがあれば年を引き継ぐ（無ければ年は外す） --}}
                    <select class="year-select" name="select" onChange="location.href=value;">
                        {{-- All Artists：年を選んでいればその年のすべて、選んでいなければすべてのセットリストへ --}}
                        <option value="{{ $filterYear ? url('/setlists/years', $filterYear) : url('/setlists') }}">All Artists</option>
                        {{-- Live（単独ライブで見た）/ Fes（フェスでだけ見た）に分ける --}}
                        @foreach ($artistGroups as $groupLabel => $groupArtists)
                            @if ($groupArtists->isNotEmpty())
                                <optgroup label="{{ $groupLabel }}">
                                    @foreach ($groupArtists as $artistItem)
                                        <option value="{{ url('/setlists/artists', $artistItem->id) }}{{ $filterYear && in_array($artistItem->id, $artistIdsInFilterYear) ? '?year=' . $filterYear : '' }}" {{ $artistItem->id == $artist->id ? 'selected' : '' }}>{{ $artistItem->name }}</option>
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

    <div class="container-lg database-year-content">
        @if($setlists->isEmpty())
            <p style="text-align: center; color: #999; margin-top: 40px;">セットリストがありません。</p>
        @endif
        @if(!$setlists->isEmpty())
            <table class="table table-striped count fixed-cols">
                <thead>
                    <tr>
                        <th class="mobile col-no">#</th>
                        <th class="mobile col-date">開催日</th>
                        <th class="mobile">タイトル</th>
                        <th class="pc col-venue">会場</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($setlists as $setlist)
                        <tr>
                            <td></td>
                            <td>{{ date('Y.m.d', strtotime($setlist->date)) }}</td>
                            <td><a href="{{ route('setlists.show', $setlist->id) }}?from=artist">{{ $setlist->title }}</a></td>
                            <td class="pc"><a
                                    href="{{ url('/venue?keyword=' . urlencode($setlist->venue)) }}">{{ $setlist->venue }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
        <br>
    </div>
@endsection

@section('page-script')
@endsection
