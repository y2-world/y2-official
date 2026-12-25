<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\DataNotices;

// ダッシュボード。通知（DataNotices）があれば、メニューに件数を付ける（マイページの件数と同じ）
class Dashboard extends \Filament\Pages\Dashboard
{
    public static function getNavigationBadge(): ?string
    {
        $count = count(DataNotices::entriesFor(DataNotices::member()));

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }
}
