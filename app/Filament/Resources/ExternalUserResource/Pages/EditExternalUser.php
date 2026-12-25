<?php

namespace App\Filament\Resources\ExternalUserResource\Pages;

use App\Filament\Resources\ExternalUserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditExternalUser extends EditRecord
{
    protected static string $resource = ExternalUserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // マイページのこの人のプロフィール
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => route('mypage.users.show', $this->record->getKey()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }
}
