<?php

namespace App\Filament\Resources\OfficialReleaseResource\Pages;

use App\Filament\Resources\OfficialReleaseResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;

class ListOfficialReleases extends ListRecords
{
    protected static string $resource = OfficialReleaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('すべて'),
            'single' => Tab::make('シングル')
                ->modifyQueryUsing(fn ($query) => $query->singles()),
            'album' => Tab::make('アルバム')
                ->modifyQueryUsing(fn ($query) => $query->albums()),
        ];
    }
}
