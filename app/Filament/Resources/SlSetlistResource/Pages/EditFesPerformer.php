<?php

namespace App\Filament\Resources\SlSetlistResource\Pages;

use App\Filament\Resources\SlSetlistResource;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use App\Support\YukiFesUnits;

// Yuki's Setlists のフェスの出演者の一覧の1行のページ（Database の出演者のセットリストの編集と同じく、行ごとのページ）。
// 行は出演者のまとまり（$key は _uuid）か、曲ごとにアーティストを付けたまとまり（混合フェス。$key は「songs-1曲目の _uuid」）。
// 「new-songs」（-アンコールのまとまり／-new 新しいアンコール／-first 最初のアンコール）は、曲ごとのまとまりを新しく足すページ（「出演者を追加」の「混合ブロック」から。?corner= はコーナー名。保存したときに入れる）。
// 保存は、その行だけを書き換える（App\Support\YukiFesUnits）
class EditFesPerformer extends Page
{
    use InteractsWithRecord;

    protected static string $resource = SlSetlistResource::class;

    protected static string $view = 'filament.pages.yuki-fes-performer';

    public string $field = 'fes_setlist';

    public string $key = '';

    public ?array $data = [];

    // 混合ブロックを足すときのコーナー名（「出演者を追加」で入れたもの）
    #[\Livewire\Attributes\Url]
    public ?string $corner = null;

    // block：出演者のまとまり、songs：曲ごとのまとまり
    public string $kind = 'block';

    public function mount(int | string $record, string $field, string $key): void
    {
        $this->record = $this->resolveRecord($record);
        $this->field = $field === 'fes_encore' ? 'fes_encore' : 'fes_setlist';
        $this->key = $key;
        if (str_starts_with($key, 'new-songs') || str_starts_with($key, 'songs-')) {
            $this->kind = 'songs';
            $items = $this->runItems();
            abort_unless($items !== null, 404);
            $this->form->fill([
                'corner_label' => $items[0]['corner_label'] ?? (filled($this->corner) ? $this->corner : null),
                'items' => \App\Support\RepeaterKeys::byUuid($items),
                '_bulk' => SlSetlistResource::bulkMixedText($items, []),
                '_added' => [],
            ]);

            return;
        }
        $block = $this->block();
        abort_unless($block !== null, 404);

        $songs = array_values((array) ($block['songs'] ?? []));
        $this->form->fill([
            'artists' => SlSetlistResource::performerState($block['artist'] ?? null, $block['co_artists'] ?? null),
            'artist' => $block['artist'] ?? null,
            'label' => $block['label'] ?? null,
            'songs' => \App\Support\RepeaterKeys::byUuid($songs),
            '_bulk' => implode("\n", array_values(array_filter(array_map(fn ($item) => SlSetlistResource::bulkLineTextPublic((array) $item), $songs), fn ($l) => $l !== ''))),
            '_added' => [],
        ]);
    }

    private function isNew(): bool
    {
        return str_starts_with($this->key, 'new-songs');
    }

    // 曲ごとのまとまりの曲（新しく足すページは空）。無ければ null
    private function runItems(): ?array
    {
        if ($this->isNew()) return [];
        $items = array_values((array) $this->record->{$this->field});
        $unit = YukiFesUnits::find($items, $this->key);

        return $unit && $unit['kind'] === 'songs' ? array_slice($items, $unit['from'], $unit['to'] - $unit['from'] + 1) : null;
    }

    private function block(): ?array
    {
        foreach (array_values((array) $this->record->{$this->field}) as $block) {
            if ((string) ($block['_uuid'] ?? '') === $this->key) {
                return (array) $block;
            }
        }

        return null;
    }

    public function getTitle(): string
    {
        if ($this->kind === 'songs') return filled($this->data['corner_label'] ?? null) ? (string) $this->data['corner_label'] : '（コーナー名なし）';

        return SlSetlistResource::blockPerformerName((array) $this->block()) ?? 'セットリスト';
    }

    public function getSubheading(): ?string
    {
        return $this->record->title . ($this->field === 'fes_encore' ? '（アンコール）' : '');
    }

