<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

// 会場の別名の一覧（1行に1会場。押すと編集画面）
class ListVenueAliases extends ListRecords
{
    protected static string $resource = VenueAliasResource::class;

    // 一覧の上のタブ（ほかの一覧と同じくまん中に出すため、見出しではなく AdminPanelProvider の差し込みで出す）
    public const VENUE_TAB = 'aliases';

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
