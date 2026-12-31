<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SlSetlistResource\Pages;
use App\Models\DbConcert;
use App\Models\DbSetlist;
use App\Models\DbSong;
use App\Models\SlSetlist;
use App\Models\SlSong;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class SlSetlistResource extends Resource
{
    // 管理者だけの画面
    use \App\Filament\Concerns\AdminOnly;

    protected static ?string $model = SlSetlist::class;

    protected static ?string $navigationIcon = 'heroicon-o-musical-note';

    protected static ?string $navigationLabel = 'セットリスト';

    protected static ?string $modelLabel = 'セットリスト';

    protected static ?string $navigationGroup = "Yuki's Setlists";

    protected static ?int $navigationSort = 10;

    // database にそのアーティストのツアーがあるか（タイトルを選ぶ欄にするか）
    private static function artistHasTours($artistId): bool
    {
        return filled($artistId) && DbConcert::where('artist_id', $artistId)->exists();
    }

    // ツアーのスケジュールの公演（「2006.02.05 Zepp Osaka (1部)」）。キーは「日付|会場|備考」。
    // 日付・会場は parseScheduleEntries（マイページと同じ読み方）で、行の終わりのかっこ書き（「(1部)」）は備考にする。
    // 年の見出しや年またぎを同じように読むため、1行ずつ足しながら読み、増えた公演をその行のものとする
    // $withRange：スケジュールを登録していないライブ（会場1つで毎日1公演のライブ）は、期間の毎日をその会場で選べるようにする（マイページと同じ）。
    // 作成・編集の「スケジュールから選択」だけ（スケジュールを直したときの会場合わせ syncVenuesFromSchedule では使わない。今あるセットリストの会場・備考を書き換えないように）
    private static function scheduleOptions($concertId, bool $withRange = false): array
    {
        $concert = $concertId ? DbConcert::find($concertId) : null;
        if (!$concert || (blank($concert->schedule) && !$withRange)) return [];
        if (blank($concert->schedule)) {
            $options = [];
            foreach ($concert->parseScheduleEntries() as $entry) {
                $options[$entry['date'] . '|' . $entry['venue'] . '|'] = \Illuminate\Support\Carbon::parse($entry['date'])->format('Y.m.d') . ' ' . $entry['venue'];
            }
            return $options;
        }
        $options = [];
        $lines = [];
        $count = 0;
        foreach (preg_split('/\r\n|\r|\n/', $concert->schedule) as $line) {
            $lines[] = $line;
            $entries = (clone $concert)->forceFill(['schedule' => implode("\n", $lines)])->parseScheduleEntries();
            $note = preg_match('/[（(]\s*([^（()）]+?)\s*[）)]\s*$/u', $line, $m) ? $m[1] : '';
            foreach (array_slice($entries, $count) as $entry) {
                $options[$entry['date'] . '|' . $entry['venue'] . '|' . $note] = \Illuminate\Support\Carbon::parse($entry['date'])->format('Y.m.d') . ' ' . $entry['venue'] . ($note !== '' ? " ({$note})" : '');
            }
            $count = count($entries);
        }
        return $options;
    }

    // 「スケジュールから選択」の公演（期間の毎日＝スケジュールが無いライブも出す）。作成画面では、もう登録した公演（pickRegisteredKeys）を候補から外す
    private static function pickOptions($concertId, ?string $operation): array
    {
        return self::scheduleOptions($concertId, true);
    }

    // フェスの「スケジュールから選択」に出す公演：Database の同じ名前のフェス（出演者全員のライブ）のスケジュールをまとめたもの
    private static function fesPickOptions(?string $title, ?string $operation): array
    {
        if (blank($title)) return [];
        $options = [];
        foreach (DbConcert::where('type', '2')->where('fes', true)->where('title', $title)->pluck('id') as $id) {
            $options += self::scheduleOptions($id, true);
        }
        ksort($options);

        return $options;
    }

    // 作成画面で、Yuki's Setlists にもう登録した公演（候補から外す）。[キー => true, …]。
    // 単独ライブは、そのライブに結び付いたセットリストと、そのアーティストの期間中のセットリスト。フェスは同じ名前のフェスのセットリスト
    private static function pickRegisteredKeys(Forms\Get $get, ?string $operation): array
    {
        if ($operation !== 'create') return [];
        $options = self::formPickOptions($get, $operation);
        if (!$options) return [];
        if ($get('fes')) {
            $setlists = \App\Models\SlSetlist::where('fes', true)->where('title', $get('title'))->get();
        } else {
            $concert = DbConcert::find($get('db_concert_id'));
            if (!$concert) return [];
            $setlists = \App\Models\SlSetlist::where('db_concert_id', $concert->id)
                ->orWhere(fn ($q) => $q->where('artist_id', $concert->artist_id)->where(fn ($f) => $f->where('fes', false)->orWhereNull('fes'))
                    ->whereDate('date', '>=', $concert->date1)->whereDate('date', '<=', $concert->date2 ?: $concert->date1))
                ->get();
        }
        $keys = [];
        foreach ($setlists as $setlist) {
            $key = self::matchScheduleKey($options, self::dateOf($setlist->date), $setlist->venue, $setlist->note);
            if ($key !== null) $keys[$key] = true;
        }

        return $keys;
    }

    // フォームの「スケジュールから選択」の公演（フェスはフェスのスケジュール、ほかは紐付けたツアーのスケジュール）
    private static function formPickOptions(Forms\Get $get, ?string $operation): array
    {
        return $get('fes') ? self::fesPickOptions($get('title'), $operation) : self::pickOptions($get('db_concert_id'), $operation);
    }

    // フォームの公演日（「2026-03-14」や、保存済みの日時「2026-03-13T15:00:00.000000Z」）を、日本時間の日付「2026-03-14」にする
    private static function dateOf($value): string
    {
        return \App\Filament\Forms\TypedDate::parse($value) ?? '';
    }

    private static function syncBulkLiveSongs($state, string $target, string $generatedState, $artistId, Forms\Get $get, Forms\Set $set): void
    {
        $chunks = is_array($state) ? $state : [$state];
        $titles = [];
        $blockStarts = [];
        foreach ($chunks as $chunkIndex => $chunk) {
            // 1行は [曲名, 共演者]（「曲名 #共演者」）
            $chunkTitles = array_values(array_filter(array_map(
                fn ($line) => static::splitBulkFeaturing(trim(preg_replace('/^\\s*(?:\\d+\\s*[.)．、]\\s*|[-*・]\\s*)/u', '', trim($line))), $artistId ? (int) $artistId : null),
                preg_split('/\\R/u', (string) $chunk) ?: []
            ), fn ($line) => $line[0] !== ''));
            if ($chunkTitles && $chunkIndex > 0) $blockStarts[] = count($titles);
            $titles = array_merge($titles, $chunkTitles);
        }

        $generatedUuids = (array) $get('data.' . $generatedState, true);
        $currentItems = array_values((array) $get('data.' . $target, true));
        $generatedItems = array_values(array_filter($currentItems, fn ($item) => in_array($item['_uuid'] ?? null, $generatedUuids, true)));
        $baseItems = array_values(array_filter($currentItems, function ($item) use ($generatedUuids) {
            return !in_array($item['_uuid'] ?? null, $generatedUuids, true)
                && (filled($item['song'] ?? null) || filled($item['alternative_title'] ?? null) || filled($item['featuring'] ?? null) || filled($item['medley_title'] ?? null) || !empty($item['encore_block_start']));
        }));

        $preservedByTitle = [];
        foreach ($generatedItems as $item) {
            // 打った表記（別表記に入れたもの）があればそれ、無ければ曲名で、同じ行かを見分ける
            $title = filled($item['alternative_title'] ?? null) ? (string) $item['alternative_title'] : static::bulkSongTitle($item['song'] ?? null);
            $preservedByTitle[$title][] = $item;
        }

        $newItems = [];
        $added = (array) $get('data._bulk_added_uuids', true);
        foreach ($titles as $index => [$title, $featuring, $featuringType]) {
            if (!empty($preservedByTitle[$title])) {
                $item = array_shift($preservedByTitle[$title]);
            } else {
                // 一括入力で新しく入った行（確認のダイアログと新しい曲の登録は、この行だけを見る）
                $item = static::bulkItem($title, static::songArtistFor($title, $featuring, $featuringType, $artistId ? (int) $artistId : null));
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

    private static function syncBulkLiveSetlist($state, Forms\Get $get, Forms\Set $set): void
    {
        $sections = preg_split('/\\R[ \\t]*\\R/u', trim((string) $state)) ?: [];
        $artistId = $get('data.artist_id', true);
        static::syncBulkLiveSongs(array_slice($sections, 0, 1), 'setlist', '_bulk_setlist_uuids', $artistId, $get, $set);
        $set('data._bulk_encore_items', \App\Support\EncoreFormGroups::toItems((array) $get('data._encore_groups', true)), true);
        static::syncBulkLiveSongs(array_slice($sections, 1), '_bulk_encore_items', '_bulk_encore_uuids', $artistId, $get, $set);
        $set('data._encore_groups', \App\Support\EncoreFormGroups::fromItems((array) $get('data._bulk_encore_items', true)), true);
    }

    // フェスの1行の曲：出演者のまとまりはその中の曲、混合フェスの曲はその行
    private static function fesSongItems(array $block): array
    {
        return ($block['type'] ?? 'block') === 'song' ? [$block] : array_values((array) ($block['songs'] ?? []));
    }

    // 混合フェスの形か（曲があって、全部が曲ごとの行）
    // 作成画面：「スケジュールから選択」の候補（登録済みを外したもの）が1つだけなら、それを選んで公演日・会場・備考を入れる
    private static function autoPickSchedule(Forms\Get $get, Forms\Set $set): void
    {
        if (filled($get('_schedule_pick'))) return;
        $options = array_diff_key(self::formPickOptions($get, 'create'), self::pickRegisteredKeys($get, 'create'));
        if (count($options) !== 1) return;
        $key = (string) array_key_first($options);
        [$date, $venue, $note] = explode('|', $key, 3) + [2 => ''];
        $set('_schedule_pick', $key);
        $set('date', \App\Filament\Forms\TypedDate::display($date));
        $set('venue', $venue);
        $set('note', $note !== '' ? $note : null);
    }

    // 出演者のセトリを曲ごとの行（曲ごとにその出演者）にして、混合フェスの入力に入れる（保存するまで書き換えない）
    private static function convertToMixedFes(Forms\Get $get, Forms\Set $set): void
    {
        $setlist = static::flattenFesBlocks((array) $get('fes_setlist'));
        $encore = static::flattenFesBlocks((array) $get('fes_encore'));
        $set('fes_setlist', \App\Support\RepeaterKeys::byUuid($setlist));
        $set('fes_encore', \App\Support\RepeaterKeys::byUuid($encore));
        $set('_bulk_fes_setlist_uuids', array_column($setlist, '_uuid'));
        $set('_bulk_fes_encore_uuids', array_column($encore, '_uuid'));
        $set('_bulk_fes_input', static::bulkMixedText($setlist, $encore));
    }

    public static function isMixedFesItems(array $setlist, array $encore): bool
    {
        $items = array_merge(array_values($setlist), array_values($encore));

        return $items !== [] && collect($items)->every(fn ($item) => ($item['type'] ?? 'song') === 'song');
    }

    // 混合フェスの曲の「詳細設定」（単独ライブと同じ。表示形式「スラッシュ」で、共演者・アーティストに歌ったアーティストを入れる）
    public static function mixedSongDetails(): Forms\Components\Section
    {
        return Forms\Components\Section::make('詳細設定')->schema([
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\Toggle::make('medley')->label('メドレー (2曲目以降)')->inline(false)->default(false)->live(),
                // 別表記はメドレーの右隣
                Forms\Components\TextInput::make('alternative_title')->label('別表記')->datalist(fn (Forms\Get $get) => \App\Support\SongVersions::forSlSong($get('song')))->maxLength(255),
                Forms\Components\TextInput::make('medley_title')->label('メドレーのタイトル')
                    ->visible(fn (Forms\Get $get) => (bool) $get('medley'))->maxLength(255)->columnSpanFull(),
            ]),
            // 共演者・アーティストは表示形式の隣
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\Select::make('featuring_type')->label('表示形式')->options([
                    'guest' => 'なし',
                    'artist' => 'スラッシュ',
                    'credit' => 'アーティスト表記あり',
                ])->default('guest')->placeholder('なし')->selectablePlaceholder(false),
                Forms\Components\TextInput::make('featuring')->label('共演者・アーティスト')->maxLength(255),
            ]),
        ])->collapsible()->collapsed(fn (Forms\Get $get) => !\App\Filament\Resources\DbSetlistResource::hasSongDetails($get))->compact()->columnSpanFull();
    }

    // 曲を選んだら、アーティストをその曲のアーティスト（帰属元）にする
    public static function setSongOwner($song, Forms\Set $set): void
    {
        if (is_numeric($song) && ($owner = SlSong::whereKey((int) $song)->value('artist_id'))) {
            $set('artist', (int) $owner);
        }
    }

    // 混合フェスの一括入力の1行を曲の行にする。アーティストはその曲の帰属元（曲のアーティスト。見つからない新しい曲は「/」の後ろの1人目）。
    // 「/」の後ろ（$names）は歌ったアーティストで、共演者・アーティストに表示形式「スラッシュ」で入れる。「#」は共演者（表示形式「なし」）。
    // 今ある曲で「/」も「#」も無ければ、共演者・アーティストと表示形式はそのまま
    public static function mixedBulkLine(array $item, array $names, ?string $hash, ?int $ownerGuess, bool $preserved): array
    {
        unset($item['co_artists'], $item['artists']);
        $item['type'] = 'song';
        $owner = is_numeric($item['song'] ?? null) ? SlSong::whereKey((int) $item['song'])->value('artist_id') : null;
        if ($owner) {
            $item['artist'] = (string) $owner;
        } elseif (!$preserved || blank($item['artist'] ?? null)) {
            // 見つからない新しい曲は「/」の後ろの1人目の曲（まだ登録されていないアーティストは「new:名前」。保存するときに作る）
            $first = $names[0] ?? null;
            $firstId = $first !== null ? \App\Models\Artist::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$first])->value('id') : null;
            $item['artist'] = $ownerGuess ? (string) $ownerGuess
                : ($firstId ? (string) $firstId : ($first !== null ? static::NEW_ARTIST_PREFIX . $first : null));
        }
        if ($names !== []) {
            $item['featuring'] = implode(', ', $names) . ($hash !== null ? ' ' . $hash : '');
            $item['featuring_type'] = 'artist';
        } elseif ($hash !== null || !$preserved) {
            $item['featuring'] = $hash;
            $item['featuring_type'] = 'guest';
        }

        return $item;
    }

    // 混合フェスの曲のアーティストは1人。$performers（id か「new:名前」）の1人目をアーティストに、2人目からは共演者の文字（「& 名前 & 名前」）の頭に
    public static function singleSinger(array $performers, ?string $featuring): array
    {
        $performers = array_values(array_filter($performers, fn ($v) => filled($v)));
        $others = collect(array_slice($performers, 1))
            ->map(fn ($v) => static::newArtistName($v) ?? (is_numeric($v) ? \App\Models\Artist::whereKey((int) $v)->value('name') : null))
            ->filter()->map(fn ($name) => '& ' . $name)->implode(' ');
        $featuring = trim($others . (filled($featuring) ? ' ' . $featuring : ''));

        return [isset($performers[0]) ? (string) $performers[0] : null, $featuring !== '' ? $featuring : null];
    }

    // 出演者のまとまりを、曲ごとの行にする（曲ごとに、そのまとまりのアーティスト）。曲ごとの行はそのまま。アンコールの区切りは1曲目に
    public static function flattenFesBlocks(array $items): array
    {
        $result = [];
        foreach (array_values($items) as $item) {
            $item = (array) $item;
            if (($item['type'] ?? 'block') !== 'block') {
                unset($item['mixed_block_start'], $item['corner_label']);
                if (!empty($item['co_artists']) || count((array) ($item['artists'] ?? [])) > 1) {
                    [$item['artist'], $item['featuring']] = static::singleSinger(
                        array_values(array_unique(array_map('strval', array_merge(static::performerState($item['artist'] ?? null, $item['co_artists'] ?? null), (array) ($item['artists'] ?? []))))), $item['featuring'] ?? null);
                }
                unset($item['co_artists'], $item['artists']);
                $result[] = $item;
                continue;
            }
            $ids = array_values(array_unique(array_map('intval', array_filter(
                array_merge(\App\Support\Performers::ids($item), (array) ($item['artists'] ?? [])), 'is_numeric'))));
            foreach (array_values((array) ($item['songs'] ?? [])) as $i => $song) {
                // アーティストは曲の帰属元（無ければそのまとまりのアーティスト）。歌ったのはそのまとまりの出演者（表示形式「スラッシュ」）
                $owner = is_numeric($song['song'] ?? null) ? SlSong::whereKey((int) $song['song'])->value('artist_id') : null;
                $singers = collect($ids)->map(fn ($id) => \App\Models\Artist::whereKey($id)->value('name'))->filter()->implode(', ');
                $own = trim((string) ($song['featuring'] ?? ''));
                // 曲にもう「スラッシュ」の共演者・アーティストがあれば、それが歌ったアーティストの書き方なのでそのまま
                $featuring = ($song['featuring_type'] ?? 'guest') === 'artist' && $own !== ''
                    ? $own
                    : trim($singers . ($own !== '' ? ' ' . $own : ''));
                $row = array_merge((array) $song, [
                    'type' => 'song',
                    'artist' => $owner ? (string) $owner : (isset($ids[0]) ? (string) $ids[0] : null),
                    'featuring' => $featuring !== '' ? $featuring : null,
                    'featuring_type' => $featuring !== '' ? 'artist' : ($song['featuring_type'] ?? 'guest'),
                ]);
                unset($row['co_artists'], $row['artists'], $row['encore_block_start']);
                if ($i === 0 && !empty($item['encore_block_start'])) $row['encore_block_start'] = true;
                $result[] = $row;
            }
        }

        return $result;
    }

    // Database のそのフェス（イベント）が混合フェスか。Database に無ければ null
    public static function isMixedFesTitle(?string $title): ?bool
    {
        $concerts = filled($title) ? DbConcert::where('type', '2')->where('fes', true)->where('title', $title)->get() : collect();
        if ($concerts->isEmpty()) return null;

        return $concerts->contains(fn ($c) => $c->is_guest && blank($c->guest_of));
    }

    // フェスのまとまり・混合フェスの曲の「アーティスト」の選択肢（全アーティスト）
    public static function fesArtistOptions(?string $title, array $state): array
    {
        static $cache = [];
        $key = (string) $title . '|' . json_encode(array_values($state));
        if (isset($cache[$key])) return $cache[$key];
        // 全アーティストから選ぶ
        $options = \App\Models\Artist::orderBy('id')->pluck('name', 'id')->all();
        // 今入っている人は、出演者に無くても出す
        $current = collect($state)->filter(fn ($v) => is_numeric($v) && !isset($options[(int) $v]))->map(fn ($v) => (int) $v)->all();

        return $cache[$key] = $options + ($current ? \App\Models\Artist::whereIn('id', $current)->pluck('name', 'id')->all() : []);
    }

    // 出演者のセットリストの曲（「セットリストを編集」のダイアログの通常入力。歌った人は同じダイアログの artist）
    public static function fesBlockSongsRepeater(): Forms\Components\Repeater
    {
        return Forms\Components\Repeater::make('songs')
                                    ->hiddenLabel()
                                    ->schema([
                                        Forms\Components\Hidden::make('_uuid')
                                            ->default(fn() => \Illuminate\Support\Str::uuid()->toString()),
                                        Forms\Components\Select::make('song')
                                            ->label('曲名')
                                            ->required()
                                            ->afterStateHydrated(fn(Forms\Components\Select $component, $state) => $component->state($state !== null ? (int)$state : null))
                                            ->options(fn() => static::songOptionsWithUnlinkedDbSongs())
                                            ->searchable()
                                            ->native(false)
                                            ->live()
                                            ->afterStateUpdated(function ($state, $set) {
                                        $set('song', static::resolveSongOptionValue($state));
                                        // 曲を差し替えても別表記・共演者は残す
                                        DbSetlistResource::clearSongDetails($set);
                                    })
                                            ->createOptionForm([
                                                Forms\Components\TextInput::make('title')
                                                    ->label('曲名')
                                                    ->required()
                                                    ->maxLength(255),
                                            ])
                                            ->createOptionUsing(function (array $data, Forms\Get $get): int {
                                                $artistId = $get('../../artist');
                                                $song = \App\Models\SlSong::firstOrCreate(
                                                    ['title' => $data['title'], 'artist_id' => $artistId],
                                                    []
                                                );
                                                return $song->id;
                                            })
                                            ->columnSpanFull(),
                                        // 単独ライブと同じく、曲名以外の設定は「詳細設定」に折りたたむ
                                        Forms\Components\Section::make('詳細設定')
                                            ->schema([
                                            Forms\Components\Grid::make(2)->schema([
                                                Forms\Components\Toggle::make('medley')
                                                    ->label('メドレー (2曲目以降)')
                                                    ->inline(false)
                                                    ->default(false)
                                                    ->live()
                                                    ->dehydrated(),
                                                // 別表記はメドレーの右隣
                                                Forms\Components\TextInput::make('alternative_title')
                                                    ->label('別表記')
                                                    // 入力候補：その曲の盤の表記と、前に使った別表記（記号の違いだけのものは1つ）
                                                    ->datalist(fn (Forms\Get $get) => \App\Support\SongVersions::forSlSong($get('song')))
                                                    ->maxLength(255)
                                                    ->dehydrated(),
                                                // メドレーにチェックしたときだけ出す（タイトルのあるメドレーは少ない）。メドレーのどの曲に入れても、メドレーの曲の上にタイトルの行を出し、曲番はその行に付ける
                                                Forms\Components\TextInput::make('medley_title')
                                                    ->label('メドレーのタイトル')
                                                    ->visible(fn (Forms\Get $get) => (bool) $get('medley'))
                                                    ->maxLength(255)->columnSpanFull(),
                                            ]),
                                            // 共演者は表示形式の隣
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
                                                    ->selectablePlaceholder(false)
                                                    ->dehydrated(),
                                                Forms\Components\TextInput::make('featuring')
                                                    ->label('共演者')
                                                    ->maxLength(255)
                                                    ->dehydrated(),
                                            ]),
                                            ])
                                            ->collapsible()
                                            ->collapsed(fn (Forms\Get $get) => !\App\Filament\Resources\DbSetlistResource::hasSongDetails($get))
                                            ->compact()
                                            ->columnSpanFull(),
                                    ])
                                    ->columns(1)
                                    ->defaultItems(1)
                                    ->reorderable()
                                    // 曲番：公開ページと同じく、ブロックごとに1から（メドレーの2曲目以降は番号なし）
                                    ->itemLabel(function (array $state, $component): ?string {
                                        $number = 0;
                                        foreach ((array) $component->getState() as $item) {
                                            if (empty($item['medley'])) {
                                                $number++;
                                            }
                                            if (($item['_uuid'] ?? null) === ($state['_uuid'] ?? null)) {
                                                return empty($item['medley']) ? (string) $number : '';
                                            }
                                        }
                                        return (string) ($number + 1);
                                    })
                                    ->addActionLabel('曲を追加')
            ->defaultItems(0)
            ->columnSpanFull();
    }

    // 出演者のセットリストのダイアログ（通常入力・一括入力）。App\Filament\Resources\SlSetlistResource\Pages\Concerns\EditsFesLineup
    public static function fesBlockSetlistForm(): array
    {
        return [
            Forms\Components\Hidden::make('artist'),
            Forms\Components\Hidden::make('_added')->default([]),
            Forms\Components\Tabs::make('fes_block_input_mode')
                ->contained(false)
                // 一括入力の「通常入力に反映」が終わったら、通常入力のタブ（最初のタブ）を開く
                ->extraAlpineAttributes(['x-on:setlist-bulk-applied.window' => 'tab = getTabs()[0]'])
                ->tabs([
                    Forms\Components\Tabs\Tab::make('通常入力')->schema([static::fesBlockSongsRepeater()]),
                    Forms\Components\Tabs\Tab::make('一括入力')->schema([
                        Forms\Components\Textarea::make('_bulk')
                            ->hiddenLabel()
                            ->rows(15)
                            ->placeholder("曲名を1行ずつ入力")
                            ->helperText(new HtmlString('共演者は「曲名 #共演者」または「曲名 / アーティスト名」。')),
                        Forms\Components\Actions::make([
                            Forms\Components\Actions\Action::make('applyBlockBulk')
                                ->label('通常入力に反映')
                                ->action(function (Forms\Get $get, Forms\Set $set, $livewire) {
                                    static::applyBlockBulk($get, $set);
                                    $livewire->dispatch('setlist-bulk-applied');
                                }),
                        ])->key('blockBulkActions'),
                    ]),
                ]),
        ];
    }

    // 曲ごとにアーティストを付けるまとまり（混合フェス）のページの入力（通常入力・一括入力）。EditFesPerformer
    public static function fesSongRunForm(): array
    {
        return [
            Forms\Components\Hidden::make('_added')->default([]),
            Forms\Components\Tabs::make('fes_songs_input_mode')
                ->contained(false)
                // 一括入力の「通常入力に反映」が終わったら、通常入力のタブ（最初のタブ）を開く
                ->extraAlpineAttributes(['x-on:setlist-bulk-applied.window' => 'tab = getTabs()[0]'])
                ->tabs([
                    Forms\Components\Tabs\Tab::make('通常入力')->schema([
                        Forms\Components\Repeater::make('items')
                            ->hiddenLabel()
                            ->schema([
                                Forms\Components\Hidden::make('_uuid')
                                    ->default(fn () => \Illuminate\Support\Str::uuid()->toString()),
                                Forms\Components\Hidden::make('type')->default('song'),
                                Forms\Components\Select::make('song')
                                    ->label('曲名')
                                    ->required()
                                    ->options(fn () => static::songOptionsWithUnlinkedDbSongs())
                                    ->afterStateHydrated(fn (Forms\Components\Select $component, $state) => $component->state(is_numeric($state) ? (int) $state : $state))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->afterStateUpdated(function ($state, $set, Forms\Get $get) {
                                        $set('song', static::resolveSongOptionValue($state));
                                        DbSetlistResource::clearSongDetails($set);
                                        static::setSongOwner($get('song'), $set);
                                    })
                                    ->createOptionForm([
                                        Forms\Components\TextInput::make('title')->label('曲名')->required()->maxLength(255),
                                    ])
                                    ->createOptionUsing(fn (array $data, Forms\Get $get): int => \App\Models\SlSong::firstOrCreate(
                                        ['title' => $data['title'], 'artist_id' => is_numeric($get('artist')) ? (int) $get('artist') : null], []
                                    )->id),
                                // その曲のアーティスト（1人）。一緒に歌った人は「共演者」（詳細設定）に文字で入れる
                                Forms\Components\Select::make('artist')
                                    ->label('アーティスト')
                                    ->options(fn ($state) => static::fesArtistOptions(null, is_numeric($state) ? [$state] : [])
                                        // 一括入力で入れた、まだ登録されていないアーティスト（登録するときに作る）
                                        + (static::newArtistName($state) !== null ? [$state => static::newArtistName($state) . '（新規）'] : []))
                                    ->afterStateHydrated(fn (Forms\Components\Select $component, $state) => $component->state(is_numeric($state) ? (int) $state : $state))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->columnSpan(1),
                                static::mixedSongDetails(),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->reorderable()
                            ->itemLabel(function (array $state, $component): ?string {
                                $number = 0;
                                foreach ((array) $component->getState() as $item) {
                                    if (empty($item['medley'])) $number++;
                                    if (($item['_uuid'] ?? null) === ($state['_uuid'] ?? null)) {
                                        return empty($item['medley']) ? (string) $number : '';
                                    }
                                }

                                return (string) ($number + 1);
                            })
                            ->addActionLabel('曲を追加')
                            ->columnSpanFull(),
                    ]),
                    Forms\Components\Tabs\Tab::make('一括入力')->schema([
                        Forms\Components\Textarea::make('_bulk')
                            ->hiddenLabel()
                            ->rows(20)
                            ->placeholder("曲名 / アーティスト")
                            ->helperText(new HtmlString('アーティストは「曲名 / アーティスト名」。共演者は「曲名 #共演者」。')),
                        Forms\Components\Actions::make([
                            Forms\Components\Actions\Action::make('applySongRunBulk')
                                ->label('通常入力に反映')
                                ->action(function (Forms\Get $get, Forms\Set $set, $livewire) {
                                    static::applySongRunBulk($get, $set);
                                    $livewire->dispatch('setlist-bulk-applied');
                                }),
                        ])->key('songRunBulkActions'),
                    ]),
                ]),
        ];
    }

    // 曲ごとのまとまりの一括入力を、通常入力の曲にする（1行1曲「曲名 / アーティスト, アーティスト」）。今ある曲は同じ曲名なら残す
    public static function applySongRunBulk(Forms\Get $get, Forms\Set $set): void
    {
        $preserved = [];
        foreach ((array) $get('items') as $item) {
            $preserved[static::bulkLineTitle((array) $item)][] = (array) $item;
        }
        $added = (array) $get('_added');
        $items = [];
        $unmatched = [];
        foreach (preg_split('/\R/u', (string) $get('_bulk')) ?: [] as $line) {
            $line = trim(preg_replace('/^\s*(?:\d+\s*[.)．、]\s*|[-*・]\s*)/u', '', trim($line)));
            if ($line === '') continue;
            $names = [];
            $featuring = null;
            if (preg_match('/^(.+)\s\/\s+(.+)$/u', $line, $m)) {
                $line = trim($m[1]);
                // 「曲名 / アーティスト #共演者」の「#」から後ろは共演者
                if (preg_match('/^(.*?)\s+#\s*(.*)$/u', $m[2], $f)) {
                    [$m[2], $featuring] = [$f[1], trim($f[2]) !== '' ? trim($f[2]) : null];
                }
                $names = array_values(array_filter(array_map('trim', preg_split('/[,、，]/u', $m[2]) ?: []), fn ($n) => $n !== ''));
            }
            // 「#」の後ろは共演者。ただし今ある曲の曲名そのもの（「Real Face #2」など）ならその曲
            if ($featuring === null && empty($preserved[$line]) && preg_match('/^(.*?)\s+#\s*(.*)$/u', $line, $f)) {
                [$line, $featuring] = [trim($f[1]), trim($f[2]) !== '' ? trim($f[2]) : null];
            }
            if ($line === '') continue;
            $isPreserved = !empty($preserved[$line]);
            $ownerGuess = null;
            if ($isPreserved) {
                $item = array_shift($preserved[$line]);
            } else {
                $ownerGuess = static::songArtistFor($line, implode(',', $names), 'artist', null);
                $item = static::bulkItem($line, $ownerGuess);
                $added[] = $item['_uuid'];
                if (!is_numeric($item['song'])) $unmatched[] = $line;
            }
            $items[] = static::mixedBulkLine($item, $names, $featuring, $ownerGuess, $isPreserved);
        }
        $set('items', \App\Support\RepeaterKeys::byUuid($items));
        $set('_added', array_values(array_unique($added)));
        if ($unmatched) {
            \Filament\Notifications\Notification::make()
                ->title('未登録の楽曲があります')
                ->body('保存すると新しく登録します：' . implode('、', $unmatched))
                ->warning()
                ->send();
        }
    }

    // 出演者ごとの一括入力（出演者のまとまりの中。ふつうのライブの一括入力と同じ書き方）
    private static function blockBulkSection(): Forms\Components\Section
    {
        return Forms\Components\Section::make('一括入力')
            ->schema([
                Forms\Components\Textarea::make('_bulk')
                    ->hiddenLabel()
                    ->rows(10)
                    ->placeholder("曲名を1行ずつ入力")
                    ->helperText(new HtmlString('共演者は「曲名 #共演者」または「曲名 / アーティスト名」。'))
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Forms\Components\Textarea $component, Forms\Get $get) => $component->state(implode("\n", array_values(array_filter(array_map(fn ($item) => static::bulkLineText((array) $item), (array) $get('songs')), fn ($l) => $l !== ''))))),
                Forms\Components\Actions::make([
                    Forms\Components\Actions\Action::make('applyBlockBulk')
                        ->label('通常入力に反映')
                        ->action(fn (Forms\Get $get, Forms\Set $set) => static::applyBlockBulk($get, $set)),
                ]),
            ])
            ->collapsible()
            ->collapsed()
            ->compact()
            ->hidden(fn (Forms\Get $get) => $get('type') !== 'block')
            ->columnSpanFull();
    }

    // 出演者ごとの一括入力を、そのまとまりの曲にする。曲は、その出演者（とそのバンド）の曲から探す。今ある曲は同じ曲名なら残す（メドレーなどの設定を消さない）
    private static function applyBlockBulk(Forms\Get $get, Forms\Set $set): void
    {
        $artistId = is_numeric($get('artist')) ? (int) $get('artist') : null;
        $preserved = [];
        foreach ((array) $get('songs') as $item) {
            $preserved[static::bulkLineTitle((array) $item)][] = (array) $item;
        }
        $items = [];
        $added = (array) $get('_added');
        $unmatched = [];
        foreach (preg_split('/\\R/u', (string) $get('_bulk')) ?: [] as $line) {
            [$title, $featuring, $featuringType] = static::splitBulkFeaturing(trim(preg_replace('/^\\s*(?:\\d+\\s*[.)．、]\\s*|[-*・]\\s*)/u', '', trim($line))), $artistId);
            if ($title === '') continue;
            if (!empty($preserved[$title])) {
                $item = array_shift($preserved[$title]);
            } else {
                $item = static::bulkItem($title, static::songArtistFor($title, $featuring, $featuringType, $artistId));
                $added[] = $item['_uuid'];
                if (!is_numeric($item['song'])) $unmatched[] = $title;
            }
            $item['featuring'] = $featuring;
            $item['featuring_type'] = $featuring !== null ? $featuringType : (($item['featuring_type'] ?? 'guest') === 'artist' ? 'guest' : ($item['featuring_type'] ?? 'guest'));
            $items[] = $item;
        }
        $set('songs', \App\Support\RepeaterKeys::byUuid($items));
        $set('_added', array_values(array_unique($added)));
        if ($unmatched) {
            \Filament\Notifications\Notification::make()
                ->title('未登録の楽曲があります')
                ->body('保存すると新しく登録します：' . implode('、', $unmatched))
                ->warning()
                ->send();
        }
    }

    // 混合フェスの一括入力：1行が1曲（「曲名 / 歌った人, 歌った人」）。空行で本編とアンコール（2つ目からのアンコールも空行）
    private static function syncBulkMixedSetlist(string $text, Forms\Get $get, Forms\Set $set): void
    {
        $sections = preg_split('/\\R[ \\t]*\\R/u', trim($text)) ?: [];
        $added = (array) $get('_bulk_fes_added_uuids');
        foreach (['fes_setlist' => [array_slice($sections, 0, 1), '_bulk_fes_setlist_uuids'], 'fes_encore' => [array_slice($sections, 1), '_bulk_fes_encore_uuids']] as $field => [$chunks, $generatedState]) {
            $generated = (array) $get($generatedState);
            $current = array_values((array) $get($field));
            $base = array_values(array_filter($current, fn ($item) => !in_array($item['_uuid'] ?? null, $generated, true)));
            $preserved = [];
            foreach ($current as $item) {
                if (in_array($item['_uuid'] ?? null, $generated, true)) $preserved[static::bulkLineTitle((array) $item)][] = (array) $item;
            }
            $items = [];
            foreach (array_values($chunks) as $chunkIndex => $chunk) {
                $first = true;
                foreach (preg_split('/\\R/u', (string) $chunk) ?: [] as $line) {
                    $line = trim(preg_replace('/^\\s*(?:\\d+\\s*[.)．、]\\s*|[-*・]\\s*)/u', '', trim($line)));
                    if ($line === '') continue;
                    $names = [];
                    $featuring = null;
                    if (preg_match('/^(.+)\\s\\/\\s+(.+)$/u', $line, $m)) {
                        $line = trim($m[1]);
                        // 「曲名 / アーティスト #共演者」の「#」から後ろは共演者
                        if (preg_match('/^(.*?)\\s+#\\s*(.*)$/u', $m[2], $f)) {
                            [$m[2], $featuring] = [$f[1], trim($f[2]) !== '' ? trim($f[2]) : null];
                        }
                        $names = array_values(array_filter(array_map('trim', preg_split('/[,、，]/u', $m[2]) ?: []), fn ($n) => $n !== ''));
                    }
                    if ($featuring === null && preg_match('/^(.*?)\\s+#\\s*(.*)$/u', $line, $f)) {
                        [$line, $featuring] = [trim($f[1]), trim($f[2]) !== '' ? trim($f[2]) : null];
                    }
                    if ($line === '') continue;
                    $isPreserved = !empty($preserved[$line]);
                    $ownerGuess = null;
                    if ($isPreserved) {
                        $item = array_shift($preserved[$line]);
                    } else {
                        $ownerGuess = static::songArtistFor($line, implode(',', $names), 'artist', null);
                        $item = static::bulkItem($line, $ownerGuess);
                        $added[] = $item['_uuid'];
                    }
                    $item = static::mixedBulkLine($item, $names, $featuring, $ownerGuess, $isPreserved);
                    if ($field === 'fes_encore' && $first && $chunkIndex > 0) {
                        $item['encore_block_start'] = true;
                    } else {
                        unset($item['encore_block_start']);
                    }
                    $first = false;
                    $items[] = $item;
                }
            }
            $set($field, \App\Support\RepeaterKeys::byUuid(array_merge($base, $items), 'songs'));
            $set($generatedState, array_column($items, '_uuid'));
        }
        $set('_bulk_fes_added_uuids', array_values(array_unique($added)));
    }

    // 混合フェスの登録済みの曲を、一括入力の書き方にする（「曲名 / 歌った人, 歌った人」。本編とアンコールの間は空行1行）
    public static function bulkMixedText(array $setlist, array $encore): string
    {
        $line = function ($item) {
            // 表示形式「スラッシュ」は「曲名 / 共演者・アーティスト」
            if (($item['featuring_type'] ?? 'guest') === 'artist' && filled($item['featuring'] ?? null)) {
                $title = static::bulkLineTitle((array) $item);

                return $title === '' ? '' : $title . ' / ' . $item['featuring'];
            }
            $names = collect(static::performerState($item['artist'] ?? null, $item['co_artists'] ?? null))
                ->map(fn ($v) => static::newArtistName($v) ?? (is_numeric($v) ? \App\Models\Artist::whereKey($v)->value('name') : null))->filter()->implode(', ');
            $title = static::bulkLineTitle((array) $item);

            return $title === '' ? '' : $title . ($names !== '' ? ' / ' . $names : '') . (filled($item['featuring'] ?? null) ? ' #' . $item['featuring'] : '');
        };
        $sections = [array_map($line, array_values($setlist))];
        foreach (array_values($encore) as $i => $item) {
            if ($i === 0 || !empty($item['encore_block_start'])) $sections[] = [];
            $sections[count($sections) - 1][] = $line($item);
        }

        return implode("\n\n", array_map(fn ($lines) => implode("\n", array_filter($lines, fn ($l) => $l !== '')), array_filter($sections)));
    }

    // 一括入力の1行の曲を探すアーティスト。「曲名 / 歌った人, 歌った人」（データベースと同じ書き方）なら、並べた人の曲から探す
    // （「ミュージック / 寺岡呼人, 桜井和寿」は寺岡呼人の曲）。ソロプロジェクトの人はバンドの曲も（「星になれたら / 桜井和寿」は Mr.Children の曲）。
    // 選んだアーティストとそのバンドも見て、どれにも無ければ選んだアーティスト
    private static function songArtistFor(string $title, ?string $featuring, ?string $featuringType, ?int $artistId): ?int
    {
        $names = $featuringType === 'artist' && filled($featuring)
            ? array_values(array_filter(array_map('trim', preg_split('/[,、，]/u', $featuring) ?: []), fn ($n) => $n !== ''))
            : [];
        $ids = [];
        foreach ($names as $name) {
            $id = \App\Models\Artist::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$name])->value('id');
            if ($id) $ids[] = (int) $id;
        }
        if ($artistId) $ids[] = $artistId;
        foreach (array_unique($ids) as $id) {
            foreach (array_filter([$id, (int) \App\Models\Artist::whereKey($id)->value('band_artist_id')]) as $candidate) {
                if (static::bulkSongValue($title, $candidate) !== $title) {
                    return $candidate;
                }
            }
        }

        return $artistId;
    }

    // 一括入力の1行を、セットリストの1曲にする
    private static function bulkItem(string $title, ?int $artistId): array
    {
        // 手で足した行と同じ項目を初めから入れておく。無いと、反映したあとにメドレーなどのスイッチを押しても値に結び付かず、
        // 曲番が消えない・メドレーのタイトルの欄が出ない（2026-11-04）
        $item = ['_uuid' => (string) \Illuminate\Support\Str::uuid(), 'song' => static::bulkSongValue($title, $artistId)] + ['medley' => false, 'medley_title' => null, 'featuring' => null, 'featuring_type' => 'guest', 'alternative_title' => null];
        // 打った表記が合った曲の名前と違い、今までのセットリストでその曲に登録した別表記と同じときだけ、別表記に入れる。
        // 知らない書き方（大文字・小文字だけ違う打ち間違いなど）はオリジナルの曲名のまま
        if ($item['song'] !== $title && static::bulkSongTitle($item['song']) !== $title && static::isKnownAlternativeTitle($item['song'], $title, $artistId)) {
            $item['alternative_title'] = $title;
        } elseif ($item['song'] !== $title && ($version = static::songByAlbumVersion($title, $artistId)) && $version[0] === $item['song']
            && \App\Support\SongMatcher::key($version[1]) !== \App\Support\SongMatcher::key(static::bulkSongTitle($item['song']))) {
            // アルバム・シングルの曲目のバージョンでつないだ行は、曲目に書いてある表記を別表記に入れる
            $item['alternative_title'] = $version[1];
        }
        // 表記ゆれ（大文字・小文字、アポストロフィ、～〜など）だけ違う曲・別表記（前のセットリストで使った表記）でつないだ行は、反映する前のダイアログで知らせる
        if ($item['song'] !== $title) {
            $songTitle = static::bulkSongTitle($item['song']);
            if ($songTitle !== $title && $songTitle !== (string) $item['song']) {
                static::$bulkLooseMatches[$item['_uuid']] = [$title, $songTitle, (string) $item['song'], $item['alternative_title']];
            }
        }

        return $item;
    }

    // 一括入力の1行を [曲名, 共演者, 表示形式] に分ける。
    // 「曲名 #共演者」は共演者（そのまま表示）、「曲名 / アーティスト」は別名義アーティスト（「 / 」区切りで表示）。
    // 「 / 」は前後に空白があるときだけ。行全体がそのアーティストの曲名（「Ride / Reboot」など）なら分けない
    private static function splitBulkFeaturing(string $line, ?int $artistId): array
    {
        $line = trim($line);
        if (preg_match('/^(.*?)\\s+#\\s*(.*)$/u', $line, $match)) {
            $featuring = trim($match[2]);

            return [trim($match[1]), $featuring !== '' ? $featuring : null, 'guest'];
        }
        if (preg_match('/^(.+?)\\s+\\/\\s+(.+)$/u', $line, $match) && static::bulkSongValue($line, $artistId) === $line) {
            return [trim($match[1]), trim($match[2]), 'artist'];
        }

        return [$line, null, 'guest'];
    }

    public static function bulkLineTextPublic(array $item): string
    {
        return static::bulkLineText($item);
    }

    // 一括入力に書き出す1行（共演者があれば「曲名 #共演者」）
    private static function bulkLineText(array $item): string
    {
        $title = static::bulkLineTitle($item);
        $featuring = trim((string) ($item['featuring'] ?? ''));

        if ($title === '' || $featuring === '') return $title;

        return $title . (($item['featuring_type'] ?? 'guest') === 'artist' ? ' / ' : ' #') . $featuring;
    }

    // 表記ゆれだけ違う曲・別表記でつないだ行（[行の _uuid => [入力した表記, つないだ曲の名前, つないだ曲（Yuki's Setlists の曲の id か db-…）, 別表記か null]]）。bulkItem が足していく
    private static array $bulkLooseMatches = [];

    private static function bulkSongValue(string $title, ?int $artistId): string
    {
        // 大文字・小文字・前後の空白の違い → アポストロフィの種類・～〜などの表記ゆれ、の順に照らし合わせる（SongMatcher）。
        // Yuki's Setlists の曲 → まだ Yuki's Setlists の曲が無いデータベースの曲、の順
        $songId = \App\Support\SongMatcher::match(static::bulkSlSongTitles($artistId), $title);
        if ($songId !== null) return (string) $songId;

        $dbSongId = \App\Support\SongMatcher::match(static::bulkUnlinkedDbSongTitles($artistId), $title);
        if ($dbSongId !== null) return 'db-' . $dbSongId;

        // 曲の名前で合わなければ、今までのセットリストで使った別表記（「Unti-Unti」→「Anti-Anti」など）で探す。
        // Yuki's Setlists の曲の別表記 → データベースの曲の別表記（その曲の Yuki's Setlists の曲があればそれ、無ければ db-…）の順
        // 別表記でも合わなければ、公式のアルバム・シングルの曲目に書いてあるバージョン（「ultra soul 2011」）で探す
        return static::songValueByAlternativeTitle($title, $artistId) ?? static::songByAlbumVersion($title, $artistId)[0] ?? $title;
    }

    // 公式のアルバム・シングルの曲目に書いてあるバージョンの表記（表記ゆれを除いて同じ）の曲。
    // [曲（その曲の Yuki's Setlists の曲があればその id、無ければ db-…）, 書いてある表記]。別々の曲に当たれば決められないので null
    private static function songByAlbumVersion(string $title, ?int $artistId): ?array
    {
        if (!$artistId) return null;
        $wanted = \App\Support\SongMatcher::key($title);
        $hits = [];
        foreach (DbSetlistResource::albumVersionTitles($artistId, true) as $dbSongId => $versions) {
            foreach (array_keys($versions) as $version) {
                if (\App\Support\SongMatcher::key($version) === $wanted) {
                    $hits[$dbSongId] = $version;
                    break;
                }
            }
        }
        if (count($hits) !== 1) return null;
        $dbSongId = (string) array_key_first($hits);
        $slSongId = SlSong::where('artist_id', $artistId)->where('db_song_id', $dbSongId)->orderBy('id')->value('id');

        return [$slSongId ? (string) $slSongId : 'db-' . $dbSongId, reset($hits)];
    }

    // 一括入力で照らし合わせる曲（[id => 曲名]）。1回のリクエストの中では覚えておく
    private static function bulkSlSongTitles(?int $artistId): array
    {
        static $titles = [];

        return $titles[(int) $artistId] ??= SlSong::where('artist_id', $artistId)->orderBy('id')->pluck('title', 'id')->all();
    }

    private static function bulkUnlinkedDbSongTitles(?int $artistId): array
    {
        static $titles = [];

        return $titles[(int) $artistId] ??= DbSong::whereDoesntHave('slSongs')->where('artist_id', $artistId)->orderBy('id')->pluck('title', 'id')->all();
    }

    // 合わなかった曲に、似ている曲（Yuki's Setlists の曲とデータベースの曲）を候補として付ける（つなぎはしない）
    private static function withCandidates(string $label, array $item, ?int $artistId): string
    {
        $song = trim((string) ($item['song'] ?? ''));
        if (!$artistId || $song === '' || str_starts_with($song, 'db-')) {
            return $label;
        }
        $candidates = \App\Support\SongMatcher::candidates(static::bulkSlSongTitles($artistId) + array_combine(
            array_map(fn ($id) => 'db-' . $id, array_keys(static::bulkUnlinkedDbSongTitles($artistId))),
            static::bulkUnlinkedDbSongTitles($artistId),
        ), $song);

        return $label . ($candidates ? '（候補：' . implode(' / ', $candidates) . '）' : '');
    }

    // その曲（Yuki's Setlists の曲の id か db-…）に、今までのセットリストで登録した別表記か（書いたとおりに同じか）
    private static function isKnownAlternativeTitle(string $songValue, string $title, ?int $artistId): bool
    {
        $maps = static::alternativeTitleMaps($artistId);
        if (!$maps) return false;
        if (preg_match('/^db-(\d+)$/', $songValue, $m)) {
            return isset($maps['db']["\0exact"][$m[1]][$title]);
        }
        if (isset($maps['sl']["\0exact"][$songValue][$title])) return true;
        $dbSongId = SlSong::whereKey($songValue)->value('db_song_id');

        return $dbSongId && isset($maps['db']["\0exact"][(string) $dbSongId][$title]);
    }

    // 候補につないだ行の別表記に入れる表記。公式のアルバム・シングルの曲目か今までのセットリストの別表記にあるときだけ、
    // そこに書いてある表記（SongMatcher::knownVersion）。フェスの行（$artistId が無い）は、つないだ曲のアーティストで見る
    private static function knownVersionTitle(string $typed, string $songValue, string $songTitle, ?int $artistId): ?string
    {
        $dbSongId = preg_match('/^db-(\d+)$/', $songValue, $m) ? $m[1] : (string) SlSong::whereKey($songValue)->value('db_song_id');
        $artistId ??= preg_match('/^db-(\d+)$/', $songValue) ? DbSong::whereKey($dbSongId)->value('artist_id') : SlSong::whereKey($songValue)->value('artist_id');
        if (!$artistId) {
            return null;
        }
        $maps = static::alternativeTitleMaps((int) $artistId);

        return \App\Support\SongMatcher::knownVersion($typed, array_merge(
            $dbSongId !== '' ? array_keys(DbSetlistResource::albumVersionTitles($artistId, true)[$dbSongId] ?? []) : [],
            array_keys($maps['sl']["\0exact"][$songValue] ?? []),
            $dbSongId !== '' ? array_keys($maps['db']["\0exact"][$dbSongId] ?? []) : [],
        ), $songTitle);
    }

    // 今までのセットリストで、その別表記が付いていた曲。別々の曲に同じ別表記があれば決められないので null
    private static function songValueByAlternativeTitle(string $title, ?int $artistId): ?string
    {
        $maps = static::alternativeTitleMaps($artistId);
        if (!$maps) return null;
        $key = mb_strtolower(trim($title));
        $sl = array_keys($maps['sl'][$key] ?? []);
        if (count($sl) === 1) return (string) $sl[0];
        if (count($sl) > 1) return null;
        $db = array_keys($maps['db'][$key] ?? []);
        if (count($db) !== 1) return null;
        $slSong = $maps['dbSongs'][(string) $db[0]]?->slSongs->first();

        return $slSong ? (string) $slSong->id : 'db-' . $db[0];
    }

    // 今までのセットリスト（Yuki's Setlists と、データベース）の別表記。小文字にした別表記 => 曲、"\0exact" に 曲 => 別表記（書いたとおり）
    private static function alternativeTitleMaps(?int $artistId): array
    {
        static $maps = [];
        if (!$artistId) return [];
        if (!isset($maps[$artistId])) {
            $collect = function ($setlists, $isSong) {
                $map = [];
                foreach ($setlists as $setlist) {
                    foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $item) {
                        $alt = trim((string) ($item['alternative_title'] ?? ''));
                        $song = (string) ($item['song'] ?? '');
                        if ($alt !== '' && $isSong($song)) {
                            $map[mb_strtolower($alt)][$song] = true;
                            $map["\0exact"][$song][$alt] = true;
                        }
                    }
                }
                return $map;
            };
            $slSongIds = SlSong::where('artist_id', $artistId)->pluck('id')->map(fn ($id) => (string) $id)->flip();
            $dbSongs = DbSong::where('artist_id', $artistId)->with('slSongs')->get()->keyBy(fn ($s) => (string) $s->id);
            $maps[$artistId] = [
                'sl' => $collect(SlSetlist::where('artist_id', $artistId)->where('fes', 0)->get(), fn ($song) => isset($slSongIds[$song])),
                'db' => $collect(\App\Models\DbSetlist::whereIn('tour_id', DbConcert::where('artist_id', $artistId)->select('id'))->get(), fn ($song) => isset($dbSongs[$song])),
                'dbSongs' => $dbSongs,
            ];
        }

        return $maps[$artistId];
    }

    // 確認の一覧に出す曲名。別表記で入れる曲は「I'LL BE（I'll be）」
    private static function bulkSongLabel(array $item): string
    {
        $original = static::bulkSongTitle($item['song'] ?? '');
        $alt = trim((string) ($item['alternative_title'] ?? ''));

        return $alt !== '' && $alt !== $original ? $alt . '（' . $original . '）' : $original;
    }

    private static function bulkSongTitle($value): string
    {
        if (is_numeric($value)) {
            return (string) (SlSong::find($value)?->title ?? $value);
        }
        if (preg_match('/^db-(\d+)$/', (string) $value, $match)) {
            return (string) (DbSong::find($match[1])?->title ?? $value);
        }

        return (string) $value;
    }

    // 一括入力で新しく入った行があるか（手動入力で直しただけ・一括入力の欄を開いたときのままなら、使っていない扱い）
    public static function usedBulkInput(array $data): bool
    {
        return !empty($data['_bulk_added_uuids']) || !empty($data['_bulk_fes_added_uuids']);
    }

    // 一括入力で入った行を、今のアーティストの曲で照らし合わせ直す。
    // すでにそのアーティストの曲につながっている行はそのまま。ほかのアーティストの曲・つながっていない行は、打った表記で照らし合わせ直す
    public static function rematchBulkSongs(Forms\Get $get, Forms\Set $set): void
    {
        $artistId = (int) $get('data.artist_id', true);
        $added = array_fill_keys((array) $get('data._bulk_added_uuids', true), true);
        if (!$artistId || !$added) return;
        $rematch = function (array $item) use ($added, $artistId): array {
            $song = (string) ($item['song'] ?? '');
            if (!isset($added[$item['_uuid'] ?? '']) || $song === '') return $item;
            $owner = match (true) {
                is_numeric($song) => SlSong::whereKey((int) $song)->value('artist_id'),
                (bool) preg_match('/^db-(\d+)$/', $song, $m) => DbSong::whereKey((int) $m[1])->value('artist_id'),
                default => null,
            };
            if ($owner !== null && (int) $owner === $artistId) return $item;
            $new = static::bulkItem(static::bulkLineTitle($item), $artistId);
            $item['song'] = $new['song'];
            $item['alternative_title'] = $new['alternative_title'] ?? null;

            return $item;
        };
        $set('data.setlist', array_map($rematch, (array) $get('data.setlist', true)), true);
        $encore = array_map($rematch, \App\Support\EncoreFormGroups::toItems((array) $get('data._encore_groups', true)));
        $set('data._encore_groups', \App\Support\EncoreFormGroups::fromItems($encore), true);
        static::refreshBulkLiveFromManual($get, $set);
    }

    // 手動入力の今の曲で、一括入力の欄を作り直す（一括入力で新しく入った行の印はそのまま）
    public static function refreshBulkLiveFromManual(Forms\Get $get, Forms\Set $set): void
    {
        $setlist = array_values((array) $get('data.setlist', true));
        $encore = \App\Support\EncoreFormGroups::toItems((array) $get('data._encore_groups', true));
        $set('data._bulk_live_input', static::bulkLiveTextFromItems($setlist, $encore), true);
        $set('data._bulk_setlist_uuids', array_column($setlist, '_uuid'), true);
        $set('data._bulk_encore_items', $encore, true);
        $set('data._bulk_encore_uuids', array_column($encore, '_uuid'), true);
    }

    // 登録済みの曲を、一括入力の書き方にする（1行1曲。本編とアンコール・アンコールの区切りは空行）。表記は別表記があればそれ
    public static function bulkLiveTextFromItems(array $setlist, array $encore): string
    {
        $blocks = [array_map(fn ($item) => static::bulkLineText($item), array_values($setlist))];
        foreach (array_values($encore) as $i => $item) {
            if ($i === 0 || !empty($item['encore_block_start'])) {
                $blocks[] = [];
            }
            $blocks[count($blocks) - 1][] = static::bulkLineText($item);
        }

        return implode("\n\n", array_map(fn ($lines) => implode("\n", array_filter($lines, fn ($l) => $l !== '')), $blocks));
    }

    // フェスのまとまりの「アーティスト」（複数選択）の値：歌った人（artist）と、一緒に歌った人（co_artists）を並べる。id は数、まだ登録していない名前（new:…）はそのまま
    public static function performerState($artist, $coArtists): array
    {
        return collect(array_merge([$artist], (array) $coArtists))
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->map(fn ($value) => is_numeric($value) ? (int) $value : $value)
            ->unique()->values()->all();
    }

    // フェスの登録済みの曲を、一括入力の書き方にする（「# アーティスト名」のあとに曲。アーティストの間は空行1行、本編とアンコールの間は空行2行）。
    // 2人以上で歌ったところは「# 鈴木亜美 #後藤真希」
    public static function bulkFesTextFromBlocks(array $setlist, array $encore): string
    {
        $performers = fn ($block) => array_values(array_filter(
            array_key_exists('artists', $block) ? (array) $block['artists'] : static::performerState($block['artist'] ?? null, $block['co_artists'] ?? null),
            fn ($value) => static::cornerName($value) === null
        ));
        $artistNames = \App\Models\Artist::whereIn('id', collect(array_merge($setlist, $encore))->flatMap(fn ($block) => array_merge([$block['artist'] ?? null], $performers($block)))->filter(fn ($id) => is_numeric($id))->unique())->pluck('name', 'id');
        $name = fn ($value) => static::newArtistName($value) ?? $artistNames[$value] ?? '';
        $blockText = fn ($block) => implode("\n", array_merge(
            ['# ' . implode(' #', array_filter(array_map($name, $performers($block) ?: [$block['artist'] ?? null]), fn ($n) => $n !== ''))],
            array_values(array_filter(array_map(fn ($item) => static::bulkLineText($item), (array) ($block['songs'] ?? [])), fn ($l) => $l !== ''))
        ));
        $isBlock = fn ($b) => !empty($b['artist']) && ($b['type'] ?? 'block') === 'block';
        $sections = [array_map($blockText, array_values(array_filter($setlist, $isBlock)))];
        foreach (array_values(array_filter($encore, $isBlock)) as $i => $block) {
            if ($i === 0 || !empty($block['encore_block_start'])) {
                $sections[] = [];
            }
            $sections[count($sections) - 1][] = $blockText($block);
        }

        return implode("\n\n\n", array_map(fn ($blocks) => implode("\n\n", $blocks), array_filter($sections)));
    }

    private static function bulkLineTitle(array $item): string
    {
        $alt = trim((string) ($item['alternative_title'] ?? ''));

        return $alt !== '' ? $alt : trim(static::bulkSongTitle($item['song'] ?? ''));
    }

    // 「通常入力に反映」を押したとき、反映したら新しく入る行のうち、Yuki's Setlists の曲に無いもの（ダイアログに出す）。
    // フォームの今の入力を写したもの（FormStatePreview）の上で反映してみるので、本物のフォームは変えない
    // 反映する前のダイアログに出す行。フォームの今の入力を写したもの（FormStatePreview）の上で反映してみる（bulkCheckRows）。
    // ダイアログの見出し・文・欄で何度も呼ぶので、同じ入力なら1回のリクエストの中では覚えておく
    public static function checkRowsOnApply(array $data, bool $fes): array
    {
        static $cache = [];
        $key = md5(serialize([$fes, $data]));
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        static::$bulkLooseMatches = [];
        $preview = new \App\Support\FormStatePreview($data);
        $fes
            ? static::syncBulkFestivalSetlist($data['_bulk_fes_input'] ?? '', $preview->get(), $preview->set())
            : static::syncBulkLiveSetlist($data['_bulk_live_input'] ?? '', $preview->get(), $preview->set());

        return $cache[$key] = static::bulkCheckRows($preview->data(), $fes);
    }

    // 反映したあとの入力から、確かめる行を曲順に出す（直前の反映で bulkItem が残した $bulkLooseMatches も使う）。
    // Yuki's Setlists の曲につながらない行（候補は似ている曲）と、表記ゆれだけ違う曲につないだ行（候補はつないだ曲。初めからそれを選んでおく）。
    // [no => 曲番, typed => 入力した表記（別表記があれば「別表記（曲名）」）, uuid => 行, candidates => [曲（id か db-…） => 曲名], linked => つないだ曲か null,
    //  alts => [その候補につないだら別表記に入れる表記（knownVersionTitle）]]
    private static function bulkCheckRows(array $after, bool $fes): array
    {
        // [行, その行のアーティスト] を曲順に
        $lines = [];
        if ($fes) {
            foreach (['fes_setlist', 'fes_encore'] as $field) {
                foreach ((array) ($after[$field] ?? []) as $block) {
                    foreach (static::fesSongItems($block) as $item) {
                        $artist = ($block['type'] ?? 'block') === 'song' ? ($item['artist'] ?? null) : ($block['artist'] ?? null);
                        $lines[] = [$item, is_numeric($artist) ? (int) $artist : null];
                    }
                }
            }
            $added = array_fill_keys((array) ($after['_bulk_fes_added_uuids'] ?? []), true);
        } else {
            $artistId = is_numeric($after['artist_id'] ?? null) ? (int) $after['artist_id'] : null;
            foreach (array_merge(array_values((array) ($after['setlist'] ?? [])), \App\Support\EncoreFormGroups::toItems((array) ($after['_encore_groups'] ?? []))) as $item) {
                $lines[] = [$item, $artistId];
            }
            $added = array_fill_keys((array) ($after['_bulk_added_uuids'] ?? []), true);
        }
        $rows = [];
        $number = 0;
        foreach ($lines as [$item, $artistId]) {
            if (empty($item['medley'])) $number++;
            $uuid = $item['_uuid'] ?? '';
            $song = trim((string) ($item['song'] ?? ''));
            if (isset(static::$bulkLooseMatches[$uuid])) {
                [$typed, $linkedTitle, $linked, $alt] = static::$bulkLooseMatches[$uuid];
                $rows[] = ['no' => $number, 'typed' => $typed, 'uuid' => $uuid, 'candidates' => [$linked => $linkedTitle], 'linked' => $linked, 'alts' => $alt !== null ? [$linked => $alt] : []];
            } elseif (isset($added[$uuid]) && $song !== '' && !is_numeric($song)) {
                // データベースの曲とだけ合ったもの（db-…）は、Yuki's Setlists の曲として新しく登録する。候補は出さない
                $candidates = str_starts_with($song, 'db-') || !$artistId ? [] : \App\Support\SongMatcher::candidates(static::bulkSlSongTitles($artistId) + array_combine(
                    array_map(fn ($id) => 'db-' . $id, array_keys(static::bulkUnlinkedDbSongTitles($artistId))),
                    static::bulkUnlinkedDbSongTitles($artistId),
                ), $song);
                $alts = [];
                foreach ($candidates as $value => $title) {
                    $alt = static::knownVersionTitle($song, (string) $value, $title, $artistId);
                    if ($alt !== null) $alts[$value] = $alt;
                }
                $rows[] = ['no' => $number, 'typed' => static::bulkSongLabel($item), 'uuid' => $uuid, 'candidates' => $candidates, 'linked' => null, 'text' => $song, 'alts' => $alts];
            }
        }

        return $rows;
    }

    // 候補が2つ以上ある曲は、候補から選ぶ欄にする。どれかを選ぶまで OK を押せない（候補が1つならその曲につなぐ）
    private static function bulkCheckFields(array $rows): array
    {
        $fields = [];
        foreach ($rows as $i => $row) {
            if (count($row['candidates']) < 2) {
                continue;
            }
            $fields[] = Forms\Components\Radio::make('choice_' . $i)
                ->label($row['no'] . '. ' . $row['typed'])
                ->options(DbSetlistResource::candidateOptions($row))
                ->required();
        }

        return DbSetlistResource::bulkCheckChoiceSection($fields);
    }

    // 候補のある行の曲を、反映した行に入れる。$choices：候補が2つ以上ある行で選んだ曲（[choice_行の順番 => 曲]）
    private static function applyBulkChoices(array $rows, array $choices, bool $fes, Forms\Get $get, Forms\Set $set): void
    {
        $songs = [];
        $alts = [];
        foreach ($rows as $i => $row) {
            // 候補が1つならその曲、2つ以上なら選んだ曲（候補が無い行は文字のまま。保存のときに新しい曲になる）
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
        if ($fes) {
            foreach (['data.fes_setlist', 'data.fes_encore'] as $field) {
                $set($field, array_map(fn ($block) => ($block['type'] ?? 'block') === 'song'
                    ? $pick((array) $block)
                    : ['songs' => array_map($pick, (array) ($block['songs'] ?? []))] + (array) $block, (array) $get($field, true)), true);
            }

            return;
        }
        $set('data.setlist', array_map($pick, (array) $get('data.setlist', true)), true);
        $set('data._encore_groups', array_map(fn ($group) => ['songs' => array_map($pick, (array) ($group['songs'] ?? []))] + (array) $group, (array) $get('data._encore_groups', true)), true);
    }

    public static function unmatchedOnApply(array $data, bool $fes): array
    {
        static::$bulkLooseMatches = [];
        $preview = new \App\Support\FormStatePreview($data);
        $fes
            ? static::syncBulkFestivalSetlist($data['_bulk_fes_input'] ?? '', $preview->get(), $preview->set())
            : static::syncBulkLiveSetlist($data['_bulk_live_input'] ?? '', $preview->get(), $preview->set());
        $after = $preview->data();
        // 前に反映した行も、まだつながっていなければ毎回出す（間違えて反映したあと、反映し直したときも確かめられるように）
        $after['fes'] = $fes ? 1 : 0;

        return static::unmatchedBulkSongs($after);
    }

    // 「通常入力に反映」のボタン。合致しない曲があるときだけ、反映する前にダイアログで確かめる
    private static function bulkApplyAction(string $name, bool $fes): Forms\Components\Actions\Action
    {
        // 確かめる行（合わない曲と、表記が完全には一致しないままつないだ曲）
        // フォームの今の入力は、ページの data から読む（選ぶ欄を作るときはまだフォームができていないので、$livewire->form から読むとエラーになる）
        $rows = fn ($livewire) => static::checkRowsOnApply((array) ($livewire->data ?? []), $fes);
        // フェスで、まだ登録されていないアーティスト
        $newArtists = fn ($livewire) => $fes ? static::newArtistsOnApply((array) ($livewire->data ?? [])) : [];
        $needsConfirm = fn ($livewire) => $rows($livewire) !== [] || $newArtists($livewire) !== [];

        return Forms\Components\Actions\Action::make($name)
            ->label('通常入力に反映')
            // 確かめるものが無いときはダイアログを出さずにそのまま反映する
            ->modalHidden(fn ($livewire) => !$needsConfirm($livewire))
            // 未登録の楽曲 → 未登録のアーティスト → 候補・別表記でつなぐ行だけ（「楽曲を確認してください」）の順
            ->modalHeading(function ($livewire) use ($rows, $newArtists) {
                $heading = DbSetlistResource::bulkCheckHeading($rows($livewire), '未登録の楽曲があります');

                return $heading === '未登録の楽曲があります' || $newArtists($livewire) === [] ? $heading : '未登録のアーティストがあります';
            })
            // 候補の数で区切りを分ける（DbSetlistResource::bulkCheckSections）。まだ登録されていないアーティストは最初に
            ->modalDescription(fn ($livewire) => DbSetlistResource::bulkCheckSections(
                $rows($livewire),
                '新たに楽曲を登録します。',
                ($artists = $newArtists($livewire)) ? ['以下のアーティストが登録されていません。新たにアーティストを登録します。<div style="font-weight: 400; margin-top: 8px;">' . implode('<br>', array_map('e', $artists)) . '</div>'] : [],
            ))
            ->form(fn ($livewire) => static::bulkCheckFields($rows($livewire)))
            ->modalWidth(\Filament\Support\Enums\MaxWidth::Large)
            ->modalCancelActionLabel('修正')
            ->modalSubmitActionLabel('OK')
            ->action(function (array $data, Forms\Get $get, Forms\Set $set, $livewire) use ($fes) {
                static::$bulkLooseMatches = [];
                $fes
                    ? static::syncBulkFestivalSetlist($get('_bulk_fes_input'), $get, $set)
                    : static::syncBulkLiveSetlist($get('_bulk_live_input'), $get, $set);
                // 反映した行は、ダイアログで見せた行と同じ順に並ぶので、選んだ候補を順番で入れる
                static::applyBulkChoices(static::bulkCheckRows((array) ($livewire->data ?? []), $fes), $data, $fes, $get, $set);
                // 反映したら通常入力のタブを開く（タブの extraAlpineAttributes）
                $livewire->dispatch('setlist-bulk-applied');
            });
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
            . implode('<br>', array_map('e', static::unmatchedBulkSongs($data)))
            . '<br>新たに楽曲を登録します。よろしいですか？'
        );
    }

    public static function unmatchedBulkSongs(array $data): array
    {
        $unmatched = [];
        $number = 0;

        if (!empty($data['fes'])) {
            // 一括入力で新しく入った曲（フェスは曲ごと）
            $added = array_fill_keys((array) ($data['_bulk_fes_added_uuids'] ?? []), true);
            foreach (['fes_setlist', 'fes_encore'] as $field) {
                foreach ((array) ($data[$field] ?? []) as $block) {
                    foreach (static::fesSongItems($block) as $item) {
                        $fromBulk = isset($added[$item['_uuid'] ?? '']);
                        if (empty($item['medley'])) $number++;
                        $song = trim((string) ($item['song'] ?? ''));
                        // Yuki's Setlists の曲に無いもの（データベースの曲とだけ合ったもの「db-…」も、登録で新しく作る）は確認に出す
                        if ($fromBulk && $song !== '' && !is_numeric($song)) {
                            $unmatched[] = $number . '. ' . static::withCandidates(static::bulkSongLabel($item), $item, is_numeric($item['artist'] ?? $block['artist'] ?? null) ? (int) ($item['artist'] ?? $block['artist']) : null);
                        }
                    }
                }
            }

            return $unmatched;
        }

        // 一括入力で新しく入った行
        $generated = array_fill_keys((array) ($data['_bulk_added_uuids'] ?? []), true);
        $items = array_merge(
            array_values((array) ($data['setlist'] ?? [])),
            \App\Support\EncoreFormGroups::toItems((array) ($data['_encore_groups'] ?? [])),
        );
        foreach ($items as $item) {
            if (empty($item['medley'])) $number++;
            $song = trim((string) ($item['song'] ?? ''));
            // Yuki's Setlists の曲に無いもの（データベースの曲とだけ合ったもの「db-…」も、登録で新しく作る）は確認に出す
            if (isset($generated[$item['_uuid'] ?? '']) && $song !== '' && !is_numeric($song)) {
                $unmatched[] = $number . '. ' . static::withCandidates(static::bulkSongLabel($item), $item, is_numeric($data['artist_id'] ?? null) ? (int) $data['artist_id'] : null);
            }
        }

        return $unmatched;
    }

    public static function applyBulkRegistration(array $data, array $rawState): array
    {
        foreach ([
            '_bulk_setlist_uuids', '_bulk_encore_uuids',
            '_bulk_fes_setlist_uuids', '_bulk_fes_encore_uuids',
            '_bulk_added_uuids', '_bulk_fes_added_uuids',
        ] as $key) {
            $data[$key] = $rawState[$key] ?? [];
        }

        return static::mergeEncoreFromForm(static::registerBulkSongs($data));
    }

    public static function registerBulkSongs(array $data): array
    {
        if (!empty($data['fes'])) {
            // 一括入力で新しく入った曲だけ、新しい曲として登録する（手動で入れた曲は今までどおり）
            $added = array_fill_keys((array) ($data['_bulk_fes_added_uuids'] ?? []), true);
            foreach (['fes_setlist', 'fes_encore'] as $field) {
                foreach ((array) ($data[$field] ?? []) as $blockIndex => $block) {
                    // 一括入力で入れた、まだ登録されていないアーティストは、ここで作る（同じ名前があればそれを使う）
                    // 「アーティスト」の欄（artists。一緒に歌った人も）の新しい名前も、作ったアーティストの id に
                    $create = fn ($value) => ($name = static::newArtistName($value)) !== null
                        ? (int) (\App\Models\Artist::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$name])->value('id')
                            ?? \App\Models\Artist::create(['name' => $name])->id)
                        : $value;
                    if (static::newArtistName($block['artist'] ?? null) !== null) {
                        $block['artist'] = (string) $create($block['artist']);
                        $data[$field][$blockIndex]['artist'] = $block['artist'];
                    }
                    if (array_key_exists('artists', $block)) {
                        $data[$field][$blockIndex]['artists'] = array_map($create, (array) $block['artists']);
                    }
                    // 混合フェスの曲（曲ごとに歌った人）
                    if (($block['type'] ?? 'block') === 'song' && isset($added[$block['_uuid'] ?? ''])) {
                        $data[$field][$blockIndex]['song'] = static::registerSongValue((string) ($block['song'] ?? ''), $block['artist'] ?? null);
                    }
                    foreach ((array) ($block['songs'] ?? []) as $songIndex => $item) {
                        if (!isset($added[$item['_uuid'] ?? ''])) continue;
                        $data[$field][$blockIndex]['songs'][$songIndex]['song'] = static::registerSongValue(
                            (string) ($item['song'] ?? ''),
                            $block['artist'] ?? null,
                        );
                    }
                }
            }

            return $data;
        }

        // 一括入力で新しく入った行だけ、新しい曲として登録する（手動で入れた曲は今までどおり）
        $generated = array_fill_keys((array) ($data['_bulk_added_uuids'] ?? []), true);
        $encoreItems = \App\Support\EncoreFormGroups::toItems((array) ($data['_encore_groups'] ?? []));
        $registerItem = function (array $item) use ($generated, $data): array {
            if (!isset($generated[$item['_uuid'] ?? ''])) return $item;
            $item['song'] = static::registerSongValue((string) ($item['song'] ?? ''), $data['artist_id'] ?? null);

            return $item;
        };
        $data['setlist'] = array_map($registerItem, (array) ($data['setlist'] ?? []));
        $encoreItems = array_map($registerItem, $encoreItems);
        $data['_encore_groups'] = \App\Support\EncoreFormGroups::fromItems($encoreItems);

        return $data;
    }

    // 「new:名前」（まだ登録されていないアーティスト）なら名前、それ以外は null
    public static function newArtistName($value): ?string
    {
        return is_string($value) && str_starts_with($value, static::NEW_ARTIST_PREFIX)
            ? trim(substr($value, strlen(static::NEW_ARTIST_PREFIX)))
            : null;
    }

    // ステージのアーティスト名（まだ登録されていないアーティスト「new:名前」は名前）
    public static function blockArtistName($value): ?string
    {
        return static::newArtistName($value) ?? (is_numeric($value) ? \App\Models\Artist::find((int) $value)?->name : null);
    }

    // まとまりの見出しの名前。2人以上で歌ったところは「鈴木亜美・後藤真希」のように歌った人を並べる（「アーティスト」の欄 artists、無ければ artist と co_artists）
    public static function blockPerformerName(array $state): ?string
    {
        // コーナー名があればそれ
        if (filled($state['label'] ?? null)) {
            return (string) $state['label'];
        }
        $values = array_key_exists('artists', $state) ? (array) $state['artists'] : static::performerState($state['artist'] ?? null, $state['co_artists'] ?? null);
        $name = collect($values)->map(fn ($value) => static::blockArtistName($value))->filter()->implode('・');

        return $name !== '' ? $name : static::blockArtistName($state['artist'] ?? null);
    }

    // 反映したら新しく登録することになるアーティスト（フェスの一括入力）
    public static function newArtistsOnApply(array $data): array
    {
        $preview = new \App\Support\FormStatePreview($data);
        static::syncBulkFestivalSetlist($data['_bulk_fes_input'] ?? '', $preview->get(), $preview->set());
        $after = $preview->data();
        $names = [];
        foreach (['fes_setlist', 'fes_encore'] as $field) {
            foreach ((array) ($after[$field] ?? []) as $block) {
                foreach (array_merge([$block['artist'] ?? null], (array) ($block['artists'] ?? [])) as $value) {
                    $name = static::newArtistName($value);
                    if ($name !== null) $names[$name] = true;
                }
            }
        }

        return array_keys($names);
    }

    public static function registerSongValuePublic(string $value, $artistId): string
    {
        return static::registerSongValue($value, $artistId);
    }

    private static function registerSongValue(string $value, $artistId): string
    {
        if (preg_match('/^db-\d+$/', $value)) {
            return static::resolveSongOptionValue($value) ?? $value;
        }
        if ($value === '' || is_numeric($value)) {
            return $value;
        }

        $existingSong = SlSong::query()
            ->where('artist_id', $artistId)
            ->whereRaw('LOWER(TRIM(title)) = LOWER(?)', [trim($value)])
            ->first();
        if ($existingSong) {
            return (string) $existingSong->id;
        }
        if (!$artistId) {
            return $value;
        }

        return (string) SlSong::create([
            'title' => trim($value),
            'artist_id' => $artistId,
        ])->id;
    }

    public static function mergeEncoreFromForm(array $data): array
    {
        // 曲の入っていない行（アンコールを足したときの空の行など）は保存しない。曲が無くなったまとまりは EncoreFormGroups::toItems が飛ばす
        $groups = array_map(fn ($group) => ['songs' => DbSetlistResource::withoutEmptySongs((array) (((array) $group)['songs'] ?? []))] + (array) $group, (array) ($data['_encore_groups'] ?? []));
        $data['encore'] = \App\Support\EncoreFormGroups::toItems($groups);
        unset(
            $data['_encore_groups'],
            $data['_bulk_encore_items'],
            $data['_bulk_encore_uuids'],
            $data['_bulk_setlist_uuids'],
            $data['_bulk_fes_setlist_uuids'],
            $data['_bulk_fes_encore_uuids'],
            $data['_separate_encore_2'],
        );
        return $data;
    }

    private static function encoreGroupsField(): Forms\Components\Repeater
    {
        return Forms\Components\Repeater::make('_encore_groups')
            ->label('アンコール')
            ->extraAttributes(['class' => 'setlist-encore-groups'])
            ->schema([
                Forms\Components\Hidden::make('_uuid')->default(fn() => (string) \Illuminate\Support\Str::uuid()),
                Forms\Components\Repeater::make('songs')
                    ->hiddenLabel()
                    ->extraAttributes(['class' => 'setlist-encore-songs'])
                    ->schema([
                        Forms\Components\Hidden::make('_uuid')->default(fn() => (string) \Illuminate\Support\Str::uuid()),
                        Forms\Components\Select::make('song')
                            // 空の行（アンコールを足したときの行など）は、ほかの欄が空なら必須にしない。保存のときに外す（Database のパターンと同じ）
                            ->label('曲名')->required(fn ($livewire, Forms\Get $get) => DbSetlistResource::songRequired($livewire, $get))
                            ->options(fn() => static::songOptionsWithUnlinkedDbSongs())
                            ->searchable()->native(false)->live()
                            ->afterStateUpdated(function ($state, $set) {
                                $set('song', static::resolveSongOptionValue($state));
                                DbSetlistResource::clearSongDetails($set);
                            })
                            ->createOptionForm([Forms\Components\TextInput::make('title')->label('新しい曲名')->required()->maxLength(255)])
                            ->createOptionUsing(function (array $data, Forms\Get $get): int {
                                return SlSong::firstOrCreate(['title' => $data['title'], 'artist_id' => $get('../../../../artist_id')])->id;
                            })
                            ->columnSpanFull(),
                        Forms\Components\Section::make('詳細設定')->schema([
                            Forms\Components\Grid::make(2)->schema([
                                Forms\Components\Toggle::make('medley')->label('メドレー (2曲目以降)')->default(false)->live(),
                                // 別表記はメドレーの右隣
                                Forms\Components\TextInput::make('alternative_title')->label('別表記')->datalist(fn (Forms\Get $get) => \App\Support\SongVersions::forSlSong($get('song')))->placeholder('例: I\'LL BE')->maxLength(255),
                                Forms\Components\TextInput::make('medley_title')->label('メドレーのタイトル')
                                    ->visible(fn(Forms\Get $get) => (bool) $get('medley'))->maxLength(255)->columnSpanFull(),
                            ]),
                            // 共演者・アーティストは表示形式の隣
                            Forms\Components\Grid::make(2)->schema([
                                Forms\Components\Select::make('featuring_type')->label('表示形式')->options([
                                    'guest' => 'なし',
                                    'artist' => 'スラッシュ',
                                    'credit' => 'アーティスト表記あり',
                                ])->default('guest')->placeholder('なし')->selectablePlaceholder(false),
                                Forms\Components\TextInput::make('featuring')->label('共演者・アーティスト')->maxLength(255),
                            ]),
                        ])->collapsible()->collapsed(fn (Forms\Get $get) => !\App\Filament\Resources\DbSetlistResource::hasSongDetails($get))->columnSpanFull(),
                    ])
                    // アンコールを足したら、空の曲の行を1つ出しておく（曲が0曲だと Filament は一覧を作らず、ほかのまとまりから曲をドラッグで移せないため）
                    ->defaultItems(1)->live()->reorderable()
                    ->itemLabel(function (array $state, $component, Forms\Get $get): ?string {
                        $allItems = (array) $get('data.setlist', true);
                        foreach ((array) $get('data._encore_groups', true) as $group) {
                            $allItems = array_merge($allItems, (array) ($group['songs'] ?? []));
                        }
                        $number = 0;
                        foreach ($allItems as $item) {
                            $skipped = !empty($item['medley']);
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
            ->addActionLabel('アンコールを追加')
            ->columnSpanFull();
    }

    // フェスの一括入力で、まだ登録されていないアーティスト（登録するときに作る）
    public const NEW_ARTIST_PREFIX = 'new:';

    // フェスのブロックのコーナー名（「アーティスト」の欄の中だけで使う値。保存するときは label に入る）
    public const CORNER_PREFIX = 'corner:';

    public static function cornerName($value): ?string
    {
        return is_string($value) && str_starts_with($value, static::CORNER_PREFIX)
            ? trim(substr($value, strlen(static::CORNER_PREFIX)))
            : null;
    }

    private static function parseBulkFestivalInput(string $text): array
    {
        $sections = ['setlist' => [], 'encore' => []];
        $encoreIndex = null;
        $artistId = null;
        $performers = [];
        $songs = [];
        $blankLines = 0;
        // 「曲名 / 歌った人, 歌った人」の書き方（「# アーティスト名」の見出しが1つも無く、「 / 」の行があるとき）。
        // 「 / 」のあとの1人目が歌った人、2人目からが一緒に歌った人（「# 寺岡呼人 #桜井和寿」と同じ）。続けて同じ人が歌った曲は1つのまとまりにする。
        // この書き方では、空行1行でアンコール（見出しで書くときは空行2行）
        $lines = preg_split('/\\R/u', $text) ?: [];
        $slashMode = !collect($lines)->contains(fn ($l) => preg_match('/^\\s*#/u', $l) === 1)
            && collect($lines)->contains(fn ($l) => preg_match('/\\s\\/\\s+\\S/u', $l) === 1);
        $findArtist = fn (string $name) => \App\Models\Artist::query()
            ->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$name])
            ->value('id');
        $flush = function () use (&$sections, &$encoreIndex, &$artistId, &$performers, &$songs): void {
            if ($artistId && $songs) {
                $block = ['artist' => $artistId, 'performers' => $performers, 'songs' => $songs];
                if ($encoreIndex === null) {
                    $sections['setlist'][] = $block;
                } else {
                    $sections['encore'][$encoreIndex][] = $block;
                }
            }
            $songs = [];
        };

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                $blankLines++;
                continue;
            }

            if ($blankLines >= ($slashMode ? 1 : 2)) {
                $flush();
                $encoreIndex = $encoreIndex === null ? 0 : $encoreIndex + 1;
                $sections['encore'][$encoreIndex] ??= [];
                $artistId = null;
            }
            $blankLines = 0;

            if (preg_match('/^ENCORE(?:\\s+(\\d+))?$/iu', $line, $match)) {
                $flush();
                $encoreIndex = max(0, (int) ($match[1] ?? 1) - 1);
                $sections['encore'][$encoreIndex] ??= [];
                $artistId = null;
                continue;
            }

            // 「曲名 / 歌った人, 歌った人」（曲名に「 / 」があってもよいように、最後の「 / 」で分ける）
            if ($slashMode && preg_match('/^(.+)\\s\\/\\s+(.+)$/u', $line, $match)) {
                $names = array_values(array_filter(array_map('trim', preg_split('/[,、，]/u', $match[2]) ?: []), fn ($n) => $n !== ''));
                $linePerformers = array_map(fn ($name) => ($id = $findArtist($name)) ? (int) $id : static::NEW_ARTIST_PREFIX . $name, $names);
                if (!$artistId || $linePerformers !== $performers) {
                    $flush();
                    $performers = $linePerformers;
                    $artistId = $performers[0] ?? null;
                }
                $title = trim(preg_replace('/^\\s*(?:\\d+\\s*[.)．、]\\s*|[-*・]\\s*)/u', '', $match[1]));
                $featuring = null;
                if (preg_match('/^(.*?)\\s+#\\s*(.*)$/u', $title, $f)) {
                    [$title, $featuring] = [trim($f[1]), trim($f[2]) !== '' ? trim($f[2]) : null];
                }
                if ($title === '') continue;
                // 曲は、並べた人の曲から探す（「バトン / 桜井和寿, 寺岡呼人」は寺岡呼人の曲）。ソロプロジェクトの人はバンドの曲も
                // （「星になれたら / 桜井和寿」は Mr.Children の曲。データベースと同じ）。どの人の曲にも無ければ1人目
                $songArtistId = null;
                foreach ($performers as $performer) {
                    if (!is_int($performer)) continue;
                    foreach (array_filter([$performer, (int) \App\Models\Artist::whereKey($performer)->value('band_artist_id')]) as $candidate) {
                        if (static::bulkSongValue($title, $candidate) !== $title) {
                            $songArtistId = $candidate;
                            break 2;
                        }
                    }
                }
                $item = static::bulkItem($title, $songArtistId ?? (is_int($artistId) ? $artistId : null));
                $item['featuring'] = $featuring;
                $item['featuring_type'] = 'guest';
                $songs[] = $item;
                continue;
            }

            $isArtistHeading = preg_match('/^#\\s*(.+)$/u', $line, $match) === 1;
            // 2人以上で歌ったところは「# 鈴木亜美 #後藤真希」（1人目が歌った人、2人目からが一緒に歌った人）
            $artistNames = $isArtistHeading
                ? array_values(array_filter(array_map('trim', preg_split('/#/u', $match[1]) ?: []), fn ($n) => $n !== ''))
                : [$line];
            $matchedArtistId = $artistNames ? $findArtist($artistNames[0]) : null;
            if ($matchedArtistId || $isArtistHeading) {
                $flush();
                // 登録されていないアーティスト名（「# 名前」）は、「new:名前」にしておき、登録するときにアーティストを作る（registerBulkSongs）
                $performers = array_map(fn ($name) => ($id = $findArtist($name)) ? (int) $id : static::NEW_ARTIST_PREFIX . $name, $artistNames);
                $artistId = $performers[0] ?? null;
                continue;
            }

            if (!$artistId) continue;
            // 「曲名 #共演者」
            [$title, $featuring, $featuringType] = static::splitBulkFeaturing(trim(preg_replace('/^\\s*(?:\\d+\\s*[.)．、]\\s*|[-*・]\\s*)/u', '', $line)), is_numeric($artistId) ? (int) $artistId : null);
            if ($title === '') continue;

            $item = static::bulkItem($title, is_numeric($artistId) ? (int) $artistId : null);
            $item['featuring'] = $featuring;
            $item['featuring_type'] = $featuringType;
            $songs[] = $item;
        }
        $flush();

        ksort($sections['encore']);
        return $sections;
    }

    private static function syncBulkFestivalSongs(array $chunks, string $target, string $generatedState, Forms\Get $get, Forms\Set $set): void
    {
        $parsedBlocks = [];
        $blockStarts = [];
        foreach ($chunks as $chunkIndex => $chunk) {
            $chunkBlocks = $chunk;
            if ($chunkBlocks && $chunkIndex > 0) $blockStarts[] = count($parsedBlocks);
            $parsedBlocks = array_merge($parsedBlocks, $chunkBlocks);
        }

        $generatedUuids = (array) $get($generatedState);
        $items = array_values((array) $get($target));
        $generatedItems = array_values(array_filter($items, fn ($item) => in_array($item['_uuid'] ?? null, $generatedUuids, true)));
        $baseItems = array_values(array_filter($items, fn ($item) => !in_array($item['_uuid'] ?? null, $generatedUuids, true)));

        $blocksByArtist = [];
        foreach ($generatedItems as $item) {
            $blocksByArtist[(string) ($item['artist'] ?? '')][] = $item;
        }

        $newBlocks = [];
        $addedSongs = (array) $get('_bulk_fes_added_uuids');
        foreach ($parsedBlocks as $index => $parsed) {
            $artistKey = (string) $parsed['artist'];
            $block = !empty($blocksByArtist[$artistKey])
                ? array_shift($blocksByArtist[$artistKey])
                : ['_uuid' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'block', 'artist' => $parsed['artist']];

            $preservedSongs = [];
            foreach ((array) ($block['songs'] ?? []) as $songItem) {
                $songTitle = static::bulkLineTitle($songItem);
                $preservedSongs[$songTitle][] = $songItem;
            }

            $songs = [];
            foreach ($parsed['songs'] as $songItem) {
                $songTitle = static::bulkLineTitle($songItem);
                if (!empty($preservedSongs[$songTitle])) {
                    $preserved = array_shift($preservedSongs[$songTitle]);
                    $preserved['featuring'] = $songItem['featuring'] ?? null;
                    if ($preserved['featuring'] !== null) {
                        $preserved['featuring_type'] = $songItem['featuring_type'] ?? 'guest';
                    } elseif (($preserved['featuring_type'] ?? 'guest') === 'artist') {
                        // 「/ アーティスト」を消した曲は「なし」に戻す
                        $preserved['featuring_type'] = 'guest';
                    }
                    $songs[] = $preserved;
                } else {
                    // 一括入力で新しく入った曲（確認のダイアログと新しい曲の登録は、この曲だけを見る）
                    $songs[] = $songItem;
                    $addedSongs[] = $songItem['_uuid'];
                }
            }

            $block['type'] = 'block';
            // 「アーティスト」の欄（artists）も、一括入力に書いた人（「# 鈴木亜美 #後藤真希」）に合わせる。コーナー名はそのまま
            $block['artists'] = array_merge(
                static::performerState($parsed['artist'], array_slice($parsed['performers'] ?? [], 1)),
                filled($block['label'] ?? null) ? [static::CORNER_PREFIX . $block['label']] : []
            );
            $block['artist'] = $parsed['artist'];
            $block['songs'] = $songs;
            if (in_array($index, $blockStarts, true)) {
                $block['encore_block_start'] = true;
            } else {
                unset($block['encore_block_start']);
            }
            $newBlocks[] = $block;
        }

        $set($target, \App\Support\RepeaterKeys::byUuid(array_merge($baseItems, $newBlocks), 'songs'));
        $set($generatedState, array_column($newBlocks, '_uuid'));
        $set('_bulk_fes_added_uuids', array_values(array_unique($addedSongs)));
    }

    private static function syncBulkFestivalSetlist($state, Forms\Get $get, Forms\Set $set): void
    {
        if ($get('_mixed')) {
            static::syncBulkMixedSetlist((string) $state, $get, $set);

            return;
        }
        $sections = static::parseBulkFestivalInput((string) $state);
        static::syncBulkFestivalSongs([$sections['setlist']], 'fes_setlist', '_bulk_fes_setlist_uuids', $get, $set);
        static::syncBulkFestivalSongs($sections['encore'], 'fes_encore', '_bulk_fes_encore_uuids', $get, $set);
    }

    // スケジュールから公演を選ぶか（紐付けたツアーにスケジュールがあれば選ぶ。そのときは公演日・会場・備考の欄を出さない）
    // ただし公演日がもう入っていて、その日がスケジュールに無いとき（今あるセットリスト）は、今までどおり欄に手で入れる。
    // 手で入れているときも、「スケジュールから選択」に切り替えたら（_use_schedule）選ぶ
    private static function usesSchedule(Forms\Get $get, ?string $operation = null): bool
    {
        $options = self::formPickOptions($get, $operation);
        if (!$options) return false;
        if (filled($get('_schedule_pick')) || blank($get('date')) || $get('_use_schedule')) return true;
        return self::sameDayKeys($options, self::dateOf($get('date'))) !== [];
    }

    // スケジュールの公演のうち、その日のもの
    private static function sameDayKeys(array $options, string $date): array
    {
        return array_values(array_filter(array_keys($options), fn ($k) => str_starts_with($k, $date . '|')));
    }

    // ツアーのスケジュールを直したとき、結び付いた Yuki's Setlists の会場・備考もスケジュールに合わせる（作ったときに写した会場が残らないように）。
    // 公演は matchScheduleKey で決める（決まらないセットリストはそのまま）。直した数を返す
    public static function syncVenuesFromSchedule(DbConcert $concert): int
    {
        $options = self::scheduleOptions($concert->id);
        if (!$options) return 0;
        $updated = 0;
        foreach (\App\Models\SlSetlist::where('db_concert_id', $concert->id)->get() as $setlist) {
            $key = self::matchScheduleKey($options, self::dateOf($setlist->date), $setlist->venue, $setlist->note);
            if ($key === null) continue;
            [, $venue, $note] = explode('|', $key, 3) + [2 => ''];
            $note = $note !== '' ? $note : null;
            if ($setlist->venue !== $venue || $setlist->note !== $note) {
                $setlist->update(['venue' => $venue, 'note' => $note]);
                $updated++;
            }
        }
        return $updated;
    }

    // 今あるセットリストに合う公演。公演日・会場・備考が同じもの → 同じ日が1公演だけならそれ → 同じ日で備考が同じもの → 同じ日で会場が同じものが1つ。
    // 決まらなければ null（同じ日の 1部・2部 で備考が無いときなど）
    private static function matchScheduleKey(array $options, string $date, ?string $venue, ?string $note): ?string
    {
        $exact = "{$date}|{$venue}|{$note}";
        if (array_key_exists($exact, $options)) return $exact;
        $day = self::sameDayKeys($options, $date);
        if (count($day) === 1) return $day[0];
        foreach ([fn ($k) => filled($note) && str_ends_with($k, '|' . $note), fn ($k) => explode('|', $k)[1] === $venue] as $test) {
            $hits = array_values(array_filter($day, $test));
            if (count($hits) === 1) return $hits[0];
        }
        return null;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('基本情報')
                    ->schema([
                        Forms\Components\Select::make('artist_id')
                            ->label('アーティスト')
                            // 非公開のアーティストも選べる（セットリストは非公開アーティストのものも登録する）
                            ->relationship('artist', 'name', fn($query) => $query->orderBy('id'))
                            ->searchable()
                            ->preload()
                            ->native(false)
                            // 曲ごとのアーティストと同じく、＋ボタンから新しいアーティストを登録できる
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')
                                    ->label('アーティスト名')
                                    ->required()
                                    ->maxLength(255),
                            ])
                            ->createOptionUsing(fn (array $data) => \App\Models\Artist::create(['name' => $data['name']])->id)
                            // 単独ライブのときは必須（曲をアーティストの曲と照らし合わせるため）。フェスは出さない（出演者は「出演者を追加」で選ぶ。混合フェスは曲ごと）
                            ->required(fn (Forms\Get $get) => !$get('fes'))
                            ->hidden(fn (Forms\Get $get) => (bool) $get('fes'))
                            ->dehydratedWhenHidden()
                            ->live()
                            // 一括入力のあとでアーティストを選んだ・変えたときは、一括入力で入った曲をそのアーティストで照らし合わせ直す
                            ->afterStateUpdated(fn (Forms\Get $get, Forms\Set $set) => static::rematchBulkSongs($get, $set)),

                        // database にそのアーティストのツアーがあれば、タイトルはツアー名から選ぶ（無い名前は＋から書く）。
                        // ツアーが1件も無ければ普通の入力欄。どちらも同じ title に入る
                        Forms\Components\Select::make('title')
                            ->label('タイトル')
                            ->required()
                            ->searchable()
                            ->native(false)
                            ->options(function (Forms\Get $get) {
                                // フェスは Database のフェス（イベント）から選ぶ（無いフェスは＋から書く）
                                $titles = $get('fes')
                                    ? DbConcert::where('type', '2')->where('fes', true)->orderByDesc('date1')->pluck('title')
                                    : DbConcert::where('artist_id', $get('artist_id'))->orderByDesc('date1')->pluck('title');
                                // ツアー名に無いタイトルのセットリストを開いたときも、今のタイトルを出す
                                if (filled($get('title'))) $titles->prepend($get('title'));
                                return $titles->unique()->mapWithKeys(fn ($t) => [$t => $t]);
                            })
                            ->createOptionForm([
                                Forms\Components\TextInput::make('title')
                                    ->label('新しいタイトル')
                                    ->required()
                                    ->maxLength(255),
                            ])
                            ->createOptionUsing(fn (array $data): string => $data['title'])
                            // ツアー名を選んだら「database側のツアーとの紐付け」もそのツアーにする。
                            // 同じ名前のツアーが複数あるときは、公演日が期間に入るツアー（決まらなければ選ばない）
                            ->live()
                            ->afterStateUpdated(function (?string $state, Forms\Get $get, Forms\Set $set, string $operation) {
                                if (blank($state)) return;
                                // フェスは、Database のそのフェスの「混合フェス」に合わせる
                                if ($get('fes')) {
                                    if (($mixed = static::isMixedFesTitle($state)) !== null) $set('_mixed', $mixed);
                                    if ($operation === 'create') static::autoPickSchedule($get, $set);
                                    return;
                                }
                                $tours = DbConcert::where('artist_id', $get('artist_id'))->where('title', $state)->get();
                                if ($tours->count() > 1 && filled($get('date'))) {
                                    $date = self::dateOf($get('date'));
                                    $tours = $tours->filter(fn ($t) => (string) $t->date1 <= $date && $date <= (string) ($t->date2 ?: $t->date1));
                                }
                                if ($tours->count() === 1) $set('db_concert_id', $tours->first()->id);
                                // Database でフェス（イベント・フェスのチェックあり）のライブを選んだら、タイプを「フェス」にする
                                if ($tours->isNotEmpty() && $tours->every(fn ($t) => (int) $t->type === 2 && $t->fes)) {
                                    $set('fes', 1);
                                    if (($mixed = static::isMixedFesTitle($state)) !== null) $set('_mixed', $mixed);
                                    // 選んでいたアーティストを出演者に入れる（タイプの「フェス」を押したときと同じ）
                                    if (filled($get('artist_id')) && blank($get('_performers'))) $set('_performers', [(string) $get('artist_id')]);
                                }
                                // スケジュールが1つだけなら選んでおく（作成画面）
                                if ($operation === 'create') static::autoPickSchedule($get, $set);
                            })
                            ->visible(fn (Forms\Get $get) => $get('fes') || self::artistHasTours($get('artist_id')))
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('title')
                            ->label('タイトル')
                            ->required()
                            ->maxLength(255)
                            ->hidden(fn (Forms\Get $get) => $get('fes') || self::artistHasTours($get('artist_id')))
                            ->columnSpanFull(),

                        Forms\Components\Radio::make('fes')
                            ->label('タイプ')
                            ->options([
                                0 => '単独ライブ',
                                1 => 'フェス',
                            ])
                            ->default(0)
                            ->live()
                            // フェスにしたら、上で選んでいたアーティストを出演者に入れる（作成画面。出演者がまだ空のとき）
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set, string $operation) {
                                if ($state && filled($get('artist_id')) && blank($get('_performers'))) $set('_performers', [(string) $get('artist_id')]);
                                if ($operation === 'create') static::autoPickSchedule($get, $set);
                            })
                            // Database のライブ（ツアー名・フェス名）をタイトルに選んだら、種別はそれで決まるので出さない（タイトルを外せば出る）
                            ->hidden(fn (Forms\Get $get) => filled($get('title')) && DbConcert::where('title', $get('title'))->exists())
                            ->dehydratedWhenHidden()
                            ->columnSpanFull(),

                        // 混合フェス：曲ごとに歌った人を付ける（出演者のまとまりにしない）。フェスを選んだときだけ出す。Database のフェスを選んだときは、その「混合フェス」に合わせる
                        Forms\Components\Checkbox::make('_mixed')
                            ->label('混合フェス')
                            ->dehydrated(false)
                            ->live()
                            // チェックを入れたら、出演者のセトリを曲ごとの行（曲ごとにその出演者）にして、混合フェスの入力に入れる（保存するまで書き換えない）
                            ->afterStateUpdated(function ($state, Forms\Get $get, Forms\Set $set) {
                                if ($state) static::convertToMixedFes($get, $set);
                            })
                            ->afterStateHydrated(fn (Forms\Components\Checkbox $component, Forms\Get $get) => $component->state(static::isMixedFesItems((array) $get('fes_setlist'), (array) $get('fes_encore'))))
                            ->visible(fn (Forms\Get $get) => (bool) $get('fes'))
                            ->columnSpanFull(),

                        // 公演日・会場を手で入れているとき（その日がスケジュールに無いなど）に、スケジュールから選ぶのに切り替える。
                        // 入れると下の「スケジュールから選択」が出て、手で入れる欄は隠れる（選ぶまで公演日・会場・備考は今のまま）
                        Forms\Components\Toggle::make('_use_schedule')
                            ->label('スケジュールから選択')
                            ->dehydrated(false)
                            ->live()
                            ->visible(fn (Forms\Get $get, string $operation) => self::formPickOptions($get, $operation) !== [] && !self::usesSchedule($get, $operation))
                            ->columnSpanFull(),

                        // 紐付けたツアーにスケジュールがあれば、マイページと同じように公演を選んで公演日・会場・備考を入れる（その3つの欄は出さない）
                        Forms\Components\Select::make('_schedule_pick')
                            ->label('スケジュールから選択')
                            // もう登録した公演は出さない（作成画面だけ）。全部登録済みで0件になっても手で入れる欄にはせず、候補が空のまま出す
                            ->options(fn (Forms\Get $get, string $operation) => array_diff_key(self::formPickOptions($get, $operation), self::pickRegisteredKeys($get, $operation)))
                            ->visible(fn (Forms\Get $get, string $operation) => self::usesSchedule($get, $operation))
                            ->required()
                            ->searchable()
                            ->native(false)
                            ->dehydrated(false)
                            ->live()
                            // 開いたセットリストに合う公演を選んだ状態にする（選んだ状態で開いても、保存されている公演日・会場・備考は変えない）
                            ->afterStateHydrated(function (Forms\Get $get, Forms\Set $set) {
                                if (blank($get('date'))) return;
                                $key = self::matchScheduleKey(self::formPickOptions($get, 'edit'), self::dateOf($get('date')), $get('venue'), $get('note'));
                                if ($key !== null) $set('_schedule_pick', $key);
                            })
                            // 決まらなかったとき（同じ日の昼・夜など）は、今入っている公演日と会場を出しておく
                            ->helperText(fn (Forms\Get $get) => blank($get('_schedule_pick')) && filled($get('date'))
                                ? '今の公演日・会場：' . \Illuminate\Support\Carbon::parse(self::dateOf($get('date')))->format('Y.m.d') . ' ' . $get('venue') . (filled($get('note')) ? "（{$get('note')}）" : '')
                                : null)
                            ->afterStateUpdated(function (?string $state, Forms\Set $set) {
                                if (blank($state)) return;
                                [$date, $venue, $note] = explode('|', $state, 3) + [2 => ''];
                                $set('date', \App\Filament\Forms\TypedDate::display($date));
                                $set('venue', $venue);
                                $set('note', $note !== '' ? $note : null);
                            })
                            ->columnSpanFull(),

                        \App\Filament\Forms\TypedDate::make('date', '公演日')
                            ->required()
                            ->hidden(fn (Forms\Get $get, string $operation) => self::usesSchedule($get, $operation))
                            ->dehydratedWhenHidden(),

                        Forms\Components\Select::make('venue')
                            ->label('会場')
                            ->required()
                            ->hidden(fn (Forms\Get $get, string $operation) => self::usesSchedule($get, $operation))
                            ->dehydratedWhenHidden()
                            ->searchable()
                            ->native(false)
                            ->options(function (Forms\Get $get) {
                                // スケジュールから選んだ会場のように、まだどこにも無い会場も出す
                                $venues = collect(filled($get('venue')) ? [$get('venue')] : []);

                                // Setlistから会場を取得
                                $setlistVenues = \App\Models\SlSetlist::query()
                                    ->whereNotNull('venue')
                                    ->where('venue', '!=', '')
                                    ->distinct()
                                    ->pluck('venue');

                                // Tourから会場を取得
                                $tourVenues = \App\Models\DbConcert::query()
                                    ->whereNotNull('venue')
                                    ->where('venue', '!=', '')
                                    ->distinct()
                                    ->pluck('venue');

                                // マージしてソート
                                return $venues->merge($setlistVenues)
                                    ->merge($tourVenues)
                                    ->unique()
                                    ->sort()
                                    ->mapWithKeys(fn($v) => [$v => $v]);
                            })
                            ->createOptionForm([
                                Forms\Components\TextInput::make('venue')
                                    ->label('新しい会場名')
                                    ->required()
                                    ->maxLength(255),
                            ])
                            ->createOptionUsing(function (array $data): string {
                                return $data['venue'];
                            }),

                        // 同じ日の 1部・2部、昼公演・夜公演など。スケジュールから選ぶと入る
                        Forms\Components\TextInput::make('note')
                            ->label('備考')
                            ->maxLength(255)
                            ->hidden(fn (Forms\Get $get, string $operation) => self::usesSchedule($get, $operation))
                            ->dehydratedWhenHidden()
                            ->columnSpanFull(),

                        Forms\Components\Select::make('db_concert_id')
                            ->label('database側のツアーとの紐付け')
                            ->options(function (Forms\Get $get) {
                                $artistId = $get('artist_id');
                                if (!$artistId) return [];
                                return DbConcert::where('artist_id', $artistId)->orderByDesc('date1')->pluck('title', 'id');
                            })
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->nullable()
                            ->live()
                            ->afterStateUpdated(fn (Forms\Get $get, Forms\Set $set, string $operation) => $operation === 'create' ? static::autoPickSchedule($get, $set) : null)
                            // ふだんはタイトルから自動で決まるので出さない。タイトルを選んでも決まらなかったとき（同じ名前のツアーが複数で公演日でも決まらない、
                            // ツアー名と違うタイトルなど）だけ出す。フェスは出さない。
                            // 入力した端末で変わる表記の違い（〜と～、全角と半角など）は同じタイトルとみなす
                            ->hidden(fn (Forms\Get $get) => (bool) $get('fes') || blank($get('title'))
                                || (filled($get('db_concert_id')) && \App\Support\DeviceNotation::fold((string) DbConcert::whereKey($get('db_concert_id'))->value('title')) === \App\Support\DeviceNotation::fold((string) $get('title'))))
                            ->dehydratedWhenHidden()
                            ->columnSpanFull(),

                    ])
                    ->columns(2),


                // 混合フェス：曲ごとに歌った人を付ける（出演者のまとまりにしない）。Database のフェスを選んだときは、その「混合フェス」に合わせる
                // 単独ライブの場合のセットリスト
                Forms\Components\Section::make('セットリスト（単独ライブ）')
                    ->extraAttributes(['class' => 'setlist-input-frame'])
                    // ライブ情報が Database にあり、このセットリストがまだ無いときの「セットリストを反映」（同じ曲順があれば DB反映済み）。保存してある中身を移す
                    ->headerActions([static::dbReflectActions(Forms\Components\Actions\Action::class)['setlist']])
                    ->schema([
                        Forms\Components\Tabs::make('single_setlist_input_mode')
                            ->contained(false)
                            // 開いているタブ（通常入力・一括入力）を URL に残し、再読み込みしても同じタブを開く
                            ->persistTabInQueryString('setlist-tab')
                            ->extraAttributes(['class' => 'setlist-input-tabs'])
                            // 一括入力の「通常入力に反映」が終わったら、通常入力のタブ（最初のタブ）を開く
                            ->extraAlpineAttributes(['x-on:setlist-bulk-applied.window' => 'tab = getTabs()[0]'])
                            ->tabs([
                                Forms\Components\Tabs\Tab::make('通常入力')
                                    ->schema([
                        Forms\Components\Repeater::make('setlist')
                            ->live(debounce: 0)
                            ->label('本編')
                            ->schema([
                                Forms\Components\Hidden::make('_uuid')
                                    ->default(fn() => \Illuminate\Support\Str::uuid()->toString()),
                                // 🎵 曲名セレクト
                                // 候補にはSlSong（既存のセットリスト楽曲）に加え、DbSongのうちまだ
                                // どのSlSongとも紐付いていないもの（セットリスト楽曲としては未登録）も
                                // 出す。候補に無ければ今まで通りcreateOptionFormから新規作成する。
                                Forms\Components\Select::make('song')
                                    ->label('曲名')
                                    // 1曲目の行は最初から出ているので、ほかの欄（別表記・共演者など）が空なら必須にしない。空の行は保存のときに外す（Database のパターンと同じ）
                                    ->required(fn ($livewire, Forms\Get $get) => DbSetlistResource::songRequired($livewire, $get))
                                    ->options(fn() => static::songOptionsWithUnlinkedDbSongs())
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->afterStateUpdated(function ($state, $set) {
                                        $set('song', static::resolveSongOptionValue($state));
                                        // 曲を差し替えても別表記・共演者は残す
                                        DbSetlistResource::clearSongDetails($set);
                                    })
                                    ->createOptionForm([
                                        Forms\Components\TextInput::make('title')
                                            ->label('新しい曲名')
                                            ->required()
                                            ->maxLength(255),
                                    ])
                                    ->createOptionUsing(function (array $data, Forms\Get $get): int {
                                        $artistId = $get('../../artist_id');

                                        $song = \App\Models\SlSong::firstOrCreate(
                                            [
                                                'title' => $data['title'],
                                                'artist_id' => $artistId,
                                            ],
                                            []
                                        );

                                        return $song->id;
                                    })
                                    ->columnSpanFull(),

                                // 🎛️ 詳細設定（折りたたみ）
                                Forms\Components\Section::make('詳細設定')
                                    ->schema([
                                        Forms\Components\Grid::make(2)
                                            ->schema([
                                                Forms\Components\Toggle::make('medley')
                                                    ->label('メドレー (2曲目以降)')
                                                    ->default(false)
                                                    ->live(),
                                                // 別表記はメドレーの右隣
                                                Forms\Components\TextInput::make('alternative_title')
                                                    // 曲の一覧は打つたびにサーバーへ送る（live）ので、文字の欄だけは送らない（打っている途中で描き直されて入力が消えるため）
                                                    ->live(condition: false)
                                                    ->label('別表記')
                                                    // 入力候補：その曲の盤の表記と、前に使った別表記（記号の違いだけのものは1つ）
                                                    ->datalist(fn (Forms\Get $get) => \App\Support\SongVersions::forSlSong($get('song')))
                                                    ->placeholder('例: I\'LL BE')
                                                    ->maxLength(255),
                                                // メドレーにチェックしたときだけ出す（タイトルのあるメドレーは少ない）。メドレーのどの曲に入れても、メドレーの曲の上にタイトルの行を出し、曲番はその行に付ける
                                                Forms\Components\TextInput::make('medley_title')
                                                    // 曲の一覧は打つたびにサーバーへ送る（live）ので、文字の欄だけは送らない（打っている途中で描き直されて入力が消えるため）
                                                    ->live(condition: false)
                                                    ->label('メドレーのタイトル')
                                                    ->visible(fn (Forms\Get $get) => (bool) $get('medley'))
                                                    ->maxLength(255)->columnSpanFull(),
                                            ]),
                                        // 共演者・アーティストは表示形式の隣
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
                                        ]),
                                    ])
                                    ->collapsible() // ← 折りたたみ可能
                                    ->collapsed(fn (Forms\Get $get) => !\App\Filament\Resources\DbSetlistResource::hasSongDetails($get))
                                    ->columnSpanFull(),
                            ])
                            ->columns(1)
                            // 1曲目の行は最初から出しておく（Database のパターンと同じ）
                            ->defaultItems(1)
                            ->reorderable()
                            ->itemLabel(function (array $state, $component): ?string {
                                $items = $component->getState();
                                if (!is_array($items)) return '1';

                                $currentUuid = $state['_uuid'] ?? null;
                                if (!$currentUuid) return '?';

                                $number = 0;
                                foreach ($items as $item) {
                                    $isMedley = !empty($item['medley']);
                                    $uuid = $item['_uuid'] ?? null;

                                    if ($uuid === $currentUuid) {
                                        if ($isMedley) {
                                            return '';
                                        } else {
                                            $number++;
                                            return (string)$number;
                                        }
                                    }

                                    if (!$isMedley) {
                                        $number++;
                                    }
                                }

                                return '1';
                            })
                            ->addActionLabel('曲を追加')
                            ->columnSpanFull(),

                        static::encoreGroupsField(),

                                    ]),
                                Forms\Components\Tabs\Tab::make('一括入力')
                                    ->schema([
                                        Forms\Components\Textarea::make('_bulk_live_input')
                                            ->label('本編・アンコール')
                                            ->rows(30)
                                            ->placeholder("曲名を1行ずつ入力\n\n")
                                            ->helperText(new HtmlString('本編とアンコールの間に空行を1行入力してください。<br>共演者は「曲名 #共演者」または「曲名 / アーティスト」。'))
                                            ->dehydrated(false)
                                            ->columnSpanFull(),
                                        // 打つたびに反映すると、曲の行を全部作り直すので入力が止まる。ボタンを押したときだけ反映する
                                        Forms\Components\Actions::make([
                                            static::bulkApplyAction('applyBulkLiveSetlist', false),
                                        ])->columnSpanFull(),
                                        Forms\Components\Hidden::make('_bulk_setlist_uuids')->default([])->dehydrated(false),
                                        // 一括入力で新しく入った行（確認のダイアログと新しい曲の登録は、この行だけを見る）
                                        Forms\Components\Hidden::make('_bulk_added_uuids')->default([])->dehydrated(false),
                                        Forms\Components\Hidden::make('_bulk_encore_uuids')->default([])->dehydrated(false),
                                        Forms\Components\Hidden::make('_bulk_encore_items')->default([])->dehydrated(false),
                                    ]),
                            ]),
                    ])
                    ->hidden(fn(Forms\Get $get) => (bool)$get('fes'))
                    ->columnSpanFull(),

                // フェスの場合のセットリスト
                // フェスの場合のセットリスト
                Forms\Components\Section::make(fn (Forms\Get $get) => $get('_mixed') ? 'セットリスト（混合フェス）' : '出演者')
                    ->extraAttributes(['class' => 'setlist-input-frame'])
                    ->schema([
                        // 作成画面：保存する前に出演者を選ぶ（選んだ順に、保存したときに出演者として入れる。CreateSlSetlist）。セットリストは保存したあと出演者ごとのページで
                        Forms\Components\Select::make('_performers')
                            ->label('出演者')
                            ->multiple()
                            ->searchable()
                            ->native(false)
                            ->options(fn ($state) => static::fesArtistOptions(null, (array) $state))
                            // アーティスト欄と同じく、＋ボタンから新しいアーティストを登録できる
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')
                                    ->label('アーティスト名')
                                    ->required()
                                    ->maxLength(255),
                            ])
                            ->createOptionUsing(fn (array $data) => \App\Models\Artist::create(['name' => $data['name']])->id)
                            ->dehydrated(false)
                            ->visible(fn (Forms\Get $get, string $operation) => $operation === 'create' && !$get('_mixed')),
                        // ふつうのフェス：Database のイベントの編集と同じ「出演者」の一覧（セットリストはダイアログで）
                        Forms\Components\View::make('filament.forms.yuki-fes-lineup')
                            ->visible(fn (Forms\Get $get, string $operation) => $operation !== 'create' && !$get('_mixed')),
                        Forms\Components\Tabs::make('festival_setlist_input_mode')
                            // 混合フェスだけ（曲ごとにアーティストを付ける。出演者のまとまりでは入れない）。ふつうのフェスは出演者の一覧（行ごとのページで保存）
                            ->visible(fn (Forms\Get $get) => (bool) $get('_mixed'))
                            ->extraAttributes(['class' => 'setlist-input-tabs'])
                            ->contained(false)
                            // 開いているタブ（通常入力・一括入力）を URL に残し、再読み込みしても同じタブを開く
                            ->persistTabInQueryString('fes-setlist-tab')
                            // 一括入力の「通常入力に反映」が終わったら、通常入力のタブ（最初のタブ）を開く
                            ->extraAlpineAttributes(['x-on:setlist-bulk-applied.window' => 'tab = getTabs()[0]'])
                            ->tabs([
                                Forms\Components\Tabs\Tab::make('通常入力')
                                    ->schema([
                        Forms\Components\Repeater::make('fes_setlist')
                            ->label('本編')
                            ->schema([
                                Forms\Components\Hidden::make('_uuid')
                                    ->default(fn() => \Illuminate\Support\Str::uuid()->toString()),
                                // 種別：混合フェスは曲ごと（song。曲ごとに歌った人）
                                Forms\Components\Hidden::make('type')
                                    ->default('song'),

                                // その曲のアーティスト（1人）。一緒に歌った人は「共演者」（詳細設定）に文字で入れる
                                Forms\Components\Select::make('artist')
                                    ->label('アーティスト')
                                    ->options(fn ($state) => static::fesArtistOptions(null, is_numeric($state) ? [$state] : [])
                                        // 一括入力で入れた、まだ登録されていないアーティスト（登録するときに作る）
                                        + (static::newArtistName($state) !== null ? [$state => static::newArtistName($state) . '（新規）'] : []))
                                    ->afterStateHydrated(fn (Forms\Components\Select $component, $state) => $component->state(is_numeric($state) ? (int) $state : $state))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->columnSpan(1),

                                // type:'song' のみ表示
                                Forms\Components\Select::make('song')
                                    ->label('曲名')
                                    ->options(fn() => static::songOptionsWithUnlinkedDbSongs())
                                    ->afterStateHydrated(fn(Forms\Components\Select $component, $state) => $component->state($state !== null ? (int)$state : null))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->afterStateUpdated(function ($state, $set, Forms\Get $get) {
                                        $set('song', static::resolveSongOptionValue($state));
                                        // 曲を差し替えても別表記・共演者は残す
                                        DbSetlistResource::clearSongDetails($set);
                                        static::setSongOwner($get('song'), $set);
                                    })
                                    ->createOptionForm([
                                        Forms\Components\TextInput::make('title')
                                            ->label('曲名')
                                            ->required()
                                            ->maxLength(255),
                                    ])
                                    ->createOptionUsing(function (array $data, Forms\Get $get): int {
                                        $artistId = $get('artist');
                                        $song = \App\Models\SlSong::firstOrCreate(
                                            ['title' => $data['title'], 'artist_id' => $artistId],
                                            []
                                        );
                                        return $song->id;
                                    })
                                    ->columnSpan(1),

                                static::mixedSongDetails(),

                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->live()
                            ->reorderable()
                            ->itemLabel(function (array $state, $component): ?string {
                                $items = $component->getState();
                                if (!is_array($items)) return '1';
                                $currentUuid = $state['_uuid'] ?? null;
                                $number = 0;
                                foreach ($items as $item) {
                                    if (($item['type'] ?? 'song') === 'block') continue;
                                    if (empty($item['medley'])) $number++;
                                    if (($item['_uuid'] ?? null) === $currentUuid) {
                                        return empty($item['medley']) ? (string)$number : '';
                                    }
                                }
                                return (string)$number;
                            })
                            ->addActionLabel('曲を追加')
                            ->columnSpanFull(),

                        Forms\Components\Repeater::make('fes_encore')
                            ->label('アンコール')
                            ->schema([
                                Forms\Components\Hidden::make('_uuid')
                                    ->default(fn() => \Illuminate\Support\Str::uuid()->toString()),
                                Forms\Components\Hidden::make('encore_block_start')->default(false),
                                // 種別：混合フェスは曲ごと（song。曲ごとに歌った人）
                                Forms\Components\Hidden::make('type')
                                    ->default('song'),
                                // その曲のアーティスト（1人）。一緒に歌った人は「共演者」（詳細設定）に文字で入れる
                                Forms\Components\Select::make('artist')
                                    ->label('アーティスト')
                                    ->options(fn ($state) => static::fesArtistOptions(null, is_numeric($state) ? [$state] : [])
                                        // 一括入力で入れた、まだ登録されていないアーティスト（登録するときに作る）
                                        + (static::newArtistName($state) !== null ? [$state => static::newArtistName($state) . '（新規）'] : []))
                                    ->afterStateHydrated(fn (Forms\Components\Select $component, $state) => $component->state(is_numeric($state) ? (int) $state : $state))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->columnSpan(1),

                                Forms\Components\Select::make('song')
                                    ->label('曲名')
                                    ->options(fn() => static::songOptionsWithUnlinkedDbSongs())
                                    ->afterStateHydrated(fn(Forms\Components\Select $component, $state) => $component->state($state !== null ? (int)$state : null))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->afterStateUpdated(function ($state, $set, Forms\Get $get) {
                                        $set('song', static::resolveSongOptionValue($state));
                                        // 曲を差し替えても別表記・共演者は残す
                                        DbSetlistResource::clearSongDetails($set);
                                        static::setSongOwner($get('song'), $set);
                                    })
                                    ->createOptionForm([
                                        Forms\Components\TextInput::make('title')
                                            ->label('曲名')
                                            ->required()
                                            ->maxLength(255),
                                    ])
                                    ->createOptionUsing(function (array $data, Forms\Get $get): int {
                                        $artistId = $get('artist');
                                        $song = \App\Models\SlSong::firstOrCreate(
                                            ['title' => $data['title'], 'artist_id' => $artistId],
                                            []
                                        );
                                        return $song->id;
                                    })
                                    ->columnSpan(1),

                                static::mixedSongDetails(),

                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->live()
                            ->reorderable()
                            ->itemLabel(function (array $state, $component): ?string {
                                // 2つ目からのアンコールの1曲目には「アンコール2」などを付ける（曲番はアンコールごとに1から）
                                $items = array_values((array) $component->getState());
                                $encoreNumber = 1;
                                $number = 0;
                                foreach ($items as $index => $item) {
                                    if ($index > 0 && !empty($item['encore_block_start'])) { $encoreNumber++; $number = 0; }
                                    if (empty($item['medley'])) $number++;
                                    if (($item['_uuid'] ?? null) === ($state['_uuid'] ?? null)) {
                                        $label = empty($item['medley']) ? (string) $number : '';
                                        return $index > 0 && !empty($item['encore_block_start']) ? 'アンコール' . $encoreNumber . ' · ' . $label : $label;
                                    }
                                }
                                return (string) ($number + 1);
                            })
                            ->addActionLabel('曲を追加')
                            ->columnSpanFull(),
                        Forms\Components\Actions::make([
                            Forms\Components\Actions\Action::make('addFestivalEncore')
                                ->label('アンコールを追加')
                                // 新しいアンコールの1曲目（曲ごとの行）を足す
                                ->action(function (Forms\Get $get, Forms\Set $set): void {
                                    $items = (array) $get('fes_encore');
                                    $uuid = (string) \Illuminate\Support\Str::uuid();
                                    $items[$uuid] = [
                                        '_uuid' => $uuid,
                                        'type' => 'song',
                                        'encore_block_start' => $items !== [],
                                    ];
                                    $set('fes_encore', $items);
                                }),
                        ])->columnSpanFull(),
                                    ]),
                                // 混合フェスだけ（ふつうのフェスは出演者ごとの一括入力）
                                Forms\Components\Tabs\Tab::make('一括入力')
                                    ->visible(fn (Forms\Get $get) => (bool) $get('_mixed'))
                                    ->schema([
                                        Forms\Components\Textarea::make('_bulk_fes_input')
                                            ->label('本編・アンコール')
                                            ->rows(30)
                                            ->placeholder("曲名 / アーティスト\n\nアンコール曲名 / アーティスト")
                                            ->helperText(new HtmlString('本編とアンコールの間に空行を1行入力してください。<br>アーティストは「曲名 / アーティスト名」。共演者は「曲名 #共演者」。'))
                                            ->dehydrated(false)
                                            ->columnSpanFull(),
                                        // 打つたびに反映すると、曲の行を全部作り直すので入力が止まる。ボタンを押したときだけ反映する
                                        Forms\Components\Actions::make([
                                            static::bulkApplyAction('applyBulkFestivalSetlist', true),
                                        ])->columnSpanFull(),
                                        Forms\Components\Hidden::make('_bulk_fes_setlist_uuids')->default([])->dehydrated(false),
                                        Forms\Components\Hidden::make('_bulk_fes_added_uuids')->default([])->dehydrated(false),
                                        Forms\Components\Hidden::make('_bulk_fes_encore_uuids')->default([])->dehydrated(false),
                                    ]),
                            ]),
                    ])
                    ->hidden(fn(Forms\Get $get) => !(bool)$get('fes'))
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
                Tables\Columns\TextColumn::make('artist.name')
                    ->label('アーティスト')
                    // フェスはアーティストが入っていても出さない
                    ->state(fn ($record) => $record->fes ? null : $record->artist?->name)
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('title')
                    ->label('タイトル')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('date')
                    ->label('公演日')
                    ->date('Y.m.d')
                    ->sortable(),
                Tables\Columns\TextColumn::make('year')
                    ->label('年')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('作成日')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('fes')
                    ->label('種別')
                    ->options([
                        0 => '単独ライブ',
                        1 => 'フェス',
                    ]),
                Tables\Filters\SelectFilter::make('artist')
                    ->relationship('artist', 'name', fn($query) => $query->where('visible', 1)->orderBy('id'))
                    ->label('アーティスト')
                    ->searchable()
                    // 文字を入れなくても、開いたときに候補を出す
                    ->preload(),
                Tables\Filters\SelectFilter::make('year')
                    ->label('年')
                    ->options(function () {
                        return \App\Models\SlSetlist::query()
                            ->whereNotNull('year')
                            ->distinct()
                            ->orderBy('year', 'desc')
                            ->pluck('year', 'year');
                    }),
                Tables\Filters\TernaryFilter::make('db_concert_id')
                    ->label('DB紐付け状態')
                    ->nullable()
                    ->trueLabel('紐付け済み')
                    ->falseLabel('未紐付け（フェス除く）')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('db_concert_id'),
                        false: fn ($query) => $query->whereNull('db_concert_id')->where('fes', 0),
                    ),
            ])
            ->actions([
                // 混合フェス：Database に同じ名前のライブがまだ無ければ、アーティストを選んで反映する
                Tables\Actions\Action::make('fesCopyToDatabase')
                    ->label('DBに反映')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    // 全体が混合フェスの公演だけ（編集画面に出演者の一覧が無いため）。ふつうのフェスは編集画面の出演者の行から
                    ->visible(fn (SlSetlist $record) => (bool) $record->fes && static::isMixedFesItems((array) $record->fes_setlist, (array) $record->fes_encore)
                        && static::fesUnlinkedPerformers($record) !== [])
                    ->modalHeading('データベースに反映')
                    ->modalDescription('選んだアーティストのライブをデータベースに登録し、曲を入力済みのセットリストパターンの作成画面を開きます。曲は作成画面で保存したときに登録します。')
                    ->modalSubmitActionLabel('反映する')
                    // アーティストを選ぶだけ。候補は、まだ反映していない出演者のアーティスト
                    ->form(fn (SlSetlist $record) => static::fesToDatabaseFields($record, true))
                    ->fillForm(fn (SlSetlist $record) => [
                        'title' => $record->title,
                        'date1' => $record->date,
                        'venue' => $record->venue,
                    ])
                    ->action(function (array $data, SlSetlist $record, Tables\Actions\Action $action) {
                        // 選んだアーティストの出番を全部：ライブは1つ作り、パターンは出番ごとに作成画面を続けて開く
                        $units = static::fesUnlinkedUnitsFor($record, (int) $data['artist_id']);
                        [$field, $key] = $units !== [] ? array_pad(explode('|', (string) $units[0], 2), 2, '') : ['', ''];
                        $url = $units !== [] ? static::createFesConcert($record, $data, $field, $key, $action, array_slice($units, 1)) : null;

                        return $url ? redirect($url) : null;
                    }),
                // フェス：出演者が全員、同じ曲順のパターンまで Database にあれば「DB反映済み」（押せない。単独ライブと同じ）
                Tables\Actions\Action::make('fesAdded')
                    ->label('DB反映済み')
                    ->icon('heroicon-o-check-circle')
                    ->color('gray')
                    // チェックだけ緑（AdminPanelProvider の .db-reflected）
                    ->extraAttributes(['class' => 'db-reflected'])
                    ->disabled()
                    ->visible(fn (SlSetlist $record) => (bool) $record->fes && static::fesAllAdded($record)),
                // 「DBに反映」「セットリストを追加」（編集画面の上にも同じものを出す。EditSlSetlist）
                ...array_values(static::dbReflectActions(Tables\Actions\Action::class)),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('date', 'desc');
    }

    // Yuki's Setlists の「DBに反映」（live：ライブ情報がまだ無いとき）と「セットリストを反映」（setlist：ライブ情報はあり、このセットリストがまだ無いとき。同じ曲順があれば DB反映済み）。
    // 一覧の行（Tables\Actions\Action）、編集画面の上（live。Filament\Actions\Action）、編集画面のセットリストの枠（setlist。Forms\Components\Actions\Action）で同じものを使う
    public static function dbReflectActions(string $class): array
    {
        return [
                    'live' => $class::make('copyToDatabase')
                        ->label('DBに反映')
                        ->icon('heroicon-o-document-duplicate')
                        ->color('gray')
                        ->visible(fn (SlSetlist $record) => !$record->fes && !$record->db_concert_id && (!empty($record->setlist) || !empty($record->encore)))
                        ->modalHeading('データベースに反映')
                        ->modalDescription('このセットリストのツアー・ライブをデータベースに登録し、曲を入力済みのライブ情報の画面を開きます。曲はその画面で保存したときに登録します。')
                        ->modalSubmitActionLabel('反映する')
                        ->form(fn (SlSetlist $record) => [
                            Forms\Components\Select::make('artist_id')
                                ->label('アーティスト')
                                ->options(fn () => \App\Models\Artist::where('visible', 1)->orderBy('id')->pluck('name', 'id')->all())
                                ->required()
                                ->native(false)
                                ->searchable(),

                            Forms\Components\TextInput::make('title')
                                ->label('タイトル')
                                ->required()
                                ->maxLength(255),

                            Forms\Components\Radio::make('type')
                                ->label('タイプ')
                                ->options([
                                    0 => 'ツアー',
                                    1 => '単発ライブ',
                                    2 => 'イベント',
                                ])
                                ->default(0)
                                ->required(),

                            \App\Filament\Forms\TypedDate::make('date1', '開始日')
                                ->required(),

                            // 終了日は開始日より後の日だけ（1日だけのときは空）
                            \App\Filament\Forms\TypedDate::make('date2', '終了日')
                                ->rules([\App\Filament\Forms\TypedDate::afterStart()]),

                            Forms\Components\TextInput::make('venue')
                                ->label('会場')
                                ->maxLength(255),

                            Forms\Components\Textarea::make('schedule')
                                ->label('スケジュール')
                                ->rows(6),
                        ])
                        ->fillForm(fn (SlSetlist $record) => [
                            'artist_id' => $record->artist_id,
                            'title' => $record->title,
                            'type' => 0,
                            'date1' => $record->date,
                            'venue' => $record->venue,
                        ])
                        // ここで登録するのはツアー・ライブだけ。曲とパターンは、「パターンを追加」と同じく作成画面で保存したときに登録する
                        // （データベースの曲に合わない曲は、保存のときにダイアログで確かめる。CreateDbSetlist）
                        ->action(function (array $data, SlSetlist $record, $action) {
                            // 同じアーティストに同じ名前のツアー・ライブがもうあれば、作らずに知らせる（ダイアログは開いたまま。タイトルを直せる）
                            $normalized = static::normalizeTourTitle($data['title']);
                            $duplicate = DbConcert::where('artist_id', $data['artist_id'])->get(['id', 'title'])
                                ->first(fn (DbConcert $c) => static::normalizeTourTitle($c->title) === $normalized);
                            if ($duplicate) {
                                Notification::make()
                                    ->danger()
                                    ->title('同じ名前のツアー・ライブがすでにあります')
                                    ->body("「{$duplicate->title}」はもうデータベースに登録されています。タイトルを確かめてください。")
                                    ->send();
                                $action->halt();
                            }

                            $tour = DbConcert::create([
                                'artist_id' => $data['artist_id'],
                                'title' => $data['title'],
                                'type' => $data['type'],
                                'date1' => $data['date1'],
                                'date2' => $data['date2'] ?? null,
                                'venue' => $data['venue'] ?? null,
                                'schedule' => $data['schedule'] ?? null,
                            ]);

                            // 同じツアー（artist_id + title）の他の公演日も含めて
                            // 「コピー済み」にする。同じツアーへ複数回行った場合でも
                            // ツアー自体は1回コピーすれば十分なため。
                            // タイトルの完全一致ではなく正規化した上での比較にするのは、
                            // スマートクォート("")と直引用符("")のような表記ゆれがあると
                            // 完全一致では同一ツアーの別公演を見つけられず、片方だけ
                            // コピー済みになったままボタンが消えない事故が起きるため。
                            $normalizedTitle = static::normalizeTourTitle($record->title);
                            SlSetlist::where('artist_id', $record->artist_id)
                                ->get(['id', 'title'])
                                ->filter(fn (SlSetlist $s) => static::normalizeTourTitle($s->title) === $normalizedTitle)
                                ->each(fn (SlSetlist $s) => $s->update(['db_concert_id' => $tour->id]));
                            // 自分（タイトルを直してコピーしたときなど、上で見つからなかったとき）も、登録したツアーにつなぐ
                            $record->update(['db_concert_id' => $tour->id]);

                            Notification::make()
                                ->success()
                                ->title('ツアー・ライブを登録しました')
                                ->body("「{$tour->title}」を登録しました。セットリストを保存すると曲を登録します。")
                                ->send();

                            // 1つ目のセットリストは、ライブ情報の編集画面の中のセットリストの入力で入れる（曲を入れた状態で開く。EmbeddedSetlistCreator が from_sl_setlist を読む）。
                            // 「変更を保存」で一緒に保存し、そのままライブ情報の編集画面（「セットリストを追加」「複製」のある画面）になる
                            return redirect(\App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $tour->id, 'from_sl_setlist' => $record->id]));
                        }),
                    'setlist' => $class::make('addSetlistPattern')
                        // 同じ曲順のパターンがもうあれば「DB反映済み」（押せない。フェスの出演者の行と同じ）。
                        // 「DBに反映」はライブ情報がまだ無いときだけ。ライブ情報があれば、パターンが0でもほかにあっても「セットリストを反映」
                        ->label(fn (SlSetlist $record) => static::duplicatePattern($record) ? 'DB反映済み' : 'セットリストを反映')
                        ->icon(fn (SlSetlist $record) => static::duplicatePattern($record) ? 'heroicon-o-check-circle' : 'heroicon-o-plus-circle')
                        ->disabled(fn (SlSetlist $record) => static::duplicatePattern($record) !== null)
                        ->extraAttributes(fn (SlSetlist $record) => static::duplicatePattern($record) ? ['class' => 'db-reflected'] : [])
                        ->color('gray')
                        // 作成画面（まだ保存していない）では出さない
                        ->visible(fn (?SlSetlist $record) => $record && !$record->fes && $record->db_concert_id && (!empty($record->setlist) || !empty($record->encore)))
                        // 押しただけでは登録しない。曲を入れた状態でパターンの作成画面を開き、直してから保存したときにまとめて登録する
                        // （データベースの曲に合わない曲は、保存のときにダイアログで確かめる。CreateDbSetlist）。
                        // 同じ曲順のパターンがもうあれば、先にダイアログで知らせる
                        ->requiresConfirmation(fn (SlSetlist $record) => static::duplicatePattern($record) !== null)
                        ->modalHidden(fn (SlSetlist $record) => static::duplicatePattern($record) === null)
                        ->modalHeading('セットリストが重複しています')
                        // パターンが1つだけのツアーは、どのパターンか言わなくても分かるので名前を出さない
                        ->modalDescription(fn (SlSetlist $record) => (DbSetlist::where('tour_id', $record->db_concert_id)->count() > 1
                            ? '「' . static::patternLabel(static::duplicatePattern($record)) . '」と' : '') . 'セットリストが重複しています。それでも追加しますか？')
                        ->modalSubmitActionLabel('それでも追加する')
                        // 確認のダイアログは狭く、ボタンが3つ並ぶと「それでも追加する」が2行になるので広げる
                        ->modalWidth(\Filament\Support\Enums\MaxWidth::Large)
                        // 重複しているパターンに公演日を足したいときは、そのパターンの編集画面へ
                        ->extraModalFooterActions(fn (SlSetlist $record) => ($pattern = static::duplicatePattern($record)) ? [
                            $class::make('editDuplicatePattern')
                                ->label('編集画面に移動')
                                ->color('gray')
                                ->url(DbSetlistResource::getUrl('edit', ['record' => $pattern])),
                        ] : [])
                        // 1つ目のセットリストは、ライブ情報の画面の中のセットリストの入力で入れる（曲を入れた状態で開く。EmbeddedSetlistCreator が from_sl_setlist を読む）
                        ->action(fn (SlSetlist $record) => redirect(static::tourHasNoPatterns($record)
                            ? \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $record->db_concert_id, 'from_sl_setlist' => $record->id])
                            : DbSetlistResource::getUrl('create', ['tour_id' => $record->db_concert_id, 'from_sl_setlist' => $record->id]))),
        ];
    }

    // 紐付いた Database のライブ情報に、セットリスト（パターン）がまだ無い
    public static function tourHasNoPatterns(SlSetlist $record): bool
    {
        return $record->db_concert_id && !DbSetlist::where('tour_id', $record->db_concert_id)->exists();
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
            'index' => Pages\ListSlSetlists::route('/'),
            'create' => Pages\CreateSlSetlist::route('/create'),
            'edit' => Pages\EditSlSetlist::route('/{record}/edit'),
            // フェスの出演者1組のセットリスト（その出演者の分だけ保存する）
            'performer' => Pages\EditFesPerformer::route('/{record}/performers/{field}/{key}'),
        ];
    }

    // タイトル正規化は SlSetlist（保存時の自動紐付け）と共通
    private static function normalizeTourTitle(string $title): string
    {
        return SlSetlist::normalizeTourTitle($title);
    }

    // パターンの名前（公演日「5.30 大阪城ホール」とタイトル）。無ければ「パターン N」
    private static function patternLabel(?DbSetlist $pattern): string
    {
        $text = $pattern ? \App\Support\PatternTitle::text($pattern) : '';

        return $text !== '' ? $text : 'パターン ' . $pattern?->order_no;
    }

    // 「パターンを追加」で入れる曲（DbSetlistResource::formDataFromSlSetlist）と曲順がまったく同じ、ツアーの今のパターン。無ければ null。
    // 本編とアンコールの曲（曲 ID か曲名の文字）とメドレーを比べる。1回のリクエストの中では覚えておく（ダイアログの見出し・文・ボタンで何度も呼ぶため）
    private static array $duplicatePatterns = [];

    private static function duplicatePattern(SlSetlist $record): ?DbSetlist
    {
        return array_key_exists($record->id, static::$duplicatePatterns)
            ? static::$duplicatePatterns[$record->id]
            : static::$duplicatePatterns[$record->id] = static::findDuplicatePattern($record);
    }

    // フェスの出演者のまとまり（block）を、その出演者だけのセットリストにしたもの（保存しない。本編の出演者は本編、アンコールの出演者はアンコールに入れる。
    // 本編の最後とアンコールが同じアーティストなら、合わせて1つ）。
    // 出演者のページの「DBに反映」「セットリストを追加」で、パターンの作成画面に曲を入れるのに使う。出演者が無い・曲ごとのまとまりなら null
    public static function fesBlockSetlist(SlSetlist $record, string $field, string $key): ?array
    {
        $field = $field === 'fes_encore' ? 'fes_encore' : 'fes_setlist';
        $items = array_values((array) $record->{$field});
        $unit = \App\Support\YukiFesUnits::find($items, $key);
        if (!$unit) {
            return null;
        }
        // 混合フェス（曲ごとに歌った人）：そのまとまりの曲を全部入れる。アーティストは最初に歌った人（ダイアログで選び直せる）
        if ($unit['kind'] === 'songs') {
            $songs = array_slice($items, $unit['from'], $unit['to'] - $unit['from'] + 1);
            $artistId = (int) (collect($songs)->map(fn ($item) => ((array) $item)['artist'] ?? null)->first(fn ($id) => is_numeric($id) && (int) $id) ?? 0);
            $main = $field === 'fes_setlist' ? $songs : [];
            $encore = $field === 'fes_encore' ? $songs : [];
            // 本編の最後のまとまりとアンコールがどちらも曲ごとなら、合わせて1つ（本編＋アンコール。Golden Circle など）
            $mainItems = array_values((array) $record->fes_setlist);
            $mainUnits = \App\Support\YukiFesUnits::units($mainItems);
            $last = $mainUnits !== [] ? end($mainUnits) : null;
            $encoreSongs = array_values(array_filter((array) $record->fes_encore, fn ($item) => (((array) $item)['type'] ?? 'block') === 'song'));
            if ($last && $last['kind'] === 'songs' && $encoreSongs !== [] && ($field === 'fes_encore' || $last['key'] === $key)) {
                $main = array_slice($mainItems, $last['from'], $last['to'] - $last['from'] + 1);
                $encore = $encoreSongs;
            }
            $setlist = $record->replicate();
            $setlist->setlist = array_map(fn ($item) => (array) $item, $main);
            $setlist->encore = array_map(fn ($item) => (array) $item, $encore);

            return ['setlist' => $setlist, 'artist_id' => $artistId ?: null, 'mixed' => true, 'empty' => $main === [] && $encore === []];
        }
        $block = (array) $items[$unit['from']];
        $artistId = is_numeric($block['artist'] ?? null) ? (int) $block['artist'] : 0;
        if (!$artistId) {
            return null;
        }
        $songs = array_values((array) ($block['songs'] ?? []));
        $main = $field === 'fes_setlist' ? $songs : [];
        $encore = $field === 'fes_encore' ? $songs : [];
        // 本編の最後の出演者と同じアーティストがアンコールにもいれば、1つのステージ（本編＋アンコール）として合わせる（B'z presents UNITE の B'z など）
        $mainItems = array_values((array) $record->fes_setlist);
        $mainUnits = \App\Support\YukiFesUnits::units($mainItems);
        $lastMain = $mainUnits !== [] && end($mainUnits)['kind'] === 'block' ? (array) $mainItems[end($mainUnits)['from']] : null;
        $encoreSongs = collect((array) $record->fes_encore)->filter(fn ($item) => (((array) $item)['type'] ?? 'block') === 'block' && (int) (((array) $item)['artist'] ?? 0) === $artistId)
            ->flatMap(fn ($item) => array_values((array) (((array) $item)['songs'] ?? [])))->values()->all();
        if ($lastMain && (int) ($lastMain['artist'] ?? 0) === $artistId && $encoreSongs !== []
            && ($field === 'fes_encore' || ($lastMain['_uuid'] ?? null) === ($block['_uuid'] ?? null))) {
            $main = array_values((array) ($lastMain['songs'] ?? []));
            $encore = $encoreSongs;
        }
        $setlist = $record->replicate();
        $setlist->setlist = $main;
        $setlist->encore = $encore;

        return ['setlist' => $setlist, 'artist_id' => $artistId, 'mixed' => false, 'empty' => $main === [] && $encore === []];
    }

    // フェスの出演者のアーティスト（出演順・重なりなし。混合フェスは曲ごとの歌った人）。[id => 名前, …]
    public static function fesPerformerArtists(SlSetlist $record): array
    {
        $ids = [];
        foreach (['fes_setlist', 'fes_encore'] as $field) {
            foreach ((array) $record->{$field} as $item) {
                $item = (array) $item;
                foreach (array_merge([$item['artist'] ?? null], (array) ($item['artists'] ?? [])) as $id) {
                    if (is_numeric($id) && (int) $id) $ids[(int) $id] = true;
                }
            }
        }
        $names = \App\Models\Artist::whereIn('id', array_keys($ids))->pluck('name', 'id');

        return collect(array_keys($ids))->filter(fn ($id) => isset($names[$id]))->mapWithKeys(fn ($id) => [$id => $names[$id]])->all();
    }

    // フェスの出演者が全員、Database に同じ曲順のパターンまであるか（出演者がいなければ false）
    private static function fesAllAdded(SlSetlist $record): bool
    {
        $any = false;
        foreach (['fes_setlist', 'fes_encore'] as $field) {
            foreach (\App\Support\YukiFesUnits::units(array_values((array) $record->{$field})) as $unit) {
                $block = static::fesBlockSetlist($record, $field, $unit['key']);
                if (!($block['artist_id'] ?? null) || $block['empty']) continue;
                $tour = static::fesUnitConcert($record, $field, $unit['key']);
                if (!$tour || !static::fesBlockDuplicatePattern($block['setlist'], $tour)) return false;
                $any = true;
            }
        }

        return $any;
    }

    // フェスの出演者のうち、Database に同じ名前のライブがまだ無いもの（「DBに反映」できる出演者）。['fes_setlist|キー' => 出演者名, …]
    public static function fesUnlinkedPerformers(SlSetlist $record): array
    {
        $out = [];
        foreach (['fes_setlist', 'fes_encore'] as $field) {
            $items = array_values((array) $record->{$field});
            foreach (\App\Support\YukiFesUnits::units($items) as $unit) {
                $block = (array) $items[$unit['from']];
                // 曲がまだ無い出演者は出さない（単独ライブも曲が無ければ「DBに反映」を出さない）
                $unitSetlist = static::fesBlockSetlist($record, $field, $unit['key']);
                if (!($unitSetlist['artist_id'] ?? null) || $unitSetlist['empty'] || static::fesUnitConcert($record, $field, $unit['key'])) continue;
                $name = $unit['kind'] === 'songs'
                    ? (filled($block['corner_label'] ?? null) ? (string) $block['corner_label'] : '混合フェス')
                    : (static::blockPerformerName($block) ?? '');
                $out["{$field}|{$unit['key']}"] = $name . ($field === 'fes_encore' ? '（アンコール）' : '');
            }
        }

        return $out;
    }

    // まだ反映していない出演者のアーティスト（混合フェスのまとまりは、歌った人全員）。[id => [field, key], …]（そのアーティストの最初のまとまり）
    private static function fesUnlinkedArtistIds(SlSetlist $record): array
    {
        $out = [];
        foreach (array_keys(static::fesUnlinkedPerformers($record)) as $performer) {
            [$field, $key] = array_pad(explode('|', (string) $performer, 2), 2, '');
            $items = array_values((array) $record->{$field});
            $unit = \App\Support\YukiFesUnits::find($items, $key);
            if (!$unit) continue;
            foreach (array_slice($items, $unit['from'], $unit['to'] - $unit['from'] + 1) as $item) {
                $item = (array) $item;
                foreach (array_merge([$item['artist'] ?? null], (array) ($item['artists'] ?? [])) as $id) {
                    if (is_numeric($id) && (int) $id) $out[(int) $id] ??= [$field, $key];
                }
            }
        }

        return $out;
    }

    // 一覧の「DBに反映」で選んだアーティストの、まだ反映していない出番全部。['field|key', …]（出演順）。
    // 出演者のまとまりがあればそれ（混合フェスのまとまりは入れない）。無ければ、そのアーティストが歌った曲ごとのまとまり。
    // 本編の最後とアンコールを合わせて1つにする出番（fesBlockSetlist）は1つだけ
    public static function fesUnlinkedUnitsFor(SlSetlist $record, int $artistId): array
    {
        $blocks = [];
        $mixed = [];
        $seen = [];
        foreach (array_keys(static::fesUnlinkedPerformers($record)) as $performer) {
            [$field, $key] = array_pad(explode('|', (string) $performer, 2), 2, '');
            $unitSetlist = static::fesBlockSetlist($record, $field, $key);
            if (!$unitSetlist) continue;
            $items = array_values((array) $record->{$field});
            $unit = \App\Support\YukiFesUnits::find($items, $key);
            $ids = [];
            foreach (array_slice($items, $unit['from'], $unit['to'] - $unit['from'] + 1) as $item) {
                $item = (array) $item;
                foreach (array_merge([$item['artist'] ?? null], (array) ($item['artists'] ?? [])) as $id) {
                    if (is_numeric($id)) $ids[(int) $id] = true;
                }
            }
            if (!isset($ids[$artistId])) continue;
            $sig = json_encode([$unitSetlist['mixed'], $unitSetlist['setlist']->setlist, $unitSetlist['setlist']->encore]);
            if (isset($seen[$sig])) continue;
            $seen[$sig] = true;
            if ($unitSetlist['mixed']) {
                $mixed[] = $performer;
            } elseif ((int) $unitSetlist['artist_id'] === $artistId) {
                $blocks[] = $performer;
            }
        }

        return $blocks !== [] ? $blocks : $mixed;
    }

    // フェスの出演者の「DBに反映」のダイアログ（単独ライブの「DBに反映」と同じ項目。タイプはフェスなので選ばない：イベント・フェスで登録する）
    public static function fesToDatabaseFields(?SlSetlist $record, bool $unlinkedOnly = false): array
    {
        return [
            Forms\Components\Select::make('artist_id')
                ->label('アーティスト')
                // 候補はそのフェスの出演者だけ（出演順）。一覧から開いたときは、まだ反映していない出演者のアーティストだけ
                ->options(fn () => !$record ? [] : ($unlinkedOnly
                    ? array_intersect_key(static::fesPerformerArtists($record), static::fesUnlinkedArtistIds($record))
                    : static::fesPerformerArtists($record)))
                ->required()
                ->native(false)
                ->searchable(),
            Forms\Components\TextInput::make('title')
                ->label('タイトル')
                ->required()
                ->maxLength(255),
            \App\Filament\Forms\TypedDate::make('date1', '開始日')
                ->required(),
            \App\Filament\Forms\TypedDate::make('date2', '終了日')
                ->rules([\App\Filament\Forms\TypedDate::afterStart()]),
            Forms\Components\TextInput::make('venue')
                ->label('会場')
                ->maxLength(255),
            Forms\Components\Textarea::make('schedule')
                ->label('スケジュール')
                ->rows(6),
        ];
    }

    // フェスの出演者のライブ（フェス）を登録して、その出演者の曲を入れたパターンの作成画面の URL を返す（$next：続けて作る出番 'field|key'）。
    // 同じアーティストに同じ名前のツアー・ライブがもうあれば、作らずに知らせて止める（単独ライブと同じ）
    public static function createFesConcert(SlSetlist $record, array $data, string $field, string $key, $action, array $next = []): ?string
    {
        $unit = static::fesBlockSetlist($record, $field, $key);
        if (!$unit) return null;
        $normalized = static::normalizeTourTitle($data['title']);
        $duplicate = DbConcert::where('artist_id', $data['artist_id'])->get(['id', 'title'])
            ->first(fn (DbConcert $c) => static::normalizeTourTitle($c->title) === $normalized);
        if ($duplicate) {
            Notification::make()
                ->danger()
                ->title('同じ名前のツアー・ライブがすでにあります')
                ->body("「{$duplicate->title}」はもうデータベースに登録されています。タイトルを確かめてください。")
                ->send();
            $action->halt();
        }
        $tour = DbConcert::create([
            'artist_id' => $data['artist_id'],
            'title' => $data['title'],
            'type' => 2,
            'fes' => true,
            // 混合フェスは「混合フェス・ゲスト出演」
            'is_guest' => $unit['mixed'],
            'date1' => $data['date1'],
            'date2' => $data['date2'] ?? null,
            'venue' => $data['venue'] ?? null,
            'schedule' => $data['schedule'] ?? null,
        ]);
        Notification::make()
            ->success()
            ->title('ツアー・ライブを登録しました')
            ->body("「{$tour->title}」を登録しました。セットリストを保存すると曲を登録します。")
            ->send();

        return DbSetlistResource::getUrl('create', ['tour_id' => $tour->id, 'from_sl_setlist' => $record->id,
            'fes_field' => $field, 'fes_key' => $key, 'return_to_tour' => 1] + ($next !== [] ? ['fes_next' => implode(',', $next)] : []));
    }

    // その出演者の、同じ名前のツアー・ライブ（「DBに反映」で同じ名前を作らないときと同じ比べ方）。無ければ null
    public static function fesBlockConcert(SlSetlist $record, int $artistId): ?DbConcert
    {
        $normalized = static::normalizeTourTitle((string) $record->title);

        return DbConcert::where('artist_id', $artistId)->orderBy('id')->get(['id', 'title', 'artist_id'])
            ->first(fn (DbConcert $c) => static::normalizeTourTitle($c->title) === $normalized);
    }

    // 出演者の行（field・key）の、Database の同じ名前のライブ。混合フェスのまとまりは「混合フェス・ゲスト出演」のライブ（アーティストは問わない）。無ければ null
    public static function fesUnitConcert(SlSetlist $record, string $field, string $key): ?DbConcert
    {
        $unit = static::fesBlockSetlist($record, $field, $key);
        if (!$unit) {
            return null;
        }
        if ($unit['mixed']) {
            $normalized = static::normalizeTourTitle((string) $record->title);

            return DbConcert::where('is_guest', true)->orderBy('id')->get(['id', 'title', 'artist_id'])
                ->first(fn (DbConcert $c) => static::normalizeTourTitle($c->title) === $normalized);
        }

        return $unit['artist_id'] ? static::fesBlockConcert($record, $unit['artist_id']) : null;
    }

    // フェスの出演者のセットリストと曲順がまったく同じ、そのライブの今のパターン。無ければ null
    public static function fesBlockDuplicatePattern(SlSetlist $blockSetlist, DbConcert $tour): ?DbSetlist
    {
        $blockSetlist->setRelation('dbConcert', $tour);

        return static::findDuplicatePattern($blockSetlist);
    }

    // フェスの出演者のパターンの名前（重複のダイアログ用）
    public static function fesPatternLabel(?DbSetlist $pattern): string
    {
        return static::patternLabel($pattern);
    }

    private static function findDuplicatePattern(SlSetlist $record): ?DbSetlist
    {
        $tour = $record->dbConcert;
        if (!$tour) {
            return null;
        }
        $key = fn (array $items) => array_map(fn ($item) => [(string) ($item['song'] ?? ''), !empty($item['medley'])], array_values($items));
        $data = DbSetlistResource::formDataFromSlSetlist($record, $tour->artist_id);
        $mine = [$key((array) $data['setlist']), $key(\App\Support\EncoreFormGroups::toItems((array) $data['_encore_groups']))];
        foreach (DbSetlist::where('tour_id', $tour->id)->orderBy('row')->orderBy('order_no')->get() as $pattern) {
            if ([$key((array) $pattern->setlist), $key((array) $pattern->encore)] === $mine) {
                return $pattern;
            }
        }

        return null;
    }

    // 曲名セレクトの選択肢。SlSong（既存のセットリスト楽曲）に加え、DbSongのうち
    // まだどのSlSongとも紐付いていないもの（＝セットリスト楽曲としては未登録）も候補に出す。
    // DbSong由来の候補は"db-{id}"というキーにしてSlSong.idとの衝突を避ける。
    protected static function songOptionsWithUnlinkedDbSongs(): array
    {
        $request = request();
        $cacheKey = 'sl_setlist_song_options_with_unlinked_db_songs';

        if ($request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        $slSongs = SlSong::query()
            ->leftJoin('artists', 'artists.id', '=', 'sl_songs.artist_id')
            ->select('sl_songs.id', 'sl_songs.title', 'artists.name as artist_name')
            ->get();

        $unlinkedDbSongs = DbSong::query()
            ->whereDoesntHave('slSongs')
            ->leftJoin('artists', 'artists.id', '=', 'db_songs.artist_id')
            ->select('db_songs.id', 'db_songs.title', 'artists.name as artist_name')
            ->get();

        $titleCounts = $slSongs->pluck('title')
            ->merge($unlinkedDbSongs->pluck('title'))
            ->countBy();

        $buildLabel = function ($song) use ($titleCounts) {
            $label = $song->title;
            if ($titleCounts[$song->title] > 1 && $song->artist_name) {
                $label .= ' - ' . $song->artist_name;
            }
            return $label;
        };

        $options = $slSongs->mapWithKeys(fn($song) => [(string) $song->id => $buildLabel($song)])->all();
        $options += $unlinkedDbSongs->mapWithKeys(fn($song) => ['db-' . $song->id => $buildLabel($song)])->all();

        $options = \App\Support\JapaneseNameSorter::sortOptions($options);
        $request->attributes->set($cacheKey, $options);

        return $options;
    }

    // 曲名セレクトで選択された値を保存用に解決する。"db-{id}"形式（＝DbSong由来の
    // 未登録候補）が選ばれた場合は、その場でSlSongを新規作成し、db_song_idを
    // 紐付けた上でそのSlSong.idを返す。通常のSlSong.idはそのまま返す。
    protected static function resolveSongOptionValue(?string $state): ?string
    {
        if ($state === null || $state === '') {
            return $state;
        }

        if (!str_starts_with($state, 'db-')) {
            return $state;
        }

        $dbSongId = (int) substr($state, 3);
        $dbSong = DbSong::find($dbSongId);
        if (!$dbSong) {
            return $state;
        }

        $slSong = SlSong::firstOrCreate(
            ['title' => $dbSong->title, 'artist_id' => $dbSong->artist_id],
            ['db_song_id' => $dbSong->id]
        );
        if (!$slSong->db_song_id) {
            $slSong->update(['db_song_id' => $dbSong->id]);
        }

        return (string) $slSong->id;
    }
}
