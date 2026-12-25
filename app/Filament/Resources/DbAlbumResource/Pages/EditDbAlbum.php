<?php

namespace App\Filament\Resources\DbAlbumResource\Pages;

use App\Filament\Resources\DbAlbumResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDbAlbum extends EditRecord
{
    protected static string $resource = DbAlbumResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // 公開側のアルバムのページ（マイページの人はマイページのアルバムのページ）
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => \App\Support\AdminData::isMember() ? route('mypage.user_albums.show', $this->record->getKey()) : route('albums.show', $this->record->getKey()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }
}
