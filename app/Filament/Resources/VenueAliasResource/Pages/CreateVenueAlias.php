<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use App\Models\VenueAlias;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

// 会場（会場名と別名）を作る
class CreateVenueAlias extends CreateRecord
{
    protected static string $resource = VenueAliasResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        VenueAlias::saveGroup($data['venue'], $data['aliases']);

        return VenueAlias::where('venue', trim($data['venue']))->orderBy('id')->first();
    }

    // 作ったら一覧に戻らず、その会場の画面を開く（別名タブに無いときだけ一覧）
    protected function getRedirectUrl(): string
    {
        return $this->record?->exists ? VenueAliasResource::getUrl('edit', ['record' => $this->record->id]) : VenueAliasResource::getUrl('index');
    }
}
