<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class ExternalUser extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'bio',
        'avatar_url',
        'email',
        'password',
        'is_yuki',
        'push_off',
    ];

    // 通知の種類（設定画面で種類ごとに ON / OFF）。キー => 名前
    const PUSH_TYPES = [
        'comment' => 'コメント',
        'post' => '投稿',
        'same_show' => '同じ公演に参加',
        'today' => '本日の参加予定',
        'first' => 'First Listens',
        'welcome' => 'Welcome Back',
        'complete' => 'スタンプコンプリート',
        'venue' => '都道府県が未設定の会場',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'is_yuki' => 'boolean',
        'push_off' => 'array',
    ];

    // 写真が無いときのアイコンに出す、名前の頭文字（英字は大文字）。名前が無ければ null（人の印を出す）
    public function getInitialAttribute(): ?string
    {
        $name = trim((string) $this->name);

        return $name === '' ? null : mb_strtoupper(mb_substr($name, 0, 1));
    }

    public function attendances()
    {
        return $this->hasMany(ExternalUserAttendance::class);
    }
}
