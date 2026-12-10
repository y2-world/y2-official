<?php

namespace App\Livewire;

use Livewire\Component;
use App\Models\DbSong;

class DatabaseSongSearch extends Component
{
    public $search = '';
    public $songs = [];
    public $artistId = null;

    public function mount($artistId = null)
    {
        $this->artistId = $artistId;
        $this->loadInitialSongs();
    }

    // アーティストを決めずに使うとき（Database のトップのクイック検索）は、公開中のアーティストの曲から探し、候補にアーティスト名も出す
    private function songQuery()
    {
        return DbSong::query()
            ->when($this->artistId, fn($q) => $q->where('artist_id', $this->artistId))
            ->when(!$this->artistId, fn($q) => $q->whereHas('artist', fn($a) => $a->where('visible', 1))->with('artist'));
    }

    // 候補：登録した曲だけ（セットリストに名前だけで入っている曲は出さない）
    // $versions：別表記の候補（versionRows。曲の候補と一緒に並べる）
    private function toSuggestions($songs, $versions = null): array
    {
        // アーティスト名の欄：曲のアーティスト欄（例：絢香 × コブクロ、嵐のメンバーのソロなら 大野智）があれば、アーティスト名の代わりにそれを出す
        //（アーティストを決めた検索では、アーティスト欄がある曲だけ出す）
        $rows = $songs->map(fn($song) => (object) ['id' => $song->id, 'title' => $song->title,
            'artist' => trim((string) $song->credit) ?: ($this->artistId ? null : $song->artist?->name),
            'url' => '/database/songs/' . $song->id]);
        if ($versions) {
            $rows = $rows->concat($versions);
        }

        return \App\Support\JapaneseNameSorter::sortBy($rows, 'title')
            ->take(10)
            ->map(fn ($row) => (array) $row)
            ->values()
            ->toArray();
    }

    public function loadInitialSongs()
    {
        $this->songs = $this->toSuggestions($this->songQuery()->get());
    }

    public function updatedSearch()
    {
        if ($this->search === '') {
            $this->loadInitialSongs();
            return;
        }

        // アポストロフィは ' と ’ を同じにする（iPhone のキーボードは ’ になる。曲名にも両方ある）
        $escaped = str_replace(['%', '_', '’', '‘'], ['\%', '\_', "'", "'"], $this->search);

        $songs = $this->songQuery()
            ->whereRaw("LOWER(TRANSLATE(title, '’‘', '''''')) LIKE LOWER(?)", [$escaped . '%'])
            ->get();
        // 別表記でしか聴いていない曲は、曲名の候補を出さない（聴いた表記だけ、別表記の候補で出す）
        $links = \App\Models\SlSong::whereIn('db_song_id', $songs->pluck('id'))->pluck('db_song_id', 'id');
        if ($links->isNotEmpty()) {
            $versionOnly = array_flip(\App\Support\SearchVersions::versionOnly($links->keys()->all()));
            $hide = $links->groupBy(fn ($dbSongId) => $dbSongId, true)
                ->filter(fn ($group) => $group->keys()->every(fn ($slSongId) => isset($versionOnly[$slSongId])))->keys()->all();
            $songs = $songs->reject(fn ($song) => in_array($song->id, $hide));
        }

        $this->songs = $this->toSuggestions($songs, $this->versionRows($escaped));
    }

    // セトリの別表記（バージョン別の表記）で当たったもの。曲のページをその表記で絞り込んで開く。
    // 聴いた表記（Yuki's Setlists のセトリにある表記）だけ。Yuki's Setlists の曲を Database の曲に置き換える
    private function versionRows(string $like)
    {
        $heard = \App\Support\SearchVersions::find('sl_setlists', $like);
        $slToDb = \App\Models\SlSong::whereIn('id', array_unique(array_column($heard, 0)))->whereNotNull('db_song_id')->pluck('db_song_id', 'id');
        $found = [];
        foreach ($heard as [$slSongId, $version]) {
            if (isset($slToDb[$slSongId])) {
                $found[(int) $slToDb[$slSongId] . "\n" . \App\Support\PerformanceTitles::normalize($version)] = [(int) $slToDb[$slSongId], $version];
            }
        }
        $found = array_values($found);
        if ($found === []) {
            return collect();
        }
        $songs = $this->songQuery()->whereIn('id', array_unique(array_column($found, 0)))->get()->keyBy('id');

        return collect($found)->map(function ($hit) use ($songs) {
            [$songId, $version] = $hit;
            $song = $songs->get($songId);
            if (!$song || \App\Support\SearchVersions::sameAsTitle($version, $song->title)) {
                return null;
            }

            return (object) ['id' => 'v-' . $song->id . '-' . md5($version), 'title' => $version,
                'artist' => trim((string) $song->credit) ?: ($this->artistId ? null : $song->artist?->name),
                'url' => \App\Models\DbSong::showUrl($song->id, $version)];
        })->filter()->values();
    }

    public function selectSong($songId)
    {
        return redirect('/database/songs/' . $songId);
    }

    public function render()
    {
        return view('livewire.database-song-search');
    }
}
