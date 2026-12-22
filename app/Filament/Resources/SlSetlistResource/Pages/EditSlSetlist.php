<?php

namespace App\Filament\Resources\SlSetlistResource\Pages;

use App\Filament\Concerns\HasDraftAutosave;
use App\Filament\Resources\SlSetlistResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSlSetlist extends EditRecord
{
    use HasDraftAutosave;
    use Concerns\EditsFesLineup;

    protected static string $resource = SlSetlistResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $encore = array_values((array) ($data['encore'] ?? []));
        $data['_encore_groups'] = \App\Support\EncoreFormGroups::fromItems($encore);
        $data['_bulk_encore_items'] = $encore;
        $data['_bulk_encore_uuids'] = array_column($encore, '_uuid');
        $data['_bulk_setlist_uuids'] = array_column((array) ($data['setlist'] ?? []), '_uuid');
        // 登録済みの曲を、一括入力にも入れておく（本編・アンコール）
        $data['_bulk_live_input'] = SlSetlistResource::bulkLiveTextFromItems((array) ($data['setlist'] ?? []), $encore);
        // 混合フェス（全部が曲ごとの行）は、前と同じ1ページの入力（「曲名 / アーティスト」の一括入力にも入れる）。出演者のいるフェスは出演者の一覧（行ごとのページ）
        if (SlSetlistResource::isMixedFesItems((array) ($data['fes_setlist'] ?? []), (array) ($data['fes_encore'] ?? []))) {
            $data['_bulk_fes_setlist_uuids'] = array_column((array) ($data['fes_setlist'] ?? []), '_uuid');
            $data['_bulk_fes_encore_uuids'] = array_column((array) ($data['fes_encore'] ?? []), '_uuid');
            $data['_bulk_fes_input'] = SlSetlistResource::bulkMixedText((array) ($data['fes_setlist'] ?? []), (array) ($data['fes_encore'] ?? []));
        }
        unset($data['encore']);
        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $rawState = $this->form->getRawState();
        if (SlSetlistResource::usedBulkInput($rawState)) {
            return SlSetlistResource::applyBulkRegistration($data, $rawState);
        }

        return SlSetlistResource::mergeEncoreFromForm($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            // 公開側のこのセットリストのページ（Database のライブ情報の編集と同じ）
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => url('/setlists/' . $this->record->getKey()))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        $this->clearDraftAutosave();
    }
}
