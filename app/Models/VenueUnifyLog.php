<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 会場名の統合の記録：どの表記を、どの会場名に、何件書き換えたか
class VenueUnifyLog extends Model
{
    protected $fillable = ['target', 'names', 'changed'];

    protected $casts = ['names' => 'array'];

    // [変更した表記 => 変更後の会場名]（同じ表記を何度か変更したときは最後の記録）。1回のページ表示の間は覚えておく
    public static function targets(): array
    {
        static $targets = null;
        if ($targets === null) {
            $targets = [];
            foreach (static::orderBy('id')->get(['names', 'target']) as $log) {
                foreach ($log->names as $name) {
                    $targets[$name] = $log->target;
                }
            }
        }

        return $targets;
    }

    public static function record(string $target, array $names, int $changed): void
    {
        $names = array_values(array_filter($names, fn ($n) => $n !== $target));
        if ($names) {
            static::create(['target' => $target, 'names' => $names, 'changed' => $changed]);
        }
    }
}
