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

    // イベント（フェス）のときの出演者：[['date', 'concerts' => [['id', 'name', 'venue', 'hasSetlist', 'editUrl', 'setlistUrl'], …]], …]（FesEditor::load）
    public array $fesLineup = [];

    private ?array $fesLoaded = null;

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
            // 複製：ツアー・ライブの情報（タイトル・種類・日程・会場・スケジュール・備考）だけを写した新しいライブを作り、その編集画面を開く。
            // セットリスト（パターン）と参加記録は写さない。タイトルは複製前に変更できる（同じタイトルのままだと Yuki's Setlists の自動の結び付けが迷うため）
            Actions\ReplicateAction::make()
                ->label('複製')
                ->modalHeading('ツアー・ライブを複製')
                ->modalDescription('セットリスト（パターン）と参加記録は複製しません')
                ->modalSubmitActionLabel('複製')
                ->visible(fn () => $this->record instanceof DbConcert && !$this->isFesMode())
                ->form([
                    Forms\Components\TextInput::make('title')->label('タイトル')->required()->maxLength(255),
                ])
                ->fillForm(fn () => ['title' => $this->record->title])
                ->beforeReplicaSaved(fn (Model $replica, array $data) => $replica->fill(['title' => trim($data['title'])]))
                ->successNotificationTitle('複製しました')
                ->successRedirectUrl(fn (Model $replica) => DbConcertResource::getUrl('edit', ['record' => $replica])),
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
            array_splice($components, $at === false ? count($components) : $at, 0, [$section]);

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
            ])
            ->schema($component ? [$component->key('embedded-setlist-' . $this->record->getKey())] : []);
    }

    protected function afterSave(): void
    {
        // パターンが1つのときは、この画面の中のセットリストも保存する
        if (!$this->isFesMode() && $this->patternCount() === 1) {
            $this->dispatch('save-embedded-setlist')->to(EmbeddedSetlistEditor::class);
        }
        // まだ無いときは、この画面で入れた1件目のセットリストを作る（何も入れていなければ作らない）
        if (!$this->isFesMode() && $this->patternCount() === 0) {
            $this->dispatch('save-embedded-setlist-new')->to(EmbeddedSetlistCreator::class);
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
