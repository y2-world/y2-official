<?php

namespace App\Filament\Resources\OfficialNewsResource\Pages;

use App\Filament\Resources\OfficialNewsResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOfficialNews extends EditRecord
{
    protected static string $resource = OfficialNewsResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // 公開側のニュースのページ
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => route('news.show', $this->record->getKey()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }
}
