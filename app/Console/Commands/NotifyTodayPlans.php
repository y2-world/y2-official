<?php

namespace App\Console\Commands;

use App\Support\NoticePushes;
use Illuminate\Console\Command;

// 今日の公演の参加記録がある人に「本日は○○の公演に参加予定です」のブラウザ通知を送る（毎朝 Heroku Scheduler で流す。同じ記録は1日1回だけ）。
// あわせて、公演日になった参加予定にセットリストを自動で付ける（PlannedSetlistAttacher）。1月1日は前の年の Recap の通知も（NoticePushes::sendRecap）
class NotifyTodayPlans extends Command
{
    protected $signature = 'notices:today-plans';

    protected $description = '今日の公演の参加記録がある人に「本日は○○の公演に参加予定です」の通知を送る';

    public function handle(): int
    {
        $this->info('attached ' . \App\Support\PlannedSetlistAttacher::run());
        $this->info('sent ' . NoticePushes::sendTodayPlans());
        // 年が明けたら（1月1日〜7日の朝）、前の年の Recap が届いたことも知らせる（同じ人・同じ年は1回だけなので、送れた日の次からは何もしない。
        // 12/31 のライブも入るように、年が明けてから）
        if (now()->month === 1 && now()->day <= 7) {
            $recap = NoticePushes::sendRecap((int) now()->subYear()->format('Y'));
            $this->info('recap users ' . $recap['users'] . ' / sent ' . $recap['sent']);
        }

        return self::SUCCESS;
    }
}
