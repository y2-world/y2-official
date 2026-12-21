<?php

namespace App\Filament\Resources\DbConcertResource\Pages;

use App\Filament\Resources\DbConcertResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateDbConcert extends CreateRecord
{
    protected static string $resource = DbConcertResource::class;

    public bool $continueToSetlist = false;

    public function mount(): void
    {
        $this->continueToSetlist = request()->boolean('continue_to_setlist');

        parent::mount();

        // イベントの編集画面の「この日に出演者を追加」：フェス名・イベント・フェス・その日・会場を入れておく（アーティストは選ぶ）
        $fes = request()->filled('fes_from') && !\App\Support\AdminData::isMember()
            ? \App\Models\DbConcert::find(request()->integer('fes_from'))
            : null;
        if ($fes) {
            $this->form->fill([
                'title' => $fes->title,
                'type' => '2',
                'fes' => (bool) $fes->fes,
                'date1' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) request()->query('date')) ? request()->query('date') : null,
                'venue' => (string) request()->query('venue') ?: null,
            ]);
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
        $artistId = $another ? $this->form->getRawState()['artist_id'] ?? null : null;

        parent::create($another);

        if ($another && $artistId) {
            $this->form->fill(['artist_id' => $artistId]);
        }
    }

    protected function getRedirectUrl(): string
    {
        if ($this->continueToSetlist && $this->record) {
            return DbConcertResource::getUrl('edit', ['record' => $this->record->getKey()]);
        }

        return parent::getRedirectUrl();
    }
}
