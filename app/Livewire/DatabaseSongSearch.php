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
    private function toSuggestions($songs): array
    {
        // アーティスト名の欄：曲のアーティスト欄（例：絢香 × コブクロ、嵐のメンバーのソロなら 大野智）があれば、アーティスト名の代わりにそれを出す
        //（アーティストを決めた検索では、アーティスト欄がある曲だけ出す）
        $rows = $songs->map(fn($song) => (object) ['id' => $song->id, 'title' => $song->title,
            'artist' => trim((string) $song->credit) ?: ($this->artistId ? null : $song->artist?->name),
            'url' => '/database/songs/' . $song->id]);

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
        // Database の検索は曲名（オリジナルの表記）だけ。Yuki's Setlists の聴いた記録や別表記では変えない
        $this->songs = $this->toSuggestions($songs);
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
