<?php

namespace App\Livewire;

use Livewire\Component;
use App\Models\DbSetlist;
use App\Models\DbSong;
use Illuminate\Support\Facades\Auth;

// My Page専用の曲検索。DatabaseSongSearch（database側、/database/songs/{id}へ遷移）と
// SongSearch（setlists側、SlSongが対象）とは別物。My Pageでは自分の参加履歴（mypage.attendances.index）
// をsong_idで絞り込む先へ遷移させる。検索候補も「自分が実際に参加したライブで演奏された曲」だけに絞る。
class MyPageSongSearch extends Component
{
    public $search = '';
    public $songs = [];
    public $artistId = null;

    public function mount($artistId = null)
    {
        $this->artistId = $artistId;
        $this->loadInitialSongs();
    }

    private function heardSongIds()
    {
        $attendedSetlistIds = Auth::guard('external')->user()
            ->attendances()
            ->whereHas('dbSetlist.tour', fn($q) => $q->when($this->artistId, fn($q2) => $q2->ofSongArtist($this->artistId)))
            ->pluck('db_setlist_id')
            ->unique();

        $setlists = DbSetlist::whereIn('id', $attendedSetlistIds)->get();

        $songIds = [];
        foreach ($setlists as $setlist) {
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $s) {
                if (isset($s['song']) && is_numeric($s['song'])) {
                    $songIds[] = (int)$s['song'];
                }
            }
        }

        // Yuki 本人は、聴いた記録を Yuki's Setlists で数える（一覧の曲の絞り込みと同じ）。公式のパターンにつながっていない公演の曲（Revival など）も候補に出す
        if (Auth::guard('external')->user()->is_yuki) {
            array_push($songIds, ...\App\Support\YukiSetlistRows::heardDbSongIds());
        }

        return array_unique($songIds);
    }

    public function loadInitialSongs()
    {
        $songs = DbSong::with('artist')
            ->whereIn('id', $this->heardSongIds())
            // アーティストで絞り込んでいるときは、そのアーティストの曲だけ（ツアーで演奏された他のアーティストの曲は出さない）
            ->when($this->artistId, fn ($q) => $q->where('artist_id', $this->artistId))
            ->get();

        $this->songs = \App\Support\JapaneseNameSorter::sortBy($songs, 'title')
            ->take(10)
            ->map(fn($song) => ['id' => $song->id, 'title' => $song->title, 'artist' => $song->artist?->name])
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
        $escaped = str_replace(['%', '_', '’', '‘'], ['\%', '\_', "'", "'"], $this->search);

        $songs = DbSong::with('artist')
            ->whereIn('id', $this->heardSongIds())
            // アーティストで絞り込んでいるときは、そのアーティストの曲だけ（ツアーで演奏された他のアーティストの曲は出さない）
            ->when($this->artistId, fn ($q) => $q->where('artist_id', $this->artistId))
            ->whereRaw("LOWER(TRANSLATE(title, '’‘', '''''')) LIKE LOWER(?)", [$escaped . '%'])
            ->get();

        $this->songs = \App\Support\JapaneseNameSorter::sortBy($songs, 'title')
            ->take(10)
            ->map(fn($song) => ['id' => $song->id, 'title' => $song->title, 'artist' => $song->artist?->name])
            ->values()
            ->toArray();
    }

    public function selectSong($songId)
    {
        return redirect(route('mypage.attendances.index', ['song_id' => $songId]));
    }

    public function render()
    {
        return view('livewire.my-page-song-search');
    }
}
