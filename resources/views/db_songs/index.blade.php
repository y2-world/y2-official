@extends('layouts.app')
@section('title', 'Yuki Official - ' . $artist->name . ' Songs')
@section('content')
    <div class="database-hero database-hero--nav">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
            ['label' => 'Database', 'url' => '/database'],
            ['label' => $artist->name, 'url' => route('database.artist', $artist->id)],
            ['label' => 'Songs'],
        ]])
            <div class="setlists-header-row">
                <div style="flex-shrink: 0;">
                    <h1 class="database-title" style="white-space: nowrap;">Songs</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">{{ $artist->name }} — すべての楽曲コレクション</p>
                </div>
                <div class="header-selects" style="display: flex; align-items: center; gap: 10px; flex-wrap: nowrap; overflow-x: auto; max-width: 100%;">
                    {{-- 虫眼鏡アイコン（SP表示のみ） --}}
                    <button type="button" id="spSearchButtonSongs" class="sp" onclick="var form = document.getElementById('spSearchFormSongs'); var icon = this.querySelector('i'); if (form.style.display === 'none' || form.style.display === '') { form.style.display='block'; icon.className='fa-solid fa-xmark'; } else { form.style.display='none'; icon.className='fa-solid fa-magnifying-glass'; }" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                    </button>
                    <select class="year-select" name="select" onChange="location.href=value;">
                        <option value="" disabled>Discography</option>
                        <option value="{{ route('database.songs', $artist->id) }}" selected>Songs</option>
                        <option value="{{ route('database.singles', $artist->id) }}">Singles</option>
                        <option value="{{ route('database.albums', $artist->id) }}">Albums</option>
                    </select>
                    <select class="year-select" name="select" onChange="location.href=value;">
                        <option value="" disabled selected>Live</option>
                        <option value="{{ route('database.live', $artist->id) }}">All</option>
                        <option value="{{ route('database.live', $artist->id) }}?type=6">Tours</option>
                        {{-- Events（イベント）の中を All / Fes / Others に分ける（マイページの Artists の Live / Fes と同じ見せ方） --}}
                        <optgroup label="Events">
                            <option value="{{ route('database.live', $artist->id) }}?type=2">All</option>
                            <option value="{{ route('database.live', $artist->id) }}?type=7">Fes</option>
                            <option value="{{ route('database.live', $artist->id) }}?type=8">Others</option>
                        </optgroup>
                    </select>
                    <select class="year-select" name="select" onChange="location.href=value;">
                        <option value="" disabled selected>Years</option>
                        @foreach ($bios as $bio)
                            <option value="{{ route('database.biography.year', [$artist->id, $bio->year]) }}">{{ $bio->year }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0;">
                    @livewire('database-song-search', ['artistId' => $artist->id])
                </div>
            </div>

            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormSongs" style="margin-top: 15px; display: none;">
                @livewire('database-song-search', ['artistId' => $artist->id])
            </div>
        </div>
    </div>

    <div class="container-lg database-year-content">
        <table class="table table-striped">
            <thead>
                <tr>
                    <th class="mobile">#</th>
                    <th class="mobile">タイトル</th>
                    <th class="mobile">シングル / アルバム</th>
                    <th class="pc">リリース日</th>
                </tr>
            </thead>
            <tbody id="songs-container">
                @include('db_songs._list', ['songs' => $songs])
            </tbody>
        </table>
        </div>
        <div class="pagination" id="pagination-links" style="display: none;">
            {!! $songs->links() !!}
        </div>
        <br>
    </div>
@endsection

@section('page-script')
    <script src="{{ asset('/js/infinite-scroll.js?v=20260928') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            @if($songs->hasMorePages())
                let rawUrl = '{!! $songs->nextPageUrl() !!}';
                // Remove hostname and reconstruct with current location
                let pathname = new URL(rawUrl).pathname + new URL(rawUrl).search;
                let nextUrl = window.location.protocol + '//' + window.location.host + pathname;
                new InfiniteScroll({
                    container: '#songs-container',
                    nextPageUrl: nextUrl
                });
            @else
                // ページがない場合はページネーションを表示
                document.getElementById('pagination-links').style.display = 'block';
            @endif
        });
    </script>
@endsection
