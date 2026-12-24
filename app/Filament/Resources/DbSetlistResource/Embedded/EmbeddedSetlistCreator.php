<?php

namespace App\Filament\Resources\DbSetlistResource\Embedded;

use App\Filament\Resources\DbConcertResource;
use App\Filament\Resources\DbSetlistResource\Pages\CreateDbSetlist;
use App\Support\AdminData;
use Livewire\Attributes\On;

// ライブ情報の編集画面の中に出す、セットリストがまだ無いときの1件目のセットリストの入力（CreateDbSetlist をそのまま使う。見出し・ボタンは出さない）。
// 保存はライブ情報の「変更を保存」から（EditDbConcert::afterSave が合図を送る）。何も入れていなければ作らない。
// 作ったら、ライブ情報の編集画面を開き直す（パターンが1つのときの編集になる）
class EmbeddedSetlistCreator extends CreateDbSetlist implements EmbeddedSetlistForm
{
    protected static string $view = 'filament.embedded.setlist-creator';

    public int $embeddedTourId = 0;

    public function mount(?int $embeddedTourId = null): void
    {
        $this->embeddedTourId = (int) $embeddedTourId;
        abort_unless(AdminData::query('concert')->whereKey($this->embeddedTourId)->exists(), 404);

        parent::mount();

        $tour = AdminData::query('concert')->find($this->embeddedTourId);
        $this->form->fill(array_merge($this->form->getRawState(), [
            '_artist_id' => $tour?->artist_id,
            'tour_id' => (string) $this->embeddedTourId,
            'row' => 1,
        ]));
    }

    #[On('save-embedded-setlist-new')]
    public function saveFromLiveInfo(): void
    {
        if ($this->isEmpty()) {
            return;
        }
        $this->returnToTourId = $this->embeddedTourId;
        try {
            $this->create();
        } catch (\Illuminate\Validation\ValidationException $e) {
            \Filament\Notifications\Notification::make()
                ->title('セットリストを保存できませんでした')
                ->body(implode("\n", array_unique(\Illuminate\Support\Arr::flatten($e->errors()))))
                ->danger()
                ->send();

            throw $e;
        }
    }

    // 曲・公演日・タイトルのどれも入れていない
    private function isEmpty(): bool
    {
        $state = $this->form->getRawState();
        $songs = collect(array_values((array) ($state['setlist'] ?? [])));
        foreach ((array) ($state['_encore_groups'] ?? []) as $group) {
            $songs = $songs->merge(array_values((array) ($group['songs'] ?? [])));
        }

        return $songs->every(fn ($item) => blank($item['song'] ?? null))
            && blank($state['subtitle'] ?? null)
            && empty(array_filter((array) ($state['schedule_dates'] ?? [])));
    }

    // 作ったら、ライブ情報の編集画面を開き直す
    protected function getRedirectUrl(): string
    {
        return DbConcertResource::getUrl('edit', ['record' => $this->embeddedTourId]);
    }

    protected function clearDraftAutosave(): void
    {
        $this->dispatch('draft-autosave-clear');
    }
}
