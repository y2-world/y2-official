<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use App\Filament\Widgets\DataNotices;
use App\Models\MyPageNoticeRead;
use App\Models\VenueAlias;
use Filament\Resources\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

// 会場の別名の「類似会場名」タブ：ダッシュボードの通知の会場名と同じ組の表（アーティストで分けない）。行を押すとその組の画面
class VenueNotices extends Page implements HasTable
{
    use InteractsWithTable;

    // 検索語を URL に持つ（タブを変えても検索を残す）
    #[\Livewire\Attributes\Url]
    public $tableSearch = '';

    protected static string $resource = VenueAliasResource::class;

    protected static string $view = 'filament.venue-aliases.notices';

    protected static ?string $title = '会場の別名';

    public function getBreadcrumb(): ?string
    {
        return '類似会場名';
    }

    // 一覧の上のタブ（ほかの一覧と同じくまん中に出すため、見出しではなく AdminPanelProvider の差し込みで出す）
    public const VENUE_TAB = 'notices';

    public function entries(): array
    {
        // アーティストで分けない（2組のアーティストに出る組も1行）
        return collect(DataNotices::entriesFor(DataNotices::member()))->where('type', 'venuepair')->unique('key')->sortBy('a', SORT_NATURAL)->values()->all();
    }

    // 選んだ組の名前（重複なし）
    private static function mergeNames(\Illuminate\Support\Collection $records): \Illuminate\Support\Collection
    {
        return $records->flatMap(fn ($r) => [$r->a, $r->b])->unique()->values();
    }

    public function table(Table $table): Table
    {
        // 通知の組を表の行にする（id は並び順）
        $entries = $this->entries();
        $values = [];
        $bindings = [];
        foreach ($entries as $i => $e) {
            $values[] = '(?::int, ?::text, ?::text, ?::text, ?::text, ?::text, ?::text, ?::text)';
            array_push($bindings, $i + 1, \App\Support\VenueMismatch::pairId($e['a'], $e['b']), $e['key'], '', $e['a'], $e['b'],
                $e['reason'] === 'schedule' ? 'スケジュールと会場名が違います' : '同じ会場かもしれない名前があります', (string) ($e['note'] ?? ''));
        }
        $sub = $values
            ? DB::query()->fromRaw('(values ' . implode(', ', $values) . ') as t(id, pair, key, artist, a, b, reason, note)', $bindings)
            : DB::query()->fromRaw('(select 0 as id, null::text as pair, null::text as key, null::text as artist, null::text as a, null::text as b, null::text as reason, null::text as note where false) as t');

        return $table
            // 表の呼び名（無いと英語のモデル名 venue alias が出る）
            ->modelLabel('類似会場名')->pluralModelLabel('類似会場名')
            ->query(fn () => VenueAlias::query()->fromSub($sub->select('*'), 'venue_aliases'))
            // 別名の一覧と同じ形：会場名（まだ決まっていないので空）と別名（2つの名前）
            ->columns([
                Tables\Columns\TextColumn::make('venue')->label('会場名')->state(fn () => '')->placeholder('未設定')->wrap(),
                Tables\Columns\TextColumn::make('alias_list')->label('別名')
                    ->state(fn ($record) => e($record->a) . '<br>' . e($record->b))
                    ->html()->wrap()
                    ->searchable(query: fn ($query, string $search) => $query->where(fn ($q) => $q->where('a', 'ilike', "%{$search}%")->orWhere('b', 'ilike', "%{$search}%"))),
            ])
            // 行を押すとその組の画面
            ->recordUrl(fn ($record) => VenueAliasResource::getUrl('notice', ['pair' => $record->pair]))
            ->actions([
                Tables\Actions\EditAction::make()
                    ->url(fn ($record) => VenueAliasResource::getUrl('notice', ['pair' => $record->pair])),
                // 削除：通知を消す（ダッシュボードの × と同じ。データはそのまま）
                Tables\Actions\DeleteAction::make()
                    ->modalHeading('類似会場名から除外')
                    ->modalDescription('この組を類似会場名から除外します（データは変更しません）')
                    ->using(function ($record) {
                        $user = DataNotices::member();
                        if ($user && preg_match('/^venuepair:[0-9a-f]{40}$/', (string) $record->key)) {
                            MyPageNoticeRead::mark($user->id, $record->key);
                        }

                        return true;
                    }),
            ])
            // 選んだ組の名前を1つの会場に統合する：会場名を選び、ほかの名前をその別名として保存（組の画面の「保存」と同じ）
            ->bulkActions([
                Tables\Actions\BulkAction::make('merge')
                    ->label('統合')
                    ->icon('heroicon-o-arrows-pointing-in')
                    ->modalHeading('統合')
                    ->modalDescription(fn (\Illuminate\Support\Collection $records) => '「' . static::mergeNames($records)->implode('」「') . '」を1つの会場に統合します。')
                    ->form(fn (\Illuminate\Support\Collection $records) => [
                        // 開いたときは選んだ組の名前、入力するとすでにある会場名からも候補を出す（組の画面の会場名の欄と同じ）
                        \Filament\Forms\Components\Select::make('venue')
                            ->label('会場名')
                            ->options(static::mergeNames($records)->mapWithKeys(fn ($n) => [$n => $n])->all())
                            ->searchable()->native(false)
                            ->searchPrompt('入力して既存の会場名を検索')
                            ->getSearchResultsUsing(function (string $search) use ($records) {
                                $search = trim($search);
                                $own = static::mergeNames($records)->filter(fn ($n) => mb_stripos($n, $search) !== false);
                                $existing = \App\Models\VenuePrefecture::mains()->where('venue', 'ilike', '%' . addcslashes($search, '%_\\') . '%')
                                    ->orderBy('venue')->limit(50)->pluck('venue');

                                return $own->merge($existing)->unique()->mapWithKeys(fn ($n) => [$n => $n])->all();
                            })
                            ->getOptionLabelUsing(fn ($value) => $value)
                            ->required(),
                    ])
                    ->modalSubmitActionLabel('統合')
                    ->action(function (\Illuminate\Support\Collection $records, array $data) {
                        $target = trim($data['venue']);
                        $names = static::mergeNames($records)->reject(fn ($n) => $n === $target)->values()->all();
                        if ($errors = VenueAlias::conflicts($target, $names)) {
                            \Filament\Notifications\Notification::make()->title('統合できません')->body(implode("\n", $errors))->danger()->send();

                            return;
                        }
                        VenueAlias::saveGroup($target, [...VenueAlias::where('venue', $target)->pluck('alias')->all(), ...$names]);
                        \Filament\Notifications\Notification::make()->title("「{$target}」に統合しました")->success()->send();
                        // 統合した会場の画面（別名タブの編集画面）へ
                        $record = VenueAlias::where('venue', $target)->orderBy('id')->first();
                        if ($record) {
                            $this->redirect(VenueAliasResource::getUrl('edit', ['record' => $record->id]));
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->defaultSort('id')
            ->emptyStateHeading('類似会場名はありません')
            ->paginated([25, 50, 100, 'all']);
    }
}
