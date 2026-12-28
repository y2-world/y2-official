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

    // ライブ情報の作成画面の中（まだライブが無い）。ライブ情報の「作成」で、作ったライブにつなげて保存する
    public bool $forNewTour = false;

    // 作成画面で入力中のライブ情報（公演日の選択肢・アーティスト・コーナー名の欄に使う）
    public array $draftTour = [];

    public function mount(?int $embeddedTourId = null, $artistId = null): void
    {
        $this->embeddedTourId = (int) $embeddedTourId;
        $this->forNewTour = $this->embeddedTourId === 0;
        abort_unless($this->forNewTour || AdminData::query('concert')->whereKey($this->embeddedTourId)->exists(), 404);
        // フェスの「出演者を追加」から開いたときは、作成画面に入れたのと同じ値（CreateDbConcert::mount）から始める。日付などを変えたら setTourInfo で入れ替わる
        if ($this->forNewTour && request()->filled('fes_from') && ($fes = \App\Models\DbConcert::find(request()->integer('fes_from')))) {
            $this->draftTour = ['type' => '2', 'fes' => (bool) $fes->fes] + (request()->boolean('same_dates')
                ? ['schedule' => $fes->schedule, 'date1' => \App\Filament\Forms\TypedDate::parse($fes->date1), 'date2' => \App\Filament\Forms\TypedDate::parse($fes->date2), 'venue' => $fes->venue ?: null]
                : ['schedule' => null, 'date1' => \App\Filament\Forms\TypedDate::parse(request()->query('date')), 'date2' => null, 'venue' => (string) request()->query('venue') ?: null]);
        }
        $this->useDraftTour();

        parent::mount();

        $tour = $this->forNewTour ? null : AdminData::query('concert')->find($this->embeddedTourId);
        $this->form->fill(array_merge($this->form->getRawState(), [
            '_artist_id' => $this->forNewTour ? ($artistId ?: null) : $tour?->artist_id,
            'tour_id' => $this->forNewTour ? null : (string) $this->embeddedTourId,
            'row' => 1,
        ]));
    }

    public function hydrate(): void
    {
        $this->useDraftTour();
    }

    private function useDraftTour(): void
    {
        \App\Filament\Resources\DbSetlistResource::$draftTour = $this->forNewTour && $this->embeddedTourId === 0 ? $this->draftTour : null;
    }

    // ライブ情報の作成画面でライブ情報を変えたとき（曲の候補・公演日の選択肢・アーティスト・コーナー名の欄を合わせる）
    #[On('embedded-setlist-tour-info')]
    public function setTourInfo(array $info = []): void
    {
        if (!$this->forNewTour) {
            return;
        }
        $this->data['_artist_id'] = ($info['artist_id'] ?? null) ?: null;
        $this->draftTour = array_intersect_key($info, array_flip(['type', 'fes', 'schedule', 'date1', 'date2', 'venue']));
        $this->useDraftTour();
        // 選んでいた公演日が、新しい選択肢に無くなったら外す
        $options = \App\Filament\Resources\DbSetlistResource::scheduleOptions($this->data['tour_id'] ?? null);
        $this->data['schedule_dates'] = array_values(array_filter((array) ($this->data['schedule_dates'] ?? []), fn ($key) => isset($options[$key])));
    }

    // ライブ情報の編集画面の「変更を保存」、作成画面の「作成」（tourId に作ったライブ。another は「保存して次を作成」）から
    #[On('save-embedded-setlist-new')]
    public function saveFromLiveInfo(?int $tourId = null, bool $another = false, ?string $redirectTo = null): void
    {
        if ($this->forNewTour) {
            if (!$tourId) {
                return;
            }
            $this->embeddedTourId = $tourId;
            $this->data['tour_id'] = (string) $tourId;
            $this->useDraftTour();
        }
        if ($this->isEmpty()) {
            if ($this->forNewTour) {
                $another ? $this->resetForNewTour() : $this->redirect($this->getRedirectUrl());
            } elseif ($redirectTo) {
                $this->redirect($redirectTo);
            }

            return;
        }
        $this->returnToTourId = $this->embeddedTourId;
        try {
            $this->create($this->forNewTour && $another);
        } catch (\Illuminate\Validation\ValidationException $e) {
            \Filament\Notifications\Notification::make()
                ->title('セットリストを保存できませんでした')
                ->body(($this->forNewTour ? "ライブ情報は保存しました。\n" : '') . implode("\n", array_unique(\Illuminate\Support\Arr::flatten($e->errors()))))
                ->danger()
                ->persistent($this->forNewTour)
                ->send();

            if (!$this->forNewTour) {
                throw $e;
            }
            // ライブ情報は作ってあるので、そのライブの編集画面で入れ直す（ここに残ると、もう一度「作成」でライブが2つになる）
            $another ? $this->resetForNewTour() : $this->redirect($this->getRedirectUrl());

            return;
        }
        if ($this->forNewTour && $another) {
            $this->resetForNewTour();
        }
    }

    // 「保存して次を作成」のあと：次のライブのために、ライブ無しに戻す
    private function resetForNewTour(): void
    {
        $this->embeddedTourId = 0;
        $this->returnToTourId = null;
        $this->data['tour_id'] = null;
        $this->useDraftTour();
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

    // 「作成しました」「保存しました」はライブ情報の側で出すので、ここでは出さない（2つ出ないように）
    protected function getCreatedNotification(): ?\Filament\Notifications\Notification
    {
        return null;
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