    public function form(Form $form): Form
    {
        if ($this->kind === 'songs') {
            return $form->statePath('data')->schema([
                Forms\Components\TextInput::make('corner_label')->label('コーナー名')->maxLength(255),
                ...SlSetlistResource::fesSongRunForm(),
            ]);
        }

        return $form
            ->statePath('data')
            ->schema([
                // アーティスト（2人以上で歌ったステージは複数）。1人目を artist に
                Forms\Components\Select::make('artists')
                    ->label('アーティスト')
                    ->multiple()
                    ->required()
                    ->searchable()
                    ->native(false)
                    ->options(fn ($state) => SlSetlistResource::fesArtistOptions(null, (array) $state))
                    ->live()
                    ->afterStateUpdated(fn ($state, Forms\Set $set) => $set('artist', ($first = collect((array) $state)->first()) !== null ? (string) $first : null)),
                Forms\Components\TextInput::make('label')->label('コーナー名')->maxLength(255),
                ...SlSetlistResource::fesBlockSetlistForm(),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('back')
                ->label('出演者の一覧に戻る')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn () => SlSetlistResource::getUrl('edit', ['record' => $this->record])),
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => url('/setlists/' . $this->record->getKey()))
                ->openUrlInNewTab(),
            // この行を外す（このセットリストから、この出演者のまとまり・曲ごとのまとまりを消す）
            Actions\Action::make('removePerformer')
                ->label(fn () => $this->kind === 'songs' ? 'このコーナーを外す' : 'この出演者を外す')
                ->color('danger')
                ->requiresConfirmation()
                ->hidden(fn () => $this->isNew())
                ->action(function (): void {
                    $items = array_values((array) $this->record->{$this->field});
                    $unit = YukiFesUnits::find($items, $this->key);
                    if ($unit) {
                        $this->record->{$this->field} = YukiFesUnits::replace($items, $unit['from'], $unit['to'], []);
                        $this->record->save();
                    }
                    $this->redirect(SlSetlistResource::getUrl('edit', ['record' => $this->record]));
                }),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            Actions\Action::make('save')->label('保存')->submit('save'),
        ];
    }

    public function save(): void
    {
        if ($this->kind === 'songs') {
            $this->saveSongs();

            return;
        }
        $data = $this->form->getState();
        $ids = array_values(array_map(fn ($v) => (int) $v, array_filter((array) ($data['artists'] ?? []), 'is_numeric')));
        $artistId = $ids[0] ?? null;
        $added = array_fill_keys((array) ($data['_added'] ?? []), true);
        // 一括入力で新しく入った曲のうち、まだ無い曲は、この出演者の曲として登録する
        $songs = array_map(function ($item) use ($added, $artistId) {
            $item = (array) $item;
            if (isset($added[$item['_uuid'] ?? '']) && !is_numeric($item['song'] ?? null)) {
                $item['song'] = SlSetlistResource::registerSongValuePublic((string) ($item['song'] ?? ''), $artistId);
            }

            return $item;
        }, array_values((array) ($data['songs'] ?? [])));

        $items = array_values((array) $this->record->{$this->field});
        foreach ($items as $i => $block) {
            if ((string) ($block['_uuid'] ?? '') !== $this->key) continue;
            unset($block['co_artists']);
            $items[$i] = array_merge($block, [
                'type' => 'block',
                'artist' => $artistId !== null ? (string) $artistId : null,
                'artists' => $ids,
                'label' => filled($data['label'] ?? null) ? trim((string) $data['label']) : null,
                'songs' => $songs,
            ]);
        }
        $this->record->{$this->field} = $items;
        $this->record->save();
        $this->data['_added'] = [];
        $this->data['songs'] = \App\Support\RepeaterKeys::byUuid(array_values((array) ($this->block()['songs'] ?? [])));

        Notification::make()->title('保存しました')->success()->send();
    }

    // 曲ごとのまとまりの保存：まだ無いアーティスト（一括入力の新しい名前）と、一括入力で入った曲を登録して、その行を書き換える（新しく足すページは入れる）
    private function saveSongs(): void
    {
        $data = $this->form->getState();
        $songs = array_map(function ($item) {
            $item = (array) $item;
            unset($item['co_artists'], $item['artists']);
            $item['type'] = 'song';

            return $item;
        }, array_values((array) ($data['items'] ?? [])));
        $songs = array_values((array) (SlSetlistResource::registerBulkSongs([
            'fes' => 1, 'fes_setlist' => $songs, 'fes_encore' => [],
            '_bulk_fes_added_uuids' => (array) ($data['_added'] ?? []),
        ])['fes_setlist'] ?? []));
        // コーナー名と、行の頭の印は1曲目に
        $corner = filled($data['corner_label'] ?? null) ? trim((string) $data['corner_label']) : null;
        $songs = array_map(function ($item, $i) use ($corner) {
            $item['artist'] = filled($item['artist'] ?? null) ? (string) $item['artist'] : null;
            unset($item['corner_label'], $item['mixed_block_start']);
            if ($i === 0) {
                $item['mixed_block_start'] = true;
                if ($corner !== null) $item['corner_label'] = $corner;
            }

            return $item;
        }, $songs, array_keys($songs));

        $items = array_values((array) $this->record->{$this->field});
        if ($this->isNew()) {
            $group = substr($this->key, strlen('new-songs-'));
            $end = $this->field === 'fes_encore' && is_numeric($group) ? YukiFesUnits::groupEnd($items, (int) $group) : null;
            $at = $end !== null ? $end + 1 : count($items);
            $items = YukiFesUnits::replace($items, $at, $at - 1, $songs, $group === 'new' && $items !== []);
        } else {
            $unit = YukiFesUnits::find($items, $this->key);
            abort_unless($unit !== null, 404);
            $items = YukiFesUnits::replace($items, $unit['from'], $unit['to'], $songs);
        }
        $this->record->{$this->field} = $items;
        $this->record->save();
        Notification::make()->title('保存しました')->success()->send();

        // 1曲目が変わると行のキーも変わるので、開き直す（曲が無くなったら一覧へ）
        $key = isset($songs[0]['_uuid']) ? 'songs-' . $songs[0]['_uuid'] : null;
        if ($key !== $this->key) {
            $this->redirect($key ? SlSetlistResource::getUrl('performer', ['record' => $this->record, 'field' => $this->field, 'key' => $key])
                : SlSetlistResource::getUrl('edit', ['record' => $this->record]));

            return;
        }
        $this->data['_added'] = [];
        $this->data['items'] = \App\Support\RepeaterKeys::byUuid((array) $this->runItems());
    }
}
