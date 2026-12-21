<?php

namespace App\Filament\Resources\DbConcertResource\Pages;

use App\Filament\Resources\DbConcertResource;
use App\Filament\Resources\DbSetlistResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDbConcert extends EditRecord
{
    protected static string $resource = DbConcertResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('manageSetlistPatterns')
                ->label('セットリストを管理')
                ->icon('heroicon-o-queue-list')
                ->url(fn () => DbSetlistResource::tourManagementUrl($this->record->getKey())),
            Actions\Action::make('addSetlistPattern')
                ->label('セットリストパターンを追加')
                ->icon('heroicon-o-plus')
                ->url(fn () => DbSetlistResource::getUrl('create', [
                    'tour_id' => $this->record->getKey(),
                    'return_to_tour' => 1,
                ])),
            // フェスの出演順（日ごと）。公式のフェスのライブだけ
            Actions\Action::make('fesLineupOrder')
                ->label('出演順を並べ替え')
                ->icon('heroicon-o-arrows-up-down')
                ->visible(fn () => !\App\Support\AdminData::isMember() && $this->record instanceof \App\Models\DbConcert && (int) $this->record->type === 2 && $this->record->fes)
                ->url(fn () => DbConcertResource::getUrl('fes-order', ['record' => $this->record->getKey()])),
            Actions\DeleteAction::make(),
        ];
    }
}
