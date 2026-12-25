<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 会場名の統合の記録：どの表記を、どの会場名に、何件書き換えたか
class VenueUnifyLog extends Model
{
    protected $fillable = ['target', 'names', 'changed'];

    protected $casts = ['names' => 'array'];

    public static function record(string $target, array $names, int $changed): void
    {
        $names = array_values(array_filter($names, fn ($n) => $n !== $target));
        if ($names) {
            static::create(['target' => $target, 'names' => $names, 'changed' => $changed]);
        }
    }
}
