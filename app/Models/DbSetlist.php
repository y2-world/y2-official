<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DbSetlist extends Model
{
    use Concerns\HasSetlistTab;

    protected $table = 'db_setlists';

    // セットリストを保存・削除したら、そのツアー・ライブ情報の更新日時も新しくする（管理画面のライブ一覧は更新日時の新しい順のため）
    protected $touches = ['tour'];

    protected $casts = [
        'setlist' => 'array',
        'encore' => 'array',
        // スケジュールから選んだ公演日（「2026-05-30」「2000-04-06 1部」）。表示は SubtitleScheduleDates
        'schedule_dates' => 'array',
    ];

    protected $fillable = [
        'tour_id',
        'order_no',
        'row',
        // 入っている段のグループ（db_setlist_rows の id）
        'group_id',
        'subtitle',
        'schedule_dates',
        'setlist',
        'encore',
        // タブ（同じ公演の一部として別のタブに出すパターン）。HasSetlistTab
        'tab_artist_id',
        'tab_label',
    ];

    protected static function booted()
    {
        // 共演者・アーティストが空の曲は、表示形式を「なし」にする（1曲ずつの入力欄で名前だけ消したときも）
        static::saving(function (DbSetlist $setlist) {
            foreach (['setlist', 'encore'] as $field) {
                if (is_array($setlist->{$field})) {
                    $setlist->{$field} = \App\Support\FeaturingType::normalize($setlist->{$field});
                }
            }
        });
    }

    // 管理画面（AdminData）で、マイページの UserSetlist と同じ書き方で絞り込むためのスコープ
    public function scopeOfTour($query, $tourId)
    {
        return $query->where('tour_id', $tourId);
    }

    public function tour()
    {
        return $this->belongsTo(DbConcert::class, 'tour_id', 'id');
    }

    public function attendances()
    {
        return $this->hasMany(ExternalUserAttendance::class, 'db_setlist_id');
    }

    // setlistを設定する際に、UUIDが存在しない場合は追加
    public function setSetlistAttribute($value)
    {
        if (is_array($value)) {
            $value = array_map(function ($item) {
                if (!isset($item['_uuid'])) {
                    $item['_uuid'] = \Illuminate\Support\Str::uuid()->toString();
                }
                return $item;
            }, $value);
        }
        $this->attributes['setlist'] = json_encode($value);
    }

    // encoreを設定する際に、UUIDが存在しない場合は追加
    public function setEncoreAttribute($value)
    {
        if (is_array($value)) {
            $value = array_map(function ($item) {
                if (!isset($item['_uuid'])) {
                    $item['_uuid'] = \Illuminate\Support\Str::uuid()->toString();
                }
                return $item;
            }, $value);
        }
        $this->attributes['encore'] = json_encode($value);
    }

    // setlistを取得する際に、UUIDが存在しない場合は追加
    public function getSetlistAttribute($value)
    {
        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            $decoded = array_map(function ($item) {
                if (!isset($item['_uuid'])) {
                    $item['_uuid'] = \Illuminate\Support\Str::uuid()->toString();
                }
                return $item;
            }, $decoded);
        }
        return $decoded;
    }

    // encoreを取得する際に、UUIDが存在しない場合は追加
    public function getEncoreAttribute($value)
    {
        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            $decoded = array_map(function ($item) {
                if (!isset($item['_uuid'])) {
                    $item['_uuid'] = \Illuminate\Support\Str::uuid()->toString();
                }
                return $item;
            }, $decoded);
        }
        return $decoded;
    }
}
