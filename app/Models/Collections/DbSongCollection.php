<?php

namespace App\Models\Collections;

use Illuminate\Database\Eloquent\Collection;

// DbSong の一覧。find(id) を、毎回頭から探すのではなく id の索引で引く。
// ライブのページは全曲の一覧から曲を1曲ずつ find するので（パターンの多いツアーは千回以上）、頭から探すと数秒かかっていた（2026-12-27）。
// 索引で見つけた曲が本当にその id か確かめ、違う・見つからないときは元の find（頭から探す）に任せるので、結果は元の find と同じ
class DbSongCollection extends Collection
{
    private ?array $idIndex = null;

    public function find($key, $default = null)
    {
        if (!is_int($key) && !(is_string($key) && ctype_digit($key))) {
            return parent::find($key, $default);
        }
        if ($this->idIndex === null) {
            $this->idIndex = [];
            foreach ($this->items as $position => $model) {
                $this->idIndex[$model->getKey()] ??= $position;
            }
        }
        $position = $this->idIndex[(int) $key] ?? null;
        $model = $position !== null ? ($this->items[$position] ?? null) : null;
        if ($model !== null && $model->getKey() == $key) {
            return $model;
        }

        return parent::find($key, $default);
    }
}
