<?php

namespace App\Support;

// 機種（入力した端末）で変わる表記の違いをそろえた形（ダッシュボードの通知で「違う」としないもの）：
// 全角/半角・’と'・〜と～（SongTitleNormalizer）に加えて、“”と"、ハイフン・マイナスの種類（‐ ‑ – −）、半角の中黒（･）と・
class DeviceNotation
{
    public static function fold(string $text): string
    {
        return str_replace(['“', '”', '″', '‐', '‑', '–', '−', '･'], ['"', '"', '"', '-', '-', '-', '-', '・'], SongTitleNormalizer::normalize($text));
    }
}
