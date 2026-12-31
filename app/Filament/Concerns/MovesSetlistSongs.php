<?php

namespace App\Filament\Concerns;

// セットリストの入力（Yuki's Setlists・Database のパターンの作成・編集。ライブ情報の画面の中のものも）で、
// 本編とアンコール（アンコールのまとまりどうしも）の間で曲をドラッグで移す（filament.hooks.setlist-song-drag から呼ぶ）。
// 並び替えは Filament の Repeater のままで、まとまりをまたいだときだけここで入力の中身を移す
trait MovesSetlistSongs
{
    public function moveSetlistSong(string $from, string $to, string $uuid, int $index): void
    {
        $isSongList = fn (string $path) => (bool) preg_match('/^data\.(setlist|_encore_groups\.[^.]+\.songs)$/', $path);
        if (!$isSongList($from) || !$isSongList($to) || $from === $to) {
            return;
        }
        // 移す先のアンコールのまとまりが無ければ何もしない
        if ($to !== 'data.setlist' && !is_array(data_get($this, substr($to, 0, -strlen('.songs'))))) {
            return;
        }
        $source = (array) data_get($this, $from, []);
        if (!array_key_exists($uuid, $source)) {
            return;
        }
        $item = (array) $source[$uuid];
        unset($source[$uuid]);
        // 本編・アンコールのまとまりの最後の1曲を出したら、空の行を1つ残す（曲が0曲だと一覧が無くなり、ドラッグで戻せないため。空の行は保存のときに外す）
        if ($source === []) {
            $placeholder = (string) \Illuminate\Support\Str::uuid();
            $source = [$placeholder => ['_uuid' => $placeholder]];
        }
        // アンコールの区切りは、まとまりから決め直す（保存のときに EncoreFormGroups::toItems が付ける）
        unset($item['encore_block_start']);
        $target = array_filter((array) data_get($this, $to, []), fn ($key) => $key !== $uuid, ARRAY_FILTER_USE_KEY);
        $index = max(0, min($index, count($target)));
        $target = array_slice($target, 0, $index, true) + [$uuid => $item] + array_slice($target, $index, null, true);

        data_set($this, $from, $source);
        data_set($this, $to, $target);
    }
}
