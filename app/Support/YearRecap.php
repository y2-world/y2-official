<?php

namespace App\Support;

use App\Models\Artist;
use App\Models\DbSong;
use App\Models\VenueAlias;

// 1年の Recap（音楽サブスクの年間まとめのように、1枚ずつめくって見せる）の中身。中心は、その年に初めて聴いた曲。
// Yuki は Yuki's Setlists の公演、ほかの人はマイページの参加記録（公式のアーティストのセトリ）から作る。
// $heardByArtist：[アーティスト ID => [['date', 'title', 'url', 'song_ids'], …]]（ArtistTopics::combined と同じ形。年より前の公演も全部）
// $shows：[['date' => 'Y-m-d', 'title', 'venue', 'url'], …]（公演の一覧。年より前も全部。会場の「初めて」を決めるため）
class YearRecap
{
    // Stats の Recap のカード：[['date' => 公演日, 'cover' => 写真の URL], …] から、[年 => ['count' => 公演数, 'covers' => [写真, …]]] を新しい年から。
    // covers はその年の公演の写真（公演日の順・重複なし）。カードに出す枚数は画面の幅で変える（CARD_COVERS。spread で選ぶ）
    const CARD_COVERS = [4, 6, 8];

    // 写真の中から $n 枚を、1年を通して散らばるように（公演日の順に間を空けて）選ぶ
    public static function spread(array $covers, int $n): array
    {
        if (count($covers) <= $n) {
            return $covers;
        }
        $step = count($covers) / $n;

        return array_map(fn ($i) => $covers[(int) floor($i * $step)], range(0, $n - 1));
    }

    // 後ろを流れる曲名の行分け（recap._story の .float-row）。曲が多いとき（17曲以上）は今までどおり8行に順に分ける。
    // 曲が少ないとき（16曲以下）は、最大8行に、各行の曲数の差が1以内になるように順に分ける（1曲だけの行は作らない。曲が1曲だけのときを除く）
    public static function floatChunks(iterable $titles): \Illuminate\Support\Collection
    {
        $titles = collect($titles)->values();
        if ($titles->count() > 16) {
            $chunks = $titles->chunk((int) ceil($titles->count() / 8))->map(fn ($chunk) => $chunk->values())->values();
            // 最後の行が1曲だけなら、1つ前の行に入れる（同じ曲が1行に並ばないように）
            if ($chunks->count() > 1 && $chunks->last()->count() === 1) {
                $last = $chunks->pop();
                $chunks->push($chunks->pop()->merge($last));
            }

            return $chunks;
        }
        $rows = max(1, min(8, intdiv($titles->count(), 2)));
        $size = intdiv($titles->count(), $rows);
        $extra = $titles->count() % $rows;
        $chunks = collect();
        $offset = 0;
        for ($i = 0; $i < $rows && $offset < $titles->count(); $i++) {
            $n = $size + ($i < $extra ? 1 : 0);
            $chunks->push($titles->slice($offset, $n)->values());
            $offset += $n;
        }

        return $chunks;
    }

    // カードの写真は小さく読む（Cloudinary の写真だけ、縮小・形式と画質の自動の指定を入れる）
    // $size：縮小の指定（既定は 300×300 に切り抜き。Recap・Playback の背景のフィルムは切り抜かず高さだけ 'h_300,c_scale'）
    public static function thumb(string $url, string $size = 'w_300,h_300,c_fill'): string
    {
        return preg_replace('#^(https://res\.cloudinary\.com/[^/]+/image/upload/)(?!w_|h_)#', '$1' . $size . ',f_auto,q_auto/', $url, 1) ?? $url;
    }

    public static function cardYears(array $shows): array
    {
        $cards = [];
        usort($shows, fn ($a, $b) => strcmp($a['date'], $b['date']));
        foreach ($shows as $show) {
            $year = (int) substr($show['date'], 0, 4);
            $cards[$year] ??= ['count' => 0, 'covers' => []];
            $cards[$year]['count']++;
            if (!empty($show['cover']) && !in_array($show['cover'], $cards[$year]['covers'], true)) {
                $cards[$year]['covers'][] = $show['cover'];
            }
        }
        krsort($cards);

        return $cards;
    }

