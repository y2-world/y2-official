{{-- マイページで作ったアーティストの Songs / Singles / Albums の見出し。公式の Database の一覧と同じく、
     左に見出し、右に Discography（Songs / Singles / Albums）と Live を切り替えるセレクト。$current は songs / singles / albums --}}
<div class="setlists-header-row">
    <div style="flex-shrink: 0;">
        <h1 class="database-title" style="white-space: nowrap;">{{ $title }}</h1>
        <p class="database-subtitle" style="margin: 4px 0 0;">{{ $artist->name }} — {{ $subtitle }}</p>
    </div>
    <div class="header-selects" style="display: flex; align-items: center; gap: 10px; flex-wrap: nowrap; overflow-x: auto; max-width: 100%;">
        {{-- 虫眼鏡アイコン（SP表示のみ。公式の Database の一覧と同じ） --}}
        <button type="button" class="sp" onclick="var form = document.getElementById('spSearchFormUserArtist'); var icon = this.querySelector('i'); if (form.style.display === 'none' || form.style.display === '') { form.style.display='block'; icon.className='fa-solid fa-xmark'; } else { form.style.display='none'; icon.className='fa-solid fa-magnifying-glass'; }" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
            <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
        </button>
        <select class="year-select" name="select" onChange="location.href=value;">
            <option value="" disabled>Discography</option>
            <option value="{{ route('mypage.user_artists.songs', $artist->id) }}" {{ $current === 'songs' ? 'selected' : '' }}>Songs</option>
            <option value="{{ route('mypage.user_artists.singles', $artist->id) }}" {{ $current === 'singles' ? 'selected' : '' }}>Singles</option>
            <option value="{{ route('mypage.user_artists.albums', $artist->id) }}" {{ $current === 'albums' ? 'selected' : '' }}>Albums</option>
        </select>
        <select class="year-select" name="select" onChange="location.href=value;">
            <option value="" disabled selected>Live</option>
            <option value="{{ route('mypage.user_artists.live', $artist->id) }}">All</option>
            <option value="{{ route('mypage.user_artists.live', [$artist->id, 'type' => 6]) }}">Tours</option>
            <option value="{{ route('mypage.user_artists.live', [$artist->id, 'type' => 2]) }}">Events</option>        </select>
        @include('mypage.user_artists._years_select')
    </div>
    <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0;">
        @livewire('user-artist-song-search', ['artistId' => $artist->id])
    </div>
</div>

{{-- 検索フォーム（SP表示） --}}
<div class="sp" id="spSearchFormUserArtist" style="margin-top: 15px; display: none;">
    @livewire('user-artist-song-search', ['artistId' => $artist->id])
</div>
