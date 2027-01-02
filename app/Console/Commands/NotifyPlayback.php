<?php

namespace App\Console\Commands;

use App\Support\NoticePushes;
use Illuminate\Console\Command;

// 「Playbackで振り返ろう」のお知らせを全員に送る（ベルの一覧とブラウザの通知。1回だけ）。--dry は送る人数だけ出す
class NotifyPlayback extends Command
{
    protected $signature = 'notices:playback {--dry}';

    protected $description = '「Playbackで振り返ろう」の通知を全員に送る';

    public function handle(): int
    {
        $result = NoticePushes::sendPlayback((bool) $this->option('dry'));
        $this->info(($this->option('dry') ? '[dry] ' : '') . 'users ' . $result['users'] . ' / sent ' . $result['sent']);

        return self::SUCCESS;
    }
}
