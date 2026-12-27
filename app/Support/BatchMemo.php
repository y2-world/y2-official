<?php

namespace App\Support;

// まとめて何件も計算するとき（ベルのお知らせなど）だけ、同じ読み込み・集計を覚えて使い回す。
// run() の中でだけ覚え、終わったら捨てる（ふだんのページでは今までどおり毎回読む）。
// ベルの計算で同じ問い合わせを何千回もしていて、本番で数十秒かかっていたため（2026-12-27）
class BatchMemo
{
    private static ?array $memo = null;

    public static function run(callable $callback)
    {
        $previous = static::$memo;
        static::$memo ??= [];
        try {
            return $callback();
        } finally {
            static::$memo = $previous;
        }
    }

    public static function active(): bool
    {
        return static::$memo !== null;
    }

    // run() の中なら覚えた値（無ければ計算して覚える）、外なら毎回計算する
    public static function remember(string $key, callable $compute)
    {
        if (static::$memo === null) {
            return $compute();
        }
        if (!array_key_exists($key, static::$memo)) {
            static::$memo[$key] = $compute();
        }

        return static::$memo[$key];
    }
}
