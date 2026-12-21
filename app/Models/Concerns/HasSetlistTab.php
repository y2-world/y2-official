<?php

namespace App\Models\Concerns;

use App\Models\Artist;
use App\Models\DbSetlist;
use App\Models\UserArtist;
use Illuminate\Support\Collection;

// パターンのタブ：フェスの共演コーナーなど、本編とは別のタブに出す同じ公演の一部（公式の DbSetlist・マイページの UserSetlist 共通）。
// tab_artist_id（既存のアーティスト。公式は artists、マイページは user_artists）か tab_label（表示だけの名前）のどちらかが入っていればタブのパターン。
// タブのパターンは日替わりとして比べない（Summary・Analyze・パターンの選択には入れない）
trait HasSetlistTab
{
    public function isTab(): bool
    {
        return filled($this->tab_artist_id) || filled(trim((string) $this->tab_label));
    }

    public function tabArtist()
    {
        return $this instanceof DbSetlist
            ? $this->belongsTo(Artist::class, 'tab_artist_id')
            : $this->belongsTo(UserArtist::class, 'tab_artist_id');
    }

    // タブの名前：表示だけの名前、無ければアーティスト名
    public function tabName(): ?string
    {
        $label = trim((string) $this->tab_label);

        return $label !== '' ? $label : $this->tabArtist?->name;
    }

    // 既存のアーティストを選んだタブは、そのアーティストのページへ
    public function tabArtistUrl(): ?string
    {
        if (!$this->tab_artist_id || !$this->tabArtist) {
            return null;
        }

        return $this instanceof DbSetlist
            ? route('database.artist', $this->tab_artist_id)
            : route('mypage.user_artists.show', $this->tab_artist_id);
    }

    // パターンを、タブを付けていないパターン（main）とタブに分ける。tabs は [['key', 'name', 'url', 'setlists', 'position'], …]
    // position：段・パターン番号の順での位置。ボタンは main（mainPosition＝main の最初のパターンの位置）とタブをこの順に並べる
    public static function splitTabs(Collection $setlists): array
    {
        $ordered = $setlists->sortBy(fn ($setlist) => [(int) $setlist->row, (int) $setlist->order_no])->values();
        $position = $ordered->mapWithKeys(fn ($setlist, $index) => [$setlist->id => $index]);
        $main = $setlists->reject(fn ($setlist) => $setlist->isTab())->values();
        // タブはパターンごとに1つ（同じ名前のコーナーが2回あるときも別のタブ）
        $tabs = $ordered->filter(fn ($setlist) => $setlist->isTab())
            ->map(fn ($setlist) => [
                // タブのキーは英小文字だけ（_live_tabs が ?tab= を英小文字で見るため）
                'key' => 'part' . strtr((string) $setlist->id, '0123456789', 'abcdefghij'),
                'name' => (string) $setlist->tabName(),
                'url' => $setlist->tabArtistUrl(),
                'setlists' => collect([$setlist]),
                'position' => $position[$setlist->id],
            ])->values();
        $mainPosition = $main->isEmpty() ? null : $main->map(fn ($setlist) => $position[$setlist->id])->min();

        return ['main' => $main, 'tabs' => $tabs, 'mainPosition' => $mainPosition];
    }
}
