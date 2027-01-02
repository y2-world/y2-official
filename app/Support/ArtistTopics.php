<?php

namespace App\Support;

use App\Models\DbConcert;
use App\Models\DbSetlist;
use App\Models\DbSong;

// アーティストのstatsの「トピックス」。公式の演奏記録（db_setlists）から、
// 久しぶりに演奏された曲・いちばん長い間演奏されていない曲・定番だったのに演奏されなくなった曲・発売から初演まで時間がかかった曲・本編ラスト曲を出す（Databaseのstats）。
// 参加記録と組み合わせて、最近初めて聴いた曲・久しぶりに聴いた曲・自分が聴いた「久しぶり」・初めて聴いた曲の年表を出す（Yuki／マイページのstats）。
// 回数はどれも他のランキングと同じく「演奏されたツアーの数」で数える
class ArtistTopics
{
    // 一覧はこの曲数まで（statsでは最初の10曲だけ出し、残りは Show More）
    private const LIST_SIZE = 25;

    private array $songs;
    // Yuki's Setlists の曲で数えるか（useSetlistSongs）
    private bool $setlistSongsOnly = false;
    private array $tours;
    // そのアーティスト自身のライブ（組になっているアーティストのライブを除く）
    private array $ownTourIds;
    private array $setlistsByTour = [];
    private ?bool $setlistsComplete = null;
    // [曲ID => [ツアーID => true]]
    private array $toursBySong = [];
    // シングルの表題曲（singleSongIds の結果。Timeline で何度も使うので取っておく）
    private ?array $singleIdsCache = null;

