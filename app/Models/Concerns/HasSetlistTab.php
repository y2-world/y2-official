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

    // パターンを本編とタブに分ける。tabs は [['key', 'name', 'url', 'setlists'], …]（同じ名前のパターンは1つのタブ。並びはパターンの順）
    public static function splitTabs(Collection $setlists): array
    {
        $main = $setlists->reject(fn ($setlist) => $setlist->isTab())->values();
        $tabs = $setlists->filter(fn ($setlist) => $setlist->isTab())
            ->groupBy(fn ($setlist) => $setlist->tabName())
            ->map(fn ($group, $name) => [
                // タブのキーは英小文字だけ（_live_tabs が ?tab= を英小文字で見るため）
                'key' => 'part' . strtr((string) $group->first()->id, '0123456789', 'abcdefghij'),
                'name' => (string) $name,
                'url' => $group->first()->tabArtistUrl(),
                'setlists' => $group->values(),
            ])->values();

        return ['main' => $main, 'tabs' => $tabs];
    }
}
