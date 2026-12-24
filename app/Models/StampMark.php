<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// スタンプ（曲）ごとに選んだ色（StampColor）と曲名の表記（title_key：タイトルに出すバージョン）、
// 選んだバージョン（title_keys：複数。元の曲名は ""）。artist_ref は "official-{id}" / "user-{id}"
class StampMark extends Model
{
    protected $fillable = ['external_user_id', 'artist_ref', 'song_id', 'stamp_color_id', 'title_key', 'title_keys'];

    protected $casts = ['title_keys' => 'array'];

    // 選んだバージョン（前の作りで title_key だけのものは、それ1つ）
    public function selectedTitleKeys(): array
    {
        if (is_array($this->title_keys)) {
            return array_values($this->title_keys);
        }

        return $this->title_key ? [$this->title_key] : [];
    }
}
