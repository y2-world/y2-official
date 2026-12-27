<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

// 公式の作品（official_releases.type）の種別。Live・Best・Special などはサブタイトルに書く
enum ReleaseType: string implements HasLabel
{
    case Single = 'single';
    case Album = 'album';

    public function getLabel(): string
    {
        return match ($this) {
            self::Single => 'シングル',
            self::Album => 'アルバム',
        };
    }
}
