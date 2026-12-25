<?php

namespace App\Filament\Resources\SlSetlistResource\Pages;

use App\Filament\Concerns\HasDraftAutosave;
use App\Filament\Resources\SlSetlistResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateSlSetlist extends CreateRecord
{
    use HasDraftAutosave;
    use Concerns\EditsFesLineup;

    protected static string $resource = SlSetlistResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $raw = $this->form->getRawState();
        $data = SlSetlistResource::applyBulkRegistration($data, $raw);

        // フェスの前にアーティストを選んでいたら、出演者のいちばん上に入れる（混合フェスは曲ごとなので入れない）。
        // 本編にもう同じアーティストの出演者がいれば足さない
        $artistId = (int) ($data['artist_id'] ?? 0);
        if (!empty($data['fes']) && $artistId && empty($raw['_mixed'])) {
            $items = array_values((array) ($data['fes_setlist'] ?? []));
            $exists = collect($items)->contains(fn ($item) => in_array($artistId, array_map('intval', array_merge(
                [((array) $item)['artist'] ?? 0], (array) (((array) $item)['artists'] ?? [])
            )), true));
            if (!$exists) {
                array_unshift($items, ['_uuid' => (string) Str::uuid(), 'type' => 'block', 'artist' => (string) $artistId, 'artists' => [$artistId], 'songs' => []]);
                $data['fes_setlist'] = $items;
            }
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->clearDraftAutosave();
    }
}
