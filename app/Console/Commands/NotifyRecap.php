<?php

namespace App\Console\Commands;

use App\Support\NoticePushes;
use Illuminate\Console\Command;

// 1年の Recap が届いたことを全員に通知する（ベルの一覧とブラウザの通知。同じ年は1回だけ）。--dry は送る人数だけ出す
class NotifyRecap extends Command
{
    protected $signature = 'notices:recap {year} {--dry}';

    protected $description = '「○年のRecapが届きました」の通知を全員に送る';

    public function handle(): int
    {
        $year = (int) $this->argument('year');
        if ($year < 2000 || $year > (int) now()->year) {
            $this->error('年が正しくありません');

            return self::FAILURE;
        }
        $result = NoticePushes::sendRecap($year, (bool) $this->option('dry'));
        $this->info(($this->option('dry') ? '[dry] ' : '') . 'users ' . $result['users'] . ' / sent ' . $result['sent']);

        return self::SUCCESS;
    }
}
