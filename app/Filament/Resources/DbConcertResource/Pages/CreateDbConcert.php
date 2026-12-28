<?php

namespace App\Filament\Resources\DbConcertResource\Pages;

use App\Filament\Resources\DbConcertResource;
use App\Filament\Resources\DbSetlistResource\Embedded\EmbeddedSetlistCreator;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Pages\CreateRecord;

class CreateDbConcert extends CreateRecord
{
    protected static string $resource = DbConcertResource::class;

    public bool $continueToSetlist = false;

    // 編集画面と同じ位置（「詳細情報」の上）に「セットリスト」の枠。中は1件目のセットリストの入力（編集画面と同じ EmbeddedSetlistCreator）。
    // 「作成」でライブ情報を作ったら、そのライブにつなげてセットリストも保存し（何も入れていなければ作らない）、編集画面へ（公演日はそこでスケジュールから選ぶ）。
    // 2件目からは編集画面の「セットリストを追加」
    public function form(Form $form): Form
    {
        $form = parent::form($form);
        $section = Forms\Components\Section::make('セットリスト')
            ->key('setlistSection')
            ->schema([
                Forms\Components\Livewire::make(EmbeddedSetlistCreator::class, fn () => ['embeddedTourId' => 0, 'artistId' => request()->query('artist_id')])
                    ->key('embedded-setlist-new'),
            ]);
        $components = $form->getComponents(true);
        $at = collect($components)->search(fn ($c) => $c instanceof Forms\Components\Section && $c->getHeading() === '詳細情報');
        array_splice($components, $at === false ? count($components) : $at, 0, [$section]);

        return $form->schema($components);
    }

    // ライブ情報を変えたら、中のセットリストに伝える（曲の候補・公演日の選択肢・アーティスト・コーナー名の欄）
    public function updated($name): void
    {
        if (in_array($name, ['data.artist_id', 'data.type', 'data.fes', 'data.schedule', 'data.date1', 'data.date2', 'data.venue'], true)) {
            $state = $this->form->getRawState();
            $this->dispatch('embedded-setlist-tour-info', info: [
                'artist_id' => $state['artist_id'] ?? null,
                'type' => $state['type'] ?? null,
                'fes' => (bool) ($state['fes'] ?? false),
                'schedule' => $state['schedule'] ?? null,
                'date1' => \App\Filament\Forms\TypedDate::parse($state['date1'] ?? null),
                'date2' => \App\Filament\Forms\TypedDate::parse($state['date2'] ?? null),
                'venue' => $state['venue'] ?? null,
            ])->to(EmbeddedSetlistCreator::class);
        }
    }

    public function mount(): void
    {
        $this->continueToSetlist = request()->boolean('continue_to_setlist');

        parent::mount();

        // イベントの編集画面の「この日に出演者を追加」：フェス名・イベント・フェス・その日・会場を入れておく（アーティストは選ぶ）
        $fes = request()->filled('fes_from') && !\App\Support\AdminData::isMember()
            ? \App\Models\DbConcert::find(request()->integer('fes_from'))
            : null;
        if ($fes) {
            $this->form->fill(array_merge([
                'title' => $fes->title,
                'type' => '2',
                'fes' => (bool) $fes->fes,
                'date1' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) request()->query('date')) ? request()->query('date') : null,
                'venue' => (string) request()->query('venue') ?: null,
            // フェスのライブの「出演者を追加」：開始日・終了日・会場・スケジュールをそのライブと同じに（イベントの編集画面の日ごとの「出演者を追加」は、その日・会場だけ）
            ], request()->boolean('same_dates') ? [
                'date1' => \App\Filament\Forms\TypedDate::parse($fes->date1),
                'date2' => \App\Filament\Forms\TypedDate::parse($fes->date2),
                'venue' => $fes->venue ?: null,
                'schedule' => $fes->schedule,
            ] : []));
        }
    }

    // マイページの人が作るツアーは、その人のもの
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + \App\Support\AdminData::ownerAttributes('concert');
    }

    // 「保存して次を作成」の直後だけ、続けて同じアーティストのツアーを登録しやすいようartist_idを引き継ぐ。
    // 一覧から改めて新規作成を開いた場合はここを通らないため、通常通り未選択に戻る。
    public function create(bool $another = false): void
    {
        // もう作ってある（中のセットリストの保存が終わらず、この画面に残っている）ときは、作り直さずにそのライブの編集画面へ
        if ($this->setlistRedirects && $this->record?->exists) {
            $this->setlistRedirects = false;
            $this->redirect(DbConcertResource::getUrl('edit', ['record' => $this->record->getKey()]));

            return;
        }
        $artistId = $another ? $this->form->getRawState()['artist_id'] ?? null : null;
        $this->creatingAnother = $another;

        parent::create($another);

        if ($another && $artistId) {
            $this->form->fill(['artist_id' => $artistId]);
        }
    }

    private bool $creatingAnother = false;

    // 作ったら、中のセットリストの入力に合図を送る。移動はセットリストを保存したあとに、セットリストの入力の側でする
    // （ここで移動すると、合図が届く前に画面が替わってしまう）
    public bool $setlistRedirects = false;

    protected function afterCreate(): void
    {
        $this->dispatch('save-embedded-setlist-new', tourId: (int) $this->record->getKey(), another: $this->creatingAnother)->to(EmbeddedSetlistCreator::class);
        $this->setlistRedirects = !$this->creatingAnother;
    }

    public function redirect($url, $navigate = false)
    {
        if ($this->setlistRedirects) {
            return;
        }
        parent::redirect($url, $navigate);
    }

    protected function getRedirectUrl(): string
    {
        if ($this->continueToSetlist && $this->record) {
            return DbConcertResource::getUrl('edit', ['record' => $this->record->getKey()]);
        }

        return parent::getRedirectUrl();
    }
}
