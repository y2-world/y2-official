<?php

namespace App\Filament\Resources\DbSetlistResource\Pages;

use App\Filament\Concerns\HasDraftAutosave;
use App\Filament\Resources\DbSetlistResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDbSetlist extends EditRecord
{
    use HasDraftAutosave;
    use \App\Filament\Concerns\MovesSetlistSongs;

    protected static string $resource = DbSetlistResource::class;

    private ?int $previousTourId = null;
    private ?int $previousRow = null;
    // 入力されたパターン番号（日付が無いパターンの置き場所。空なら段の最後）

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('editTour')
                ->label('ツアー・ライブ情報を編集')
                ->icon('heroicon-o-pencil-square')
                ->url(fn () => \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $this->record->tour_id])),
            // 公開側のライブのページのこのパターン（タブのパターンはそのタブ）。マイページの人はマイページのライブのページ
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(function () {
                    $query = $this->record->isTab()
                        ? ['part' => 'part' . strtr((string) $this->record->id, '0123456789', 'abcdefghij')]
                        : ['view' => 'standard', 'pattern' => 'setlist-pattern-' . $this->record->id];

                    return $this->record instanceof \App\Models\DbSetlist
                        ? route('live.show', ['id' => $this->record->tour_id] + $query)
                        : route('mypage.user_concerts.show', ['id' => $this->record->user_concert_id] + $query);
                })
                ->openUrlInNewTab(),
            // 消したら、そのライブのライブ情報の編集画面に戻る（セットリストの一覧は閉じた）
            Actions\DeleteAction::make()
                ->successRedirectUrl(fn () => \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $this->record->tour_id])),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // 曲を入れていない行は外す
        $data['setlist'] = DbSetlistResource::withoutEmptySongs((array) ($data['setlist'] ?? []));
        $data['_encore_groups'] = array_filter(array_map(fn ($group) => ['songs' => DbSetlistResource::withoutEmptySongs((array) ($group['songs'] ?? []))] + (array) $group, (array) ($data['_encore_groups'] ?? [])), fn ($group) => $group['songs'] !== []);
        $data = DbSetlistResource::mergeEncoreFormData($data);

        $this->previousTourId = $this->record->tour_id;
        $this->previousRow = $this->record->row;
        // 段・グループ・番号は、ここでは変えない（パターンの一覧で動かす）。ライブを変えたときだけ、そのライブの段の最後に入れる
        unset($data['row'], $data['group_id'], $data['order_no']);
        if (isset($data['tour_id']) && (int) $data['tour_id'] !== (int) $this->record->tour_id) {
            $data['group_id'] = null;
            $data['order_no'] = \App\Support\PatternOrder::temporaryNumber($data['tour_id'], $this->record->row);
        }

        return $data;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data = DbSetlistResource::splitEncoreForFormData($data);
        // 曲がまだ無いパターンも、1曲目の行を出しておく
        if (empty($data['setlist'])) {
            $uuid = (string) \Illuminate\Support\Str::uuid();
            $data['setlist'] = [$uuid => ['_uuid' => $uuid]];
        }

        return $data;
    }

    // 保存したら、そのセットリストのライブ情報の編集画面に戻る（パターンの一覧・編集はその中）
    protected function getRedirectUrl(): ?string
    {
        return $this->record->tour_id ? \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $this->record->tour_id]) : null;
    }

    protected function afterSave(): void
    {
        $this->clearDraftAutosave();

        $tourId = $this->record->tour_id;
        $row = $this->record->row;

        // 公演日を変えたときのために、段の中を並べ直す（公演日が無いパターンは今の位置のまま）
        \App\Support\PatternOrder::reorder($tourId, $row);
        if ($this->previousTourId !== $tourId || $this->previousRow !== $row) {
            \App\Support\PatternOrder::reorder($this->previousTourId, $this->previousRow);
        }

        // 保存した曲で、一括入力の欄を書き直す（ライブ情報の画面の中のセットリストは、保存しても画面を読み込み直さないため）
        $record = $this->record->fresh();
        $bulk = \App\Filament\Resources\DbSetlistResource::splitEncoreForFormData(['setlist' => array_values((array) ($record->setlist ?? [])), 'encore' => (array) ($record->encore ?? [])]);
        foreach (['_bulk_input', '_bulk_setlist_uuids', '_bulk_encore_items', '_bulk_encore_uuids'] as $key) {
            $this->data[$key] = $bulk[$key];
        }
    }
}
