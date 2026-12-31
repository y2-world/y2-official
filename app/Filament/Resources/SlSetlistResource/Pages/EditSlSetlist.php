<?php

namespace App\Filament\Resources\SlSetlistResource\Pages;

use App\Filament\Concerns\HasDraftAutosave;
use App\Filament\Resources\SlSetlistResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSlSetlist extends EditRecord
{
    use HasDraftAutosave;
    use \App\Filament\Concerns\MovesSetlistSongs;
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
        // 曲がまだ無い単独ライブも、1曲目の行を出しておく（Database のパターンと同じ）
        if (empty($data['setlist']) && empty($data['fes'])) {
            $uuid = (string) \Illuminate\Support\Str::uuid();
            $data['setlist'] = [$uuid => ['_uuid' => $uuid]];
        }
        unset($data['encore']);
        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $rawState = $this->form->getRawState();
        $data = SlSetlistResource::usedBulkInput($rawState)
            ? SlSetlistResource::applyBulkRegistration($data, $rawState)
            : SlSetlistResource::mergeEncoreFromForm($data);
        // 曲の入っていない本編の行（最初から出している1曲目の行など）は保存しない
        $data['setlist'] = \App\Filament\Resources\DbSetlistResource::withoutEmptySongs((array) ($data['setlist'] ?? []));

        return $data;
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
            // 「DBに反映」（ライブ情報がまだ無いときだけ。一覧の行と同じ。保存してある中身を移す）。「セットリストを反映」はセットリストの枠に出す
            SlSetlistResource::dbReflectActions(Actions\Action::class)['live']->record(fn () => $this->getRecord()),
            Actions\DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        $this->clearDraftAutosave();
        $this->refreshBulkInputsFromRecord();
    }

    // 保存した曲で、一括入力の欄を作り直す（開いたときと同じ中身。入力中に手動の入力から写すのは 10/29 にやめたので、保存したときだけ）
    private function refreshBulkInputsFromRecord(): void
    {
        $record = $this->record->fresh();
        $setlist = array_values((array) ($record->setlist ?? []));
        $encore = array_values((array) ($record->encore ?? []));
        $this->data['_bulk_live_input'] = SlSetlistResource::bulkLiveTextFromItems($setlist, $encore);
        $this->data['_bulk_setlist_uuids'] = array_column($setlist, '_uuid');
        $this->data['_bulk_encore_items'] = $encore;
        $this->data['_bulk_encore_uuids'] = array_column($encore, '_uuid');
        $fesSetlist = (array) ($record->fes_setlist ?? []);
        $fesEncore = (array) ($record->fes_encore ?? []);
        if (SlSetlistResource::isMixedFesItems($fesSetlist, $fesEncore)) {
            $this->data['_bulk_fes_setlist_uuids'] = array_column($fesSetlist, '_uuid');
            $this->data['_bulk_fes_encore_uuids'] = array_column($fesEncore, '_uuid');
            $this->data['_bulk_fes_input'] = SlSetlistResource::bulkMixedText($fesSetlist, $fesEncore);
        }
    }
}
