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
                // Database：出演者のまとまりだけ。同じ名前のライブがまだ無ければ「DBに反映」、あれば「セットリストを追加」（単独ライブと同じ）
                // 曲がまだ無い出演者には出さない（単独ライブと同じ）
                'db' => ($unitSetlist = SlSetlistResource::fesBlockSetlist($record, $field, $unit['key'])) && $unitSetlist['artist_id'] && !$unitSetlist['empty']
                    ? $this->fesRowDatabase($record, $field, $unit['key'])
                    : null,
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

    // 出演者の「DBに反映」：単独ライブの「DBに反映」と同じダイアログで、その出演者のライブ（フェス）を登録し、その出演者の曲を入れたパターンの作成画面を開く
    public function fesToDatabaseAction(): Action
    {
        return Action::make('fesToDatabase')
            ->label('DBに反映')
            ->modalHeading('データベースに反映')
            ->modalDescription('この出演者のライブをデータベースに登録し、曲を入力済みのセットリストパターンの作成画面を開きます。曲は作成画面で保存したときに登録します。')
            ->modalSubmitActionLabel('反映する')
            ->form(fn () => SlSetlistResource::fesToDatabaseFields($this->lineupRecord()))
            ->fillForm(function (array $arguments): array {
                $record = $this->lineupRecord();

                return [
                    'artist_id' => $this->fesBlockArguments($arguments)['artist_id'] ?? null,
                    'title' => $record?->title,
                    'date1' => $record?->date,
                    'venue' => $record?->venue,
                ];
            })
            ->action(function (array $data, array $arguments, Action $action): void {
                $record = $this->lineupRecord();
                $field = (string) ($arguments['field'] ?? '');
                $key = (string) ($arguments['key'] ?? '');
                // 同じアーティストのほかの出番（まだ反映していないもの）も、続けて作成画面を開く
                $next = $record ? array_values(array_diff(SlSetlistResource::fesUnlinkedUnitsFor($record, (int) $data['artist_id']), ["{$field}|{$key}"])) : [];
                $url = $record ? SlSetlistResource::createFesConcert($record, $data, $field, $key, $action, $next) : null;
                if ($url) $this->redirect($url);
            });
    }

    // 出演者の「セットリストを追加」：その出演者の同じ名前のライブに、曲を入れたパターンの作成画面を開く。同じ曲順のパターンがもうあれば先に知らせる（単独ライブと同じ）
    public function fesAddPatternAction(): Action
    {
        $duplicate = function (array $arguments): ?\App\Models\DbSetlist {
            $block = $this->fesBlockArguments($arguments);
            $tour = $block ? SlSetlistResource::fesUnitConcert($this->lineupRecord(), (string) $arguments['field'], (string) $arguments['key']) : null;

            return $tour ? SlSetlistResource::fesBlockDuplicatePattern($block['setlist'], $tour) : null;
        };

        return Action::make('fesAddPattern')
            ->label('セットリストを追加')
            ->requiresConfirmation(fn (array $arguments) => $duplicate($arguments) !== null)
            ->modalHidden(fn (array $arguments) => $duplicate($arguments) === null)
            ->modalHeading('セットリストが重複しています')
            ->modalDescription(function (array $arguments) use ($duplicate) {
                $pattern = $duplicate($arguments);

                return ($pattern && \App\Models\DbSetlist::where('tour_id', $pattern->tour_id)->count() > 1
                    ? '「' . SlSetlistResource::fesPatternLabel($pattern) . '」と' : '') . 'セットリストが重複しています。それでも追加しますか？';
            })
            ->modalSubmitActionLabel('それでも追加する')
            ->modalWidth(\Filament\Support\Enums\MaxWidth::Large)
            ->extraModalFooterActions(fn (array $arguments) => ($pattern = $duplicate($arguments)) ? [
                Action::make('editDuplicatePattern')
                    ->label('編集画面に移動')
                    ->color('gray')
                    ->url(\App\Filament\Resources\DbSetlistResource::getUrl('edit', ['record' => $pattern])),
            ] : [])
            ->action(function (array $arguments): void {
                $record = $this->lineupRecord();
                $block = $this->fesBlockArguments($arguments);
                $tour = $block ? SlSetlistResource::fesUnitConcert($record, (string) $arguments['field'], (string) $arguments['key']) : null;
                if (!$tour) return;
                $this->redirect(\App\Filament\Resources\DbSetlistResource::getUrl('create', ['tour_id' => $tour->id, 'from_sl_setlist' => $record->id,
                    'fes_field' => $arguments['field'], 'fes_key' => $arguments['key']]));
            });
    }

    // 出演者の行の Database：['concert' => 同じ名前のライブの id か null, 'added' => 同じ曲順のパターンがもうあるか]
    private function fesRowDatabase(SlSetlist $record, string $field, string $key): array
    {
        $tour = SlSetlistResource::fesUnitConcert($record, $field, $key);
        $block = $tour ? SlSetlistResource::fesBlockSetlist($record, $field, $key) : null;

        return ['concert' => $tour?->id, 'added' => $block && SlSetlistResource::fesBlockDuplicatePattern($block['setlist'], $tour) !== null];
    }

    // ボタンから渡された出演者（field・key）の、その出演者だけのセットリストとアーティスト。無ければ null
    private function fesBlockArguments(array $arguments): ?array
    {
        $record = $this->lineupRecord();

        return $record && isset($arguments['field'], $arguments['key'])
            ? SlSetlistResource::fesBlockSetlist($record, (string) $arguments['field'], (string) $arguments['key'])
            : null;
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
