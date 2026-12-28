<?php

namespace App\Support;

// 曲の詳細ページから、ライブ・セットリスト・参加記録のページへ移るリンクに ?from= を付ける。
// 移った先では、その曲名まで移って黄色で目立たせる（partials._song_highlight）。
//   ライブのページ（/database/live/…）：from=song-{曲ID}（マイページで作ったアーティストのライブ（/mypage/live/…）も同じ形）
//   Yuki's Setlists のセトリ（/setlists/…）：from=slsong-{Yuki's Setlists の曲ID}（無ければ song-{Database の曲ID}）
//   参加記録（/mypage/attendances/…）：from=song-{official|user}-{曲ID}
class FromSong
{
    public static function url(?string $url, string $kind, int $songId, ?int $slSongId = null): ?string
    {
        if (!$url) {
            return $url;
        }
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        if (preg_match('#^/mypage/attendances/\d+$#', $path)) {
            $from = 'song-' . $kind . '-' . $songId;
        } elseif (preg_match('#^/setlists/\d+$#', $path)) {
            if ($slSongId) {
                $from = 'slsong-' . $slSongId;
            } elseif ($kind === 'official') {
                $from = 'song-' . $songId;
            } else {
                return $url;
            }
        } elseif (preg_match('#^/(database|mypage)/live/\d+$#', $path)) {
            $from = 'song-' . $songId;
        } else {
            return $url;
        }
        parse_str($parts['query'] ?? '', $query);
        $query['from'] = $from;

        return strtok($url, '?') . '?' . http_build_query($query) . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }
}
