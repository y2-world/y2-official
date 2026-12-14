<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Venue Map の「ライブ以外で行った場所」（人ごと）。place は都道府県のコード（'13'）か世界地図の国（'world:US'）
class VisitedPlace extends Model
{
    protected $fillable = ['external_user_id', 'place'];

    // その人の行った場所のコードの一覧
    public static function placesOf(?int $userId): array
    {
        return $userId ? static::where('external_user_id', $userId)->pluck('place')->all() : [];
    }

    // 付けられる場所か（都道府県のコード、または世界地図にある国）
    public static function isValidPlace(string $place): bool
    {
        if (str_starts_with($place, 'world:')) {
            return isset(\App\Support\VenueMap::worldShapes()['names'][substr($place, 6)]);
        }

        return $place !== VenuePrefecture::OVERSEAS && isset(VenuePrefecture::NAMES[$place]);
    }
}
