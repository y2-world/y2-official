<?php

namespace App\Filament\Resources\VenuePrefectureResource\Pages;

use App\Filament\Resources\VenuePrefectureResource;
use App\Models\VenuePrefecture;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListVenuePrefectures extends ListRecords
{
    protected static string $resource = VenuePrefectureResource::class;

    // 開いたときに、セットリスト・参加記録に新しく出てきた会場を足す（都道府県は未設定のまま）
    public function mount(): void
    {
        VenuePrefecture::addMissingVenues();

        parent::mount();
    }

    // 「編集」「サイトで表示」は同じ会場の行の中の書き方ごとに押すので、一覧に無い行（旧名称・別の書き方）でも開けるように
    protected function resolveTableRecord(?string $key): ?\Illuminate\Database\Eloquent\Model
    {
        return $key === null ? null : VenuePrefecture::find($key);
    }

    // 「すべて」「都道府県未設定」「未使用」のタブは都道府県で分けない（ほかのタブは都道府県ごと）
    public function getTableGrouping(): ?\Filament\Tables\Grouping\Group
    {
        return in_array($this->activeTab, ['all', 'unset', 'unused'], true) ? null : parent::getTableGrouping();
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('すべて'),
            'set' => Tab::make('都道府県設定済み')
                ->modifyQueryUsing(fn ($query) => $query->withPrefecture()),
            'unset' => Tab::make('都道府県未設定')
                // 地図で使う会場だけ（Database だけの会場・別名の組に都道府県がある書き方は数えない）
                ->badge(fn () => VenuePrefecture::unassigned()->count() ?: null)
                ->badgeColor('danger')
                // 一覧には都道府県が空の会場を全部出す（Database だけの会場も。検索して直せるように）。バッジは地図で使う会場だけ
                ->modifyQueryUsing(fn ($query) => $query->withoutPrefecture()),
            'unused' => Tab::make('未使用')
                ->badge(fn () => VenuePrefecture::unused()->count() ?: null)
                ->modifyQueryUsing(fn ($query) => $query->unused()),
        ];
    }
}
