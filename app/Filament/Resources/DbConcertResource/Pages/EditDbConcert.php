<?php

namespace App\Filament\Resources\DbConcertResource\Pages;

use App\Filament\Resources\DbConcertResource;
use App\Filament\Resources\DbSetlistResource;
use App\Filament\Resources\DbSetlistResource\Embedded\EmbeddedSetlistCreator;
use App\Filament\Resources\DbSetlistResource\Embedded\EmbeddedSetlistEditor;
use App\Filament\Resources\DbSetlistResource\Embedded\EmbeddedTourSetlists;
use App\Models\DbConcert;
use App\Support\AdminData;
use App\Support\FesEditor;
use App\Support\FesLineup;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditDbConcert extends EditRecord
{
    protected static string $resource = DbConcertResource::class;

    // イベント（フェス）のときの出演者：[['date', 'concerts' => [['id', 'name', 'venue', 'hasSetlist', 'editUrl'], …]], …]（FesEditor::load）
    public array $fesLineup = [];

    private ?array $fesLoaded = null;

    // 「日替わり情報」の表（パターンが2つ以上のとき）：[パターンの id => ['setlist' => [曲の位置 => 日替わり情報], 'encore' => [...]]]。「変更を保存」でまとめて保存する
    public array $dailyNotes = [];

    // 表を開いたときの各パターンの更新日時（ほかの画面で直されていたら、曲の位置がずれるので保存しない）
    public array $dailyNoteStamps = [];

    protected function getHeaderActions(): array
    {
        return [
            // セットリストはこの画面の下（「セットリスト」の欄）で編集・追加する。イベントの編集画面では出演者の行から
            // 公開側のページ：イベント全体の編集はイベントのページ、ほかはそのライブのページ（マイページの人はマイページのライブのページ）
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => match (true) {
                    $this->isFesMode() => route('database.event', $this->record->getKey()),
                    $this->record instanceof DbConcert => route('live.show', $this->record->getKey()),
                    default => route('mypage.user_concerts.show', $this->record->getKey()),
                })
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }

    // 出演者の「ライブ情報を編集」から開いたとき（?single=1）は、1組分の元の編集画面
    public bool $singleMode = false;

    private ?bool $fesModeCache = null;

    // 公式のイベントでフェスのチェックがあり、同じイベントに2組以上出ているライブは、イベント全体（基本情報）と出演者を編集する画面にする。
    // 1組だけのとき・混合フェス（ゲスト出演のチェックありでメインアーティストが空）は元の編集画面
    public function isFesMode(): bool
    {
        return $this->fesModeCache ??= !$this->singleMode && !AdminData::isMember() && $this->record instanceof DbConcert
            && (int) $this->record->type === 2 && $this->record->fes && !($this->record->is_guest && blank($this->record->guest_of))
            && FesLineup::members($this->record)->count() >= 2;
    }

    private function fesLoaded(): array
    {
        return $this->fesLoaded ??= FesEditor::load($this->record);
    }

    public function mount(int | string $record): void
    {
        $this->singleMode = request()->boolean('single');

        parent::mount($record);

        if ($this->isFesMode()) {
            $this->fesLineup = $this->fesLoaded()['days'];
        }
        if ($this->showsDailyNotes()) {
            $this->loadDailyNotes();
        }
    }

    // イベントの開始日・終了日は、全出演者の最初の日〜最後の日
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if ($this->isFesMode()) {
            $dates = array_column($this->fesLoaded()['days'], 'date');
            $data['fes_venues'] = $this->fesLoaded()['venues'];
            $data['date1'] = $dates[0] ?? $data['date1'] ?? null;
            $data['date2'] = count($dates) > 1 ? end($dates) : null;
        }

        return $data;
    }

    public function form(Form $form): Form
    {
        if (!$this->isFesMode()) {
            $form = parent::form($form);
            $section = $this->setlistSection();

            if (!$section) {
                return $form;
            }
            // セットリストは「詳細情報」（スケジュール・テキスト）の上に
            $components = $form->getComponents(true);
            $at = collect($components)->search(fn ($c) => $c instanceof Forms\Components\Section && $c->getHeading() === '詳細情報');
            // 日替わり情報の表は、セットリストの下に
            array_splice($components, $at === false ? count($components) : $at, 0, array_values(array_filter([$section, $this->dailyNotesSection()])));

            return $form->schema($components);
        }

        // 元の編集画面と同じ形。アーティストの欄は出演者に、日付はイベント全体（出演者の日から作る）
        return $form->schema([
            Forms\Components\Section::make('基本情報')
                ->schema([
                    Forms\Components\TextInput::make('title')
                        ->label('タイトル')
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Forms\Components\Radio::make('type')
                        ->label('タイプ')
                        ->options([0 => 'ツアー', 1 => '単発ライブ', 2 => 'イベント'])
                        ->required()
                        ->columnSpanFull(),
                    Forms\Components\Checkbox::make('fes')
                        ->label('フェス')
                        ->columnSpanFull(),
                    // 混合フェス・ゲスト出演（元の編集画面と同じ）。メインアーティストが空なら混合フェス：出演者全員のライブにチェックを入れる（保存すると元の編集画面になる）。
                    // メインアーティストを入れたら、このライブだけのゲスト出演（ほかのアーティストのステージに出た）
                    Forms\Components\Checkbox::make('is_guest')
                        ->label('混合フェス・ゲスト出演')
                        ->live()
                        ->afterStateUpdated(fn ($state, Forms\Set $set) => $state ? null : $set('guest_of', null))
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('guest_of')
                        ->label('メインアーティスト')
                        ->maxLength(255)
                        ->visible(fn (Forms\Get $get) => (bool) $get('is_guest'))
                        ->dehydratedWhenHidden()
                        ->columnSpanFull(),
                    \App\Filament\Forms\TypedDate::make('date1', '開始日')->disabled()->dehydrated(false),
                    \App\Filament\Forms\TypedDate::make('date2', '終了日')->disabled()->dehydrated(false),
                    // イベントの会場（複数）。出演者の日ごとの会場はこの中から選ぶ
                    Forms\Components\Select::make('fes_venues')
                        ->label('会場')
                        ->multiple()
                        ->searchable()
                        ->native(false)
                        ->live()
                        // 消した会場のまとまりは、残った会場が1つならその会場に、2つ以上なら空に（選び直す）。
                        // 会場が1つになったときは、空のまとまり（会場を全部消してから選び直したとき）もその会場にする
                        ->afterStateUpdated(function ($state) {
                            $venues = array_values(array_filter((array) $state));
                            foreach ($this->fesLineup as $i => $group) {
                                if ((filled($group['venue']) && !in_array($group['venue'], $venues, true)) || (blank($group['venue']) && count($venues) === 1)) {
                                    $this->fesLineup[$i]['venue'] = count($venues) === 1 ? $venues[0] : '';
                                }
                            }
                        })
                        ->options(fn (Forms\Get $get) => collect((array) $get('fes_venues'))
                            ->merge(\App\Models\SlSetlist::query()->whereNotNull('venue')->where('venue', '!=', '')->distinct()->pluck('venue'))
                            ->merge(AdminData::query('concert')->whereNotNull('venue')->where('venue', '!=', '')->distinct()->pluck('venue'))
                            ->unique()->sort()->mapWithKeys(fn ($v) => [$v => $v]))
                        ->createOptionForm([
                            Forms\Components\TextInput::make('venue')->label('新しい会場名')->required()->maxLength(255),
                        ])
                        ->createOptionUsing(fn (array $data): string => $data['venue'])
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Forms\Components\Section::make('出演者')
                ->schema([
                    Forms\Components\View::make('filament.forms.fes-lineup'),
                ]),
        ]);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // 会場を消して空になったまとまりがあれば、選び直すまで保存しない
        if ($this->isFesMode() && array_filter((array) ($data['fes_venues'] ?? [])) !== []
            && collect($this->fesLineup)->contains(fn ($group) => blank($group['venue']))) {
            Notification::make()->title('会場が空の日があります')->danger()->send();
            $this->halt();
        }
        // イベントの画面だけ：日付は出演者の日から作るので保存しない。ふつうのライブの画面では開始日・終了日を保存する
        if ($this->isFesMode()) {
            unset($data['fes_venues'], $data['date1'], $data['date2']);
        }

        return $data;
    }

    // イベントのときは、先に出演者全員のライブへ書き込む（タイトルを変える前のイベント名で出演者を探すため）
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if ($this->isFesMode()) {
            $result = FesEditor::apply($record, ['title' => $data['title'], 'type' => $data['type'], 'fes' => $data['fes'] ?? false, 'is_guest' => !empty($data['is_guest']) && blank($data['guest_of'] ?? null)], $this->fesLineup);
            // 書き込んだライブが無いときは出さない（「保存しました」だけ）
            if ($result['written'] > 0) {
                Notification::make()
                    ->title('出演者のライブ ' . $result['written'] . ' 件に書き込みました')
                    ->success()
                    ->send();
            }
            $record->refresh();
        }

        return parent::handleRecordUpdate($record, $data);
    }

    // 中に入れたセットリストの入力のポップアップ用のフォームで、この画面のフォームが途中で閉じてしまい、
    // 「保存」ボタンがフォームの外に出る。ボタンにフォーム（id="form"）を指定して、外でも保存できるようにする
    protected function getSaveFormAction(): Actions\Action
    {
        return parent::getSaveFormAction()->formId('form');
    }

    // セットリストのパターンの数（開いたときの数。この画面の中の欄の出し分けに使う）
    private ?int $patternCountCache = null;

    private function patternCount(): int
    {
        return $this->patternCountCache ??= AdminData::query('setlist')->ofTour($this->record->getKey())->count();
    }

    private function addPatternUrl(): string
    {
        return DbSetlistResource::getUrl('create', ['tour_id' => $this->record->getKey(), 'return_to_tour' => 1]);
    }

    // フェスのライブ（出演者がまだ1組。2組からはイベントの編集画面）：アーティストの下に「出演者を追加」を出す
    public function canAddFesPerformer(): bool
    {
        // タイプ・フェス・ゲスト出演は、画面で選んでいる値で見る（DbConcertResource の visible）
        return !$this->isFesMode() && !AdminData::isMember();
    }

    // 「出演者を追加」の行き先：フェス名・開始日・終了日・会場・スケジュールを、このライブと同じにしたライブの作成画面（保存したらセットリストへ）
    public function addFesPerformerUrl(): string
    {
        return DbConcertResource::getUrl('create', [
            'fes_from' => $this->record->getKey(),
            'same_dates' => 1,
            'continue_to_setlist' => 1,
        ]);
    }

    // 「セットリスト」の欄：パターンが1つならその編集をそのまま（保存はこの画面の「変更を保存」で一緒に）、2つ以上ならパターンの一覧。
    // 枠の右上に「セットリストを追加」
    private function setlistSection(): ?Forms\Components\Section
    {
        $count = $this->patternCount();
        $component = match (true) {
            // まだ無いときは、1件目をこの画面で入れる（「変更を保存」で一緒に保存）
            $count === 0 => Forms\Components\Livewire::make(EmbeddedSetlistCreator::class, ['embeddedTourId' => (int) $this->record->getKey()]),
            $count === 1 => Forms\Components\Livewire::make(EmbeddedSetlistEditor::class, ['record' => AdminData::query('setlist')->ofTour($this->record->getKey())->value('id')]),
            default => Forms\Components\Livewire::make(EmbeddedTourSetlists::class, ['embeddedTourId' => (int) $this->record->getKey()]),
        };

        return Forms\Components\Section::make('セットリスト')
            ->headerActions([
                Forms\Components\Actions\Action::make('addSetlistPattern')
                    ->label('セットリストを追加')
                    ->icon('heroicon-o-plus')
                    // 1件目はこの画面の中で入れる。一覧（2件以上）では段・グループごとの「セットリストを追加」を使うので、パターンが1件のときだけ
                    ->visible($count === 1)
                    ->url(fn () => $this->addPatternUrl()),
                // パターンが1件のときも複製できるように（一覧の「複製」と同じ：タイトルと公演日は空にして、複製したパターンの編集画面を開く）。
                // 複製するのは保存してある内容なので、この画面で直した分は先に「変更を保存」してから
                Forms\Components\Actions\Action::make('replicateSetlistPattern')
                    ->label('複製')
                    ->icon('heroicon-m-square-2-stack')
                    ->color('gray')
                    ->visible($count === 1)
                    ->requiresConfirmation()
                    ->modalHeading('セットリストを複製')
                    ->modalDescription('保存してあるセットリストを複製します。この画面で変更した内容は複製されません。')
                    ->modalSubmitActionLabel('複製')
                    ->action(function () {
                        $pattern = AdminData::query('setlist')->ofTour($this->record->getKey())->first();
                        if (!$pattern) {
                            return;
                        }
                        $replica = $pattern->replicate();
                        $replica->order_no = (int) AdminData::query('setlist')->ofTour($this->record->getKey())->where('row', $pattern->row)->max('order_no') + 1;
                        $replica->subtitle = null;
                        $replica->schedule_dates = null;
                        $replica->save();
                        $this->redirect(DbSetlistResource::getUrl('edit', ['record' => $replica]));
                    }),
            ])
            ->schema($component ? [$component->key('embedded-setlist-' . $this->record->getKey())] : []);
    }

    // 「日替わり情報」の表を出すのは、フェスのイベント画面でなく、パターンが2つ以上のとき（1つのときは、画面の中のセットリストの入力に日替わり情報の欄がある）
    private function showsDailyNotes(): bool
    {
        return !$this->isFesMode() && $this->patternCount() >= 2;
    }

    private function dailyNotePatterns()
    {
        return AdminData::query('setlist')->ofTour($this->record->getKey())->orderBy('row')->orderBy('order_no')->get();
    }

    private function loadDailyNotes(): void
    {
        $this->dailyNotes = [];
        $this->dailyNoteStamps = [];
        foreach ($this->dailyNotePatterns() as $pattern) {
            foreach (['setlist', 'encore'] as $section) {
                foreach (array_values((array) ($pattern->{$section} ?? [])) as $i => $item) {
                    $this->dailyNotes[$pattern->id][$section][$i] = (string) ($item['daily_note'] ?? '');
                }
            }
            $this->dailyNoteStamps[$pattern->id] = (string) $pattern->updated_at;
        }
    }

    // 変わった日替わり情報だけ、パターンに書き込む。ほかの画面で直されたパターンは保存せずに知らせる
    private function saveDailyNotes(): void
    {
        $skipped = [];
        $invalid = [];
        foreach ($this->dailyNotePatterns() as $pattern) {
            if (!isset($this->dailyNotes[$pattern->id])) continue;
            if ((string) $pattern->updated_at !== ($this->dailyNoteStamps[$pattern->id] ?? null)) {
                $skipped[] = \App\Support\PatternTitle::text($pattern) ?: 'パターン ' . $pattern->order_no;
                continue;
            }
            $changed = false;
            foreach (['setlist', 'encore'] as $section) {
                $items = array_values((array) ($pattern->{$section} ?? []));
                foreach ($items as $i => $item) {
                    $new = DbSetlistResource::normalizeDailyNote($this->dailyNotes[$pattern->id][$section][$i] ?? '');
                    // 数字（2桁まで）でないものは保存しない（DbSetlistResource::dailyNoteInput と同じ決まり）
                    if ($new !== '' && !preg_match(DbSetlistResource::DAILY_NOTE_PATTERN, $new)) {
                        $invalid[] = (\App\Support\PatternTitle::text($pattern) ?: 'パターン ' . $pattern->order_no) . '「' . $new . '」';
                        continue;
                    }
                    if ($new !== trim((string) ($item['daily_note'] ?? ''))) {
                        $items[$i]['daily_note'] = $new === '' ? null : $new;
                        $changed = true;
                    }
                }
                $pattern->{$section} = $items;
            }
            if ($changed) {
                $pattern->save();
            }
        }
        if ($invalid) {
            Notification::make()->danger()->title('数字でない日替わり情報は保存しませんでした')
                ->body(implode('、', $invalid) . '。数字（2桁まで）で入力してください。')->persistent()->send();
        }
        if ($skipped) {
            Notification::make()->warning()->title('日替わり情報を保存しなかったセットリストがあります')
                ->body('この画面を開いたあとに、ほかの画面で直されていました：' . implode('、', $skipped) . '。開き直してから入れてください。')->persistent()->send();
        }
        $this->loadDailyNotes();
    }

    // 「日替わり情報」の枠：全パターンの曲を並べた表（区分・何曲目・曲名・日替わり情報）。保存はこの画面の「変更を保存」
    private function dailyNotesSection(): ?Forms\Components\Section
    {
        if (!$this->showsDailyNotes()) {
            return null;
        }

        return Forms\Components\Section::make('日替わり情報')
            ->description('同じ値の曲を、Summary の同じ段にまとめます。「変更を保存」で保存します。')
            ->collapsible()
            ->collapsed()
            ->schema([
                // 中身は表を出すときに dailyNoteRows で作る（開いていないときに作らないように）
                Forms\Components\View::make('filament.forms.daily-notes-table'),
            ]);
    }

    // 表に出す中身：段（row）ごとに、パターン（各日）を横に並べる。本編・ENCORE・DOUBLE ENCORE…の区切りごとに高さをそろえるため、区切り（'setlist'、'encore0'、'encore1'…）ごとに分ける。
    // [['row', 'parts' => [区切り…], 'patterns' => [['id', 'label', 'parts' => [区切り => [['section', 'index', 'part', 'no', 'title']]]]]]]
    // 段の中の全パターンに入っている曲（同じ本編・アンコールの中）は出さない。ただし日替わり情報がもう入っている曲は、消せるように出す
    public function dailyNoteRows(): array
    {
        $patterns = $this->dailyNotePatterns();
        $ids = $patterns->flatMap(fn ($p) => array_merge((array) $p->setlist, (array) $p->encore))
            ->map(fn ($item) => $item['song'] ?? null)->filter(fn ($id) => is_numeric($id))->unique()->values();
        $titles = AdminData::query('song')->whereIn('id', $ids)->pluck('title', 'id');
        $titleOf = fn (array $item) => trim((string) ($item['alternative_title'] ?? '')) ?: (is_numeric($item['song'] ?? null) ? (string) ($titles[(int) $item['song']] ?? '') : (string) ($item['song'] ?? ''));
        $keyOf = fn (array $item) => is_numeric($item['song'] ?? null) ? 'id:' . (int) $item['song'] : 'title:' . trim((string) ($item['song'] ?? ''));

        return $patterns->groupBy(fn ($p) => $p->row ?? 1)->map(function ($rowPatterns, $row) use ($titleOf, $keyOf) {
            // 段の中の全パターンに入っている曲（本編・アンコールごと）
            $common = [];
            foreach (['setlist', 'encore'] as $section) {
                $sets = $rowPatterns->map(fn ($p) => array_unique(array_map($keyOf, array_values((array) ($p->{$section} ?? [])))));
                $common[$section] = array_flip(array_values(array_intersect(...array_merge($sets->all(), [$sets->first()]))));
            }

            // アンコールの呼び方は段の中でそろえる（アンコールが2回の日があれば、1回の日も「ENCORE 1-1」と番号付きに）
            $rowBlockCount = $rowPatterns->map(function ($p) {
                $blocks = \App\Support\EncoreBlocks::blockIndexes(array_values((array) ($p->encore ?? [])));

                return $blocks ? max($blocks) + 1 : 0;
            })->max();

            $patterns = $rowPatterns->map(function ($pattern) use ($titleOf, $keyOf, $common, $rowBlockCount) {
                $rows = [];
                $add = function (string $key, string $section, int $i, array $item, string $part, int $no, string $slot) use (&$rows, $titleOf, $keyOf, $common) {
                    if (isset($common[$section][$keyOf($item)]) && trim((string) ($item['daily_note'] ?? '')) === '') return;
                    // 曲順の番号で横をそろえるので、区切りの中の位置（アンコールの何回目か・何曲目か）をキーにする
                    $rows[$key][$slot] = ['section' => $section, 'index' => $i, 'part' => $part, 'no' => $no, 'title' => $titleOf($item)];
                };
                foreach (array_values((array) ($pattern->setlist ?? [])) as $i => $item) {
                    $add('setlist', 'setlist', $i, $item, '本編', $i + 1, sprintf('%03d:%03d', 0, $i + 1));
                }
                $encore = array_values((array) ($pattern->encore ?? []));
                $blocks = \App\Support\EncoreBlocks::blockIndexes($encore);
                $blockCount = $rowBlockCount;
                $no = 0;
                foreach ($encore as $i => $item) {
                    $no = ($i === 0 || $blocks[$i] !== $blocks[$i - 1]) ? 1 : $no + 1;
                    // アンコールの呼び方はどのアーティストも同じ（ENCORE 1・ENCORE 2…。福山雅治の DOUBLE ENCORE の呼び方はここでは使わない）
                    $add('encore' . $blocks[$i], 'encore', $i, $item, \App\Support\EncoreBlocks::label($blocks[$i], $blockCount, 0), $no, sprintf('%03d:%03d', $blocks[$i], $no));
                }

                // 見出しは1公演1行（日付と会場名を分けて出す）
                // （会場が1つのライブは会場名なしで「12.26」「12.26 1部」。タイトルの行は会場名と同じ細い字で）
                $lines = array_map(function ($line) {
                    if (preg_match('/^(\d+\.\d+(?:\s+(?:\d+部|\((?:昼|夜)公演\)))?)$/u', $line)) return ['date' => $line, 'venue' => ''];
                    if (preg_match('/^(\d+\.\d+)\s+(.+)$/u', $line, $m)) return ['date' => $m[1], 'venue' => $m[2]];

                    return ['date' => '', 'venue' => $line];
                }, \App\Support\PatternTitle::textLines($pattern));

                return ['id' => $pattern->id, 'label' => \App\Support\PatternTitle::text($pattern) ?: 'パターン ' . $pattern->order_no,
                    'lines' => $lines ?: [['date' => 'パターン ' . $pattern->order_no, 'venue' => '']], 'parts' => $rows];
            })->values();
            // 区切りの並び：本編、ENCORE（1つ目）、2つ目…。どのパターンにも出す曲が無い区切りは出さない
            $parts = $patterns->flatMap(fn ($p) => array_keys($p['parts']))->unique()
                ->sortBy(fn ($key) => $key === 'setlist' ? -1 : (int) substr($key, 6))->values()->all();

            // 区切りごとの、どれかのパターンに出す位置の並び（この位置ごとに横の高さをそろえる）
            $slots = [];
            foreach ($parts as $part) {
                $slots[$part] = $patterns->flatMap(fn ($p) => array_keys($p['parts'][$part] ?? []))->unique()->sort()->values()->all();
            }

            return ['row' => $row, 'parts' => $parts, 'slots' => $slots, 'patterns' => $patterns->all()];
        })->values()->all();
    }

    protected function afterSave(): void
    {
        if ($this->showsDailyNotes()) {
            $this->saveDailyNotes();
        }

        // フェスの出演者1組分の画面（?single=1）から保存したら、イベントの編集画面（出演者の一覧）に戻る。
        // 中のセットリストがあるときは、その保存が済んでから移る（ここで移ると、保存の合図が届かない）
        $back = $this->singleMode ? static::getResource()::getUrl('edit', ['record' => $this->record]) : null;
        // パターンが1つのときは、この画面の中のセットリストも保存する
        if (!$this->isFesMode() && $this->patternCount() === 1) {
            $this->dispatch('save-embedded-setlist', redirectTo: $back)->to(EmbeddedSetlistEditor::class);
        } elseif (!$this->isFesMode() && $this->patternCount() === 0) {
            // まだ無いときは、この画面で入れた1件目のセットリストを作る（何も入れていなければ作らない）
            $this->dispatch('save-embedded-setlist-new', redirectTo: $back)->to(EmbeddedSetlistCreator::class);
        } elseif ($back) {
            $this->redirect($back);

            return;
        }

        // 混合フェスにしたら、元の編集画面で開き直す
        if ($this->isFesMode() && $this->record->is_guest && blank($this->record->guest_of)) {
            $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->record]));

            return;
        }
        if ($this->isFesMode()) {
            $this->fesLoaded = null;
            $this->fesLineup = $this->fesLoaded()['days'];
        }
    }

    // 出演順：ドラッグを離したらその日の順をすぐ保存する（同じ日のほかの会場のまとまりも含めて、上から順に）。行のキーは「c ライブ id」か「s タブのパターン id」
    public function reorderFesDay(int $groupIndex, array $rowKeys): void
    {
        $group = $this->fesLineup[$groupIndex] ?? null;
        if (!$this->isFesMode() || !$group) {
            return;
        }
        $rows = collect($group['concerts'])->keyBy('key');
        $wanted = array_map('strval', $rowKeys);
        $this->fesLineup[$groupIndex]['concerts'] = collect($wanted)->map(fn ($key) => $rows->get($key))->filter()
            ->merge($rows->reject(fn ($row, $key) => in_array((string) $key, $wanted, true)))
            ->values()->all();
        $dayOrder = collect($this->fesLineup)->where('date', $group['date'])->flatMap(fn ($g) => array_column($g['concerts'], 'key'))->unique()->values()->all();
        FesLineup::saveDay($this->record, $group['date'], $dayOrder);
        Notification::make()->title('出演順を保存しました')->success()->send();
    }
}
