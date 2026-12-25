<?php

namespace App\Console\Commands;

use App\Support\NoticePushes;
use Illuminate\Console\Command;

// 今日の公演の参加記録がある人に「本日は○○の公演に参加予定です」のブラウザ通知を送る（毎朝 Heroku Scheduler で流す。同じ記録は1日1回だけ）。
// あわせて、公演日になった参加予定にセットリストを自動で付ける（PlannedSetlistAttacher）
class NotifyTodayPlans extends Command
{
    protected $signature = 'notices:today-plans';

    protected $description = '今日の公演の参加記録がある人に「本日は○○の公演に参加予定です」の通知を送る';

    public function handle(): int
    {
        $this->info('attached ' . \App\Support\PlannedSetlistAttacher::run());
        $this->info('sent ' . NoticePushes::sendTodayPlans());

        return self::SUCCESS;
    }
}
