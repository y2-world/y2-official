<?php

namespace App\Console\Commands;

use App\Models\PageTiming;
use Illuminate\Console\Command;

// ページを開いたときの時間（page_timings）を、ページの種類ごとにまとめて出す（数字の部分は {id} にまとめる）。
// 例：php artisan timings:report --days=3 --viewer=yuki（ロボットの記録は --bots を付けたときだけ入れる）
class PageTimingsReport extends Command
{
    protected $signature = 'timings:report {--days=7 : 何日前からの記録か} {--viewer= : yuki / member / guest で絞る} {--min=3 : この件数より少ないページは出さない} {--bots : ロボット（検索エンジンなど）の記録も入れる}';

    protected $description = 'ページを開いたときの時間を、ページごとに（中央値・遅いとき）まとめて出す';

    public function handle(): int
    {
        $rows = PageTiming::where('created_at', '>=', now()->subDays((int) $this->option('days')))
            ->when($this->option('viewer'), fn ($q, $viewer) => $q->where('viewer', $viewer))
            // ふだんは人が開いたときだけ（ロボットは画面の組み立て方が違い、時間が人と合わない）
            ->when(!$this->option('bots'), fn ($q) => $q->where('bot', false))
            ->get();
        $median = fn ($values) => $values->isEmpty() ? null : $values->sort()->values()[intdiv($values->count() - 1, 2)];
        $p90 = fn ($values) => $values->isEmpty() ? null : $values->sort()->values()[(int) floor(($values->count() - 1) * 0.9)];
        $fmt = fn ($ms) => $ms === null ? '-' : number_format($ms / 1000, 2) . 's';

        $table = $rows->groupBy(fn ($row) => preg_replace('#/\d+(?=/|$)#', '/{id}', $row->path))
            ->filter(fn ($group) => $group->count() >= (int) $this->option('min'))
            ->map(fn ($group, $path) => [
                $path,
                $group->count(),
                $fmt($median($group->pluck('ttfb'))) . ' / ' . $fmt($p90($group->pluck('ttfb'))),
                $fmt($median($group->pluck('download'))),
                $fmt($median($group->pluck('load')->filter(fn ($v) => $v !== null))) . ' / ' . $fmt($p90($group->pluck('load')->filter(fn ($v) => $v !== null))),
                $fmt($median($group->pluck('app_ms')->filter(fn ($v) => $v !== null))),
                $fmt($median($group->pluck('db_ms')->filter(fn ($v) => $v !== null))),
                $median($group->pluck('queries')->filter(fn ($v) => $v !== null)) ?? '-',
                $group->pluck('bytes')->filter()->isEmpty() ? '-' : round($median($group->pluck('bytes')->filter()) / 1024) . 'KB',
            ])
            ->sortByDesc(fn ($row) => $row[1])
            ->values();

        $this->table(['ページ', '回数', '最初の1バイト 中央/遅い時', '受け取り', '表示完了 中央/遅い時', 'サーバー計算', 'DB', '問い合わせ', '大きさ'], $table->all());

        return self::SUCCESS;
    }
}
