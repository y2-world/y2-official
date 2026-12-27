<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// ページを開いたときにブラウザが測った時間（page_timings。PageTimingController・timings:report）
class PageTiming extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['path', 'viewer', 'bot', 'nav_type', 'ttfb', 'download', 'dom', 'load', 'bytes', 'app_ms', 'db_ms', 'queries'];
}
