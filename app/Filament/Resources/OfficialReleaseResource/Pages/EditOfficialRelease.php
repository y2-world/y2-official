<?php

namespace App\Filament\Resources\OfficialReleaseResource\Pages;

use App\Filament\Resources\OfficialReleaseResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOfficialRelease extends EditRecord
{
    protected static string $resource = OfficialReleaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // 公開側のディスコグラフィーのページ
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => url('/music/' . $this->record->getKey()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }
}
