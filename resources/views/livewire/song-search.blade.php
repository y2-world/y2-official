<div x-data="{
    open: false,
    selectedIndex: -1,
    songs: @entangle('songs'),
    init() {
        try {
            this.$watch('open', value => {
                if (value) {
                    this.selectedIndex = -1;
                }
            });
        } catch (e) {
            console.error('Alpine.js watch error:', e);
        }
    },
    // 別表記（バージョン別の表記）の候補は url（曲のページをその表記で絞り込んだもの）へ
    selectSong(song) {
        if (song && song.url) {
            window.location.href = song.url;
        } else if (song && song.id) {
            window.location.href = '/setlists/songs/' + song.id;
        }
    },
    navigateDown() {
        if (this.songs && this.selectedIndex < this.songs.length - 1) {
            this.selectedIndex++;
        }
    },
    navigateUp() {
        if (this.selectedIndex > 0) {
            this.selectedIndex--;
        }
    },
    selectCurrent() {
        if (this.songs && this.selectedIndex >= 0 && this.selectedIndex < this.songs.length) {
            this.selectSong(this.songs[this.selectedIndex]);
        }
    }
}" class="search-wrapper" style="position: relative;">
    <input
        type="text"
        wire:model.live.debounce.300ms="search"
        @focus="open = true"
        @blur="setTimeout(() => open = false, 200)"
        @keydown.down.prevent="navigateDown()"
        @keydown.up.prevent="navigateUp()"
        @keydown.enter.prevent="selectCurrent()"
        class="database-search-input"
        placeholder="楽曲を検索..."
        autocomplete="off">

    <div
        x-show="open && Array.isArray(songs) && songs.length > 0"
        x-transition
        style="position: absolute; top: 100%; left: 0; width: auto; min-width: 300px; background: white; border: 1px solid #ddd; border-radius: 4px; margin-top: 4px; max-height: 190px; overflow-y: auto; z-index: 1000; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
        <template x-for="(song, index) in (Array.isArray(songs) ? songs : [])" :key="song.id || index">
            <div
                @click="selectSong(song)"
                :class="{ 'bg-gray-100': index === selectedIndex }"
                class="song-search-suggestion"
                style="padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #eee; color: black; text-align: left;"
                @mouseenter="selectedIndex = index">
                <span x-text="song.title"></span>
                <span x-show="song.artist" x-text="' - ' + song.artist" style="color: #666;"></span>
            </div>
        </template>
    </div>
</div>
