<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// ブラウザの通知（Web Push）を送った結果（送り先ごと）。PushNotifier が書く。90日より前のものは送るときに消す
class PushLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['external_user_id', 'endpoint_host', 'endpoint_hash', 'notice_key', 'title', 'success', 'status', 'reason'];

    protected $casts = ['success' => 'boolean'];
}
