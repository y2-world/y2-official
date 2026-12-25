<?php

namespace App\Filament\Resources\DbSingleResource\Pages;

use App\Filament\Resources\DbSingleResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDbSingle extends EditRecord
{
    protected static string $resource = DbSingleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // 公開側のシングルのページ（マイページの人はマイページのシングルのページ）
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => \App\Support\AdminData::isMember() ? route('mypage.user_singles.show', $this->record->getKey()) : route('singles.show', $this->record->getKey()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }
}
