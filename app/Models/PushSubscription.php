<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// ブラウザの通知（Web Push）の送り先（App\Support\PushNotifier）
class PushSubscription extends Model
{
    protected $fillable = ['external_user_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth'];

    public static function hashOf(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }
}