    // 初めて聴いた曲などの公演（公演のページの URL が同じ公演、なければ日付とタイトルが同じ公演、なければその日の公演が1つだけならその公演）
    private static function showFor(array $shows, array $row): ?array
    {
        foreach ($shows as $show) {
            if (!empty($row['url']) && ($show['url'] ?? null) === $row['url']) {
                return $show;
            }
        }
        foreach ($shows as $show) {
            if ($show['date'] === $row['date'] && ($show['title'] ?? '') === ($row['show'] ?? '')) {
                return $show;
            }
        }
        $sameDay = array_values(array_filter($shows, fn ($show) => $show['date'] === $row['date']));

        return count($sameDay) === 1 ? $sameDay[0] : null;
    }

    // 初めて聴いた曲の公演の写真
    private static function showCover(array $shows, array $row): ?string
    {
        return static::showFor($shows, $row)['cover'] ?? null;
    }

    // ライブ名の前に出すアーティスト名（公演のアーティスト。フェス・イベントなどアーティストのない公演は空）
    private static function showArtist(array $shows, array $row): string
    {
        return static::showFor($shows, $row)['artistName'] ?? '';
    }

    public static function build(int $year, string $name, array $heardByArtist, array $shows): array
    {
        $from = $year . '-01-01';
        $to = min($year . '-12-31', now()->toDateString());
        $inYear = fn ($date) => $date >= $from && $date <= $to;

        // 公演・会場・月ごとの公演数
        $yearShows = array_values(array_filter($shows, fn ($s) => $inYear($s['date'])));
        usort($yearShows, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $months = array_fill(1, 12, 0);
        foreach ($yearShows as $show) {
            $months[(int) substr($show['date'], 5, 2)]++;
        }
        $venueOf = fn ($show) => ($v = trim((string) ($show['venue'] ?? ''))) === '' ? null : VenueAlias::resolve($v);
        $seenVenues = [];
        foreach ($shows as $show) {
            if ($show['date'] < $from && ($v = $venueOf($show))) {
                $seenVenues[$v] = true;
            }
        }
        $yearVenues = $newVenues = [];
        foreach ($yearShows as $show) {
            if (!($v = $venueOf($show))) {
                continue;
            }
            $yearVenues[$v] = ($yearVenues[$v] ?? 0) + 1;
            if (!isset($seenVenues[$v]) && !in_array($v, array_column($newVenues, 'venue'), true)) {
                $newVenues[] = ['venue' => $v, 'date' => $show['date']];
            }
        }
        arsort($yearVenues);

        // 曲：初めて聴いた曲・その年に聴いた回数（1公演で何度聴いても1回）・久しぶりに聴いた曲
        $artistIds = array_keys($heardByArtist);
        $artistNames = Artist::whereIn('id', $artistIds)->pluck('name', 'id')->all();
        $songIds = [];
        foreach ($heardByArtist as $entries) {
            foreach ($entries as $entry) {
                foreach ($entry['song_ids'] as $id) {
                    $songIds[(int) $id] = true;
                }
            }
        }
        $titles = DbSong::whereIn('id', array_keys($songIds))->pluck('title', 'id')->all();
        $firsts = $counts = $artistShows = [];
        // その年の終わり（今年なら今日）までに聴いた通算の回数（今年一番聴いた曲で、同じ回数の曲を比べる）
        $totals = [];
        // 一番久し振りの再会（同じ年数（小数1桁）の曲は全部）
        $welcomes = [];
        $heardSongs = [];
        foreach ($heardByArtist as $artistId => $entries) {
            usort($entries, fn ($a, $b) => strcmp($a['date'], $b['date']));
            $last = [];
            // 初めて聴いた曲に新曲は入れない（Stats の「新曲を除く」と同じ判定：そのライブの1年前以降に発売された曲・まだ発売されていない曲）
            // ただし、そのアーティストの初めての公演は、どの曲も初めてなので新曲も入れる（新曲を除くと、ほとんどの曲が消えてしまう）
            $topics = new ArtistTopics((int) $artistId);
            foreach ($entries as $entryIndex => $entry) {
                $date = $entry['date'];
                if ($inYear($date)) {
                    // 同じ日・同じタイトルの公演（昼・夜など）も別に数える（公演のページの URL で分ける）
                    $artistShows[$artistId][$date . '|' . $entry['title'] . '|' . ($entry['url'] ?? '')] = true;
                }
                foreach (array_unique(array_map('intval', $entry['song_ids'])) as $songId) {
                    if (!isset($titles[$songId])) {
                        continue;
                    }
                    if ($date <= $to) {
                        $totals[$songId] = ($totals[$songId] ?? 0) + 1;
                    }
                    if ($inYear($date)) {
                        $heardSongs[$songId] = true;
                        $counts[$songId] = ($counts[$songId] ?? 0) + 1;
                        if (!isset($last[$songId])) {
                            if ($entryIndex === 0 || !$topics->isNewSong($songId, $date)) {
                                $firsts[] = ['song_id' => $songId, 'title' => $entry['titles'][$songId] ?? $titles[$songId], 'artist' => $artistNames[$artistId] ?? '',
                                    'date' => $date, 'show' => $entry['title'], 'url' => $entry['url'] ?? null];
                            }
                        } elseif ($last[$songId] < $date) {
                            $years = round((strtotime($date) - strtotime($last[$songId])) / 86400 / 365.25, 1);
                            if ($years >= 1 && (!$welcomes || $years >= $welcomes[0]['years'])) {
                                $row = ['title' => $titles[$songId], 'artist' => $artistNames[$artistId] ?? '', 'years' => $years, 'from' => $last[$songId], 'date' => $date, 'show' => $entry['title']];
                                $welcomes = $welcomes && $years == $welcomes[0]['years'] ? [...$welcomes, $row] : [$row];
                            }
                        }
                    }
                    if (!isset($last[$songId]) || $last[$songId] < $date) {
                        $last[$songId] = $date;
                    }
                }
            }
        }
        // 初めて聴いた曲は聴いた日の順（同じ日はアーティスト・セトリの順のまま）
        usort($firsts, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $firsts = array_map(fn ($row) => $row + ['showArtist' => static::showArtist($shows, $row)], $firsts);
        $welcomes = array_map(fn ($row) => $row + ['showArtist' => static::showArtist($shows, $row)], $welcomes);
        $byArtist = [];
        foreach ($firsts as $row) {
            $byArtist[$row['artist']] = ($byArtist[$row['artist']] ?? 0) + 1;
        }
        arsort($byArtist);
        // 初めて聴いた曲が多かった公演
        $byShow = [];
        foreach ($firsts as $row) {
            $key = $row['date'] . '|' . $row['show'];
            $byShow[$key] ??= ['date' => $row['date'], 'show' => $row['show'], 'showArtist' => $row['showArtist'], 'count' => 0];
            $byShow[$key]['count']++;
        }
        usort($byShow, fn ($a, $b) => [$b['count'], $a['date']] <=> [$a['count'], $b['date']]);

        // 今年聴いた回数の多い順。同じ回数なら、通算で聴いた回数の多い順
        $songOrder = array_keys($counts);
        usort($songOrder, fn ($a, $b) => [$counts[$b], $totals[$b] ?? 0] <=> [$counts[$a], $totals[$a] ?? 0]);
        $topSongs = [];
        // 3位まで（今年の回数・通算の回数が同じ曲は同じ順位。2回以上聴いた曲だけ）
        $ranks = 0;
        $prevKey = null;
        foreach ($songOrder as $songId) {
            $count = $counts[$songId];
            $key = [$count, $totals[$songId] ?? 0];
            if ($key != $prevKey) {
                $ranks++;
                $prevKey = $key;
            }
            if ($count < 2 || $ranks > 3) {
                break;
            }
            $artistId = static::artistOf($songId, $heardByArtist);
            $topSongs[] = ['title' => $titles[$songId], 'artist' => $artistNames[$artistId] ?? '', 'count' => $count, 'total' => $totals[$songId] ?? $count];
        }
        // 公演に出演したアーティスト（$shows の artists）があれば、アーティストの公演数はそれで数える
        // （曲のアーティストで数えると、B'z のライブで松本孝弘の曲を聴いたときに松本孝弘のライブにも数えてしまう）
        if ($yearShows && array_key_exists('artists', $yearShows[0])) {
            $artistShows = [];
            foreach ($yearShows as $show) {
                foreach ($show['artists'] as $artistId) {
                    $artistShows[(int) $artistId][$show['date'] . '|' . $show['title'] . '|' . ($show['url'] ?? '')] = true;
                }
            }
            $artistNames += Artist::whereIn('id', array_diff(array_keys($artistShows), array_keys($artistNames)))->pluck('name', 'id')->all();
        }
        $topArtists = [];
        foreach ($artistShows as $artistId => $showKeys) {
            $topArtists[] = ['name' => $artistNames[$artistId] ?? '', 'shows' => count($showKeys), 'firsts' => $byArtist[$artistNames[$artistId] ?? ''] ?? 0];
        }
        usort($topArtists, fn ($a, $b) => [$b['shows'], $b['firsts']] <=> [$a['shows'], $a['firsts']]);

        return [
            'year' => $year,
            'name' => $name,
            'shows' => count($yearShows),
            'artists' => count($artistShows),
            'venues' => count($yearVenues),
            'songs' => count($heardSongs),
            'firstShow' => $yearShows[0] ?? null,
            'lastShow' => $yearShows ? end($yearShows) : null,
            'firsts' => $firsts,
            'firstsByArtist' => array_map(fn ($name, $count) => ['name' => $name, 'count' => $count], array_keys($byArtist), $byArtist),
            'firstsTopShow' => $byShow[0] ?? null,
            // 上から5組。5組目と同じ公演数のアーティストは全部出す（今年一番聴いた曲と同じ）。3位までの公演数のアーティストも全部
            'topArtists' => array_values(array_filter($topArtists, fn ($row, $i) => $i < 5 || $row['shows'] === ($topArtists[4]['shows'] ?? null)
                || in_array($row['shows'], array_slice(array_values(array_unique(array_column($topArtists, 'shows'))), 0, 3), true), ARRAY_FILTER_USE_BOTH)),
            'topSongs' => $topSongs,
            'welcomeBack' => $welcomes[0] ?? null,
            'welcomeBacks' => $welcomes,
            'newVenues' => $newVenues,
            // 今年最初の出会い・最後の出会いの公演の写真（その1枚の上半分・下半分の背景）
            'firstCover' => $firsts ? static::showCover($shows, $firsts[0]) : null,
            'lastCover' => $firsts ? static::showCover($shows, $firsts[count($firsts) - 1]) : null,
            // その年の公演の写真（公演日の順・重複なし。公演数の1枚の背景に流す）
            'covers' => array_values(array_unique(array_filter(array_map(fn ($s) => $s['cover'] ?? null, $yearShows)))),
            'topVenue' => $yearVenues ? ['venue' => array_key_first($yearVenues), 'count' => reset($yearVenues)] : null,
            'months' => array_values($months),
        ];
    }

    private static function artistOf(int $songId, array $heardByArtist): ?int
    {
        foreach ($heardByArtist as $artistId => $entries) {
            foreach ($entries as $entry) {
                if (in_array($songId, array_map('intval', $entry['song_ids']), true)) {
                    return (int) $artistId;
                }
            }
        }

        return null;
    }
}
