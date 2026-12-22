<?php

namespace App\Filament\Resources\DbSetlistResource\Embedded;

use App\Filament\Resources\DbSetlistResource\Pages\ManageTourSetlists;

// ライブ情報の編集画面の中に出す、パターンが2つ以上のときのパターンの一覧（ManageTourSetlists の表をそのまま使う。見出し・ボタンは出さない）
class EmbeddedTourSetlists extends ManageTourSetlists
{
    protected static string $view = 'filament.embedded.tour-setlists';

    // パターンは全部を1ページに
    public function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return parent::table($table)->paginated(false);
    }
}
