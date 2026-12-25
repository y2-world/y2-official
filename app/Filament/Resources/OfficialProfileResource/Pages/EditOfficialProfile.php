<?php

namespace App\Filament\Resources\OfficialProfileResource\Pages;

use App\Filament\Resources\OfficialProfileResource;
use App\Models\OfficialProfile;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOfficialProfile extends EditRecord
{
    protected static string $resource = OfficialProfileResource::class;

    public function mount($record = null): void
    {
        // 常にID=1のレコードを編集
        $profile = OfficialProfile::firstOrCreate(['id' => 1]);
        parent::mount($profile->id);
    }

    protected function getHeaderActions(): array
    {
        return [
            // 公開側のプロフィール（トップページのプロフィールの欄。/profile は表示用のファイルが無く開けない）
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => url('/#profile'))
                ->openUrlInNewTab(),
            // 削除アクションを削除
        ];
    }
}
