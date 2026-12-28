<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

// 会場の別名の一覧（1行に1会場。押すと編集画面）
class ListVenueAliases extends ListRecords
{
    protected static string $resource = VenueAliasResource::class;

    public function getSubheading(): ?\Illuminate\Contracts\Support\Htmlable
    {
        return view('filament.venue-aliases.tabs', ['active' => 'aliases', 'search' => $this->tableSearch]);
    }

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
