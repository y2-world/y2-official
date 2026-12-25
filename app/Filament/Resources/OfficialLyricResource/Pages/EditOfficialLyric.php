<?php

namespace App\Filament\Resources\OfficialLyricResource\Pages;

use App\Filament\Resources\OfficialLyricResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOfficialLyric extends EditRecord
{
    protected static string $resource = OfficialLyricResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // 公開側の歌詞のページ
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => route('lyric.show', $this->record->getKey()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }
}
