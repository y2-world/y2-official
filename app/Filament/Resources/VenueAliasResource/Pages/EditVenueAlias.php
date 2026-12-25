<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use App\Models\VenueAlias;
use App\Support\VenueUnifier;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

// 1つの会場の編集画面。record はその会場の行のどれか。
// 会場名の下に内訳（別名ごとの表）。行を選んで「統合」：その書き方を、データ（Yuki's Setlists の公演・
// Database のツアーとスケジュール・参加記録）の方で会場名にそろえ、その別名は消す。選ばなかった別名（旧名など）は残る
class EditVenueAlias extends EditRecord implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = VenueAliasResource::class;

    protected static string $view = 'filament.venue-aliases.edit';

    private ?array $detailsCache = null;

    public function getTitle(): string
    {
        return $this->getRecord()->venue;
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('venue')
                ->label('会場名')
                ->required()
                ->maxLength(255)
                ->rules([fn () => function (string $attribute, $value, \Closure $fail) {
                    foreach (VenueAlias::conflicts((string) $value, $this->aliasesAfterRename((string) $value), $this->getRecord()->venue) as $message) {
                        $fail($message);
                    }
                }]),
        ])->columns(1);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ['venue' => $this->getRecord()->venue];
    }

    private function aliasNames(): array
    {
        return VenueAlias::where('venue', $this->getRecord()->venue)->orderBy('alias')->pluck('alias')->all();
    }

    // 会場名を別名の表記に変えたときは入れ替える（新しい会場名は別名から外し、前の会場名を別名にする）
    private function aliasesAfterRename(string $newVenue): array
    {
        $newVenue = trim($newVenue);
        $old = $this->getRecord()->venue;
        $aliases = array_diff($this->aliasNames(), [$newVenue]);
        if ($newVenue !== $old) {
            $aliases[] = $old;
        }

        return array_values(array_unique($aliases));
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        VenueAlias::saveGroup($data['venue'], $this->aliasesAfterRename($data['venue']), $record->venue);

        return VenueAlias::where('venue', trim($data['venue']))->orderBy('id')->first() ?? $record;
    }

    protected function getRedirectUrl(): ?string
    {
        return VenueAliasResource::getUrl('index');
    }

    private function details(): array
    {
        // 会場名そのものの内訳も
        return $this->detailsCache ??= VenueUnifier::details(array_values(array_unique([$this->getRecord()->venue, ...$this->aliasNames()])));
    }

    public function table(Table $table): Table
    {
        return $table
            // 1行目は会場名そのもの（id 0）、その下に別名。行を1つチェックすると、その表記が会場名の欄に入る
            ->query(fn () => VenueAlias::query()->fromSub(
                \Illuminate\Support\Facades\DB::query()->fromRaw('(select 0 as id, ?::text as alias, ?::text as venue union all select id, alias, venue from venue_aliases where venue = ?) as t', [$this->getRecord()->venue, $this->getRecord()->venue, $this->getRecord()->venue])->select('id', 'alias', 'venue'),
                'venue_aliases'
            ))
            ->heading('内訳')
            ->columns([
                Tables\Columns\TextColumn::make('alias')->label('表記')
                    ->description(fn (VenueAlias $record) => (int) $record->id === 0 ? '会場名' : null)
                    ->weight('bold')->wrap()->verticalAlignment(\Filament\Support\Enums\VerticalAlignment::Start),
                // Database などの場所 ＞ アーティスト名 ＞ 日付　ツアー名
                Tables\Columns\TextColumn::make('breakdown')
                    ->label('公演')
                    ->html()
                    ->wrap()
                    ->state(function (VenueAlias $record) {
                        return VenueAliasResource::breakdownHtml($this->details()[$record->alias] ?? []);
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('unify')
                    ->label('統合')
                    ->icon('heroicon-o-arrows-pointing-in')
                    ->requiresConfirmation()
                    ->modalHeading('統合')
                    // 会場名の欄の表記に、ほかの表記をすべてそろえる
                    ->modalDescription(function () {
                        $target = trim((string) ($this->data['venue'] ?? ''));
                        $others = array_values(array_diff($this->allNames(), [$target]));

                        return $target === '' ? '会場名を入れてください'
                            : new \Illuminate\Support\HtmlString(e('「' . implode('」「', $others) . '」を「' . $target . '」に統合します。') . '<br>よろしいですか？');
                    })
                    ->modalSubmitActionLabel('統合')
                    ->action(fn () => $this->unify()),
            ])
            ->defaultSort(fn ($query) => $query->orderByRaw('(id = 0) desc')->orderBy('alias'))
            ->paginated(false);
    }

    // 会場名と別名（表の行の名前すべて）
    private function allNames(): array
    {
        return array_values(array_unique([$this->getRecord()->venue, ...$this->aliasNames()]));
    }

    // 表の行の番号（会場名は 0、別名はその id）と表記
    public function namesByKey(): array
    {
        return ['0' => $this->getRecord()->venue] + VenueAlias::where('venue', $this->getRecord()->venue)->pluck('alias', 'id')->mapWithKeys(fn ($a, $id) => [(string) $id => $a])->all();
    }

    // 会場名の欄の表記に、ほかの表記（会場名・別名）の公演をすべて書き換え、会場名をその表記にする。書き換えた別名は消す
    private function unify(): void
    {
        $venue = $this->getRecord()->venue;
        // 会場名の欄の入力のチェック（別名とぶつかる等）は保存のときだけ。統合は打った表記をそのまま使う
        $target = trim((string) ($this->data['venue'] ?? ''));
        if ($target === '') {
            Notification::make()->title('会場名を入れてください')->danger()->send();

            return;
        }
        $names = array_values(array_diff($this->allNames(), [$target]));
        $changed = VenueUnifier::rewrite($names, $target);
        \App\Models\VenueUnifyLog::record($target, $names, $changed);
        $aliases = $this->aliasNames();
        VenueAlias::where('venue', $venue)->delete();
        // 書き換えなかった別名（会場名の欄に打った新しい表記以外は無いはず）が残れば、会場名をそろえて残す
        $left = array_values(array_diff($aliases, $names, [$target]));
        if ($left) {
            VenueAlias::saveGroup($target, $left, $venue);
        }
        Notification::make()->title("「{$target}」に統合しました（{$changed}件 書き換えました）")->success()->send();
        // 別名が残れば、その会場の画面。残らなければ一覧へ
        $record = VenueAlias::where('venue', $target)->orderBy('id')->first();
        if (!$record) {
            $this->redirect(VenueAliasResource::getUrl('index'));

            return;
        }
        $this->redirect(VenueAliasResource::getUrl('edit', ['record' => $record->id]));
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->modalDescription(fn () => '「' . $this->getRecord()->venue . '」の別名をすべて消します')
                ->using(fn () => VenueAlias::where('venue', $this->getRecord()->venue)->delete()),
        ];
    }
}
