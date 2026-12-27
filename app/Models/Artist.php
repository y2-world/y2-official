<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Artist extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'kana',
        'romaji',
        'visible',
        // 全セットリスト登録済（マイページの user_artists と同じ）。印があるときだけスタンプ帳に未演奏の背景を出す
        'setlists_complete',
        // ソロプロジェクトのときのバンド。データベースのセットリストでお互いの曲を選べる
        'band_artist_id',
    ];

    protected $casts = [
        'setlists_complete' => 'boolean',
    ];


    // ソロプロジェクトとバンドの組（自分・自分のバンド・自分をバンドにしているソロプロジェクト）。
    // データベースのセットリストの曲の選択肢・集計に使う
    public static function songArtistIds($artistId): array
    {
        // まとめて計算するとき（ベルのお知らせ）は、同じアーティストの分を1回だけ読む
        if (!$artistId || !\App\Support\BatchMemo::active()) {
            return static::soloProjectArtistIds(static::query(), $artistId);
        }
        // まとめて計算するとき（BatchMemo::run の中）は、全アーティストのバンドを1回だけ読んで、そこから組を作る（soloProjectArtistIds と同じ組）
        return \App\Support\BatchMemo::remember('songArtistIds:' . (int) $artistId, function () use ($artistId) {
            $bands = \App\Support\BatchMemo::remember('artistBands', fn () => static::query()->orderBy('id')->pluck('band_artist_id', 'id')->all());
            $solos = array_keys(array_filter($bands, fn ($band) => (int) $band === (int) $artistId));

            return collect([$artistId, $bands[(int) $artistId] ?? null])->merge($solos)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        });
    }

    public static function soloProjectArtistIds($query, $artistId): array
    {
        if (!$artistId) return [];
        $band = (clone $query)->whereKey($artistId)->value('band_artist_id');
        $solos = (clone $query)->where('band_artist_id', $artistId)->pluck('id');

        return collect([$artistId, $band])->merge($solos)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function band()
    {
        return $this->belongsTo(static::class, 'band_artist_id');
    }

    public function setlists()
    {
        return $this->hasMany(SlSetlist::class);
    }

    public function songs()
    {
        return $this->hasMany(DbSong::class);
    }

    public function albums()
    {
        return $this->hasMany(DbAlbum::class);
    }

    public function singles()
    {
        return $this->hasMany(DbSingle::class);
    }

    public function getYearsAttribute()
    {
        // ->map()/->flatMap()した後もEloquent\Collectionのままだと、
        // 後続のmerge()が要素をモデルとみなしてgetKey()を呼び失敗する
        // （中身はint年であってモデルではないため）。collect()でSupport\Collectionにしてから連結する。
        $singleYears = collect($this->singles()->whereNotNull('date')->get()->map(fn($s) => (int) date('Y', strtotime($s->date))));
        $albumYears = collect($this->albums()->whereNotNull('date')->get()->map(fn($a) => (int) date('Y', strtotime($a->date))));
        $tourYears = collect($this->tours()->whereNotNull('date1')->get()->flatMap(fn($t) => array_filter([
            (int) date('Y', strtotime($t->date1)),
            $t->date2 ? (int) date('Y', strtotime($t->date2)) : null,
        ])));
        return $singleYears->merge($albumYears)->merge($tourYears)->unique()->sort()->values()->map(fn($y) => (object)['year' => $y]);
    }

    public function tours()
    {
        return $this->hasMany(DbConcert::class);
    }
}
