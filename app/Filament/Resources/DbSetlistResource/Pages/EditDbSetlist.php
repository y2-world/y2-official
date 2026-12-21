<?php

namespace App\Filament\Resources\DbSetlistResource\Pages;

use App\Filament\Concerns\HasDraftAutosave;
use App\Filament\Resources\DbSetlistResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDbSetlist extends EditRecord
{
    use HasDraftAutosave;

    protected static string $resource = DbSetlistResource::class;

    private ?string $pendingRowTitle = null;
    private ?int $previousTourId = null;
    private ?int $previousRow = null;
    private ?int $previousOrderNo = null;
    // 入力されたパターン番号（日付が無いパターンの置き場所。空なら段の最後）
    private $wantedOrderNo = null;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('editTour')
                ->label('ツアー・ライブ情報を編集')
                ->icon('heroicon-o-pencil-square')
                ->url(fn () => \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $this->record->tour_id])),
            // パターンが1つのツアーでも、この画面に戻らずツアーのパターンの一覧を開く（tourManagementUrl は1つならその編集画面になる）
            Actions\Action::make('manageSetlistPatterns')
                ->label('セットリストを管理')
                ->icon('heroicon-o-queue-list')
                ->url(fn () => DbSetlistResource::getUrl('manage-tour', ['tourId' => $this->record->tour_id])),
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
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = DbSetlistResource::mergeEncoreFormData($data);
        $this->pendingRowTitle = $data['row_title'] ?? null;
        unset($data['row_title']);

        $this->previousTourId = $this->record->tour_id;
        $this->previousRow = $this->record->row;
        $this->previousOrderNo = $this->record->order_no;
        $this->wantedOrderNo = $data['order_no'] ?? null;
        $data['order_no'] = \App\Support\PatternOrder::temporaryNumber($data['tour_id'] ?? $this->record->tour_id, $data['row'] ?? 1);

        return $data;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return DbSetlistResource::splitEncoreForFormData($data);
    }

    protected function afterSave(): void
    {
        $this->clearDraftAutosave();

        $tourId = $this->record->tour_id;
        $row = $this->record->row;
        $orderNo = $this->record->order_no;

        // tour_id/row/order_noが変わった場合、元のキーに紐づいていたグループタイトルは
        // このパターンに追従させる（別のパターンが同じキーを持つことはないため常に移動でよい）
        $keyChanged = $this->previousTourId !== $tourId
            || $this->previousRow !== $row
            || $this->previousOrderNo !== $orderNo;
        if ($keyChanged) {
            \App\Support\AdminData::setRowTitle($this->previousTourId, $this->previousRow, $this->previousOrderNo, null);
        }

        \App\Support\AdminData::setRowTitle($tourId, $row, $orderNo, $this->pendingRowTitle);

        \App\Support\PatternOrder::reorder($tourId, $row, [$this->record->id => $this->wantedOrderNo]);
        if ($this->previousTourId !== $tourId || $this->previousRow !== $row) {
            \App\Support\PatternOrder::reorder($this->previousTourId, $this->previousRow);
        }
    }
}
