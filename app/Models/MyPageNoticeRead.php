<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// マイページのお知らせの「見た」印（MyPageNotices）
class MyPageNoticeRead extends Model
{
    protected $table = 'mypage_notice_reads';

    protected $fillable = ['external_user_id', 'key'];

    public static function mark(int $userId, string $key): void
    {
        static::firstOrCreate(['external_user_id' => $userId, 'key' => $key]);
    }
}
