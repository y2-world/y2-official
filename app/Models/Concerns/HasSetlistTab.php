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

        return ['main' => $main, 'tabs' => $tabs, 'mainPosition' => $mainPosition, 'positions' => $position->all()];
    }

    // フェス・イベントで、タブでないパターンが同じ日に2つ以上あるとき（オープニングと本編の出番など、同じ日の別々の出番）は、
    // 1つずつ別のボタン（名前はアーティスト名）にする。日ごとに違うパターン（公演日が違う）は、今までどおり日替わりとしてまとめる。
    // $split：splitTabs の戻り値。戻り値：分けたときは main を空にして、main のパターンをタブに入れた splitTabs と同じ形。分けないときは $split のまま
    public static function separateSameDayMains(array $split, ?string $name): array
    {
        $main = $split['main'];
        if ($main->count() < 2) {
            return $split;
        }
        // 1部・2部のように別々の公演は分けない（公演日を「2018-10-08 1部」のまま比べる。タイトルが違うパターンも別々の公演として分けない）
        if ($main->map(fn ($setlist) => trim((string) $setlist->subtitle))->unique()->count() > 1) {
            return $split;
        }
        $days = $main->map(fn ($setlist) => array_values(array_unique(array_map(fn ($day) => trim((string) $day),
            array_filter((array) ($setlist->schedule_dates ?? []), fn ($day) => filled($day))))));
        $allDays = $days->flatten()->unique()->values();
        // 公演日が無いパターンはどの日にも出たものとして数える
        $sameDay = $days->filter(fn ($d) => $d === [])->count() >= 2
            || $allDays->contains(fn ($day) => $days->filter(fn ($d) => $d === [] || in_array($day, $d, true))->count() >= 2);
        if (!$sameDay) {
            return $split;
        }
        $ordered = $main->sortBy(fn ($setlist) => [(int) $setlist->row, (int) $setlist->order_no])->values();
        $base = $split['mainPosition'] ?? 0;
        $mainTabs = $ordered->map(fn ($setlist, $index) => [
            'key' => 'part' . strtr((string) $setlist->id, '0123456789', 'abcdefghij'),
            'name' => (string) $name,
            'url' => null,
            'setlists' => collect([$setlist]),
            // 全部のパターンの中での位置（row・パターン番号の順）。タブと混ざっても並びが崩れないよう、main の位置からの通し番号ではなく元の位置
            'position' => $split['positions'][$setlist->id] ?? ($base + $index),
        ]);

        return ['main' => $main->take(0), 'tabs' => $mainTabs->concat($split['tabs'])->sortBy('position')->values(), 'mainPosition' => null, 'positions' => $split['positions'] ?? []];
    }
}
