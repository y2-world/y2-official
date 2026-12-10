<?php

namespace App\Livewire;

use Illuminate\Support\Facades\DB;
use Livewire\Component;
use App\Models\SlSong;

class SongSearch extends Component
{
    public $search = '';
    public $songs = [];
    public $showDropdown = false;
    public $selectedIndex = -1;
    public $artistId = null; // アーティストIDをフィルタリング用に追加

    public function mount($artistId = null)
    {
        $this->artistId = $artistId;
        $this->loadInitialSongs();
    }

    public function loadInitialSongs()
    {
        $query = SlSong::query();

        // アーティストIDが指定されている場合はフィルタリング（アーティスト名は表示しない）
        if ($this->artistId) {
            // 2人以上で歌った曲（一緒に歌った人に入っている曲）も
            $query->sungBy($this->artistId);

            // アーティスト表記（グループのメンバーのソロ曲など）がある曲だけ、その表記を出す（Database の曲の検索と同じ）
            $songs = $query->get([
                'sl_songs.id as id',
                'sl_songs.title as title',
                DB::raw("NULLIF(TRIM(sl_songs.credit), '') as artist"),
            ]);
        } else {
            // アーティストIDが指定されていない場合は全楽曲をアーティスト名付きで表示
            $query->leftJoin('artists', 'artists.id', '=', 'sl_songs.artist_id');

            // アーティスト表記があれば、アーティスト名の代わりにそれを出す（Database の曲の検索と同じ）
            $songs = $query->get([
                'sl_songs.id as id',
                'sl_songs.title as title',
                DB::raw("COALESCE(NULLIF(TRIM(sl_songs.credit), ''), artists.name) as artist"),
            ]);
        }

        $this->songs = \App\Support\JapaneseNameSorter::sortBy($songs, 'title')
            ->take(10)
            ->values()
            ->toArray();
    }

    public function updatedSearch()
    {
        if ($this->search === '') {
            $this->loadInitialSongs();
            return;
        }

        // アポストロフィは ' と ’ を同じにする（iPhone のキーボードは ’ になる。曲名にも両方ある）
        $escapedQuery = str_replace(['%', '_', '’', '‘'], ['\%', '\_', "'", "'"], $this->search);

        $query = SlSong::query()
            ->whereRaw("LOWER(TRANSLATE(sl_songs.title, '’‘', '''''')) LIKE LOWER(?)", [$escapedQuery . '%']);

        // アーティストIDが指定されている場合はフィルタリング（アーティスト名は表示しない）
        if ($this->artistId) {
            // 2人以上で歌った曲（一緒に歌った人に入っている曲）も
            $query->sungBy($this->artistId);

            // アーティスト表記（グループのメンバーのソロ曲など）がある曲だけ、その表記を出す（Database の曲の検索と同じ）
            $songs = $query->get([
                'sl_songs.id as id',
                'sl_songs.title as title',
                DB::raw("NULLIF(TRIM(sl_songs.credit), '') as artist"),
            ]);
        } else {
            // アーティストIDが指定されていない場合は全楽曲をアーティスト名付きで表示
            $query->leftJoin('artists', 'artists.id', '=', 'sl_songs.artist_id');

            // アーティスト表記があれば、アーティスト名の代わりにそれを出す（Database の曲の検索と同じ）
            $songs = $query->get([
                'sl_songs.id as id',
                'sl_songs.title as title',
                DB::raw("COALESCE(NULLIF(TRIM(sl_songs.credit), ''), artists.name) as artist"),
            ]);
        }

        // 別表記でしか聴いていない曲は、曲名の候補を出さない（聴いた表記だけ、別表記の候補で出す）
        $versionOnly = array_flip(\App\Support\SearchVersions::versionOnly(collect($songs)->pluck('id')->all()));
        $songs = collect($songs)->reject(fn ($song) => isset($versionOnly[(int) $song->id]));
        $rows = collect($songs)->map(fn ($song) => (array) (is_object($song) && method_exists($song, 'toArray') ? $song->toArray() : $song))
            ->concat($this->versionRows($escapedQuery));
        $this->songs = \App\Support\JapaneseNameSorter::sortBy($rows->map(fn ($row) => (object) $row), 'title')
            ->take(10)
            ->map(fn ($row) => (array) $row)
            ->values()
            ->toArray();

        $this->selectedIndex = -1;
    }

    // セトリの別表記（バージョン別の表記）で当たったもの。曲のページをその表記で絞り込んで開く（Database の曲の検索と同じ）
    private function versionRows(string $like)
    {
        $found = \App\Support\SearchVersions::find('sl_setlists', $like);
        if ($found === []) {
            return collect();
        }
        $query = SlSong::query()->whereIn('sl_songs.id', array_unique(array_column($found, 0)));
        if ($this->artistId) {
            $query->sungBy($this->artistId);
            $songs = $query->get(['sl_songs.id as id', 'sl_songs.title as title', DB::raw("NULLIF(TRIM(sl_songs.credit), '') as artist")]);
        } else {
            $songs = $query->leftJoin('artists', 'artists.id', '=', 'sl_songs.artist_id')
                ->get(['sl_songs.id as id', 'sl_songs.title as title', DB::raw("COALESCE(NULLIF(TRIM(sl_songs.credit), ''), artists.name) as artist")]);
        }
        $songs = $songs->keyBy('id');

        return collect($found)->map(function ($hit) use ($songs) {
            [$songId, $version] = $hit;
            $song = $songs->get($songId);
            if (!$song || \App\Support\SearchVersions::sameAsTitle($version, $song->title)) {
                return null;
            }

            return ['id' => 'v-' . $song->id . '-' . md5($version), 'title' => $version, 'artist' => $song->artist,
                'url' => '/setlists/songs/' . $song->id . '?' . http_build_query(['title' => $version])];
        })->filter()->values();
    }

    public function selectSong($songId)
    {
        return redirect('/setlists/songs/' . $songId);
    }

    public function render()
    {
        return view('livewire.song-search');
    }
}
