<?php

namespace App\Filament\Resources\SlSetlistResource\Pages;

use App\Filament\Concerns\HasDraftAutosave;
use App\Filament\Resources\SlSetlistResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateSlSetlist extends CreateRecord
{
    use HasDraftAutosave;
    use \App\Filament\Concerns\MovesSetlistSongs;
    use Concerns\EditsFesLineup;

    protected static string $resource = SlSetlistResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $raw = $this->form->getRawState();
        $data = SlSetlistResource::applyBulkRegistration($data, $raw);
        // 曲の入っていない本編の行（最初から出している1曲目の行など）は保存しない
        $data['setlist'] = \App\Filament\Resources\DbSetlistResource::withoutEmptySongs((array) ($data['setlist'] ?? []));

        // フェス：作成画面で選んだ出演者を、選んだ順に出演者として入れる（混合フェスは曲ごとなので入れない）。
        // 出演者を選ばず、フェスの前にアーティストを選んでいたら、そのアーティスト。本編にもう同じアーティストの出演者がいれば足さない
        if (!empty($data['fes']) && empty($raw['_mixed'])) {
            $ids = array_values(array_filter(array_map('intval', (array) ($raw['_performers'] ?? []))));
            if ($ids === [] && (int) ($data['artist_id'] ?? 0)) $ids = [(int) $data['artist_id']];
            $items = array_values((array) ($data['fes_setlist'] ?? []));
            foreach ($ids as $artistId) {
                $exists = collect($items)->contains(fn ($item) => in_array($artistId, array_map('intval', array_merge(
                    [((array) $item)['artist'] ?? 0], (array) (((array) $item)['artists'] ?? [])
                )), true));
                if (!$exists) $items[] = ['_uuid' => (string) Str::uuid(), 'type' => 'block', 'artist' => (string) $artistId, 'artists' => [$artistId], 'songs' => []];
            }
            $data['fes_setlist'] = $items;
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->clearDraftAutosave();
    }
}
