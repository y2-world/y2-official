<?php

namespace App\Filament\Resources\DbSetlistResource\Embedded;

use App\Filament\Resources\DbSetlistResource\Pages\EditDbSetlist;
use Livewire\Attributes\On;

// ライブ情報の編集画面の中に出す、パターンが1つのときのセットリストの編集（EditDbSetlist をそのまま使う。見出し・ボタンは出さない）。
// 保存はライブ情報の「変更を保存」から（EditDbConcert::afterSave が合図を送る）
class EmbeddedSetlistEditor extends EditDbSetlist implements EmbeddedSetlistForm
{
    protected static string $view = 'filament.embedded.setlist-editor';

    // redirectTo：保存したあとに移る先（フェスの出演者1組分の画面から保存したときの、イベントの編集画面）
    #[On('save-embedded-setlist')]
    public function saveFromLiveInfo(?string $redirectTo = null): void
    {
        // 「保存しました」はライブ情報の側で出すので、ここでは出さない。入力に誤りがあれば、それを知らせる（誤りの中身は欄の下に出る）
        try {
            $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
            if ($redirectTo) {
                $this->redirect($redirectTo);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            \Filament\Notifications\Notification::make()
                ->title('セットリストを保存できませんでした')
                ->body(implode("\n", array_unique(\Illuminate\Support\Arr::flatten($e->errors()))))
                ->danger()
                ->send();

            throw $e;
        }
    }

    // 保存したら、この中の下書きを消す（画面は移らないので、合図だけ）
    protected function clearDraftAutosave(): void
    {
        $this->dispatch('draft-autosave-clear');
    }

    // ライブ情報の編集画面の中なので、保存しても画面は移らない
    protected function getRedirectUrl(): ?string
    {
        return null;
    }
}