    // $userArtist = true のときは、マイページで作ったアーティスト（user_songs / user_concerts / user_setlists / user_singles / user_albums）で計算する
    // 別曲として扱う表記（SeparateTitles。公式の曲だけ）は、別の曲（仮のマイナスの id）として数える。
    // $splitTitles = false のときだけ、元の曲にまとめて数える（曲のページの Analyze の All など）
    public function __construct(private int $artistId, private bool $userArtist = false, private bool $splitTitles = true)
    {
        $songModel = $userArtist ? \App\Models\UserSong::class : DbSong::class;
        $tourModel = $userArtist ? \App\Models\UserConcert::class : DbConcert::class;
        // まとめて計算するとき（BatchMemo::run の中）は、全アーティストの曲・ライブを1回だけ読んで分けて使う
        $batch = !$userArtist && BatchMemo::active();
        $this->songs = $batch
            ? (BatchMemo::remember('topicsSongs', fn () => DbSong::query()->get(['id', 'title', 'artist_id'])->groupBy('artist_id')->map(fn ($rows) => $rows->pluck('title', 'id')->all())->all())[$artistId] ?? [])
            : $songModel::where($this->artistColumn(), $artistId)->pluck('title', 'id')->all();
        $this->splitTitles = $splitTitles && !$userArtist;
        if ($this->splitTitles) {
            foreach (array_keys($this->songs) as $songId) {
                $this->songs += SeparateTitles::virtualsOf((int) $songId);
            }
        }
        $today = now()->toDateString();
        // Database のアーティストは、組になっているアーティスト（ソロプロジェクトと、そのグループ）のライブで演奏した自分の曲も数える。
        // ランキング（ComputesDbSongStamps::crossoverTourArtistIds）と同じ。曲は自分の曲（$this->songs）だけに絞る
        $tourArtistIds = $userArtist ? [$artistId] : \App\Models\Artist::songArtistIds($artistId);
        if ($batch) {
            $wanted = array_flip(array_map('intval', $tourArtistIds));
            $this->tours = BatchMemo::remember('topicsTours:' . $today, fn () => DbConcert::whereNotNull('date1')
                ->whereDate('date1', '<=', $today)
                ->orderBy('date1')
                ->get(['id', 'title', 'date1', 'date2', 'type', 'artist_id']))
                ->filter(fn ($tour) => isset($wanted[(int) $tour->artist_id]))
                ->keyBy('id')
                ->all();
        } else {
            $this->tours = $tourModel::whereIn($this->artistColumn(), $tourArtistIds)
                ->whereNotNull('date1')
                ->whereDate('date1', '<=', $today)
                ->orderBy('date1')
                ->get(['id', 'title', 'date1', 'date2', 'type', $this->artistColumn()])
                ->keyBy('id')
                ->all();
        }
        $this->ownTourIds = array_keys(array_filter($this->tours, fn ($tour) => (int) $tour->{$this->artistColumn()} === $artistId));
        $setlists = $userArtist
            ? \App\Models\UserSetlist::whereIn('user_concert_id', array_keys($this->tours))->get()
            : DbSetlist::whereIn('tour_id', array_keys($this->tours))->get();
        foreach ($setlists as $setlist) {
            $tourId = $userArtist ? $setlist->user_concert_id : $setlist->tour_id;
            $this->setlistsByTour[$tourId][] = $setlist;
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $item) {
                if ($this->isSong($item)) {
                    $this->toursBySong[$this->itemSongId($item)][$tourId] = true;
                }
            }
        }
    }

    // DOUBLE ENCORE（弾き語り）を数えない、曲ごとの演奏したツアー（福山雅治の Long-Awaited Returns の「DOUBLE ENCOREを除く」。使うときに作る）
    private ?array $toursBySongNoDouble = null;

    // Long-Awaited Returns の「DOUBLE ENCOREを除く」（福山雅治だけ。ほかは null で、チェックを出さない）：この公演で DOUBLE ENCORE でだけ演奏した曲（$doubleOnly。doubleEncoreOnly の結果）を外し、
    // 前のツアーも DOUBLE ENCORE で演奏した回を数えずに決める。それ以外の決まりは attendanceSummary の returns と同じ
    public function returnsWithoutDoubleEncore(array $show, array $doubleOnly): ?array
    {
        if ($this->userArtist || $this->artistId !== EncoreBlocks::HIKIGATARI_ARTIST_ID || !$this->setlistsComplete() || empty($this->setlistsByTour[$show['tour_id'] ?? 0])) {
            return null;
        }
        $this->buildToursBySongNoDouble();
        $show = $this->splitShow($show);
        $returns = [];
        foreach (array_unique($show['song_ids']) as $songId) {
            if (!isset($this->songs[$songId]) || isset($doubleOnly[$songId])) {
                continue;
            }
            $prev = null;
            foreach (array_keys($this->toursBySongNoDouble[$songId] ?? []) as $tourId) {
                $tour = $this->tours[$tourId];
                if ($tourId !== ($show['tour_id'] ?? null) && substr($tour->date2 ?? $tour->date1, 0, 10) < $show['date']
                    && ($prev === null || strcmp($this->tours[$prev]->date1, $tour->date1) <= 0)) {
                    $prev = $tourId;
                }
            }
            if ($prev !== null && ($years = self::years(substr($this->tours[$prev]->date2 ?? $this->tours[$prev]->date1, 0, 10), $show['date'])) >= 1) {
                $returns[] = ['song_id' => $songId] + $this->heardTitle($show, $songId) + ['years' => $years, 'previous' => $this->tourInfo($prev), 'date' => $show['date'], 'show' => $show['title'] ?? '', 'show_url' => $show['url'] ?? null] + $this->previousHikigatari($prev, $songId);
            }
        }
        usort($returns, fn ($a, $b) => $b['years'] <=> $a['years']);

        return $returns;
    }

    private function buildToursBySongNoDouble(): void
    {
        if ($this->toursBySongNoDouble !== null) {
            return;
        }
        $this->toursBySongNoDouble = [];
        foreach ($this->setlistsByTour as $tourId => $patterns) {
            foreach ($patterns as $pattern) {
                foreach (array_merge($pattern->setlist ?? [], EncoreBlocks::withoutDoubleEncore($pattern->encore ?? [])) as $item) {
                    if ($this->isSong($item)) {
                        $this->toursBySongNoDouble[$this->itemSongId($item)][$tourId] = true;
                    }
                }
            }
        }
    }

    private function artistColumn(): string
    {
        return $this->userArtist ? 'user_artist_id' : 'artist_id';
    }

    private function discModels(): array
    {
        return $this->userArtist
            ? [\App\Models\UserSingle::class, \App\Models\UserAlbum::class]
            : [\App\Models\DbSingle::class, \App\Models\DbAlbum::class];
    }

    private function isSong($item): bool
    {
        return is_numeric($item['song'] ?? null) && isset($this->songs[(int) $item['song']]);
    }

    // 盤の曲の id。$splitTitles なら、別曲として扱う表記で収録された曲（例外の欄がその表記）は仮の id（スタンプ帳の絞り込みと同じ）
    private function trackSongId(array $track): int
    {
        return $this->splitTitles ? SeparateTitles::idFor((int) $track['id'], $track['exception'] ?? null) : (int) $track['id'];
    }

    // 参加記録（$heard・$show）の曲を、別曲として扱う表記なら仮の id に置き換える
    private function splitHeard(array $heard): array
    {
        return $this->splitTitles ? SeparateTitles::splitHeard($heard) : $heard;
    }

    private function splitShow(array $show): array
    {
        return $this->splitTitles ? SeparateTitles::splitHeard([$show])[0] : $show;
    }

    // セトリの曲の id（isSong の曲だけに使う）。$splitTitles なら、別に数える表記は仮の id
    private function itemSongId(array $item): int
    {
        return $this->splitTitles ? SeparateTitles::idFor((int) $item['song'], $item['alternative_title'] ?? null) : (int) $item['song'];
    }

    // ツアーごとの [DOUBLE ENCORE で演奏した曲, 通常で演奏した曲]（previousHikigatari 用。使うときに作る）
    private array $hikigatariByTour = [];

    // そのツアーで、その曲を DOUBLE ENCORE（弾き語り）で演奏したか（福山雅治だけ。ほかは null）。
    // 'double'：DOUBLE ENCORE でだけ演奏（ツアー名の後にギター）、'both'：通常（本編・1つ目のアンコール）でも演奏（ギターとマイク）、null：DOUBLE ENCORE では演奏していない
    public function hikigatariMark(int $tourId, int $songId): ?string
    {
        $this->hikigatariByTour[$tourId] ??= $this->doubleAndNormalSongs($this->setlistsByTour[$tourId] ?? []);
        [$double, $normal] = $this->hikigatariByTour[$tourId];
        if (!isset($double[$songId])) {
            return null;
        }

        return isset($normal[$songId]) ? 'both' : 'double';
    }

    // Long-Awaited Returns の前のツアーでの印（ライブのページ）。prev_double：ギター、prev_both：ギターとマイク
    private function previousHikigatari(int $tourId, int $songId): array
    {
        $mark = $this->hikigatariMark($tourId, $songId);

        return ['prev_double' => $mark === 'double', 'prev_both' => $mark === 'both'];
    }

    // tourInfo に、その曲のそのツアーでの印（mark。hikigatariMark）を足したもの。Stats の各欄で、ツアー名の後にギター（とマイク）を付けるため
    private function tourInfoFor(int $tourId, int $songId): array
    {
        return $this->tourInfo($tourId) + ['mark' => $this->hikigatariMark($tourId, $songId)];
    }

    private function tourInfo(int $tourId): array
    {
        $tour = $this->tours[$tourId];

        return ['id' => $tourId, 'title' => $tour->title, 'date' => substr($tour->date1, 0, 10)];
    }

    // 曲ごとの演奏ツアー（開始日の古い順）
    // 「全セットリスト登録済」（アーティストの setlists_complete）。演奏記録の抜けで間違える欄（初演・久しぶりの演奏など）は、これが付いたアーティストだけ出す
    private function setlistsComplete(): bool
    {
        return $this->setlistsComplete ??= (bool) ($this->userArtist
            ? \App\Models\UserArtist::whereKey($this->artistId)->value('setlists_complete')
            : \App\Models\Artist::whereKey($this->artistId)->value('setlists_complete'));
    }

    // 曲ごとの並べたツアー・ツアーの終わりの日（何度も使うので1回だけ作る。ツアーと曲はコンストラクタで決まったまま変わらない）
    private array $sortedToursCache = [];
    private ?array $tourEndDates = null;

    private function sortedTours(int $songId): array
    {
        if (!isset($this->sortedToursCache[$songId])) {
            $ids = array_keys($this->toursBySong[$songId] ?? []);
            usort($ids, fn ($a, $b) => strcmp($this->tours[$a]->date1, $this->tours[$b]->date1));
            $this->sortedToursCache[$songId] = $ids;
        }

        return $this->sortedToursCache[$songId];
    }

    // ツアーの終わりの日（date2、無ければ date1。「2026-10-31」の形）
    private function tourEndDate(int $tourId): string
    {
        if ($this->tourEndDates === null) {
            $this->tourEndDates = [];
            foreach ($this->tours as $id => $tour) {
                $this->tourEndDates[$id] = substr($tour->date2 ?? $tour->date1, 0, 10);
            }
        }

        return $this->tourEndDates[$tourId];
    }

    // 年数の長い順に並んだ行から、1位と同じ年数の行だけ
    private static function topTies(array $rows): array
    {
        return $rows ? array_values(array_filter($rows, fn ($r) => $r['years'] == $rows[0]['years'])) : [];
    }

    private static function years(string $from, string $to): float
    {
        return round((strtotime($to) - strtotime($from)) / 86400 / 365.25, 1);
    }

    // ===== Databaseのstats =====

    // 久しぶりに演奏された曲：前の演奏ツアーから次の演奏ツアーまでがいちばん空いた曲（間の年数が長い順）
    // $excludeDoubleEncore：DOUBLE ENCORE（弾き語り）で演奏した回を数えない（福山雅治の「DOUBLE ENCOREを除く」。ライブのページの Long-Awaited Returns と同じ決まり）
    public function revivals(int $limit = self::LIST_SIZE, bool $excludeDoubleEncore = false): array
    {
        if ($excludeDoubleEncore) {
            $this->buildToursBySongNoDouble();
        }
        $rows = [];
        foreach (array_keys($this->toursBySong) as $songId) {
            $ids = $this->sortedTours($songId);
            if ($excludeDoubleEncore) {
                $ids = array_values(array_filter($ids, fn ($id) => isset($this->toursBySongNoDouble[$songId][$id])));
            }
            $best = null;
            for ($i = 1; $i < count($ids); $i++) {
                $prev = $this->tours[$ids[$i - 1]];
                $gap = self::years(substr($prev->date2 ?? $prev->date1, 0, 10), substr($this->tours[$ids[$i]]->date1, 0, 10));
                if (!$best || $gap > $best['years']) {
                    $best = ['years' => $gap, 'from' => $this->tourInfoFor($ids[$i - 1], $songId), 'to' => $this->tourInfoFor($ids[$i], $songId)];
                }
            }
            if ($best && $best['years'] >= 1) {
                $rows[] = ['song_id' => $songId, 'title' => $this->songs[$songId]] + $best;
            }
        }
        usort($rows, fn ($a, $b) => $b['years'] <=> $a['years']);

        return array_slice($rows, 0, $limit);
    }

    // 同じライブシリーズを1つにまとめるためのキー（B'z の -Preview- / -Intermission- / -Extra- など、同じツアーの延長として
    // 別に登録された公演を1ツアーとして数える）。タイトル末尾のそれらを外し、大文字・小文字の違いも同じとみなす
    private function seriesKey(int $tourId): string
    {
        $title = trim($this->tours[$tourId]->title);
        $title = preg_replace('/\s*(?:-\s*(?:Preview|Intermission|Extra)\s*-|EXTRA|In Tokyo)\s*$/iu', '', $title);

        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($title)));
    }

    // 曲が演奏されたライブシリーズの数
    private function seriesCount(array $tourIds): int
    {
        return count(array_unique(array_map(fn ($id) => $this->seriesKey($id), $tourIds)));
    }

    // いちばん長い間演奏されていない曲：最後の演奏から時間がたっている順。$minTours 以上のツアー（同じライブシリーズは1つ）で演奏された曲だけ、
    // $singlesOnly ならシングルの表題曲だけ。$limit 曲まで
    public function dormant(int $minTours = 1, bool $singlesOnly = false, int $limit = self::LIST_SIZE): array
    {
        $today = now()->toDateString();
        $singles = $singlesOnly ? $this->singleSongIds() : null;
        $rows = [];
        foreach (array_keys($this->toursBySong) as $songId) {
            $ids = $this->sortedTours($songId);
            $series = $this->seriesCount($ids);
            if ($series < $minTours || ($singles !== null && !isset($singles[$songId]))) {
                continue;
            }
            $last = $this->tourInfoFor(end($ids), $songId);
            $years = self::years($last['date'], $today);
            // 1年以上演奏されていない曲だけ出す
            if ($years < 1) {
                continue;
            }
            $rows[] = ['song_id' => $songId, 'title' => $this->songs[$songId], 'tours' => $series, 'last' => $last, 'years' => $years];
        }
        usort($rows, fn ($a, $b) => $b['years'] <=> $a['years']);

        return array_slice($rows, 0, $limit);
    }

    // 発売から初めて演奏されるまでに時間がかかった曲（発売日と、初めて演奏されたツアーの開始日の差が大きい順）
    public function lateDebuts(): array
    {
        $this->releaseDates ??= $this->releaseDates();
        $rows = [];
        foreach ($this->releaseDates as $songId => $released) {
            if (!isset($this->songs[$songId]) || empty($this->toursBySong[$songId])) {
                continue;
            }
            $first = $this->tourInfoFor($this->sortedTours($songId)[0], $songId);
            $years = self::years($released, $first['date']);
            if ($years >= 1) {
                $rows[] = ['song_id' => $songId, 'title' => $this->songs[$songId], 'released' => $released, 'first' => $first, 'years' => $years];
            }
        }
        usort($rows, fn ($a, $b) => $b['years'] <=> $a['years']);

        return array_slice($rows, 0, self::LIST_SIZE);
    }

    // そのツアーのセットリストで、曲が最初に出てくる位置（段・パターン番号の順にパターンを見て、本編・アンコールの通し番号）
    private function setlistPositions(int $tourId): array
    {
        $setlists = $this->setlistsByTour[$tourId] ?? [];
        usort($setlists, fn ($a, $b) => [(int) ($a->row ?? 1), (int) ($a->order_no ?? 0)] <=> [(int) ($b->row ?? 1), (int) ($b->order_no ?? 0)]);
        $positions = [];
        $n = 0;
        foreach ($setlists as $setlist) {
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $item) {
                if ($this->isSong($item)) {
                    $positions[$this->itemSongId($item)] ??= $n;
                }
                $n++;
            }
        }

        return $positions;
    }

    // 1つのツアーでしか演奏されていない曲。演奏したツアーの新しい順（同じツアーならセットリストの順）。
    // 同じライブシリーズをタイトルでまとめる決まり（seriesKey）は使わない。タイトルが違う同じ時期のライブ（SHOWCASE・PREMIUM LIVE など）は
    // どのみちまとめられないので、ツアー1件ずつで数える（ユーザー、2026-10-30）
    // $toursOnly：種類が「ツアー」（type 0）のライブだけで数える（単発ライブ・イベントなどで演奏したことは数えない）
    public function performedOnlyOnce(bool $toursOnly = false): array
    {
        $rows = [];
        foreach (array_keys($this->toursBySong) as $songId) {
            $ids = $this->sortedTours($songId);
            if ($toursOnly) {
                $ids = array_values(array_filter($ids, fn ($id) => (int) $this->tours[$id]->type === 0));
            }
            if (count($ids) === 1) {
                $rows[] = ['song_id' => $songId, 'title' => $this->songs[$songId], 'tour' => $this->tourInfoFor($ids[0], $songId)];
            }
        }
        $positions = [];
        foreach ($rows as &$row) {
            $positions[$row['tour']['id']] ??= $this->setlistPositions($row['tour']['id']);
            $row['position'] = $positions[$row['tour']['id']][$row['song_id']] ?? PHP_INT_MAX;
        }
        unset($row);
        usort($rows, fn ($a, $b) => [$b['tour']['date'], $b['tour']['id'], $a['position']] <=> [$a['tour']['date'], $a['tour']['id'], $b['position']]);

        return $rows;
    }

    // シングルの表題曲（両A面は「A / B」の曲数ぶん先頭から、EPは全曲）。スタンプ帳のシングルの絞り込みと同じ考え方
    // シングルの表題曲（Long Time No Play の「シングルのみ」。シリーズの Stats からも使う）
    public function singleSongs(): array
    {
        return $this->singleSongIds();
    }

    private function singleSongIds(): array
    {
        $ids = [];
        $model = $this->discModels()[0];
        // まとめて計算するとき（BatchMemo::run の中）は、全アーティストのシングルを1回だけ読んで分けて使う
        $singles = BatchMemo::active()
            ? (BatchMemo::remember('topicsSingles:' . $model, fn () => $model::query()->orderBy('id')->get([$this->artistColumn(), 'title', 'tracklist', 'ep'])->groupBy($this->artistColumn())->all())[$this->artistId] ?? [])
            : $model::where($this->artistColumn(), $this->artistId)->get(['title', 'tracklist', 'ep']);
        foreach ($singles as $single) {
            $tracks = $single->tracklist ?? [];
            if (!$single->ep) {
                $tracks = array_slice($tracks, 0, count(preg_split('/[\/／]/u', $single->title ?? '')));
            }
            foreach ($tracks as $track) {
                if (is_numeric($track['id'] ?? null)) {
                    $ids[$this->trackSongId($track)] = true;
                }
            }
        }

        return $ids;
    }

    // 本編ラスト曲：各パターンの本編（アンコール前）最後の曲を、演奏されたツアーの数で数える。
    // 自分のライブだけ（組になっているアーティストのライブでは、本編の途中の曲が「自分の曲の中で最後」になってしまう）。
    // イベント（type 2）は入れない（持ち時間が短く、定番曲ばかりになったり2曲だけの演奏が混ざったりするため。Database の stats の1曲目・アンコールと同じ）
    // $patternShows: 公演の数で数えるとき、パターンごとの公演（PatternShows::of）。渡さなければツアー・ライブの数
    public function closingSongs(?array $patternShows = null): array
    {
        $counts = [];
        $tourIds = array_filter($this->ownTourIds, fn ($id) => (int) ($this->tours[$id]->type ?? 0) !== 2);
        foreach (array_intersect_key($this->setlistsByTour, array_flip($tourIds)) as $tourId => $setlists) {
            foreach ($setlists as $setlist) {
                $main = array_values(array_filter($setlist->setlist ?? [], fn ($item) => $this->isSong($item) && empty($item['medley'])));
                if ($main) {
                    foreach ($patternShows === null ? [$tourId] : ($patternShows[$setlist->id] ?? []) as $unit) {
                        $counts[$this->itemSongId(end($main))][$unit] = true;
                    }
                }
            }
        }

        return $this->ranking(array_map('count', $counts));
    }

    // ===== 参加記録と組み合わせるもの（Yuki／マイページのstats） =====
    // $heard: 参加した公演の一覧 [['date' => 'Y-m-d', 'song_ids' => [DbSongのID, ...], 'titles' => [DbSongのID => その公演の別表記]], ...]
    // 曲名は、その公演で聴いた表記（セトリの別表記）で出す（スタンプ帳の並べ替えと同じ考え方）。version はその表記（曲名のままなら null）

    // セトリの曲（$items）から、曲ごとのその公演の別表記 [曲の id => 別表記]。$songId で曲の id に置き換える（Yuki's Setlists の曲 → Database の曲）
    public static function versionTitles(iterable $items, ?callable $songId = null): array
    {
        $titles = [];
        foreach ($items as $s) {
            $id = is_numeric($s['song'] ?? null) ? ($songId ? $songId((int) $s['song']) : (int) $s['song']) : null;
            $version = trim((string) ($s['alternative_title'] ?? ''));
            if ($id !== null && $version !== '') {
                $titles[(int) $id] = $version;
            }
        }

        return $titles;
    }

    // 1つの公演（パターン）の曲ごとの印：[曲 id => 'double'（DOUBLE ENCORE でだけ演奏）| 'both'（通常でも演奏）]。DOUBLE ENCORE で演奏していない曲は入れない。
    // 福山雅治の公演だけで使う（$heard の marks。Stats の聴いた記録の欄で、公演名の後にギター（とマイク）を付けるため）。$idOf：セトリの1曲 => 曲 id（数えない曲は null）
    public static function showMarks(array $setlist, array $encore, callable $idOf): array
    {
        $double = $normal = [];
        foreach (EncoreBlocks::doubleEncore($encore) as $item) {
            if (($id = $idOf($item)) !== null) {
                $double[$id] = true;
            }
        }
        foreach (array_merge($setlist, EncoreBlocks::withoutDoubleEncore($encore)) as $item) {
            if (($id = $idOf($item)) !== null) {
                $normal[$id] = true;
            }
        }

        return array_map(fn ($id) => isset($normal[$id]) ? 'both' : 'double', array_combine(array_keys($double), array_keys($double)));
    }

    // マイページの参加記録を、$heard の形にする。$userArtist = false なら Database のパターンの記録（dbSetlist.tour を読み込んでおく）、
    // true ならマイページで作ったアーティストの記録（userSetlist.concert を読み込んでおく）。
    // マイページのアーティストの stats と、参加記録のページの「その公演の stats」で使う
    public static function heardFromAttendances(iterable $attendances, bool $userArtist = false): array
    {
        $setlistOf = fn ($a) => $userArtist ? $a->userSetlist : $a->dbSetlist;
        $tourOf = fn ($a) => $userArtist ? $a->userSetlist->concert : $a->dbSetlist->tour;

        return collect($attendances)->filter(fn ($a) => $setlistOf($a))->map(fn ($a) => [
            'date' => $a->attended_date ? $a->attended_date->format('Y-m-d') : substr((string) optional($tourOf($a))->date1, 0, 10),
            'title' => optional($tourOf($a))->title,
            'url' => route('mypage.attendances.show', ['attendance' => $a, 'from' => 'stats']),
            'song_ids' => collect(array_merge($setlistOf($a)->setlist ?? [], $setlistOf($a)->encore ?? []))
                ->filter(fn ($s) => is_numeric($s['song'] ?? null))->map(fn ($s) => (int) $s['song'])->values()->all(),
            'titles' => static::versionTitles(array_merge($setlistOf($a)->setlist ?? [], $setlistOf($a)->encore ?? [])),
            // その公演のツアー（参加記録のページの「その公演の stats」で、このツアーより前のツアーを見るため）
            'tour_id' => $userArtist ? $setlistOf($a)->user_concert_id : $setlistOf($a)->tour_id,
            'attendance_id' => $a->id,
            // DOUBLE ENCORE（弾き語り）で聴いた曲の印（福山雅治の公演だけ）
            'marks' => !$userArtist && (int) optional($tourOf($a))->artist_id === EncoreBlocks::HIKIGATARI_ARTIST_ID
                ? static::showMarks($setlistOf($a)->setlist ?? [], $setlistOf($a)->encore ?? [], fn ($s) => is_numeric($s['song'] ?? null) ? (int) $s['song'] : null) : [],
        ])->values()->all();
    }

    // 聴いた曲の曲名：その公演の別表記、なければ Yuki's Setlists のセットリストの曲名（sl_titles）、なければ Database の曲名
    private function heardTitle(array $show, int $songId): array
    {
        return self::showSongTitle($show, $songId, $this->songs[$songId]);
    }

    private static function showSongTitle(array $show, int $songId, string $dbTitle): array
    {
        $version = $show['titles'][$songId] ?? null;

        return ['title' => $version ?: ($show['sl_titles'][$songId] ?? $dbTitle), 'version' => $version ?: null];
    }

    // Database のライブのページの Analyze（アーティストの stats と同じ決まりで、そのライブについて）。
    // returns：前に演奏したツアー（このライブより前に終わったもの）から1年以上あいて演奏された曲、debuts：このライブで初めて演奏された曲、
    // lateDebuts：このライブが初演で、発売から1年以上たっていた曲（lateDebuts と同じ決まり。あいた年数の長い順）、
    // onlyHere：このライブでしか演奏されていない曲（performedOnlyOnce と同じ。同じライブシリーズはまとめない。このライブから3年以上たっているときだけ）、
    // notPlayedSince：このライブのあと演奏されていない曲（このライブより後のライブがあるときだけ。今日までの年数が3年以上）、
    // releaseYears：このライブで演奏した曲の発売年の年表（Timeline のタブ）。
    // ライブの曲はそのライブのパターン全部（段・パターン番号の順に、初めて出てきた順）。まだ開催していないライブは空
    public function tourStats(int $tourId): array
    {
        $empty = ['returns' => [], 'debuts' => [], 'lateDebuts' => [], 'onlyHere' => [], 'notPlayedSince' => [], 'releaseYears' => []];
        if (!isset($this->tours[$tourId])) {
            return $empty;
        }
        // 全セットリスト登録済でないアーティストは、演奏記録を使う欄は出さない（発売年の年表だけ）
        $complete = $this->setlistsComplete();
        $patterns = $this->setlistsByTour[$tourId] ?? [];
        usort($patterns, fn ($a, $b) => [(int) ($a->row ?? 1), (int) $a->order_no] <=> [(int) ($b->row ?? 1), (int) $b->order_no]);
        $songIds = [];
        foreach ($patterns as $pattern) {
            foreach (array_merge($pattern->setlist ?? [], $pattern->encore ?? []) as $item) {
                if ($this->isSong($item)) {
                    $songIds[$this->itemSongId($item)] = true;
                }
            }
        }
        $tour = $this->tours[$tourId];
        $tourDate = substr($tour->date1, 0, 10);
        // 曲名はこのライブのセトリの表記（別表記があればそれ。パターンで違えば最初に出てきたもの）。参加記録のページと同じ
        $titles = [];
        foreach ($patterns as $pattern) {
            $titles += static::versionTitles(array_merge($pattern->setlist ?? [], $pattern->encore ?? []));
        }
        $show = ['date' => $tourDate, 'title' => $tour->title, 'url' => null, 'song_ids' => array_keys($songIds), 'titles' => $titles, 'tour_id' => $tourId];
        $summary = $this->attendanceSummary($show, []);

        $this->releaseDates ??= $this->releaseDates();
        $hasLater = (bool) array_filter($this->tours, fn ($other) => $other->date1 > $tour->date1);
        // このライブ（最終日）から今日までの年数。onlyHere・notPlayedSince は3年以上たったライブだけ
        $sinceYears = self::years(substr($tour->date2 ?? $tour->date1, 0, 10), now()->toDateString());
        $lateDebuts = $onlyHere = $notPlayedSince = [];
        foreach (array_keys($songIds) as $songId) {
            $ids = $this->sortedTours($songId);
            $row = ['song_id' => $songId] + $this->heardTitle($show, $songId);
            if (($ids[0] ?? null) === $tourId && isset($this->releaseDates[$songId]) && ($years = self::years($this->releaseDates[$songId], $tourDate)) >= 1) {
                $lateDebuts[] = $row + ['released' => $this->releaseDates[$songId], 'years' => $years];
            }
            if ($ids === [$tourId] && $sinceYears >= 3) {
                $onlyHere[] = $row;
            }
            if ($hasLater && end($ids) === $tourId && $sinceYears >= 3) {
                $notPlayedSince[] = $row + ['years' => $sinceYears];
            }
        }
        usort($lateDebuts, fn ($a, $b) => $b['years'] <=> $a['years']);
        if (!$complete) {
            $lateDebuts = $onlyHere = $notPlayedSince = [];
        }

        return ['returns' => $summary['returns'], 'debuts' => $summary['debuts'], 'lateDebuts' => $lateDebuts, 'onlyHere' => $onlyHere,
            'notPlayedSince' => $notPlayedSince, 'releaseYears' => $summary['releaseYears'], 'hikigatari' => $hikigatari = $this->doubleEncoreOnly($patterns),
            'hikigatariBoth' => $this->doubleEncoreAndNormal($patterns),
            'returnsNoDouble' => $this->returnsWithoutDoubleEncore($show, $hikigatari)];
    }

    // このライブで DOUBLE ENCORE（弾き語り）でだけ演奏した曲（福山雅治だけ。ほかは空）。[曲 id => true]。
    // $patterns：そのライブのパターン（setlist・encore を持つもの）。Analyze・Timeline の曲名の後のギターの印
    public function doubleEncoreOnly(array $patterns): array
    {
        [$double, $normal] = $this->doubleAndNormalSongs($patterns);

        return array_diff_key($double, $normal);
    }

    // このライブで DOUBLE ENCORE（弾き語り）でも通常（本編・1つ目のアンコール）でも演奏した曲（福山雅治だけ）。[曲 id => true]。
    // Analyze・Timeline の曲名の後のギターとマイク（曲の一覧の弾き語りの列と同じ印）
    public function doubleEncoreAndNormal(array $patterns): array
    {
        [$double, $normal] = $this->doubleAndNormalSongs($patterns);

        return array_intersect_key($double, $normal);
    }

    // [DOUBLE ENCORE で演奏した曲, 通常で演奏した曲]（福山雅治だけ。ほかは両方空）
    private function doubleAndNormalSongs(array $patterns): array
    {
        if ($this->userArtist || $this->artistId !== EncoreBlocks::HIKIGATARI_ARTIST_ID) {
            return [[], []];
        }
        $double = $normal = [];
        foreach ($patterns as $pattern) {
            foreach (EncoreBlocks::doubleEncore($pattern->encore ?? []) as $item) {
                if ($this->isSong($item)) {
                    $double[$this->itemSongId($item)] = true;
                }
            }
            foreach (array_merge($pattern->setlist ?? [], EncoreBlocks::withoutDoubleEncore($pattern->encore ?? [])) as $item) {
                if ($this->isSong($item)) {
                    $normal[$this->itemSongId($item)] = true;
                }
            }
        }

        return [$double, $normal];
    }

    // ライブのページの Analyze の Yet to Hear：このライブで演奏された曲のうち、まだ生で聴いていない曲（notYetHeard を、このライブの曲に絞ったもの。並びも同じ）
    public function tourNotYetHeard(int $tourId, array $heard): array
    {
        $heard = $this->splitHeard($heard);
        $songIds = $normalIds = $doubleIds = [];
        foreach ($this->setlistsByTour[$tourId] ?? [] as $pattern) {
            foreach (array_merge($pattern->setlist ?? [], $pattern->encore ?? []) as $item) {
                if ($this->isSong($item)) {
                    $songIds[$this->itemSongId($item)] = true;
                }
            }
            // DOUBLE ENCORE（弾き語り）以外で演奏した曲（福山雅治だけ）
            if (!$this->userArtist && $this->artistId === EncoreBlocks::HIKIGATARI_ARTIST_ID) {
                foreach (array_merge($pattern->setlist ?? [], EncoreBlocks::withoutDoubleEncore($pattern->encore ?? [])) as $item) {
                    if ($this->isSong($item)) {
                        $normalIds[$this->itemSongId($item)] = true;
                    }
                }
                foreach (EncoreBlocks::doubleEncore($pattern->encore ?? []) as $item) {
                    if ($this->isSong($item)) {
                        $doubleIds[$this->itemSongId($item)] = true;
                    }
                }
            }
        }
        $hikigatari = !$this->userArtist && $this->artistId === EncoreBlocks::HIKIGATARI_ARTIST_ID;

        // here_double_encore：このライブでは DOUBLE ENCORE（弾き語り）でだけ演奏した曲（福山雅治だけ。ライブのページの Yet to Hear のギターの印）
        // here_both：通常でも DOUBLE ENCORE でも演奏した曲（ギターとマイク。曲の一覧と同じ印）
        // 最後に演奏したツアーがこのライブなら、ツアー名の後の印（last_double_encore・last_both）は出さない（曲名の後の here_* と同じ印が重なるため）
        return array_values(array_map(fn ($row) => array_merge($row, ($row['last']['id'] ?? null) === $tourId ? ['last_double_encore' => false, 'last_both' => false] : [])
            + ['here_double_encore' => $hikigatari && !isset($normalIds[$row['song_id']]),
            'here_both' => $hikigatari && isset($normalIds[$row['song_id']], $doubleIds[$row['song_id']])],
            array_filter($this->notYetHeard($heard), fn ($row) => isset($songIds[$row['song_id']]))));
    }

    // Database の曲のページの Analyze（その曲について、アーティストの stats と同じ決まりで。回数はどれも演奏したライブ（ツアー）の数）。
    // overview：初演・最後の演奏・演奏した公演の数（PatternShows で数える。stats の公演数のランキングと同じ）・演奏したツアー・ライブの数（とその順位）・最後の演奏から今日まで、
    // gaps：前の演奏ライブ（の最終日）から次の演奏ライブまで1年以上あいたところ（長い順）、
    // 公演の数は、アーティストの曲の中での順位も付ける（['count', 'rank', 'of']）
    public function songStats(int $songId): array
    {
        $ids = $this->sortedTours($songId);
        if (!$ids) {
            return [];
        }
        $today = now()->toDateString();
        $endOf = fn ($tourId) => substr($this->tours[$tourId]->date2 ?? $this->tours[$tourId]->date1, 0, 10);
        $this->releaseDates ??= $this->releaseDates();
        $released = $this->releaseDates[$songId] ?? $this->releaseDates[SeparateTitles::baseOf($songId)] ?? null;

        // 演奏したツアー・ライブの数の順位（演奏したことのある曲の中で）
        $tourCounts = array_map('count', $this->toursBySong);
        $last = end($ids);
        $overview = [
            'released' => $released,
            'first' => $this->tourInfo($ids[0]),
            'last' => $this->tourInfo($last),
            'count' => count($ids),
            'count_rank' => ['rank' => 1 + count(array_filter($tourCounts, fn ($count) => $count > count($ids))), 'of' => count($tourCounts)],
            'shows' => null,
            'since_years' => $endOf($last) < $today ? self::years($endOf($last), $today) : 0,
        ];

        $gaps = [];
        for ($i = 1; $i < count($ids); $i++) {
            $years = self::years($endOf($ids[$i - 1]), substr($this->tours[$ids[$i]]->date1, 0, 10));
            if ($years >= 1) {
                $gaps[] = ['years' => $years, 'from' => $this->tourInfo($ids[$i - 1]), 'to' => $this->tourInfo($ids[$i])];
            }
        }
        usort($gaps, fn ($a, $b) => $b['years'] <=> $a['years']);

        // 演奏した公演の数。順位を出すため、アーティストの曲の全部について数える：演奏したパターンの公演を合わせる
        // （日替わりの候補も、パターンの公演の全部で演奏したことにする。PatternShows と同じ）
        $patternShows = $this->patternShowsCache ??= PatternShows::of(array_merge([], ...array_values($this->setlistsByTour)), $this->userArtist);
        $showsBySong = [];
        foreach ($this->setlistsByTour as $setlists) {
            foreach ($setlists as $setlist) {
                foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $item) {
                    if ($this->isSong($item)) {
                        foreach ($patternShows[$setlist->id] ?? ['pattern-' . $setlist->id] as $unit) {
                            $showsBySong[$this->itemSongId($item)][$unit] = true;
                        }
                    }
                }
            }
        }
        // [回数, 順位（同じ回数は同じ順位）, 曲数（1回以上の曲）]
        $ranked = function (array $counts) use ($songId) {
            $mine = $counts[$songId] ?? 0;
            return ['count' => $mine, 'rank' => 1 + count(array_filter($counts, fn ($c) => $c > $mine)), 'of' => count($counts)];
        };
        $overview['shows'] = $ranked(array_map('count', $showsBySong));

        return ['overview' => $overview, 'gaps' => $gaps];
    }

    // 曲のページの Analyze の、その人が聴いた記録（$heard はその人のそのアーティストの参加記録）。
    // count：聴いた公演の数、first / last：初めて・最後に聴いた公演、since_years：最後に聴いてから今日まで、
    // gaps：前に聴いた公演から次に聴いた公演まで1年以上あいたところ（長い順。stats の Welcome Back と同じ1年以上）。聴いていなければ null
    // 聴いた回数の、アーティストの曲の中での順位（聴いたことのある曲の中で。今日までの公演、1公演に何回出てきても1回）。$heard は songListens と同じ
    public static function listenRank(int $songId, array $heard): ?array
    {
        $today = now()->toDateString();
        $counts = [];
        foreach ($heard as $show) {
            if ($show['date'] > $today) {
                continue;
            }
            foreach (array_unique($show['song_ids']) as $id) {
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            }
        }
        if (!isset($counts[$songId])) {
            return null;
        }
        $mine = $counts[$songId];

        return ['rank' => 1 + count(array_filter($counts, fn ($count) => $count > $mine)), 'of' => count($counts)];
    }

    public static function songListens(int $songId, array $heard): ?array
    {
        $today = now()->toDateString();
        $shows = array_values(array_filter($heard, fn ($show) => $show['date'] <= $today && in_array($songId, $show['song_ids'], true)));
        if (!$shows) {
            return null;
        }
        usort($shows, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $info = fn ($show) => ['date' => $show['date'], 'title' => $show['title'] ?? '', 'url' => $show['url'] ?? null];
        $last = end($shows);

        $gaps = [];
        for ($i = 1; $i < count($shows); $i++) {
            $years = self::years($shows[$i - 1]['date'], $shows[$i]['date']);
            if ($years >= 1) {
                $gaps[] = ['years' => $years, 'from' => $info($shows[$i - 1]), 'to' => $info($shows[$i])];
            }
        }
        usort($gaps, fn ($a, $b) => $b['years'] <=> $a['years']);

        return ['count' => count($shows), 'first' => $info($shows[0]), 'last' => $info($last), 'since_years' => self::years($last['date'], $today), 'gaps' => $gaps];
    }

    // 参加記録のページの、その公演の stats のうち、その人の参加記録だけで決まるもの（Database に曲が無いアーティストでも出せる）。
    // $show はその公演（$heard の1件と同じ形）、$heard はその人のそのアーティストの参加記録の全部、$songTitles は [曲の id => 曲名]（ここに無い曲は数えない）。
    // $isNew（任意）：[曲の id, 公演日] => 新曲か（「新曲を除く」用。渡さなければ新曲の印を付けない）。
    // firstHeard：その人がこの公演で初めて生で聴いた曲（前の参加記録に無い曲）。セトリの順
    // welcomeBack：その人が前に聴いたことのある曲（あいた期間は問わない。1年未満でも出す）。あいた年数の長い順
    public static function personalListens(array $show, array $heard, array $songTitles, ?callable $isNew = null): array
    {
        $before = array_filter($heard, fn ($other) => $other['date'] < $show['date']);
        $firstHeard = $welcomeBack = [];
        foreach (array_unique($show['song_ids']) as $songId) {
            if (!isset($songTitles[$songId])) {
                continue;
            }
            $title = self::showSongTitle($show, $songId, $songTitles[$songId]);
            $lastHeard = null;
            foreach ($before as $other) {
                if (in_array($songId, $other['song_ids'], true) && ($lastHeard === null || $other['date'] > $lastHeard['date'])) {
                    $lastHeard = $other;
                }
            }
            if ($lastHeard === null) {
                // 新曲（そのライブの1年前以降に発売された曲と、発売前だった曲）かどうか。「新曲を除く」で使う（Recent First Listens と同じ）
                $firstHeard[] = ['song_id' => $songId] + $title + ['new' => $isNew ? $isNew($songId, $show['date']) : false];
            } else {
                // 1年以上だけ（stats のページの Welcome Back と同じ。11-29 に1年未満も出したが、11-30 ユーザーが1年に戻した）
                $years = self::years($lastHeard['date'], $show['date']);
                if ($years < 1) {
                    continue;
                }
                // 1年未満は月数（暦の月）、1ヶ月未満は日数で出す（「0.0年」にならないよう）。並びは日数で
                $days = (int) round((strtotime($show['date']) - strtotime($lastHeard['date'])) / 86400);
                $months = (int) \Illuminate\Support\Carbon::parse($lastHeard['date'])->diffInMonths(\Illuminate\Support\Carbon::parse($show['date']));
                $welcomeBack[] = ['song_id' => $songId] + $title + ['years' => $years, 'months' => $months, 'days' => $days, 'from' => ['date' => $lastHeard['date'], 'title' => $lastHeard['title'] ?? '', 'url' => $lastHeard['url'] ?? null],
                    'to' => ['date' => $show['date'], 'title' => $show['title'] ?? '', 'url' => $show['url'] ?? null]];
            }
        }
        usort($welcomeBack, fn ($a, $b) => $b['days'] <=> $a['days']);

        // mostListened：この公演で聴いた曲を、この公演までに聴いた回数（この公演を含む。1公演で2回聴いても1回）の多い順。同じ回数ならセトリの順
        $mostListened = [];
        foreach (array_values(array_unique($show['song_ids'])) as $position => $songId) {
            if (!isset($songTitles[$songId])) {
                continue;
            }
            $count = count(array_filter($heard, fn ($other) => $other['date'] <= $show['date'] && in_array($songId, $other['song_ids'], true)));
            $mostListened[] = ['song_id' => $songId] + self::showSongTitle($show, $songId, $songTitles[$songId]) + ['count' => max(1, $count), 'position' => $position];
        }
        usort($mostListened, fn ($a, $b) => [$b['count'], $a['position']] <=> [$a['count'], $b['position']]);

        // notListenedSince：この公演で聴いた曲のうち、そのあと参加した公演では聴いていない曲（Not Played Since の自分の版）。
        // この公演のあとに参加した公演があり、この公演から今日まで3年以上のときだけ。年数はどの曲も同じ。並びはセトリの順
        $notListenedSince = [];
        $after = array_filter($heard, fn ($other) => $other['date'] > $show['date']);
        $sinceYears = self::years($show['date'], now()->toDateString());
        if ($after && $sinceYears >= 3) {
            foreach (array_unique($show['song_ids']) as $songId) {
                if (!isset($songTitles[$songId]) || array_filter($after, fn ($other) => in_array($songId, $other['song_ids'], true))) {
                    continue;
                }
                $notListenedSince[] = ['song_id' => $songId] + self::showSongTitle($show, $songId, $songTitles[$songId]) + ['years' => $sinceYears];
            }
        }

        return compact('firstHeard', 'welcomeBack', 'mostListened', 'notListenedSince');
    }

    // 参加記録のページの、その公演の stats（セトリの下）。$show はその公演（$heard の1件と同じ形。tour_id も付ける）、$heard はその人のそのアーティストの参加記録の全部。
    // firstHeard・welcomeBack・notListenedSince：personalListens
    // returns：アーティストが前に演奏したツアー（この公演より前に終わったもの）から1年以上あいて演奏した曲（revivals と同じ決まり）。あいた年数の長い順
    // debuts：このツアーで初めて演奏された曲（このツアーより前のツアーで演奏していない曲）。セトリの順
    // returns・debuts は全セットリスト登録済のアーティストで、その公演のツアーのセトリが Database にあるときだけ（tourStats の lateDebuts などは登録済のときだけ）
    public function attendanceSummary(array $show, array $heard): array
    {
        $heard = $this->splitHeard($heard);
        $show = $this->splitShow($show);
        ['firstHeard' => $firstHeard, 'welcomeBack' => $welcomeBack, 'mostListened' => $mostListened, 'notListenedSince' => $notListenedSince] = static::personalListens($show, $heard, $this->songs, fn ($songId, $date) => $this->isNewSong($songId, $date));
        $returns = $debuts = [];
        foreach (array_unique($show['song_ids']) as $songId) {
            if (!isset($this->songs[$songId])) {
                continue;
            }
            $title = $this->heardTitle($show, $songId);

            $ids = $this->sortedTours($songId);
            $prev = null;
            foreach ($ids as $tourId) {
                $tour = $this->tours[$tourId];
                if ($tourId !== ($show['tour_id'] ?? null) && substr($tour->date2 ?? $tour->date1, 0, 10) < $show['date']) {
                    $prev = $tourId;
                }
            }
            if ($prev !== null) {
                $prevTour = $this->tours[$prev];
                $years = self::years(substr($prevTour->date2 ?? $prevTour->date1, 0, 10), $show['date']);
                if ($years >= 1) {
                    $returns[] = ['song_id' => $songId] + $title + ['years' => $years, 'previous' => $this->tourInfo($prev), 'date' => $show['date'], 'show' => $show['title'] ?? '', 'show_url' => $show['url'] ?? null] + $this->previousHikigatari($prev, $songId);
                }
            }
            if (($ids[0] ?? null) === ($show['tour_id'] ?? null)) {
                $debuts[] = ['song_id' => $songId] + $title;
            }
        }
        usort($returns, fn ($a, $b) => $b['years'] <=> $a['years']);
        // 久しぶりに演奏された曲・初演は、全セットリスト登録済のアーティストで、その公演のツアーのセトリが Database にあるときだけ
        // （演奏記録が抜けていると、初演でない曲が初演になる。ツアーが無いと、どのセトリにも無い曲が全部初演になる）
        if (!$this->setlistsComplete() || empty($this->setlistsByTour[$show['tour_id'] ?? 0])) {
            $returns = $debuts = [];
        }
        $releaseYears = $this->releaseYears($show);

        return compact('mostListened', 'firstHeard', 'welcomeBack', 'notListenedSince', 'returns', 'debuts', 'releaseYears');
    }

    // その公演で演奏した曲を、発売年（シングル・アルバムでいちばん早く出た日の年）ごとに、新しい年から（参加記録のページの Analyze の下の年表）。
    // まだ発売されていない曲（シングル・アルバムに入っていない曲）は 'Unreleased' としていちばん上に。年の中はセトリの順。
    // single：シングルの表題曲か（Timeline で太字にする）
    private function releaseYears(array $show): array
    {
        $this->releaseDates ??= $this->releaseDates();
        $this->singleIdsCache ??= $this->singleSongIds();
        $years = [];
        foreach (array_unique($show['song_ids']) as $songId) {
            if (!isset($this->songs[$songId])) {
                continue;
            }
            $date = $this->releaseDates[$songId] ?? null;
            $years[$date ? substr($date, 0, 4) : 'Unreleased'][] = ['song_id' => $songId, 'single' => isset($this->singleIdsCache[$songId])] + $this->heardTitle($show, $songId);
        }
        uksort($years, fn ($a, $b) => $a === 'Unreleased' ? -1 : ($b === 'Unreleased' ? 1 : strcmp($b, $a)));

        return $years;
    }

    // 自分が聴いた「久しぶり」：参加した公演で聴いた曲が、その前のツアーから何年ぶりの演奏だったか（長い順）
    public function heardRevivals(array $heard): array
    {
        $heard = $this->splitHeard($heard);
        $rows = [];
        foreach ($heard as $show) {
            foreach (array_unique($show['song_ids']) as $songId) {
                if (!isset($this->songs[$songId])) {
                    continue;
                }
                // 参加した公演より前に終わったツアーのうち、いちばん最近のもの（始まりの順に並べて、条件に合う最後のもの。後ろから探して最初に合ったもの）
                $prev = null;
                foreach (array_reverse($this->sortedTours($songId)) as $tourId) {
                    if ($this->tourEndDate($tourId) < $show['date']) {
                        $prev = $tourId;
                        break;
                    }
                }
                if ($prev === null) {
                    continue;
                }
                $prevTour = $this->tours[$prev];
                $years = self::years(substr($prevTour->date2 ?? $prevTour->date1, 0, 10), $show['date']);
                // 1年以上空いたものだけ出す（Welcome Back などと同じ）
                if ($years >= 1 && (!isset($rows[$songId]) || $years > $rows[$songId]['years'])) {
                    $rows[$songId] = ['song_id' => $songId] + $this->heardTitle($show, $songId) + ['years' => $years, 'date' => $show['date'], 'show' => $show['title'] ?? '', 'show_url' => $show['url'] ?? null, 'show_mark' => $show['marks'][$songId] ?? null, 'previous' => $this->tourInfoFor($prev, $songId)];
                }
            }
        }
        usort($rows, fn ($a, $b) => $b['years'] <=> $a['years']);

        return array_slice(array_values($rows), 0, self::LIST_SIZE);
    }

    // 自分が聴いた中で久しぶりに聴いた曲：自分の参加記録の中で、前に聴いてから次に聴くまでがいちばん空いた曲（長い順）
    public function welcomeBack(array $heard): array
    {
        $heard = $this->splitHeard($heard);
        usort($heard, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $last = [];
        $rows = [];
        foreach ($heard as $show) {
            foreach (array_unique($show['song_ids']) as $songId) {
                if (!isset($this->songs[$songId])) {
                    continue;
                }
                if (isset($last[$songId]) && $last[$songId]['date'] < $show['date']) {
                    $years = self::years($last[$songId]['date'], $show['date']);
                    if ($years >= 1 && (!isset($rows[$songId]) || $years > $rows[$songId]['years'])) {
                        $rows[$songId] = ['song_id' => $songId] + $this->heardTitle($show, $songId) + ['years' => $years,
                            'from' => $last[$songId],
                            'to' => ['date' => $show['date'], 'title' => $show['title'] ?? '', 'url' => $show['url'] ?? null, 'mark' => $show['marks'][$songId] ?? null]];
                    }
                }
                $last[$songId] = ['date' => $show['date'], 'title' => $show['title'] ?? '', 'url' => $show['url'] ?? null, 'mark' => $show['marks'][$songId] ?? null];
            }
        }
        usort($rows, fn ($a, $b) => $b['years'] <=> $a['years']);

        return array_slice(array_values($rows), 0, self::LIST_SIZE);
    }

    // 自分が聴いた曲で、最後に聴いてからいちばん長い間聴いていない曲（Long Time No Play の自分の版）：最後に聴いた日から今日までが長い順
    public function personalDormant(array $heard, int $limit = 50): array
    {
        $heard = $this->splitHeard($heard);
        $today = now()->toDateString();
        $last = [];
        foreach ($heard as $show) {
            if ($show['date'] > $today) {
                continue;
            }
            foreach (array_unique($show['song_ids']) as $songId) {
                if (isset($this->songs[$songId]) && (!isset($last[$songId]) || $last[$songId]['date'] < $show['date'])) {
                    $last[$songId] = ['date' => $show['date'], 'title' => $show['title'] ?? '', 'url' => $show['url'] ?? null, 'song' => $this->heardTitle($show, $songId), 'mark' => $show['marks'][$songId] ?? null];
                }
            }
        }
        $rows = [];
        foreach ($last as $songId => $show) {
            $years = self::years($show['date'], $today);
            // 1年以上聴いていない曲だけ出す
            if ($years < 1) {
                continue;
            }
            $rows[] = ['song_id' => $songId] + $show['song'] + ['last' => $show, 'years' => $years];
        }
        usort($rows, fn ($a, $b) => $b['years'] <=> $a['years']);

        return array_slice($rows, 0, $limit);
    }

    // completedBy の絞り込みの組（公演によらないので、同じアーティストで何公演も計算するときは1回だけ作る）
    private array $completeGroups = [];

    private function buildCompleteGroups(?int $userId): array
    {
        // 絞り込みの値 => [タイトル, 曲 ID]（曲はこのアーティストの曲だけ数える）
        $groups = ['single' => ['Singles', array_keys($this->singleSongIds())]];
        $albumModel = $this->discModels()[1];
        // まとめて計算するとき（BatchMemo::run の中）は、全アーティストのアルバムを1回だけ読んで分けて使う（並びは同じ）
        $albums = BatchMemo::active()
            ? (BatchMemo::remember('topicsAlbums:' . $albumModel, fn () => $albumModel::query()->orderBy('date')->orderBy('id')->get([$this->artistColumn(), 'id', 'title', 'tracklist'])->groupBy($this->artistColumn())->all())[$this->artistId] ?? [])
            : $albumModel::where($this->artistColumn(), $this->artistId)->orderBy('date')->orderBy('id')->get(['id', 'title', 'tracklist']);
        foreach ($albums as $album) {
            $groups['album-' . $album->id] = [$album->title, array_map(fn ($track) => $this->trackSongId($track), array_filter($album->tracklist ?? [], fn ($track) => is_numeric($track['id'] ?? null)))];
        }
        if ($userId) {
            $artistRef = ($this->userArtist ? 'user-' : 'official-') . $this->artistId;
            if (BatchMemo::active()) {
                // まとめて計算するときは、その人の色と印を1回だけ読んで、アーティストごとに分けて使う
                $labels = BatchMemo::remember('topicsStampColors:' . $userId, fn () => \App\Models\StampColor::where('external_user_id', $userId)->pluck('label', 'id'));
                $marks = collect(BatchMemo::remember('topicsStampMarks:' . $userId, fn () => \App\Models\StampMark::where('external_user_id', $userId)
                    ->whereNotNull('stamp_color_id')->get(['artist_ref', 'song_id', 'stamp_color_id'])->groupBy('artist_ref')->all())[$artistRef] ?? []);
            } else {
                $labels = \App\Models\StampColor::where('external_user_id', $userId)->pluck('label', 'id');
                $marks = \App\Models\StampMark::where('external_user_id', $userId)->where('artist_ref', $artistRef)
                    ->whereNotNull('stamp_color_id')->get(['song_id', 'stamp_color_id']);
            }
            foreach ($marks->groupBy('stamp_color_id') as $colorId => $rows) {
                if (isset($labels[$colorId])) {
                    $groups['color:' . $colorId] = [$labels[$colorId], $rows->pluck('song_id')->map(fn ($id) => (int) $id)->all()];
                }
            }
        }
        $groups['all'] = ['スタンプ帳', array_keys($this->songs)];
        foreach ($groups as $filter => [$title, $ids]) {
            $groups[$filter] = [$title, array_values(array_unique(array_filter($ids, fn ($id) => isset($this->songs[$id]))))];
        }

        return $groups;
    }

    // その公演で、全部の曲を生で聴き終えたもの（マイページのお知らせ「Complete」。MyPageNotices）。
    // スタンプ帳の絞り込みで選べるもの全部：シングル（表題曲）・アルバム（ベスト盤・企画盤・ミニアルバムも）・Themes（$userId の人が付けた色）・そのアーティストの全曲。
    // この公演より前の参加記録ではそろっていなくて、この公演まで（同じ日を含む）でそろったもの。
    // ['single' => 'Singles', 'album-ID' => 'アルバム名', 'color:ID' => 'Themes のタイトル', 'all' => 'スタンプ帳'] の形（キーはスタンプ帳の絞り込みの値）
    public function completedBy(array $show, array $heard, ?int $userId = null): array
    {
        $heard = $this->splitHeard($heard);
        $show = $this->splitShow($show);
        $groups = $this->completeGroups[$userId ?? 0] ??= $this->buildCompleteGroups($userId);

        $completeIn = function (array $list) use ($groups) {
            $heardIds = [];
            foreach ($list as $other) {
                foreach ($other['song_ids'] as $songId) {
                    $heardIds[$songId] = true;
                }
            }
            $done = [];
            foreach ($groups as $filter => [$title, $ids]) {
                if ($ids && !array_filter($ids, fn ($id) => !isset($heardIds[$id]))) {
                    $done[$filter] = $title;
                }
            }

            return $done;
        };
        $before = array_values(array_filter($heard, fn ($other) => $other['date'] < $show['date']));
        $upTo = array_values(array_filter($heard, fn ($other) => $other['date'] <= $show['date']));

        return array_diff_key($completeIn($upTo), $completeIn($before));
    }

    // Album Progress：アルバムごとに、収録曲のうち生で聴いた曲の数。聴いた割合の高い順（同じなら聴いた曲が多い順、発売の古い順）。
    // シングル（表題曲）は別枠（'singles'）。ベスト盤・企画盤・ミニアルバム（best / special / mini）は入れない。収録曲はこのアーティストの曲だけ数える。
    // filter はスタンプ帳の絞り込みの値（?filter=。single / album-ID）。'albums_before' は、発売から1年以内にライブに行っていないアルバムだけ（チェックボックスで切り替える）
    public function albumProgress(array $heard): array
    {
        $heard = $this->splitHeard($heard);
        $heardIds = [];
        foreach ($heard as $show) {
            foreach ($show['song_ids'] as $songId) {
                $heardIds[$songId] = true;
            }
        }
        $row = function (string $title, ?string $date, string $filter, array $songIds) use ($heardIds) {
            $songIds = array_values(array_filter(array_unique($songIds), fn ($id) => isset($this->songs[$id])));
            $heard = count(array_filter($songIds, fn ($id) => isset($heardIds[$id])));
            return ['title' => $title, 'date' => $date, 'filter' => $filter, 'total' => count($songIds), 'heard' => $heard,
                'percent' => $songIds ? (int) round($heard / count($songIds) * 100) : 0];
        };
        $singles = $row('Singles', null, 'single', array_keys($this->singleSongIds()));
        $rows = [];
        $albumModel = $this->discModels()[1];
        foreach ($albumModel::where($this->artistColumn(), $this->artistId)->orderBy('date')->orderBy('id')->get() as $album) {
            if ($album->best || $album->special || $album->mini) {
                continue;
            }
            $ids = array_map(fn ($track) => $this->trackSongId($track), array_filter($album->tracklist ?? [], fn ($track) => is_numeric($track['id'] ?? null)));
            $album = $row($album->title, $album->date ? substr((string) $album->date, 0, 10) : null, 'album-' . $album->id, $ids);
            if ($album['total']) {
                $rows[] = $album;
            }
        }
        // 同じ割合・同じ曲数なら発売の古い順（usort は元の順を保たないので、元の位置も比べる）
        $order = array_flip(array_column($rows, 'filter'));
        usort($rows, fn ($a, $b) => [$b['percent'], $b['heard'], $order[$a['filter']]] <=> [$a['percent'], $a['heard'], $order[$b['filter']]]);

        // 発売から1年以内に、このアーティストのライブ（フェスも）に1回も行っていないアルバムだけ（行っていれば、そのアルバムのツアーに行ったことが多いので入れない。
        // 「新曲」の決まり（ライブの1年前以降に発売された曲）と同じ1年）。発売から1年たっていないアルバムは、これからツアーがあるかもしれないので入れない
        $dates = array_column($heard, 'date');
        $today = now()->toDateString();
        $before = array_values(array_filter($rows, function ($r) use ($dates, $today) {
            if (!$r['date']) {
                return false;
            }
            $until = date('Y-m-d', strtotime($r['date'] . ' +1 year'));
            if ($until > $today) {
                return false;
            }
            foreach ($dates as $date) {
                if ($date >= $r['date'] && $date < $until) {
                    return false;
                }
            }
            return true;
        }));

        return ['singles' => $singles['total'] ? $singles : null, 'albums' => $rows, 'albums_before' => $before];
    }

    // Yet to Hear：ライブで演奏されたことがあるのに、参加記録ではまだ聴いていない曲。
    // 演奏されたツアーの数が多い順（同じなら最後に演奏されたのが新しい順）。全曲。
    // $excludeDoubleEncore = true（福山雅治）のときは、DOUBLE ENCORE（弾き語り）だけで演奏したツアーを数えない（聴いたかどうかは $heard のまま）。
    // false のときは、最後の演奏が DOUBLE ENCORE だけだった曲に印（last_double_encore）を付ける（福山雅治だけ）
    // $excludeEvents：種類が「イベント」（type 2）のライブを数えない（イベントでだけ演奏した曲は出さない）
    public function notYetHeard(array $heard, bool $excludeDoubleEncore = false, bool $excludeEvents = false): array
    {
        $heard = $this->splitHeard($heard);
        $heardIds = [];
        foreach ($heard as $show) {
            foreach ($show['song_ids'] as $songId) {
                $heardIds[$songId] = true;
            }
        }
        // DOUBLE ENCORE 以外で演奏したツアー・DOUBLE ENCORE で演奏したツアー（[曲ID => [ツアーID => true]]。福山雅治だけ）
        $normalTours = $doubleTours = [];
        if (!$this->userArtist && $this->artistId === EncoreBlocks::HIKIGATARI_ARTIST_ID) {
            foreach ($this->setlistsByTour as $tourId => $setlists) {
                foreach ($setlists as $setlist) {
                    foreach (array_merge($setlist->setlist ?? [], EncoreBlocks::withoutDoubleEncore($setlist->encore ?? [])) as $item) {
                        if ($this->isSong($item)) {
                            $normalTours[$this->itemSongId($item)][$tourId] = true;
                        }
                    }
                    foreach (EncoreBlocks::doubleEncore($setlist->encore ?? []) as $item) {
                        if ($this->isSong($item)) {
                            $doubleTours[$this->itemSongId($item)][$tourId] = true;
                        }
                    }
                }
            }
        }
        $rows = [];
        foreach (array_keys($this->toursBySong) as $songId) {
            if (isset($heardIds[$songId]) || !isset($this->songs[$songId])) {
                continue;
            }
            $ids = $this->sortedTours($songId);
            if ($excludeEvents) {
                $ids = array_values(array_filter($ids, fn ($id) => (int) $this->tours[$id]->type !== 2));
                if (!$ids) {
                    continue;
                }
            }
            if ($excludeDoubleEncore && $normalTours) {
                $ids = array_values(array_filter($ids, fn ($id) => isset($normalTours[$songId][$id])));
                if (!$ids) {
                    continue;
                }
            }
            $last = end($ids);
            $rows[] = ['song_id' => $songId, 'title' => $this->songs[$songId], 'count' => count($ids), 'last' => $this->tourInfo($last),
                'last_double_encore' => !$excludeDoubleEncore && $normalTours && !isset($normalTours[$songId][$last]),
                // 最後のツアーで通常でも DOUBLE ENCORE でも演奏した（ライブのページの Yet to Hear のツアー名の後のギターとマイク）
                'last_both' => !$excludeDoubleEncore && isset($normalTours[$songId][$last], $doubleTours[$songId][$last])];
        }
        usort($rows, fn ($a, $b) => [$b['count'], $b['last']['date']] <=> [$a['count'], $a['last']['date']]);

        return $rows;
    }

    // 最近初めて聴いた曲：初めて生で聴いた曲を、新しい順に。新曲（そのライブの1年前以降に発売された曲と、発売前だった曲）は、
    // 聴けて当たり前なので除く
    public function recentFirstListens(array $heard, bool $excludeNew = true): array
    {
        $heard = $this->splitHeard($heard);
        usort($heard, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $first = [];
        foreach ($heard as $show) {
            foreach ($show['song_ids'] as $songId) {
                if (isset($this->songs[$songId]) && !isset($first[$songId])) {
                    $first[$songId] = ['song_id' => $songId] + $this->heardTitle($show, $songId) + ['date' => $show['date'], 'show' => $show['title'] ?? '', 'show_url' => $show['url'] ?? null,
                        'show_mark' => $show['marks'][$songId] ?? null, 'new' => $this->isNewSong($songId, $show['date'])];
                }
            }
        }
        if ($excludeNew) {
            $first = array_filter($first, fn ($row) => !$row['new']);
        }
        $rows = array_values($first);
        usort($rows, fn ($a, $b) => strcmp($b['date'], $a['date']));

        return array_slice($rows, 0, self::LIST_SIZE);
    }

    // そのライブの時点で新曲かどうか：ライブの1年前以降に発売された曲と、まだ発売されていなかった曲。
    // 発売日（シングル・アルバムで最初に出た日）で判定し、発売されていない曲は初めて演奏された日で判定する
    public function isNewSong(int $songId, string $date): bool
    {
        // Yuki's Setlists の曲で数えるアーティストは、発売日も演奏したツアーも分からないので、新曲として扱わない
        if ($this->setlistSongsOnly) {
            return false;
        }
        $this->releaseDates ??= $this->releaseDates();
        // マイページで作ったアーティストは登録されたツアーが少なく、「初めて演奏された日」が当てにならないので、
        // 発売日（登録したシングル・アルバム）が分からない曲は新曲として扱わない
        if ($this->userArtist && !isset($this->releaseDates[$songId])) {
            return false;
        }
        $tours = $this->sortedTours($songId);
        $debut = $this->releaseDates[$songId] ?? ($tours ? substr($this->tours[$tours[0]]->date1, 0, 10) : $date);

        return $debut >= date('Y-m-d', strtotime($date . ' -1 year'));
    }

    private ?array $releaseDates = null;
    private ?array $patternShowsCache = null;

    // 曲 id => 発売日（シリーズの Stats の Late Live Debuts で使う。LiveSeries::dbStats）
    public function songReleaseDates(): array
    {
        return $this->releaseDates ??= $this->releaseDates();
    }

    // 曲ごとの発売日：シングル・アルバム（ベスト盤を含む）の収録曲のうち、いちばん早く出た日
    private function releaseDates(): array
    {
        $dates = [];
        foreach ($this->discModels() as $model) {
            // まとめて計算するとき（BatchMemo::run の中）は、全アーティストの盤を1回だけ読んで、アーティストごとに分けて使う（いちばん早い日を取るので順は関係ない）
            $discs = \App\Support\BatchMemo::active()
                ? (\App\Support\BatchMemo::remember('discsWithDate:' . $model, fn () => $model::whereNotNull('date')->get([$this->artistColumn(), 'date', 'tracklist'])->groupBy($this->artistColumn())->all())[$this->artistId] ?? [])
                : $model::where($this->artistColumn(), $this->artistId)->whereNotNull('date')->get(['date', 'tracklist']);
            foreach ($discs as $disc) {
                $date = substr((string) $disc->date, 0, 10);
                foreach ($disc->tracklist ?? [] as $track) {
                    if (is_numeric($track['id'] ?? null)) {
                        // 別曲として扱う表記で収録された盤（例外の欄がその表記）は、その表記の仮の曲の発売日にする
                        $id = $this->splitTitles ? SeparateTitles::idFor((int) $track['id'], $track['exception'] ?? null) : (int) $track['id'];
                        $dates[$id] = isset($dates[$id]) ? min($dates[$id], $date) : $date;
                    }
                }
            }
        }
        // その表記で収録された盤が無ければ、元の曲の発売日
        foreach (array_keys($this->songs) as $id) {
            if ($id < 0 && !isset($dates[$id]) && isset($dates[SeparateTitles::baseOf($id)])) {
                $dates[$id] = $dates[SeparateTitles::baseOf($id)];
            }
        }

        return $dates;
    }

    // 初めて聴いた曲の年表：年ごとに、その年に初めて生で聴いた曲（新しい年から）。
    // new: そのライブの時点で新曲かどうか（「新曲を除く」用）
    public function firstHeardTimeline(array $heard): array
    {
        $heard = $this->splitHeard($heard);
        usort($heard, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $seen = [];
        $timeline = [];
        foreach ($heard as $show) {
            foreach ($show['song_ids'] as $songId) {
                if (isset($this->songs[$songId]) && !isset($seen[$songId])) {
                    $seen[$songId] = true;
                    $timeline[substr($show['date'], 0, 4)][] = ['song_id' => $songId] + $this->heardTitle($show, $songId) + ['new' => $this->isNewSong($songId, $show['date'])];
                }
            }
        }
        krsort($timeline);

        return $timeline;
    }

    // Playback：このアーティストのライブの全期間の振り返り（個人のアーティストの Stats の Data タブから。画面は playback.show）。
    // $heard は参加した公演の一覧（heardRevivals などと同じ形）。曲は Database の曲名で数える（1公演で何度聴いても1回）
    // $shows：公演数・始まり・最後に行ったライブに数える公演（[date, title] の一覧）。Stats の参加公演数と同じく、組になっているアーティストのライブは入れない
    // （曲は $heard のとおり、組のアーティストのライブで聴いた曲も数える）。null なら $heard の公演
    // $otherHeard：組になっているアーティストのライブで聴いた記録（heard と同じ形）。初めて聴いた曲は、そこで先に聴いていた曲を入れない
    // 公式にもマイページにも曲がないアーティスト（Playback）：Yuki's Setlists の曲（ID => 曲名）で数える。全曲数・まだ聴いていない曲は分からないので出さない
    public function useSetlistSongs(array $titles): static
    {
        $this->songs = $titles;
        $this->setlistSongsOnly = true;

        return $this;
    }

    public function playback(array $heard, ?array $shows = null, array $otherHeard = []): array
    {
        // 曲は、組になっているアーティスト（ソロプロジェクトと、そのグループ）の曲も数える（桜井和寿の Playback で Mr.Children の曲も出す）。
        // 全曲のうちの割合と、まだ聴いていない曲は、自分の曲だけ
        $ownSongs = $this->songs;
        $catalog = $this->setlistSongsOnly ? 0 : count(array_filter(array_keys($ownSongs), fn ($id) => $id > 0));
        if ($this->setlistSongsOnly) {
            $notYetHeard = [];
        } elseif ($this->userArtist || !$this->ownTourIds) {
            // 公式の Database がないアーティスト（マイページのデータで数える）と、Database にライブ（ツアー）が1つも登録されていないアーティストは、
            // 演奏された曲が分からない（登録された公演の分しか分からない）ので、全曲のうちまだ聴いていない曲
            $heardIds = array_flip(array_map('intval', array_merge([], ...array_map(fn ($show) => $show['song_ids'], $heard))));
            $notYetHeard = [];
            foreach ($ownSongs as $songId => $title) {
                if ($songId > 0 && !isset($heardIds[$songId])) {
                    $notYetHeard[] = ['title' => $title, 'count' => 0];
                }
            }
        } else {
            $notYetHeard = array_map(fn ($row) => ['title' => $row['title'], 'count' => $row['count']],
                $this->notYetHeard($heard, !$this->userArtist && $this->artistId === EncoreBlocks::HIKIGATARI_ARTIST_ID, true));
        }
        $ownToursBySong = $this->toursBySong;
        $ownSortedTours = $this->sortedToursCache;
        if (!$this->userArtist && !$this->setlistSongsOnly) {
            $pairIds = array_values(array_diff(\App\Models\Artist::songArtistIds($this->artistId), [$this->artistId]));
            if ($pairIds) {
                $this->songs += DbSong::whereIn('artist_id', $pairIds)->pluck('title', 'id')->all();
                // 組のアーティストの曲の演奏したツアー（新曲かどうか・前のツアーを決めるため。読んであるライブは組のアーティストの分も入っている）
                foreach ($this->setlistsByTour as $tourId => $setlists) {
                    foreach ($setlists as $setlist) {
                        foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $item) {
                            if ($this->isSong($item) && !isset($ownSongs[(int) $item['song']])) {
                                $this->toursBySong[$this->itemSongId($item)][$tourId] = true;
                            }
                        }
                    }
                }
                $this->sortedToursCache = [];
            }
        }
        try {
            return $this->playbackRows($heard, $shows, $ownSongs, $catalog, $notYetHeard, $otherHeard);
        } finally {
            $this->songs = $ownSongs;
            $this->toursBySong = $ownToursBySong;
            $this->sortedToursCache = $ownSortedTours;
        }
    }

    private function playbackRows(array $heard, ?array $shows, array $ownSongs, int $catalog, array $notYetHeard, array $otherHeard): array
    {
        $heard = $this->splitHeard($heard);
        usort($heard, fn ($a, $b) => strcmp($a['date'], $b['date']));
        // 組のアーティストのライブで、それぞれの曲を初めて聴いた日
        $otherFirst = [];
        foreach ($this->splitHeard($otherHeard) as $show) {
            foreach ($show['song_ids'] as $songId) {
                $date = substr($show['date'], 0, 10);
                if (!isset($otherFirst[(int) $songId]) || $date < $otherFirst[(int) $songId]) {
                    $otherFirst[(int) $songId] = $date;
                }
            }
        }
        $shows = array_map(fn ($show) => ['date' => substr((string) $show['date'], 0, 10), 'title' => $show['title']], $shows ?? $heard);
        // 初めて聴いた曲に数える公演（$shows の公演。組のアーティストのライブは入れない）
        $ownShowKeys = array_flip(array_map(fn ($show) => $show['date'] . '|' . $show['title'], $shows));
        usort($shows, fn ($a, $b) => strcmp($a['date'], $b['date']));
        if (!$shows) {
            return ['shows' => 0];
        }
        $firstShow = $shows[0];
        $lastShow = $shows[count($shows) - 1];
        $counts = $first = $firstOld = [];
        $firstSong = null;
        foreach ($heard as $show) {
            $date = substr($show['date'], 0, 10);
            foreach (array_unique(array_map('intval', $show['song_ids'])) as $songId) {
                if (!isset($this->songs[$songId])) {
                    continue;
                }
                // 最初に聴いた曲は、始まりの公演の1曲目
                if (!$firstSong && $date === $firstShow['date'] && $show['title'] === $firstShow['title']) {
                    $firstSong = ['title' => $this->songs[$songId], 'date' => $date, 'show' => $show['title']];
                }
                $counts[$songId] = ($counts[$songId] ?? 0) + 1;
                if (!isset($first[$songId])) {
                    $first[$songId] = ['date' => $date, 'show' => $show['title']];
                    // 「初めて聴いた曲」（最後に初めて聴いた曲・直近5年の一覧・後ろに流す最近の曲）は新曲を除く（Recent First Listens・Recap と同じ）。
                    // 組のアーティストのライブで先に聴いていた曲と、組のアーティストのライブで聴いた曲も入れない
                    if (!$this->isNewSong($songId, $date) && isset($ownShowKeys[$date . '|' . $show['title']])
                        && !(isset($otherFirst[$songId]) && $otherFirst[$songId] < $date)) {
                        $firstOld[$songId] = $first[$songId];
                    }
                }
            }
        }
        // 回数の多い順。同じ回数なら、初めて聴いた日が古い順
        $ids = array_keys($counts);
        usort($ids, fn ($a, $b) => [$counts[$b], $first[$a]['date']] <=> [$counts[$a], $first[$b]['date']]);
        // 5位まで（同じ回数の曲は同じ順位。2回以上聴いた曲だけ。同じ回数をまとめるのは Recap の今年一番聴いた曲と同じ）
        $topIds = [];
        $ranks = 0;
        $prevCount = null;
        foreach ($ids as $id) {
            if ($counts[$id] !== $prevCount) {
                $ranks++;
                $prevCount = $counts[$id];
            }
            if ($ranks > 5 || $counts[$id] < 2) {
                break;
            }
            $topIds[] = $id;
        }
        $topSongs = array_map(fn ($id) => ['title' => $this->songs[$id], 'count' => $counts[$id], 'since' => $first[$id]['date']], $topIds);
        // 最後に初めて聴いた曲と、最近初めて聴いた曲（新しい順に Recent First Listens と同じ数。新曲を除く）
        $recentIds = array_keys($firstOld);
        usort($recentIds, fn ($a, $b) => strcmp($firstOld[$b]['date'], $firstOld[$a]['date']));
        $recentIds = array_slice($recentIds, 0, self::LIST_SIZE);
        // 最後に初めて聴いた曲は、同じ公演なら曲順で後の曲（$firstOld は公演の日付順・曲順に入っているので最後の曲）
        $latestId = array_key_last($firstOld);
        $latestFirst = $latestId !== null ? ['title' => $this->songs[$latestId]] + $firstOld[$latestId] : null;
        // 全曲（自分の曲。別曲として数える表記の仮の曲は除く）のうち、聴いた曲の割合
        $heardReal = count(array_filter($ids, fn ($id) => $id > 0 && isset($ownSongs[$id])));

        return [
            'shows' => count($shows),
            'firstShow' => $firstShow,
            'lastShow' => $lastShow,
            'span' => (int) substr($lastShow['date'], 0, 4) - (int) substr($firstShow['date'], 0, 4) + 1,
            'songs' => count($counts),
            // ライブで聴いた曲の曲名（初めて聴いた順。ライブで聴いた曲の1枚の後ろに流す）
            'heardTitles' => array_values(array_map(fn ($id) => $this->songs[$id], array_keys($first))),
            'catalog' => $catalog,
            'coverage' => $catalog ? round($heardReal / $catalog * 100, 1) : null,
            'firstSong' => $firstSong,
            'topSongs' => $topSongs,
            'latestFirst' => $latestFirst,
            'recentFirst' => array_map(fn ($id) => $this->songs[$id], $recentIds),
            // Yet to Hear（Stats の最初の表示と同じく、イベントを除く。福山雅治は DOUBLE ENCORE だけで演奏したツアーも数えない。Database がないアーティストは全曲のうちまだ聴いていない曲）
            'notYetHeard' => $notYetHeard,
            // 初めて聴いた曲の一覧（新曲を除く）：直近5年（今日の5年前の日から）に初めて聴いた曲。年 => 曲名（聴いた順）
            'firstsByYear' => collect($firstOld)->filter(fn ($row) => $row['date'] >= now()->subYears(5)->toDateString())->map(fn ($row, $id) => ['year' => substr($row['date'], 0, 4), 'title' => $this->songs[$id]])
                ->groupBy('year')->map(fn ($rows) => $rows->pluck('title')->all())->all(),
            // Welcome Back・Long-Awaited Returns I Heard（Stats のトピックスと同じ）の1位。同じ年数（小数1桁）の曲は全部
            'welcomeBack' => array_map(fn ($r) => ['title' => $r['title'], 'years' => $r['years'], 'from' => substr($r['from']['date'], 0, 10), 'to' => substr($r['to']['date'], 0, 10), 'show' => $r['to']['title']],
                self::topTies($this->welcomeBack($heard))),
            'revivals' => array_map(fn ($r) => ['title' => $r['title'], 'years' => $r['years'], 'date' => substr($r['date'], 0, 10), 'show' => $r['show'], 'previous' => $r['previous']['title'], 'previousDate' => $r['previous']['date']],
                self::topTies($this->heardRevivals($heard))),
        ];
    }

    // 全アーティストをまとめた版（全体のstats用）。$heardByArtist: [アーティストID => 参加した公演の一覧（heardRevivals等と同じ形）]。
    // 各行にアーティスト名（artist）を付けて、アーティストをまたいで1つのランキングに並べ直す（アーティストごとの見方はアーティストのstatsで）
    public static function combined(array $heardByArtist): array
    {
        $names = \App\Models\Artist::whereIn('id', array_keys($heardByArtist))->pluck('name', 'id');
        $heardRevivals = $firstHeard = $welcomeBack = $recentFirst = $recentFirstAll = [];
        foreach ($heardByArtist as $artistId => $heard) {
            $topics = new self((int) $artistId);
            $withArtist = fn ($row) => $row + ['artist' => $names[$artistId] ?? '', 'artist_id' => (int) $artistId];
            $heardRevivals = array_merge($heardRevivals, array_map($withArtist, $topics->heardRevivals($heard)));
            $welcomeBack = array_merge($welcomeBack, array_map($withArtist, $topics->welcomeBack($heard)));
            $recentFirst = array_merge($recentFirst, array_map($withArtist, $topics->recentFirstListens($heard)));
            $recentFirstAll = array_merge($recentFirstAll, array_map($withArtist, $topics->recentFirstListens($heard, false)));
            foreach ($topics->firstHeardTimeline($heard) as $year => $songs) {
                $firstHeard[$year] = array_merge($firstHeard[$year] ?? [], array_map($withArtist, $songs));
            }
        }
        usort($heardRevivals, fn ($a, $b) => $b['years'] <=> $a['years']);
        usort($welcomeBack, fn ($a, $b) => $b['years'] <=> $a['years']);
        usort($recentFirst, fn ($a, $b) => strcmp($b['date'], $a['date']));
        usort($recentFirstAll, fn ($a, $b) => strcmp($b['date'], $a['date']));
        krsort($firstHeard);

        return [
            'topicHeardRevivals' => array_slice($heardRevivals, 0, self::LIST_SIZE),
            'topicFirstHeard' => $firstHeard,
            'topicWelcomeBack' => array_slice($welcomeBack, 0, self::LIST_SIZE),
            'topicRecentFirst' => array_slice($recentFirst, 0, self::LIST_SIZE),
            'topicRecentFirstAll' => array_slice($recentFirstAll, 0, self::LIST_SIZE),
        ];
    }

    private function ranking(array $counts): array
    {
        uksort($counts, fn ($a, $b) => $counts[$b] !== $counts[$a] ? $counts[$b] - $counts[$a] : $a - $b);
        $rows = [];
        foreach ($counts as $songId => $count) {
            $rows[] = ['song_id' => $songId, 'title' => $this->songs[$songId], 'count' => $count];
        }

        return $rows;
    }
}
