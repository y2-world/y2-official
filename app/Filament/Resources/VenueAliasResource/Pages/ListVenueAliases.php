<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

// 会場の別名の一覧（1行に1会場。押すと編集画面）
class ListVenueAliases extends ListRecords
{
    protected static string $resource = VenueAliasResource::class;

    // URL の ?venue=会場名 で、その会場だけを出す（類似会場名の組の画面で保存したあと。検索欄は空のまま）
    #[\Livewire\Attributes\Url]
    public ?string $venue = null;

    public function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn ($query) => filled($this->venue) ? $query->where('venue', $this->venue) : $query);
    }

    public function getSubheading(): ?\Illuminate\Contracts\Support\Htmlable
    {
        return view('filament.venue-aliases.tabs', ['active' => 'aliases', 'search' => $this->tableSearch]);
    }

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
