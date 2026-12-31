<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DbSetlistResource\Pages;
use App\Models\DbSetlist;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Illuminate\Validation\Rule;
use Filament\Tables;
use Filament\Tables\Table;
use App\Support\AdminData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class DbSetlistResource extends Resource
{
    protected static ?string $model = DbSetlist::class;

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    // ソロプロジェクトとバンドは、お互いの曲も選択肢に含める（アーティストの編集画面の「ソロプロジェクト」）
    protected static function songArtistIds($artistId): array
    {
        return \App\Models\Artist::soloProjectArtistIds(AdminData::query('artist'), $artistId);
    }

    // 曲の選択肢の表示。アーティスト欄（credit）がある曲は「曲名 - アーティスト」にする（コラボ曲だと分かるように。SlSetlist の選択肢と同じ書き方）
    protected static function songOptionLabel(Model $song): string
    {
        $credit = trim((string) $song->credit);

        return $credit === '' ? $song->title : $song->title . ' - ' . e($credit);
    }

    // 詳細設定に何か入っている曲は、編集画面で詳細設定を開いたまま出す（入っていることに気づけるように）
    public static function hasSongDetails(Forms\Get $get): bool
    {
        return (bool) $get('medley') || (bool) $get('is_daily')
            || filled($get('medley_title')) || filled($get('daily_note'))
            || filled($get('featuring')) || filled($get('alternative_title'))
            // 表示形式を選んだときも開いたまま（選ぶと描き直されて、閉じてしまうため）
            || in_array($get('featuring_type'), ['artist', 'credit'], true);
    }

    // 曲を差し替えても、別表記・共演者・表示形式・メドレー・日替わりの印はそのまま残す
    public static function clearSongDetails(Forms\Set $set, $song = null): void
    {
        // 「＋」で曲名の文字のまま入れた曲は、同じ曲名の登録曲があっても別の曲として扱う（DbSong::isTextEntry）
        $set('as_text', $song !== null && $song !== '' && !is_numeric($song) ? true : null);
    }

    protected static function bulkSongValue(string $title, $artistId): string|int
    {
        if (!$artistId) {
            return $title;
        }

        // 大文字・小文字・前後の空白の違い → アポストロフィの種類・～〜などの表記ゆれ、の順に照らし合わせる（SongMatcher）
        $songs = static::bulkSongTitles($artistId);
        $match = \App\Support\SongMatcher::match($songs, $title);
        if ($match !== null) {
            return (int) $match;
        }

        // 曲の名前で合わなければ、今までのセットリストで使った別表記（「Unti-Unti」→「Anti-Anti」など）で探す。
        // 同じ名前の曲が2つ以上あって決められないときは、文字のまま
        $sameName = array_filter($songs, fn ($song) => mb_strtolower(trim($song)) === mb_strtolower(trim($title)));

        // 別表記でも合わなければ、アルバム・シングルの曲目に書いてあるバージョン（「ultra soul 2011」）で探す
        return $sameName === [] ? (static::songIdByAlternativeTitle($title, $artistId) ?? static::songByAlbumVersion($title, $artistId)[0] ?? $title) : $title;
    }

    // アルバム・シングルの曲目に書いてあるバージョンの表記（表記ゆれを除いて同じ）の曲。[曲の id, 書いてある表記]。別々の曲に当たれば決められないので null
    protected static function songByAlbumVersion(string $title, $artistId): ?array
    {
        $wanted = \App\Support\SongMatcher::key($title);
        $songs = static::bulkSongTitles($artistId);
        $hits = [];
        foreach (static::albumVersionTitles($artistId) as $songId => $versions) {
            foreach (array_keys($versions) as $version) {
                if (isset($songs[$songId]) && \App\Support\SongMatcher::key($version) === $wanted) {
                    $hits[$songId] = $version;
                    break;
                }
            }
        }

        return count($hits) === 1 ? [(int) array_key_first($hits), reset($hits)] : null;
    }

    // 一括入力で照らし合わせる曲（[id => 曲名]）。1回のリクエストの中では覚えておく
    protected static function bulkSongTitles($artistId): array
    {
        static $titles = [];
        $key = (AdminData::memberId() ?? 0) . '|' . $artistId;

        return $titles[$key] ??= static::songQuery($artistId)->pluck('title', 'id')->all();
    }

    // 今までのセットリストで、その別表記が付いていた曲。別々の曲に同じ別表記があれば決められないので null
    protected static function songIdByAlternativeTitle(string $title, $artistId): ?int
    {
        $ids = array_keys(static::alternativeTitleMaps($artistId)['lower'][mb_strtolower(trim($title))] ?? []);

        return count($ids) === 1 ? (int) $ids[0] : null;
    }

    // 今までのセットリストの別表記。lower：小文字にした別表記 => 曲、exact：曲 => 別表記（書いたとおり）、
    // covers：文字のまま入れた曲（カバーなど）に付けた共演者・アーティスト（表記ゆれを除いた曲名 => [共演者|表示形式 => [共演者, 表示形式]]）
    protected static function alternativeTitleMaps($artistId): array
    {
        static $maps = [];
        $key = (AdminData::memberId() ?? 0) . '|' . $artistId;
        if (!isset($maps[$key])) {
            $songIds = static::songQuery($artistId)->pluck('id')->map(fn ($id) => (string) $id)->flip();
            $tourIds = AdminData::query('concert')->whereIn(AdminData::column('concert', 'artist_id'), static::songArtistIds($artistId))->pluck('id');
            $lower = [];
            $exact = [];
            $covers = [];
            foreach (AdminData::query('setlist')->whereIn(AdminData::column('setlist', 'tour_id'), $tourIds)->get() as $setlist) {
                foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $item) {
                    $alt = trim((string) ($item['alternative_title'] ?? ''));
                    $song = (string) ($item['song'] ?? '');
                    if ($alt !== '' && isset($songIds[$song])) {
                        $lower[mb_strtolower($alt)][$song] = true;
                        $exact[$song][$alt] = true;
                    }
                    $featuring = trim((string) ($item['featuring'] ?? ''));
                    if ($featuring !== '' && $song !== '' && !is_numeric($song)) {
                        $type = (string) ($item['featuring_type'] ?? 'guest');
                        $covers[\App\Support\SongMatcher::key(\App\Support\TextSongs::clean($song))][$featuring . '|' . $type] = [$featuring, $type];
                    }
                }
            }
            $maps[$key] = compact('lower', 'exact', 'covers');
        }

        return $maps[$key];
    }

    // 今までのセットリストで、同じ曲名（表記ゆれを除いて同じ）を文字のまま入れたときの共演者・アーティスト（[共演者, 表示形式]）。
    // カバーの「真夏の果実 / サザンオールスターズ」など。別々の書き方があれば決められないので null
    protected static function pastCoverCredit(string $title, $artistId): ?array
    {
        $credits = static::alternativeTitleMaps($artistId)['covers'][\App\Support\SongMatcher::key($title)] ?? [];

        return count($credits) === 1 ? reset($credits) : null;
    }

    // アルバム・シングルの曲目に書いてあるバージョンの表記（「ultra soul 2011」など）。[曲の id => [書いてある表記 => true]]。
    // $official：公式の盤で見る（Yuki's Setlists から使うとき）。そうでなければ今の管理画面の盤（マイページの人なら自分の盤）
    public static function albumVersionTitles($artistId, bool $official = false): array
    {
        static $titles = [];
        $key = ($official ? 'official' : (AdminData::memberId() ?? 0)) . '|' . $artistId;
        if (!isset($titles[$key])) {
            $titles[$key] = [];
            foreach (['album', 'single'] as $kind) {
                $query = $official
                    ? ($kind === 'album' ? \App\Models\DbAlbum::query() : \App\Models\DbSingle::query())->where('artist_id', $artistId)
                    : AdminData::query($kind)->whereIn(AdminData::column($kind, 'artist_id'), static::songArtistIds($artistId));
                foreach ($query->get() as $disc) {
                    foreach ((array) $disc->tracklist as $track) {
                        $exception = trim((string) ($track['exception'] ?? ''));
                        if ($exception !== '' && !empty($track['id'])) {
                            $titles[$key][(string) $track['id']][$exception] = true;
                        }
                    }
                }
            }
        }

        return $titles[$key];
    }

    // 候補につないだ行の別表記に入れる表記。アルバム・シングルの曲目か今までのセットリストの別表記にあるときだけ、
    // そこに書いてある表記（SongMatcher::knownVersion）。どこにも無い表記（「轍 (2019ver.)」）は null
    protected static function knownVersionTitle(string $typed, string $songId, string $songTitle, $artistId): ?string
    {
        return \App\Support\SongMatcher::knownVersion($typed, array_merge(
            array_keys(static::albumVersionTitles($artistId)[$songId] ?? []),
            array_keys(static::alternativeTitleMaps($artistId)['exact'][$songId] ?? []),
        ), $songTitle);
    }

    // 一括入力の1行を、セットリストの1曲にする。打った表記が合った曲の名前と違い、今までのセットリストでその曲に登録した別表記と同じなら
    // （「I'LL BE」→「I'll be」など）、打った表記を別表記に入れる。知らない書き方（大文字・小文字だけ違う打ち間違いなど）はオリジナルの曲名のまま
    protected static function bulkItem(string $title, $artistId): array
    {
        // 手で足した行と同じ項目を初めから入れておく。無いと、反映したあとにメドレーなどのスイッチを押しても値に結び付かず、
        // 曲番が消えない・メドレーのタイトルの欄が出ない（2026-11-04）
        $item = ['_uuid' => (string) \Illuminate\Support\Str::uuid(), 'song' => static::bulkSongValue($title, $artistId)] + ['is_daily' => false, 'medley' => false, 'medley_title' => null, 'daily_note' => null, 'featuring' => null, 'featuring_type' => 'guest', 'alternative_title' => null];
        if (is_int($item['song'])
            && static::songQuery($artistId)->whereKey($item['song'])->value('title') !== $title
            && isset(static::alternativeTitleMaps($artistId)['exact'][(string) $item['song']][$title])) {
            $item['alternative_title'] = $title;
        } elseif (is_int($item['song']) && ($version = static::songByAlbumVersion($title, $artistId)) && $version[0] === $item['song']
            && \App\Support\SongMatcher::key($version[1]) !== \App\Support\SongMatcher::key((string) (static::bulkSongTitles($artistId)[$item['song']] ?? ''))) {
            // アルバム・シングルの曲目のバージョンでつないだ行は、曲目に書いてある表記を別表記に入れる
            $item['alternative_title'] = $version[1];
        }
        // 表記ゆれ（大文字・小文字、アポストロフィ、～〜など）だけ違う曲・別表記（前のセットリストで使った表記）でつないだ行は、反映する前のダイアログで知らせる
        if (is_int($item['song'])) {
            $songTitle = (string) (static::bulkSongTitles($artistId)[$item['song']] ?? '');
            if ($songTitle !== '' && $songTitle !== $title) {
                static::$bulkLooseMatches[$item['_uuid']] = [$title, $songTitle, $item['song'], $item['alternative_title']];
            }
        }

        return $item;
    }

    // 一括入力の1行を [曲名, 共演者, 表示形式] に分ける。
    // 「曲名 #共演者」は共演者（そのまま表示）、「曲名 / アーティスト」は別名義アーティスト（「 / 」区切りで表示）。
    // 「 / 」は前後に空白があるときだけ。行全体がそのアーティストの曲名（「Ride / Reboot」など）なら分けない
    protected static function splitBulkFeaturing(string $line, $artistId): array
    {
        $line = trim($line);
        if (preg_match('/^(.*?)\\s+#\\s*(.*)$/u', $line, $match)) {
            $featuring = trim($match[2]);

            return [trim($match[1]), $featuring !== '' ? $featuring : null, 'guest'];
        }
        if (preg_match('/^(.+?)\\s+\\/\\s+(.+)$/u', $line, $match) && !is_int(static::bulkSongValue($line, $artistId))) {
            return [trim($match[1]), trim($match[2]), 'artist'];
        }

        return [$line, null, 'guest'];
    }

    // 表記ゆれだけ違う曲・別表記でつないだ行（[行の _uuid => [入力した表記, つないだ曲の名前, つないだ曲の id, 別表記か null]]）。bulkItem が足していく
    protected static array $bulkLooseMatches = [];

    // 一括入力で新しく入った行があるか（手動入力で直しただけ・一括入力の欄を開いたときのままなら、使っていない扱い）
    public static function usedBulkInput(array $data): bool
    {
        return !empty($data['_bulk_added_uuids']);
    }

    // 一括入力で入った行を、今のアーティストの曲で照らし合わせ直す。
    // すでにそのアーティストの曲につながっている行はそのまま。ほかのアーティストの曲・つながっていない行は、打った表記で照らし合わせ直す
    public static function rematchBulkSongs(Forms\Get $get, Forms\Set $set): void
    {
        $artistId = $get('data._artist_id', true);
        $added = array_fill_keys((array) $get('data._bulk_added_uuids', true), true);
        if (!$artistId || !$added) return;
        $rematch = function (array $item) use ($added, $artistId): array {
            $song = (string) ($item['song'] ?? '');
            if (!isset($added[$item['_uuid'] ?? '']) || $song === '') return $item;
            if (is_numeric($song) && static::songQuery($artistId)->whereKey((int) $song)->exists()) return $item;
            $alt = trim((string) ($item['alternative_title'] ?? ''));
            $title = $alt !== '' ? $alt : (is_numeric($song) ? (string) AdminData::query('song')->whereKey((int) $song)->value('title') : trim($song));
            $new = static::bulkItem($title, $artistId);
            $item['song'] = $new['song'];
            $item['alternative_title'] = $new['alternative_title'] ?? null;

            return $item;
        };
        $set('data.setlist', array_map($rematch, (array) $get('data.setlist', true)), true);
        $encore = array_map($rematch, \App\Support\EncoreFormGroups::toItems((array) $get('data._encore_groups', true)));
        $set('data._encore_groups', \App\Support\EncoreFormGroups::fromItems($encore), true);
        static::refreshBulkFromManual($get, $set);
    }

    // 手動入力の今の曲で、一括入力の欄を作り直す（一括入力で新しく入った行の印はそのまま）
    public static function refreshBulkFromManual(Forms\Get $get, Forms\Set $set): void
    {
        $setlist = array_values((array) $get('data.setlist', true));
        $encore = \App\Support\EncoreFormGroups::toItems((array) $get('data._encore_groups', true));
        $text = static::bulkTextFromItems($setlist, $encore);
        $set('data._bulk_input', $text, true);
        $set('data._bulk_setlist_uuids', array_column($setlist, '_uuid'), true);
        $set('data._bulk_encore_items', $encore, true);
        $set('data._bulk_encore_uuids', array_column($encore, '_uuid'), true);
    }

    // 登録済みの曲を、一括入力の書き方（1行1曲、本編とアンコール・アンコールの区切りは空行）にする。表記は別表記があればそれ
    public static function bulkTextFromItems(array $setlist, array $encore): string
    {
        $ids = collect(array_merge($setlist, $encore))->pluck('song')->filter(fn ($v) => is_numeric($v))->unique()->all();
        $titles = AdminData::query('song')->whereIn('id', $ids)->pluck('title', 'id');
        $title = fn ($item) => trim((string) ($item['alternative_title'] ?? '')) !== ''
            ? trim((string) $item['alternative_title'])
            : (is_numeric($item['song'] ?? null) ? (string) ($titles[(int) $item['song']] ?? $item['song']) : trim((string) ($item['song'] ?? '')));
        // 共演者があれば「曲名 #共演者」、別名義アーティストは「曲名 / アーティスト」
        $line = function ($item) use ($title) {
            $text = $title($item);
            $featuring = trim((string) ($item['featuring'] ?? ''));
            if ($text === '' || $featuring === '') return $text;

            return $text . (($item['featuring_type'] ?? 'guest') === 'artist' ? ' / ' : ' #') . $featuring;
        };
        $blocks = [array_map($line, array_values($setlist))];
        foreach (array_values($encore) as $i => $item) {
            if ($i === 0 || !empty($item['encore_block_start'])) {
                $blocks[] = [];
            }
            $blocks[count($blocks) - 1][] = $line($item);
        }

        return implode("\n\n", array_map(fn ($lines) => implode("\n", array_filter($lines, fn ($l) => $l !== '')), $blocks));
    }

    public static function hasUnmatchedBulkSongs(array $data): bool
    {
        return static::unmatchedBulkSongs($data) !== [];
    }

    public static function shouldConfirmUnmatchedBulkSongs(array $data): bool
    {
        return static::usedBulkInput($data) && static::hasUnmatchedBulkSongs($data);
    }

    public static function unmatchedBulkSongsModalDescription(array $data): HtmlString
    {
        return new HtmlString(
            '以下の楽曲が合致しませんでした。<br>'
            . implode('<br>', array_map('e', static::unmatchedBulkSongs($data, withCoverCredit: true)))
            . '<br>既存の楽曲にリンクせずに登録します。よろしいですか？'
        );
    }

    // 「通常入力に反映」を押したとき、反映したら新しく入る行のうち、曲にリンクしないもの（ダイアログに出す）。
    // フォームの今の入力を写したもの（FormStatePreview）の上で反映してみるので、本物のフォームは変えない
    public static function unmatchedOnApply(array $data): array
    {
        return static::checkOnApply($data)['unmatched'];
    }

    // 反映したらどうなるかを、フォームの今の入力を写したもの（FormStatePreview）の上で試す。
    // unmatched：曲につながらない行（前に反映した行も、まだつながっていなければ毎回出す）。rows：ダイアログに出す行（bulkCheckRows）。
    // ダイアログの見出し・文・ボタンで何度も呼ぶので、同じ入力なら1回のリクエストの中では覚えておく
    public static function checkOnApply(array $data): array
    {
        static $cache = [];
        $key = md5(serialize([$data['_bulk_input'] ?? '', $data['_artist_id'] ?? null, $data['setlist'] ?? [], $data['_encore_groups'] ?? [], $data['_bulk_added_uuids'] ?? []]));
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        static::$bulkLooseMatches = [];
        $preview = new \App\Support\FormStatePreview($data);
        static::syncBulkSetlist($data['_bulk_input'] ?? '', $preview->get(), $preview->set());
        $after = $preview->data();

        return $cache[$key] = ['unmatched' => static::unmatchedBulkSongs($after), 'rows' => static::bulkCheckRows($after)];
    }

    // 反映したあとの入力から、確かめる行を曲順に出す（直前の反映で bulkItem が残した $bulkLooseMatches も使う）。
    // 曲につながらない行（候補は似ている曲）と、表記ゆれだけ違う曲につないだ行（候補はつないだ曲。初めからそれを選んでおく）。
    // [no => 曲番, typed => 入力した表記, uuid => 行, candidates => [曲の id => 曲名], linked => つないだ曲の id か null,
    //  alts => [その候補につないだら別表記に入れる表記（knownVersionTitle）]]
    protected static function bulkCheckRows(array $after): array
    {
        $generated = array_fill_keys((array) ($after['_bulk_added_uuids'] ?? []), true);
        $rows = [];
        $number = 0;
        foreach (array_merge(array_values((array) ($after['setlist'] ?? [])), \App\Support\EncoreFormGroups::toItems((array) ($after['_encore_groups'] ?? []))) as $item) {
            if (empty($item['is_daily']) && empty($item['medley'])) $number++;
            $uuid = $item['_uuid'] ?? '';
            $song = trim((string) ($item['song'] ?? ''));
            if (isset(static::$bulkLooseMatches[$uuid])) {
                [$typed, $linkedTitle, $linkedId, $alt] = static::$bulkLooseMatches[$uuid];
                $rows[] = ['no' => $number, 'typed' => $typed, 'uuid' => $uuid, 'candidates' => [$linkedId => $linkedTitle], 'linked' => $linkedId, 'alts' => $alt !== null ? [$linkedId => $alt] : []];
            } elseif (isset($generated[$uuid]) && $song !== '' && !is_numeric($song)) {
                $candidates = !empty($after['_artist_id']) ? \App\Support\SongMatcher::candidates(static::bulkSongTitles($after['_artist_id']), $song) : [];
                $alts = [];
                foreach ($candidates as $id => $title) {
                    $alt = static::knownVersionTitle($song, (string) $id, $title, $after['_artist_id']);
                    if ($alt !== null) $alts[$id] = $alt;
                }
                $rows[] = ['no' => $number, 'typed' => $song, 'uuid' => $uuid, 'candidates' => $candidates, 'linked' => null, 'alts' => $alts];
            }
        }

        return $rows;
    }

    // 候補のある行の曲を、反映した行に入れる。$choices：候補が2つ以上ある行で選んだ曲（[choice_行の順番 => 曲の id]）
    protected static function applyBulkChoices(array $rows, array $choices, Forms\Get $get, Forms\Set $set): void
    {
        $songs = [];
        $alts = [];
        foreach ($rows as $i => $row) {
            // 候補が1つならその曲、2つ以上なら選んだ曲（候補が無い行は文字のまま）
            if (count($row['candidates']) === 1) {
                $songs[$row['uuid']] = (string) array_key_first($row['candidates']);
            } elseif (count($row['candidates']) > 1 && array_key_exists('choice_' . $i, $choices)) {
                $songs[$row['uuid']] = (string) $choices['choice_' . $i];
            }
            // アルバム・シングル・今までのセットリストにあるバージョン（「ultra soul 2011」→「ultra soul」）につないだ行は、入力した表記を別表記に入れる
            if (isset($row['alts'][$songs[$row['uuid']] ?? ''])) {
                $alts[$row['uuid']] = $row['alts'][$songs[$row['uuid']]];
            }
        }
        if ($songs === []) {
            return;
        }
        $pick = function (array $item) use ($songs, $alts) {
            if (isset($songs[$item['_uuid'] ?? ''])) {
                $item['song'] = $songs[$item['_uuid']];
                if (isset($alts[$item['_uuid']])) {
                    $item['alternative_title'] = $alts[$item['_uuid']];
                }
            }

            return $item;
        };
        $set('data.setlist', array_map($pick, (array) $get('data.setlist', true)), true);
        $set('data._encore_groups', array_map(fn ($group) => ['songs' => array_map($pick, (array) ($group['songs'] ?? []))] + (array) $group, (array) $get('data._encore_groups', true)), true);
    }

    // 反映する前のダイアログの文。候補の数で区切りを分ける（中身のある区切りだけ）。候補が2つ以上ある曲は、この下の欄で選ぶ（bulkCheckFields）
    protected static function bulkCheckDescription(array $rows): HtmlString
    {
        return static::bulkCheckSections($rows, '既存の楽曲にリンクせずに登録します。');
    }

    // 区切り：候補なし（$noCandidateNote）／候補が1つ（その曲にリンクする）。候補が複数の曲は、この下の枠で選ぶ（bulkCheckFields）。Yuki's Setlists も使う。
    // 区切りごとに枠で囲み、見出しは太字、説明は小さめの灰色、候補は曲名の下に一段下げて出す（ダイアログの文は真ん中寄せなので左寄せにする）
    public static function bulkCheckSections(array $rows, string $noCandidateNote, array $before = []): HtmlString
    {
        $box = fn (string $heading, string $note, string $body) => '<div style="border: 1px solid rgba(128,128,128,.35); border-radius: 8px; padding: 10px 14px; margin-bottom: 10px;">'
            . '<div style="font-weight: 600;">' . $heading . '</div>'
            . ($note !== '' ? '<div style="font-size: .85em; opacity: .7; margin-top: 2px;">' . $note . '</div>' : '')
            . ($body !== '' ? '<div style="margin-top: 8px;">' . $body . '</div>' : '')
            . '</div>';
        $song = fn ($row) => '<div style="margin-top: 4px;">' . e($row['no'] . '. ' . $row['typed']) . '</div>';
        // 別表記（今までのセットリスト・アルバムの曲目）で一致してつないだ行は「ultra soul 2011 (ultra soul)」、それ以外は「候補 : …」
        $candidate = fn ($row) => '<div style="padding-left: 1.4em; font-size: .85em; opacity: .75;">' . e(
            ($row['linked'] ?? null) !== null && isset($row['alts'][$row['linked']])
                ? $row['alts'][$row['linked']] . ' (' . reset($row['candidates']) . ')'
                : '候補 : ' . static::candidateLabel($row, array_key_first($row['candidates']))
        ) . '</div>';
        $none = array_filter($rows, fn ($row) => count($row['candidates']) === 0);
        // 別表記で一致した行は、候補の行とは別の区切りに
        $isAlt = fn ($row) => ($row['linked'] ?? null) !== null && isset($row['alts'][$row['linked']]);
        $alt = array_filter($rows, $isAlt);
        $one = array_filter($rows, fn ($row) => count($row['candidates']) === 1 && !$isAlt($row));
        $html = implode('', array_map(fn ($text) => $box($text, '', ''), $before));
        if ($none) {
            $html .= $box('以下の楽曲が合致しませんでした。', e($noCandidateNote), implode('', array_map($song, $none)));
        }
        if ($alt) {
            $html .= $box('以下の楽曲にリンクします。', '', implode('', array_map(fn ($row) => $song($row) . $candidate($row), $alt)));
        }
        if ($one) {
            $html .= $box('以下の楽曲は候補の楽曲にリンクします。', '', implode('', array_map(fn ($row) => $song($row) . $candidate($row), $one)));
        }
        if ($html !== '') {
            $html .= '<div style="margin-top: 4px;">よろしいですか？</div>';
        }

        return new HtmlString('<div style="text-align: left;">' . $html . '</div>');
    }

    // ダイアログに出す候補の名前。別表記に入れる候補は「ultra soul (別表記 : ultra soul 2011)」
    public static function candidateLabel(array $row, $id): string
    {
        $title = (string) ($row['candidates'][$id] ?? '');

        return isset($row['alts'][$id]) ? $title . ' (別表記 : ' . $row['alts'][$id] . ')' : $title;
    }

    // 候補が2つ以上ある曲の選ぶ欄（Yuki's Setlists も使う）
    public static function candidateOptions(array $row): array
    {
        $options = [];
        foreach (array_keys($row['candidates']) as $id) {
            $options[(string) $id] = static::candidateLabel($row, $id);
        }

        return $options;
    }

    // 候補が2つ以上ある曲は、どれかを選ぶまで OK を押せない
    protected static function bulkCheckFields(array $rows): array
    {
        $fields = [];
        foreach ($rows as $i => $row) {
            if (count($row['candidates']) < 2) {
                continue;
            }
            $fields[] = Forms\Components\Radio::make('choice_' . $i)
                ->label($row['no'] . '. ' . $row['typed'])
                ->options(static::candidateOptions($row))
                ->required();
        }

        return static::bulkCheckChoiceSection($fields);
    }

    // 候補が複数の曲の選ぶ欄を、上の区切りと同じく枠に入れる（Yuki's Setlists も使う）
    public static function bulkCheckChoiceSection(array $fields): array
    {
        return $fields === [] ? [] : [Forms\Components\Section::make('以下の楽曲は候補が複数あります。選択してください。')->schema($fields)->compact()];
    }

    // ダイアログの見出し。どの曲にもつながらない行があるときだけ $noneHeading（「未一致の楽曲があります」）、候補・別表記でつなぐ行だけなら「楽曲を確認してください」
    public static function bulkCheckHeading(array $rows, string $noneHeading): string
    {
        foreach ($rows as $row) {
            if (count($row['candidates']) === 0) {
                return $noneHeading;
            }
        }

        return '楽曲を確認してください';
    }

    // 「通常入力に反映」のボタン。合わない曲か、表記が完全には一致しないままつないだ曲があるときだけ、反映する前にダイアログで確かめる
    protected static function bulkApplyAction(): Forms\Components\Actions\Action
    {
        // フォームの今の入力は、ページの data から読む（選ぶ欄を作るときはまだフォームができていないので、$livewire->form から読むとエラーになる）
        $rows = fn ($livewire) => static::checkOnApply((array) ($livewire->data ?? []))['rows'];

        return Forms\Components\Actions\Action::make('applyBulkSetlist')
            ->label('通常入力に反映')
            ->modalHidden(fn ($livewire) => $rows($livewire) === [])
            ->modalHeading(fn ($livewire) => static::bulkCheckHeading($rows($livewire), '未一致の楽曲があります'))
            ->modalDescription(fn ($livewire) => static::bulkCheckDescription($rows($livewire)))
            ->form(fn ($livewire) => static::bulkCheckFields($rows($livewire)))
            ->modalWidth(\Filament\Support\Enums\MaxWidth::Large)
            ->modalSubmitActionLabel('OK')
            ->modalCancelActionLabel('修正')
            ->action(function (array $data, Forms\Get $get, Forms\Set $set, $livewire) {
                static::$bulkLooseMatches = [];
                static::syncBulkSetlist($get('_bulk_input'), $get, $set);
                // 反映した行は、ダイアログで見せた行と同じ順に並ぶので、選んだ候補を順番で入れる
                static::applyBulkChoices(static::bulkCheckRows((array) ($livewire->data ?? [])), $data, $get, $set);
                // 反映したら通常入力のタブを開く（タブの extraAlpineAttributes）
                $livewire->dispatch('setlist-bulk-applied');
            });
    }

    // 一括入力で新しく入った行のうち、曲にリンクしなかったもの。$withoutFeaturing なら、共演者・アーティストを入れた行（曲名の文字のまま入れる）を除く
    // $withCoverCredit：登録するときのダイアログだけ、今までのセットリストのカバーの表記（「真夏の果実 / サザンオールスターズ」）を付けて出す
    public static function unmatchedBulkSongs(array $data, bool $withoutFeaturing = false, bool $withCoverCredit = false): array
    {
        $generated = array_fill_keys((array) ($data['_bulk_added_uuids'] ?? []), true);
        $items = array_merge(
            array_values((array) ($data['setlist'] ?? [])),
            \App\Support\EncoreFormGroups::toItems((array) ($data['_encore_groups'] ?? [])),
        );
        $unmatched = [];
        $number = 0;
        foreach ($items as $item) {
            $skipped = !empty($item['is_daily']) || !empty($item['medley']);
            if (!$skipped) $number++;
            $song = trim((string) ($item['song'] ?? ''));
            if (isset($generated[$item['_uuid'] ?? '']) && $song !== '' && !is_numeric($song) && (!$withoutFeaturing || blank($item['featuring'] ?? null))) {
                // 似ている曲があれば候補として出す（つなぎはしない）
                $candidates = !empty($data['_artist_id']) ? \App\Support\SongMatcher::candidates(static::bulkSongTitles($data['_artist_id']), $song) : [];
                // カバーの表記も出す（「真夏の果実 / サザンオールスターズ」）。行に共演者・アーティストが入っていればそれ
                // （「パターンを追加」で参加記録から入った行）、無ければ登録するときのダイアログだけ、今までのセットリストで同じ曲名に付けていたもの（出すだけで、行には入れない）
                $credit = filled($item['featuring'] ?? null)
                    ? [trim((string) $item['featuring']), (string) ($item['featuring_type'] ?? 'guest')]
                    : ($withCoverCredit && !empty($data['_artist_id']) ? static::pastCoverCredit($song, $data['_artist_id']) : null);
                $label = $song . ($credit === null ? '' : ($credit[1] === 'guest' ? ' feat. ' : ' / ') . $credit[0]);
                $unmatched[] = $number . '. ' . $label . ($candidates ? '（候補：' . implode(' / ', $candidates) . '）' : '');
            }
        }

        return $unmatched;
    }

    protected static function syncBulkSongs($state, string $target, string $generatedState, $artistId, Forms\Get $get, Forms\Set $set): void
    {
        $chunks = is_array($state) ? $state : [$state];
        $titles = [];
        $blockStarts = [];
        foreach ($chunks as $chunkIndex => $chunk) {
            // 1行は [曲名, 共演者, 表示形式]（「曲名 #共演者」「曲名 / アーティスト」）
            $chunkTitles = array_values(array_filter(array_map(
                fn ($line) => static::splitBulkFeaturing(trim(preg_replace('/^\\s*(?:\\d+\\s*[.)．、]\\s*|[-*・]\\s*)/u', '', trim($line))), $artistId),
                preg_split('/\\R/u', (string) $chunk) ?: []
            ), fn ($line) => $line[0] !== ''));
            if ($chunkTitles && $chunkIndex > 0) {
                $blockStarts[] = count($titles);
            }
            $titles = array_merge($titles, $chunkTitles);
        }

        $generatedUuids = (array) $get('data.' . $generatedState, true);
        $currentItems = array_values((array) $get('data.' . $target, true));
        $generatedItems = array_values(array_filter(
            $currentItems,
            fn ($item) => in_array($item['_uuid'] ?? null, $generatedUuids, true)
        ));
        $baseItems = array_values(array_filter(
            $currentItems,
            fn ($item) => !in_array($item['_uuid'] ?? null, $generatedUuids, true)
                && (
                    trim((string) ($item['song'] ?? '')) !== ''
                    || trim((string) ($item['alternative_title'] ?? '')) !== ''
                    || trim((string) ($item['featuring'] ?? '')) !== ''
                    || trim((string) ($item['medley_title'] ?? '')) !== ''
                    || trim((string) ($item['daily_note'] ?? '')) !== ''
                    || !empty($item['is_daily'])
                    || !empty($item['medley'])
                    || !empty($item['encore_block_start'])
                )
        ));

        // 一括入力を編集しても、変更されていない行の詳細設定は保つ。
        $preservedByTitle = [];
        foreach ($generatedItems as $item) {
            $songValue = $item['song'] ?? '';
            // 打った表記（別表記に入れたもの）があればそれ、無ければ曲名で、同じ行かを見分ける
            $title = filled($item['alternative_title'] ?? null) ? (string) $item['alternative_title'] : (is_numeric($songValue)
                ? (string) (static::songQuery($artistId)->whereKey($songValue)->value('title') ?? $songValue)
                : (string) $songValue);
            $preservedByTitle[$title][] = $item;
        }

        $newItems = [];
        $added = (array) $get('data._bulk_added_uuids', true);
        foreach ($titles as $index => [$title, $featuring, $featuringType]) {
            if (!empty($preservedByTitle[$title])) {
                $item = array_shift($preservedByTitle[$title]);
            } else {
                // 一括入力で新しく入った行（確認のダイアログはこの行だけを見る）
                $item = static::bulkItem($title, $artistId);
                $added[] = $item['_uuid'];
            }
            $item['featuring'] = $featuring;
            // 共演者を書いた行だけ表示形式を決める（共演者の無い行は、アーティスト表記ありなどの今の設定のまま）。
            // 「/ アーティスト」を消した行は、別名義アーティストのままにせず「なし」に戻す
            if ($featuring !== null) {
                $item['featuring_type'] = $featuringType;
            } elseif (($item['featuring_type'] ?? 'guest') === 'artist') {
                $item['featuring_type'] = 'guest';
            }
            if (in_array($index, $blockStarts, true)) {
                $item['encore_block_start'] = true;
            } else {
                unset($item['encore_block_start']);
            }
            $newItems[] = $item;
        }

        $set('data.' . $target, \App\Support\RepeaterKeys::byUuid(array_merge($baseItems, $newItems)), true);
        $set('data.' . $generatedState, array_column($newItems, '_uuid'), true);
        $set('data._bulk_added_uuids', array_values(array_unique($added)), true);
    }

    protected static function syncBulkSetlist($state, Forms\Get $get, Forms\Set $set): void
    {
        $sections = preg_split('/\\R[ \\t]*\\R/u', trim((string) $state)) ?: [];
        $artistId = $get('data._artist_id', true);
        static::syncBulkSongs(array_slice($sections, 0, 1), 'setlist', '_bulk_setlist_uuids', $artistId, $get, $set);
        $set('data._bulk_encore_items', \App\Support\EncoreFormGroups::toItems((array) $get('data._encore_groups', true)), true);
        static::syncBulkSongs(array_slice($sections, 1), '_bulk_encore_items', '_bulk_encore_uuids', $artistId, $get, $set);
        $set('data._encore_groups', \App\Support\EncoreFormGroups::fromItems((array) $get('data._bulk_encore_items', true)), true);
    }

    // Yuki's Setlists の「パターンを追加」：参加記録のセットリストを、パターンの作成画面の入力にする（まだ保存しない）。
    // データベースの曲につながっている曲はその曲、つながっていない曲は一括入力と同じく曲名で照らし合わせる。
    // 合わなかった曲は一括入力で入った行と同じ印（_bulk_added_uuids）を付け、保存のときのダイアログに出す
    public static function formDataFromSlSetlist(\App\Models\SlSetlist $record, $artistId): array
    {
        $added = [];
        $toItems = function (array $items) use ($artistId, &$added) {
            $out = [];
            // アンコールの区切り（DOUBLE ENCORE など。encore_block_start）も写す。区切りの曲を飛ばしたときは次の曲に付ける
            $blockStart = false;
            foreach ($items as $sl) {
                $blockStart = $blockStart || !empty($sl['encore_block_start']);
                $slSong = is_numeric($sl['song'] ?? null) ? \App\Models\SlSong::find((int) $sl['song']) : null;
                if (!$slSong) {
                    continue;
                }
                $item = $slSong->db_song_id
                    ? ['_uuid' => (string) \Illuminate\Support\Str::uuid(), 'song' => (string) $slSong->db_song_id]
                    : static::bulkItem($slSong->title, $artistId);
                $item['song'] = (string) $item['song'];
                // 参加記録のメドレー・共演者・別表記をそのまま入れる（別表記は、参加記録に無ければ照らし合わせで付いたもの）
                $item = ['is_daily' => false, 'medley_title' => $sl['medley_title'] ?? null, 'daily_note' => null] + $item;
                $item['medley'] = !empty($sl['medley']);
                $item['featuring'] = $sl['featuring'] ?? null;
                $item['featuring_type'] = !empty($sl['featuring']) ? ($sl['featuring_type'] ?? 'guest') : 'guest';
                $item['alternative_title'] = ($sl['alternative_title'] ?? null) ?: ($item['alternative_title'] ?? null);
                if ($blockStart) {
                    $item['encore_block_start'] = true;
                    $blockStart = false;
                }
                if (!is_numeric($item['song'])) {
                    $added[] = $item['_uuid'];
                }
                $out[] = $item;
            }

            return $out;
        };
        $data = static::splitEncoreForFormData(['setlist' => $toItems($record->setlist ?? []), 'encore' => $toItems($record->encore ?? [])]);
        $data['setlist'] = \App\Support\RepeaterKeys::byUuid($data['setlist']);
        $data['_bulk_added_uuids'] = $added;

        return $data;
    }

    // 保存のときに新しい曲としてデータベースに登録する行（Yuki's Setlists の「パターンを追加」から開いたとき）。
    // 合わなかった印の行のうち、文字のままのもの。カバー・共演の曲（featuring あり）は曲にせず、曲名の文字のまま入れる
    public static function slSetlistSongsToCreate(array $data): array
    {
        $added = array_fill_keys((array) ($data['_bulk_added_uuids'] ?? []), true);
        $titles = [];
        foreach (array_merge(array_values((array) ($data['setlist'] ?? [])), \App\Support\EncoreFormGroups::toItems((array) ($data['_encore_groups'] ?? []))) as $item) {
            $song = trim((string) ($item['song'] ?? ''));
            if (isset($added[$item['_uuid'] ?? '']) && $song !== '' && !is_numeric($song) && empty($item['featuring'])) {
                $titles[$song] = true;
            }
        }

        return array_keys($titles);
    }

    // 曲を入れずに保存できる（何も入っていない行は保存のときに外す）。別表記・共演者などを入れた行は曲名が要る
    // 日替わり情報（Summary の日替わりの番号）の欄：数字だけ（2桁まで）。全角の数字は半角にして保存する。
    // ライブ情報の画面の日替わり情報の表（daily-notes-table）も同じ決まり（DAILY_NOTE_PATTERN）
    public const DAILY_NOTE_PATTERN = '/^[0-9]{1,2}$/';

    public static function normalizeDailyNote(?string $value): string
    {
        return trim(mb_convert_kana((string) $value, 'n'));
    }

    public static function dailyNoteInput(Forms\Components\TextInput $input): Forms\Components\TextInput
    {
        return $input
            ->maxLength(2)
            ->extraInputAttributes([
                'inputmode' => 'numeric',
                'maxlength' => 2,
                // 数字以外の文字は入れさせない（日本語入力の変換中は止められないので、保存のときにも確かめる）
                'x-on:beforeinput' => "if (\$event.data && !\$event.isComposing && /[^0-9０-９]/.test(\$event.data)) \$event.preventDefault()",
                // 日本語入力で入った文字は、欄を離れたときに消す
                'x-on:blur' => "if (/[^0-9０-９]/.test(\$el.value)) { \$el.value = \$el.value.replace(/[^0-9０-９]/g, ''); \$el.dispatchEvent(new Event('input')) }",
            ])
            ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                $value = static::normalizeDailyNote($value);
                if ($value !== '' && !preg_match(static::DAILY_NOTE_PATTERN, $value)) {
                    $fail('日替わり情報は数字（2桁まで）で入力してください。');
                }
            })
            ->dehydrateStateUsing(fn ($state) => ($v = static::normalizeDailyNote($state)) === '' ? null : $v);
    }

    public static function songRequired($livewire, $get): bool
    {
        foreach (['alternative_title', 'featuring', 'medley_title', 'daily_note'] as $key) {
            if (trim((string) ($get($key) ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    public static function withoutEmptySongs(array $items): array
    {
        return array_filter($items, fn ($item) => trim((string) ($item['song'] ?? '')) !== '');
    }

    public static function splitEncoreForFormData(array $data): array
    {
        $items = array_values((array) ($data['encore'] ?? []));
        $data['_encore_groups'] = \App\Support\EncoreFormGroups::fromItems($items);
        $data['_bulk_encore_items'] = $items;
        $data['_bulk_encore_uuids'] = array_column($items, '_uuid');
        $data['_bulk_setlist_uuids'] = array_column((array) ($data['setlist'] ?? []), '_uuid');
        // 登録済みの曲を、一括入力にも入れておく
        $data['_bulk_input'] = static::bulkTextFromItems((array) ($data['setlist'] ?? []), $items);
        unset($data['encore']);
        return $data;
    }

    public static function mergeEncoreFormData(array $data): array
    {
        $data['encore'] = \App\Support\EncoreFormGroups::toItems((array) ($data['_encore_groups'] ?? []));
        unset($data['_encore_groups'], $data['_bulk_encore_items'], $data['_bulk_encore_uuids']);
        return $data;
    }

    protected static function encoreGroupsField(): Forms\Components\Repeater
    {
        return Forms\Components\Repeater::make('_encore_groups')
            ->label('アンコール')
            ->extraAttributes(['class' => 'setlist-encore-groups'])
            ->schema([
                Forms\Components\Hidden::make('_uuid')->default(fn() => (string) \Illuminate\Support\Str::uuid()),
                Forms\Components\Repeater::make('songs')->hiddenLabel()->extraAttributes(['class' => 'setlist-encore-songs'])->schema([
                    Forms\Components\Hidden::make('_uuid')->default(fn() => (string) \Illuminate\Support\Str::uuid()),
                    Forms\Components\Hidden::make('as_text'),
                    Forms\Components\Select::make('song')->label('曲名')->required(fn ($livewire, Forms\Get $get) => static::songRequired($livewire, $get))
                        ->options(fn(Forms\Get $get) => static::songOptions($get('../../../../_artist_id')))
                        ->searchable()->native(false)->allowHtml()->live()
                        ->afterStateUpdated(fn($state, Forms\Set $set) => static::clearSongDetails($set, $state))
                        ->getOptionLabelUsing(function ($value) {
                            if (!is_numeric($value)) return $value;
                            $song = AdminData::query('song')->find($value);
                            return $song ? static::songOptionLabel($song) : $value;
                        })
                        ->createOptionForm([Forms\Components\TextInput::make('title')->label('曲名')->required()->maxLength(255)])
                        ->createOptionUsing(fn(array $data) => $data['title'])
                        ->columnSpanFull(),
                    Forms\Components\Section::make('詳細設定')->schema([
                        Forms\Components\Grid::make(2)->schema([
                            Forms\Components\Toggle::make('medley')->label('メドレー')->default(false)->live(),
                            Forms\Components\Toggle::make('is_daily')->label('日替わり')->default(false)->live(),
                            Forms\Components\TextInput::make('medley_title')->label('メドレーのタイトル')->visible(fn(Forms\Get $get) => (bool) $get('medley'))->maxLength(255)->columnSpanFull(),
                            // 別表記は日替わり情報の隣、共演者・アーティストは表示形式の隣
                            static::dailyNoteInput(Forms\Components\TextInput::make('daily_note')->label('日替わり情報')),
                            Forms\Components\TextInput::make('alternative_title')->label('別表記')->datalist(fn (Forms\Get $get) => \App\Support\SongVersions::forSong($get('song')))->maxLength(255),
                            Forms\Components\Select::make('featuring_type')->label('表示形式')->options([
                                'guest' => 'なし', 'artist' => 'スラッシュ', 'credit' => 'アーティスト表記あり',
                            ])->default('guest')->placeholder('なし')->selectablePlaceholder(false),
                            Forms\Components\TextInput::make('featuring')->label('共演者・アーティスト')->maxLength(255),
                        ]),
                    ])->collapsible()->collapsed(fn (Forms\Get $get) => !\App\Filament\Resources\DbSetlistResource::hasSongDetails($get))->columnSpanFull(),
                ])
                    // アンコールを足したら、空の曲の行を1つ出しておく（曲が0曲だと Filament は一覧を作らず、ほかのまとまりから曲をドラッグで移せないため）
                    ->defaultItems(1)->live()->reorderable()
                    ->itemLabel(function (array $state, $component, Forms\Get $get): ?string {
                        $items = (array) $get('data.setlist', true);
                        foreach ((array) $get('data._encore_groups', true) as $group) $items = array_merge($items, (array) ($group['songs'] ?? []));
                        $number = 0;
                        foreach ($items as $item) {
                            $skipped = !empty($item['is_daily']) || !empty($item['medley']);
                            if (($item['_uuid'] ?? null) === ($state['_uuid'] ?? null)) return $skipped ? '' : (string) ($number + 1);
                            if (!$skipped) $number++;
                        }
                        return null;
                    })
                    ->addActionLabel('曲を追加')->columnSpanFull(),
            ])
            ->defaultItems(1)->live()->reorderable()
            ->itemLabel(function (array $state, $component): ?string {
                $position = 0;
                $groups = (array) $component->getState();
                if (count($groups) <= 1) return null;
                foreach ($groups as $group) {
                    $position++;
                    if (($group['_uuid'] ?? null) === ($state['_uuid'] ?? null)) return 'アンコール' . $position;
                }
                return null;
            })
            ->addActionLabel('アンコールを追加')->columnSpanFull();
    }

    protected static ?string $navigationLabel = 'セットリスト';

    protected static ?string $modelLabel = 'セットリスト';

    protected static ?string $navigationGroup = 'Database';

    protected static ?int $navigationSort = 21;

    // メニューには出さない（セットリストはライブ情報の編集画面の中で）
    protected static bool $shouldRegisterNavigation = false;

    // 管理者は公式のセットリスト、マイページの人は自分のセットリスト（AdminData）
    public static function getModel(): string
    {
        return AdminData::model('setlist');
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return AdminData::query('setlist');
    }

    public static function tourManagementUrl($tourId): string
    {
        $setlists = AdminData::query('setlist')->ofTour($tourId)->limit(2)->get(['id']);

        if ($setlists->count() === 1) {
            return static::getUrl('edit', ['record' => $setlists->first()->id]);
        }

        return static::getUrl('manage-tour', ['tourId' => $tourId]);
    }

    // そのアーティストの曲（セットリストの曲の選択肢）
    protected static function songQuery($artistId)
    {
        return AdminData::query('song')->when($artistId, fn ($q, $id) => $q->ofArtists(static::songArtistIds($id)));
    }

    // 同じアーティストの候補一覧は、フォーム内の全曲欄で共有する。
    protected static function songOptions($artistId): array
    {
        $artistIds = $artistId ? static::songArtistIds($artistId) : [];
        $cacheKey = 'db_setlist_song_options:' . AdminData::table('song') . ':' . implode(',', $artistIds);
        $request = request();

        if (!$request->attributes->has($cacheKey)) {
            $options = static::songQuery($artistId)
                ->get()
                ->mapWithKeys(fn ($song) => [$song->id => static::songOptionLabel($song)])
                ->all();

            $request->attributes->set($cacheKey, \App\Support\JapaneseNameSorter::sortOptions($options));
        }

        return $request->attributes->get($cacheKey);
    }

    public static function form(Form $form): Form
    {
        // ライブ情報の編集画面の中では、「基本情報」の枠を出さずに中の項目（タイトルなど）だけを並べる
        $embedded = $form->getLivewire() instanceof \App\Filament\Resources\DbSetlistResource\Embedded\EmbeddedSetlistForm;

        return $form
            ->schema([
                ($embedded ? Forms\Components\Group::make()->columnSpanFull() : Forms\Components\Section::make('基本情報'))
                    ->schema([
                        Forms\Components\Select::make('_artist_id')
                            ->label('アーティスト')
                            ->default(fn () => request()->query('artist_id')
                                ?? AdminData::query('concert')->find(request()->query('tour_id'))?->artist_id)
                            ->options(fn() => AdminData::artistOptions())
                            ->searchable()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                                // アーティストを切り替えたら、今のツアー選択とスケジュール候補をクリアする。
                                // さもないと、以前選んでいた別アーティストの tour_id が残り、
                                // 例のように同名・近いタイトルのツアーが並ぶケースで「選んだのに変わらない」状態になる。
                                // フェスのライブの「セットリストを追加」から開いたときは、そのアーティストの同じフェスのライブ（無ければ新しく作る「new:」）を選んでおく
                                $set('tour_id', static::fesTourFor($state, $get('_fes_source')));
                                $set('schedule_dates', []);
                                // 一括入力のあとでアーティストを選んだ・変えたときは、一括入力で入った曲をそのアーティストで照らし合わせ直す
                                static::rematchBulkSongs($get, $set);
                            })
                            ->afterStateHydrated(function ($state, $set, $record) {
                                if ($record && $record->tour) {
                                    $set('_artist_id', $record->tour->artist_id);
                                }
                            })
                            // ライブ情報の編集画面の中（パターンが1つ）では、アーティスト・ツアーは決まっているので出さない
                            ->hidden(fn ($livewire) => $livewire instanceof \App\Filament\Resources\DbSetlistResource\Embedded\EmbeddedSetlistForm)
                            ->dehydrated(false),

                        Forms\Components\Select::make('tour_id')
                            ->label('タイトル')
                            ->default(fn () => request()->query('tour_id'))
                            ->options(fn(Get $get) => AdminData::query('concert')->when(
                                $get('_artist_id'),
                                fn($q, $artistId) => $q->ofArtist($artistId)
                            )->orderBy('date1', 'asc')->pluck('title', 'id')->all() + static::fesNewOption($get('_artist_id'), $get('_fes_source')))
                            ->live()
                            // 読み書きしてよいツアーだけ（フェスのライブから開いて別のアーティストを選んだときの「new:元のライブ」も）
                            ->in(fn (Get $get) => array_merge(AdminData::query('concert')->pluck('id')->map(fn ($id) => (string) $id)->all(), array_map('strval', array_keys(static::fesNewOption($get('_artist_id'), $get('_fes_source'))))))
                            ->searchable()
                            ->native(false)
                            ->required()
                            ->hidden(fn ($livewire) => $livewire instanceof \App\Filament\Resources\DbSetlistResource\Embedded\EmbeddedSetlistForm)
                            ->dehydratedWhenHidden(),

                        // 作成画面を開いたときのライブ（?tour_id=）。フェスのライブなら、別のアーティストを選んだときにそのアーティストの同じフェスのライブを使う・作る
                        Forms\Components\Hidden::make('_fes_source')
                            ->default(fn () => request()->query('tour_id'))
                            ->dehydrated(false),

                        // 段・グループは画面に出さない（ライブ情報の編集画面のパターンの一覧で、ドラッグで動かす）。
                        // 一覧の段・グループの「セットリストを追加」から開いたときは、その段・グループに作る（作るときだけ使う。編集の保存では変えない）
                        Forms\Components\Hidden::make('row')
                            ->default(fn () => max(1, (int) request()->query('row', 1))),
                        Forms\Components\Hidden::make('group_id')
                            ->default(fn () => request()->query('group_id') ?: null),
                        // 一覧で「グループを追加」したばかりのグループ（まだ保存していない）の名前。保存のときにグループを作る
                        Forms\Components\Hidden::make('_group_title')
                            ->default(fn () => request()->query('group_title') ?: null),

                        // ツアーにスケジュールがあるときは、パターンの公演日をスケジュールから選ぶ（schedule_dates に保存）。
                        // 画面ではスケジュールから「5.30 大阪城ホール」「4.6 大阪城ホール 1部」と出すので、タイトルに日付や会場を書く必要はない
                        Forms\Components\Select::make('schedule_dates')
                            ->label('公演日（スケジュールから選択）')
                            ->multiple()
                            ->searchable()
                            // ツアーのほかのパターン（どの段でも）で選んだ公演日は出さない（このパターンで選んでいる日は残す）
                            ->options(fn (Get $get, $state, $record) => static::scheduleOptions($get('tour_id'), (array) $state, static::fesSourceId($get('tour_id')) ? false : $record?->id, [$get('tab_artist_id'), $get('tab_label')]))
                            // 常に出す。スケジュールが無い（ライブ情報の作成画面でまだライブが無いときも）ときは選択肢が空
                            ->live()
                            // 選んだ順ではなく、スケジュールの順（日付順）で保存する
                            ->dehydrateStateUsing(fn ($state, Get $get) => array_values(array_map(
                                [\App\Support\PatternTitle::class, 'key'],
                                \App\Support\PatternTitle::entries((array) $state, static::scheduleEntries($get('tour_id')))
                            )) ?: null)
                            ->columnSpanFull(),

                        // 1行（改行の入ったタイトルは無い）
                        Forms\Components\TextInput::make('subtitle')
                            ->label('タイトル')
                            ->maxLength(500)
                            ->columnSpanFull(),

                        // タブ：フェスの共演コーナーなど、本編とは別のタブに出す同じ公演の一部（日替わりとして比べない）。
                        // 既存のアーティストを選ぶと tab_artist_id、「＋」で入れた名前は登録せず tab_label（表示だけ）
                        Forms\Components\Select::make('_tab')
                            ->label('アーティスト・コーナー名')
                            // フェスのライブのときだけ（もう入っているパターンは、消せるようにフェスでなくても出す）
                            ->visible(function (Get $get, $record) {
                                $tour = filled($get('tour_id')) ? AdminData::query('concert')->find(static::fesSourceId($get('tour_id')) ?? $get('tour_id')) : static::draftTourModel();

                                return ($tour && (int) $tour->type === 2 && !empty($tour->fes))
                                    || filled($record?->tab_artist_id) || filled($record?->tab_label);
                            })
                            // 並びはアーティストの欄と同じ
                            ->options(fn () => AdminData::artistOptions())
                            ->searchable()
                            ->native(false)
                            ->live()
                            ->dehydrated(false)
                            ->afterStateHydrated(fn (Forms\Components\Select $component, $record) => $component->state($record?->tab_artist_id ?: ($record?->tab_label ?: null)))
                            ->getOptionLabelUsing(fn ($value) => is_numeric($value) ? (AdminData::query('artist')->find($value)?->name ?? $value) : $value)
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')->label('名前')->required()->maxLength(255),
                            ])
                            ->createOptionUsing(fn (array $data): string => trim($data['name']))
                            ->afterStateUpdated(function ($state, Forms\Set $set) {
                                $set('tab_artist_id', is_numeric($state) ? (int) $state : null);
                                $set('tab_label', filled($state) && !is_numeric($state) ? (string) $state : null);
                            }),
                        Forms\Components\Hidden::make('tab_artist_id'),
                        Forms\Components\Hidden::make('tab_label'),
                    ])
                    ->columns(2),

                Forms\Components\Tabs::make('setlist_input_mode')
                    ->contained(false)
                    // 開いているタブ（通常入力・一括入力）を URL に残し、再読み込みしても同じタブを開く
                    ->persistTabInQueryString('setlist-tab')
                    ->extraAttributes(['class' => 'setlist-input-tabs'])
                    // 一括入力の「通常入力に反映」が終わったら、通常入力のタブ（最初のタブ）を開く
                    ->extraAlpineAttributes(['x-on:setlist-bulk-applied.window' => 'tab = getTabs()[0]'])
                    ->tabs([
                        Forms\Components\Tabs\Tab::make('通常入力')
                            ->schema([
                // ライブ情報の編集画面の中では、外側の「セットリスト」と重なるので囲み・見出しを出さない
                ($embedded ? Forms\Components\Group::make() : Forms\Components\Section::make('セットリスト')->extraAttributes(['class' => 'setlist-input-frame']))
                    ->schema([
                        Forms\Components\Repeater::make('setlist')
                            ->live(debounce: 0)
                            ->label('本編')
                            ->schema([
                                Forms\Components\Hidden::make('_uuid')
                                    ->default(fn() => \Illuminate\Support\Str::uuid()->toString()),
                                Forms\Components\Hidden::make('as_text'),

                                // 曲名（横いっぱい）
                                Forms\Components\Select::make('song')
                                    ->label('曲名')
                                    ->options(fn(Get $get) => static::songOptions($get('../../_artist_id')))
                                    ->searchable()
                                    ->native(false)
                                    ->required(fn ($livewire, Get $get) => static::songRequired($livewire, $get))
                                    ->allowHtml()
                                    ->live()
                                    ->afterStateUpdated(function ($state, $set) {
                                        // 曲を差し替えても別表記・共演者は残す（手入力の印 as_text だけ決め直す）
                                        static::clearSongDetails($set, $state);
                                    })
                                    ->getOptionLabelUsing(function ($value) {
                                        if (is_numeric($value)) {
                                            $song = AdminData::query('song')->find($value);
                                            return $song ? static::songOptionLabel($song) : $value;
                                        }
                                        return $value;
                                    })
                                    ->createOptionForm([
                                        Forms\Components\TextInput::make('title')
                                            ->label('曲名')
                                            ->required()
                                            ->maxLength(255),
                                    ])
                                    ->createOptionUsing(function (array $data): string {
                                        return $data['title'];
                                    })
                                    ->columnSpanFull(),

                                // ⬇️ 詳細設定
                                Forms\Components\Section::make('詳細設定')
                                    ->schema([
                                        Forms\Components\Toggle::make('is_daily')
                                            ->label('日替わり (2曲目以降)')
                                            ->default(false)
                                            ->inline(false)
                                            ->live(),

                                        Forms\Components\Toggle::make('medley')
                                            ->label('メドレー (2曲目以降)')
                                            ->default(false)
                                            ->live()
                                            ->inline(false)
                                            ->live(),
                                        // メドレーにチェックしたときだけ出す（タイトルのあるメドレーは少ない）。メドレーのどの曲に入れても、メドレーの曲の上にタイトルの行を出し、曲番はその行に付ける
                                        Forms\Components\TextInput::make('medley_title')
                                            // 曲の一覧は打つたびにサーバーへ送る（live）ので、文字の欄だけは送らない（打っている途中で描き直されて入力が消えるため）
                                            ->live(condition: false)
                                            ->label('メドレーのタイトル')
                                            ->visible(fn (Forms\Get $get) => (bool) $get('medley'))
                                            ->maxLength(255),

                                        // 別表記は日替わり情報の隣、共演者・アーティストは表示形式の隣
                                        Forms\Components\Grid::make(2)->schema([
                                            static::dailyNoteInput(Forms\Components\TextInput::make('daily_note'))
                                                // 曲の一覧は打つたびにサーバーへ送る（live）ので、文字の欄だけは送らない（打っている途中で描き直されて入力が消えるため）
                                                ->live(condition: false)
                                                ->label('日替わり情報')
                                                ->placeholder('例: 1'),
                                            Forms\Components\TextInput::make('alternative_title')
                                                // 曲の一覧は打つたびにサーバーへ送る（live）ので、文字の欄だけは送らない（打っている途中で描き直されて入力が消えるため）
                                                ->live(condition: false)
                                                ->label('別表記')
                                                // 入力候補：その曲の盤の表記と、前に使った別表記（記号の違いだけのものは1つ）
                                                ->datalist(fn (Forms\Get $get) => \App\Support\SongVersions::forSong($get('song')))
                                                ->placeholder('例: I\'LL BE')
                                                ->maxLength(255),
                                        ])->columnSpanFull(),

                                        Forms\Components\Grid::make(2)->schema([
                                            Forms\Components\Select::make('featuring_type')
                                                ->label('表示形式')
                                                ->options([
                                                    'guest' => 'なし',
                                                    'artist' => 'スラッシュ',
                                                    // 共演したときだけ、曲のアーティスト欄（credit。例：絢香 × コブクロ）を「曲名 / アーティスト」で出す（ふだんは出さない）
                                                    'credit' => 'アーティスト表記あり',
                                                ])
                                                ->default('guest')
                                                ->placeholder('なし')
                                                ->selectablePlaceholder(false),
                                            Forms\Components\TextInput::make('featuring')
                                                // 曲の一覧は打つたびにサーバーへ送る（live）ので、文字の欄だけは送らない（打っている途中で描き直されて入力が消えるため）
                                                ->live(condition: false)
                                                ->label('共演者・アーティスト')
                                                ->maxLength(255),
                                        ])->columnSpanFull(),
                                    ])
                                    ->columns(2)
                                    ->collapsible()
                                    ->collapsed(fn (Forms\Get $get) => !\App\Filament\Resources\DbSetlistResource::hasSongDetails($get))
                                    ->columnSpanFull(),
                            ])
                            ->columns(1)
                            ->reorderable()
                            ->itemLabel(function (array $state, $component): ?string {
                                $items = $component->getState();
                                if (!is_array($items)) return '1';

                                $currentUuid = $state['_uuid'] ?? null;
                                if (!$currentUuid) return '?';

                                $number = 0;
                                foreach ($items as $item) {
                                    $isSkipped = !empty($item['is_daily']) || !empty($item['medley']);
                                    $uuid = $item['_uuid'] ?? null;

                                    if ($uuid === $currentUuid) {
                                        if ($isSkipped) {
                                            return '';
                                        } else {
                                            $number++;
                                            return (string)$number;
                                        }
                                    }

                                    if (!$isSkipped) {
                                        $number++;
                                    }
                                }

                                return '1';
                            })
                            ->addActionLabel('曲を追加')
                            ->columnSpanFull(),


                        // ──────────────── アンコール ────────────────
                        static::encoreGroupsField(),
                    ])
                    ->columns(1),
                            ]),
                        Forms\Components\Tabs\Tab::make('一括入力')
                            ->schema([
                                Forms\Components\Textarea::make('_bulk_input')
                                    ->label('本編・アンコール')
                                    ->rows(30)
                                    ->placeholder("曲名を1行ずつ入力\n\n")
                                    ->helperText(new HtmlString('本編とアンコールの間に空行を1行入力してください。<br>共演者は「曲名 #共演者」または「曲名 / アーティスト」。'))
                                    ->dehydrated(false)
                                    ->columnSpanFull(),
                                // 打つたびに反映すると、曲の行を全部作り直すので入力が止まる。ボタンを押したときだけ反映する
                                Forms\Components\Actions::make([
                                    static::bulkApplyAction(),
                                ])->columnSpanFull(),
                                Forms\Components\Hidden::make('_bulk_setlist_uuids')->default([])->dehydrated(false),
                                // 一括入力で新しく入った行（確認のダイアログはこの行だけを見る）
                                Forms\Components\Hidden::make('_bulk_added_uuids')->default([])->dehydrated(false),
                                Forms\Components\Hidden::make('_bulk_encore_uuids')->default([])->dehydrated(false),
                                Forms\Components\Hidden::make('_bulk_encore_items')->default([])->dehydrated(false),
                            ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                Tables\Columns\TextColumn::make('tour.artist.name')
                    ->label('アーティスト')
                    ->sortable()
                    ->searchable(),
                // 長いタイトルは短くして、全部はマウスを載せると出す（ライブの一覧と同じ）
                Tables\Columns\TextColumn::make('tour.title')
                    ->label('タイトル')
                    ->limit(32)
                    ->tooltip(fn ($state) => $state)
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('row')
                    ->label('段')
                    ->sortable(),
                Tables\Columns\TextColumn::make('order_no')
                    ->label('パターン')
                    ->sortable(),
                // 公演日（最初の公演と「他 N 公演」。縦に長くしない）とタイトル。検索はタイトルの文字で
                Tables\Columns\TextColumn::make('subtitle')
                    ->label('公演日・タイトル')
                    ->state(fn ($record) => \App\Support\PatternTitle::compactHtml($record))->html()
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('作成日')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('artist')
                    ->label('アーティスト')
                    ->options(fn() => AdminData::artistOptionsWithLives(true))
                    ->query(fn($query, array $data) =>
                        $data['value']
                            ? $query->whereHas('tour', fn($q) => $q->ofArtist($data['value']))
                            : $query
                    )
                    ->searchable(),
                // 種別・年はツアー（ライブ）のもの。年はツアーの初日の年
                Tables\Filters\SelectFilter::make('type')
                    ->label('種別')
                    ->options(fn () => DbConcertResource::typeFilterOptions())
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('tour', fn ($q) => DbConcertResource::whereTypeFilter($q, $data['value'])) : $query),
                Tables\Filters\SelectFilter::make('year')
                    ->label('年')
                    ->options(fn () => AdminData::query('concert')->whereNotNull('date1')->pluck('date1')
                        ->map(fn ($date) => (int) substr((string) $date, 0, 4))->filter()->unique()->sortDesc()
                        ->mapWithKeys(fn ($year) => [$year => (string) $year])->all())
                    ->query(fn ($query, array $data) => filled($data['value']) ? $query->whereHas('tour', fn ($q) => $q->whereYear('date1', (int) $data['value'])) : $query),
                Tables\Filters\SelectFilter::make('tour')
                    // 選択肢は読み書きしてよいツアーだけ（マイページの人は自分のツアー）。アーティスト・種別（フェスも）・年で絞り込んでいれば、それに合うツアーだけ
                    ->options(function ($livewire) {
                        $filters = $livewire->tableFilters ?? [];
                        $artistId = $filters['artist']['value'] ?? null;
                        $type = $filters['type']['value'] ?? null;
                        $year = $filters['year']['value'] ?? null;

                        return AdminData::query('concert')
                            ->when(filled($artistId), fn ($q) => $q->ofArtist($artistId))
                            ->when(filled($type), fn ($q) => DbConcertResource::whereTypeFilter($q, $type))
                            ->when(filled($year), fn ($q) => $q->whereYear('date1', (int) $year))
                            ->orderBy('date1', 'desc')->pluck('title', 'id')->all();
                    })
                    ->query(fn ($query, array $data) => filled($data['value']) ? $query->ofTour($data['value']) : $query)
                    ->label('ツアー')
                    ->searchable()
                    // 文字を入れなくても、開いたときに候補を出す
                    ->preload(),
            ])
            ->actions([
                Tables\Actions\ReplicateAction::make()
                    ->modalHidden()
                    ->beforeReplicaSaved(function ($replica) {
                        $maxOrderNo = (int) AdminData::query('setlist')->ofTour($replica->tour_id)
                            ->where('row', $replica->row)
                            ->max('order_no');
                        $replica->order_no = $maxOrderNo + 1;
                        $replica->subtitle = null;
                        $replica->schedule_dates = null;
                    })
                    ->after(function ($replica) {
                        redirect(static::getUrl('edit', ['record' => $replica]));
                    }),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            // 更新日時の新しい順。PostgreSQL は新しい順だと更新日時が空の行（古いデータ）をいちばん上に出すので、最後に回す
            ->defaultSort(fn ($query) => $query->orderByRaw($query->getModel()->getTable() . '.updated_at desc nulls last'));
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDbSetlists::route('/'),
            'manage-tour' => Pages\ManageTourSetlists::route('/tour/{tourId}'),
            'create' => Pages\CreateDbSetlist::route('/create'),
            'edit' => Pages\EditDbSetlist::route('/{record}/edit'),
        ];
    }

    // フェスのライブの「セットリストを追加」から開いた作成画面（?tour_id= がフェスのライブ）で、別のアーティストを選んだとき：
    // そのアーティストの同じフェスのライブがあればその id、無ければ「new:元のライブの id」（保存のときに作る）。フェスから開いていなければ null
    public static function fesTourFor($artistId, $sourceId): int|string|null
    {
        $source = static::fesSourceTour($sourceId);
        if (!$source || !$artistId) {
            return null;
        }
        if ((int) $artistId === (int) $source->artist_id) {
            return (int) $source->id;
        }
        $existing = static::fesTourOfArtist($source, (int) $artistId);

        return $existing ? (int) $existing->id : 'new:' . $source->id;
    }

    // タイトルの選択肢に足す「new:元のライブ」（そのアーティストに同じフェスのライブがまだ無いときだけ）
    public static function fesNewOption($artistId, $sourceId): array
    {
        $key = static::fesTourFor($artistId, $sourceId);

        return is_string($key) ? [$key => static::fesSourceTour($sourceId)->title . '（新しく作成）'] : [];
    }

    // 「new:123」なら 123（作る元のフェスのライブ）
    public static function fesSourceId($tourId): ?int
    {
        return is_string($tourId) && preg_match('/^new:(\d+)$/', $tourId, $m) ? (int) $m[1] : null;
    }

    // 「new:元のライブ」を、そのアーティストの同じフェスのライブにする（無ければ元のライブのタイトル・タイプ・フェス・日付・会場・スケジュールで作る）。作ったライブの id
    public static function createFesTour($tourId, $artistId): ?int
    {
        $sourceId = static::fesSourceId($tourId);
        $source = $sourceId && !AdminData::isMember() ? \App\Models\DbConcert::find($sourceId) : null;
        if (!$source || !$artistId || (int) $source->type !== 2 || !$source->fes) {
            return null;
        }
        $existing = static::fesTourOfArtist($source, (int) $artistId);
        if ($existing) {
            return (int) $existing->id;
        }

        return (int) \App\Models\DbConcert::create([
            'artist_id' => (int) $artistId,
            'title' => $source->title,
            'type' => $source->type,
            'fes' => true,
            'is_guest' => false,
            'date1' => $source->date1,
            'date2' => $source->date2,
            'venue' => $source->venue,
            'schedule' => $source->schedule,
        ])->id;
    }

    // 作成画面を開いたときのライブ（_fes_source。?tour_id=）が、フェスのライブ（タイプ 2・フェス）ならそのライブ（マイページの人は対象外）
    private static function fesSourceTour($sourceId): ?\App\Models\DbConcert
    {
        static $cache = [];
        $id = (int) $sourceId;
        if (!$id || AdminData::isMember()) {
            return null;
        }

        return $cache[$id] ??= (function () use ($id) {
            $tour = \App\Models\DbConcert::find($id);

            return $tour && (int) $tour->type === 2 && $tour->fes ? $tour : null;
        })();
    }

    // そのアーティストの、同じフェス（タイトルが同じ）のライブ
    private static function fesTourOfArtist(\App\Models\DbConcert $source, int $artistId): ?\App\Models\DbConcert
    {
        $key = \App\Support\FesLineup::key($source->title);

        return \App\Models\DbConcert::where('artist_id', $artistId)->get()
            ->first(fn ($c) => \App\Support\FesLineup::key($c->title) === $key);
    }

    // ツアーのスケジュールの公演（parseScheduleEntries。同じ日に何回かあるときは「1部」「2部」も）
    // ライブ情報の作成画面の中のセットリスト（まだライブが無い）で使う、入力中のライブ情報（スケジュール・開始日・終了日・会場・タイプ・フェス）
    public static ?array $draftTour = null;

    public static function draftTourModel(): ?\App\Models\DbConcert
    {
        return static::$draftTour === null ? null : (new \App\Models\DbConcert)->forceFill(static::$draftTour);
    }

    public static function scheduleEntries($tourId): array
    {
        // まだ作っていないフェスのライブ（「new:元のライブ」）は、元のライブのスケジュール
        $tourId = static::fesSourceId($tourId) ?? $tourId;
        // ライブ情報の作成画面の中では、入力中のスケジュール（無ければ入力中の開始日〜終了日と会場）
        $concert = $tourId ? AdminData::query('concert')->find($tourId) : static::draftTourModel();

        return $concert ? $concert->parseScheduleEntries() : [];
    }

    // 公演日の選択肢。キーは保存する形（「2026-05-30」「2000-04-06 1部」）、表示は「5.30 大阪城ホール 1部」。
    // 選んであるのにスケジュールに無い日（スケジュールを直した・「1部」がスケジュールに書かれていない日）も、消えないように選択肢に入れる
    // $patternId を渡すと、そのツアーのほかのパターンで選んだ公演日を外す（$selected にある日は残す）
    // $tab：編集中のパターンのタブ（[アーティスト id, 名前]）。本編のパターンは本編のほかのパターンの日を外す。
    // タブのパターンは、パターンごとに別のタブ（同じ名前でも）なので、ほかのパターンの日は外さない（タブは同じ公演の一部なので、本編と同じ日を選べる）
    public static function scheduleOptions($tourId, array $selected = [], $patternId = false, array $tab = [null, null]): array
    {
        $schedule = static::scheduleEntries($tourId);
        $tourId = static::fesSourceId($tourId) ? null : $tourId;
        $taken = [];
        if ($patternId !== false && $tourId) {
            $tabKey = fn ($artistId, $label) => filled(trim((string) $label)) ? 'l:' . trim((string) $label) : ($artistId ? 'a:' . $artistId : '');
            $mine = $tabKey(...$tab);
            $others = $mine !== '' ? collect() : AdminData::query('setlist')->ofTour($tourId)->when($patternId, fn ($q) => $q->whereKeyNot($patternId))
                ->get(['schedule_dates', 'tab_artist_id', 'tab_label'])
                ->filter(fn ($other) => $tabKey($other->tab_artist_id, $other->tab_label) === $mine)
                ->pluck('schedule_dates');
            $taken = array_flip(array_diff($others->flatten()->filter()->map(fn ($key) => (string) $key)->all(), $selected));
        }
        $options = [];
        foreach ($schedule as $entry) {
            $key = \App\Support\PatternTitle::key($entry);
            if (!isset($taken[$key])) {
                $options[$key] ??= \App\Support\PatternTitle::label($entry);
            }
        }
        foreach (\App\Support\PatternTitle::entries(array_diff($selected, array_keys($options)), $schedule) as $entry) {
            $options[\App\Support\PatternTitle::key($entry)] = \App\Support\PatternTitle::label($entry);
        }

        return $options;
    }

    // 会場名から、パターンタイトルに使う地名を決める。前は「スケジュールから選ぶ」でタイトルに「7.17 大阪1」と入れるのに使っていた。
    // 今は、前の形のタイトルを公演日（schedule_dates）に移すとき、日付のうしろの地名がその日の会場のものかを見るのに使う。config/venue_places.php（これまでのタイトルから集めた対応）に
    // あればそれ、無ければ会場名の頭の地名（「名古屋国際会議場」→名古屋）や「○○市」、分からなければ会場名のまま
    public static function venuePlace(string $venue): string
    {
        $map = config('venue_places', []);
        // 「※公演中止」のような注記は外す
        $venue = trim(preg_replace('/\s*※.*$/u', '', $venue));
        if ($venue === '' || isset($map[$venue])) {
            return $map[$venue] ?? '';
        }
        // 「盛岡市民文化ホール 大ホール」のように、知っている会場名にホール名などが付いているもの
        $known = array_filter(array_keys($map), fn ($name) => mb_strlen($name) >= 4 && str_starts_with($venue, $name));
        if ($known) {
            usort($known, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
            return $map[$known[0]];
        }
        $prefs = ['北海道', '青森', '岩手', '宮城', '秋田', '山形', '福島', '茨城', '栃木', '群馬', '埼玉', '千葉', '東京', '神奈川', '新潟', '富山', '石川', '福井', '山梨', '長野', '岐阜', '静岡', '愛知', '三重', '滋賀', '京都', '大阪', '兵庫', '奈良', '和歌山', '鳥取', '島根', '岡山', '広島', '山口', '徳島', '香川', '愛媛', '高知', '福岡', '佐賀', '長崎', '熊本', '大分', '宮崎', '鹿児島', '沖縄'];
        $placeNames = array_unique(array_merge(array_values($map), $prefs));
        usort($placeNames, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($placeNames as $place) {
            if ($place !== '' && str_starts_with($venue, $place)) {
                return $place;
            }
        }
        if (preg_match('/^([^\s市]{1,4}?)市/u', $venue, $m)) {
            return $m[1];
        }
        return $venue;
    }
}
