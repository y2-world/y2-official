<?php

namespace App\Filament\Resources\SlSetlistResource\Pages\Concerns;

use App\Filament\Resources\SlSetlistResource;
use App\Models\SlSetlist;
use App\Support\YukiFesUnits;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;

// Yuki's Setlists のフェスの「出演者」：Database のイベントの編集と同じ一覧（filament/forms/yuki-fes-lineup）。
// 行は出演者のまとまり（type が block）と、曲ごとにアーティストを付けたまとまり（混合フェス。App\Support\YukiFesUnits）。並べ替え・追加はすぐ保存する。
// セットリストは出演者ごとのページ（EditFesPerformer）で編集・保存する（この画面の「保存」では書き換えない）
trait EditsFesLineup
{
    private function lineupRecord(): ?SlSetlist
    {
        $record = property_exists($this, 'record') ? $this->record : null;

        return $record instanceof SlSetlist && $record->exists ? $record : null;
    }

    // 一覧の行：[['key', 'name' => 出演者（曲ごとのまとまりはコーナー名）, 'count' => 曲数, 'group' => アンコールのまとまり, 'encoreStart', 'url' => 行のページ], …]
    public function fesLineupRows(string $field): array
    {
        $record = $this->lineupRecord();
        if (!$record) return [];
        $items = array_values((array) $record->{$field});
        $rows = [];
        foreach (YukiFesUnits::units($items) as $unit) {
            $first = (array) $items[$unit['from']];
            $count = $unit['kind'] === 'songs' ? $unit['to'] - $unit['from'] + 1 : count((array) ($first['songs'] ?? []));
            $rows[] = [
                'key' => $unit['key'],
                'name' => $unit['kind'] === 'songs'
                    ? (filled($first['corner_label'] ?? null) ? (string) $first['corner_label'] : '（コーナー名なし）')
                    : (SlSetlistResource::blockPerformerName($first) ?? '（出演者なし）'),
                'count' => $count,
                'group' => $unit['group'],
                'encoreStart' => $unit['encoreStart'],
                'url' => SlSetlistResource::getUrl('performer', ['record' => $record, 'field' => $field, 'key' => $unit['key']]),
            ];
        }

        return $rows;
    }

    // ドラッグで並べた順（$keys：上から）。アンコールはそのまとまり（$group）の中だけ。すぐ保存する
    public function reorderFesLineup(string $field, array $keys, ?int $group = null): void
    {
        $record = $this->lineupRecord();
        if (!$record || !in_array($field, ['fes_setlist', 'fes_encore'], true)) return;
        $record->{$field} = YukiFesUnits::reorder((array) $record->{$field}, array_map('strval', $keys), $field === 'fes_encore' ? (int) $group : null);
        $record->save();
        Notification::make()->title('出演順を保存しました')->success()->send();
    }

    // 出演者を追加：全アーティストから選ぶ（2人以上で歌ったステージは複数）。足したら、その出演者のページを開く
    public function addFesPerformerAction(): Action
    {
        return Action::make('addFesPerformer')
            ->label('出演者を追加')
            ->modalHeading('出演者を追加')
            ->form([
                Forms\Components\Select::make('artists')
                    ->label('アーティスト')
                    ->multiple()
                    ->required(fn (Forms\Get $get) => !$get('mixed'))
                    ->hidden(fn (Forms\Get $get) => (bool) $get('mixed'))
                    ->searchable()
                    ->native(false)
                    ->options(fn () => SlSetlistResource::fesArtistOptions(null, [])),
                // 混合ブロック（曲ごとにアーティストを付けるまとまり）。曲はこのあと開くページで入れる
                Forms\Components\Checkbox::make('mixed')
                    ->label('混合ブロック')
                    ->live(),
                Forms\Components\TextInput::make('corner_label')
                    ->label('コーナー名')
                    ->maxLength(255)
                    ->visible(fn (Forms\Get $get) => (bool) $get('mixed')),
            ])
            ->modalSubmitActionLabel('追加')
            ->action(function (array $data, array $arguments): void {
                $record = $this->lineupRecord();
                if (!$record) return;
                $field = ($arguments['field'] ?? 'fes_setlist') === 'fes_encore' ? 'fes_encore' : 'fes_setlist';
                // 混合ブロックは曲が入るまで保存できないので、足すページを開く（保存したときに入れる）
                if (!empty($data['mixed'])) {
                    $where = $field === 'fes_setlist' ? '' : '-' . match (true) {
                        !empty($arguments['newEncore']) => 'new',
                        isset($arguments['group']) => (string) (int) $arguments['group'],
                        default => 'first',
                    };
                    $this->redirect(SlSetlistResource::getUrl('performer', ['record' => $record, 'field' => $field, 'key' => 'new-songs' . $where]
                        + (filled($data['corner_label'] ?? null) ? ['corner' => trim((string) $data['corner_label'])] : [])));

                    return;
                }
                $ids = array_values(array_map('intval', (array) $data['artists']));
                $uuid = (string) Str::uuid();
                $items = array_values((array) $record->{$field});
                $new = ['_uuid' => $uuid, 'type' => 'block', 'artist' => (string) $ids[0], 'artists' => $ids, 'songs' => []]
                    + (!empty($arguments['newEncore']) ? ['encore_block_start' => true] : []);
                // アンコールのまとまりに足すときは、そのまとまりの最後に入れる
                $end = $field === 'fes_encore' && empty($arguments['newEncore']) && isset($arguments['group'])
                    ? YukiFesUnits::groupEnd($items, (int) $arguments['group']) : null;
                if ($end !== null) {
                    array_splice($items, $end + 1, 0, [$new]);
                } else {
                    $items[] = $new;
                }
                $record->{$field} = $items;
                $record->save();
                $this->redirect(SlSetlistResource::getUrl('performer', ['record' => $record, 'field' => $field, 'key' => $uuid]));
            });
    }
}
