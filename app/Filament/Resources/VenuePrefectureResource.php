<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VenuePrefectureResource\Pages;
use App\Models\VenueAlias;
use App\Models\VenuePrefecture;
use App\Support\AdminData;
use App\Support\VenueUnifier;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

// 会場の都道府県（Statistics の Map で、行った会場の都道府県を染める）。公式の管理者だけ
class VenuePrefectureResource extends Resource
{
    protected static ?string $slug = 'venues';

    protected static ?string $model = VenuePrefecture::class;

    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationGroup = 'General';

    protected static ?int $navigationSort = 13;

    protected static ?string $navigationLabel = '会場';

    // メニューにバッジの付いたタブ（都道府県未設定・未使用）の件数の合計（ダッシュボードと同じ赤いバッジ）
    public static function getNavigationBadge(): ?string
    {
        $count = VenuePrefecture::unassigned()->count() + VenuePrefecture::unused()->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    protected static ?string $modelLabel = '会場';

    public static function canAccess(): bool
    {
        return !AdminData::isMember();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // 同じ会場（別名の組）は1つの行に、書き方を縦に並べる（未使用のタブは書き方ごと）。別名で検索してもその会場の行が出る
                Tables\Columns\ViewColumn::make('venue')->label('会場')
                    ->view('filament.venue-prefectures.names')
                    ->searchable(query: fn ($query, string $search) => $query->whereIn('venue', static::searchMatches($search)))
                    ->sortable(),
                // 未使用のタブだけ：統合済みの記録から、その表記を変更した先の会場名
                Tables\Columns\TextColumn::make('unified_to')->label('変更後の会場名')
                    ->state(fn (VenuePrefecture $record) => \App\Models\VenueUnifyLog::targets()[$record->venue] ?? null)
                    ->placeholder('—')->wrap()
                    ->visible(fn ($livewire) => ($livewire->activeTab ?? null) === 'unused'),
                // 直すのは「編集」のポップアップで（一覧では変えない）
                // 空でも別名の組に都道府県があれば、それを薄く出す（地図はそれを使う）
                Tables\Columns\TextColumn::make('prefecture')
                    ->label('都道府県')
                    ->state(fn (VenuePrefecture $record) => static::effective($record)['prefecture'])
                    ->formatStateUsing(fn ($state) => VenuePrefecture::NAMES[$state] ?? $state)
                    ->color(fn (VenuePrefecture $record) => $record->prefecture ? null : 'gray')
                    ->tooltip(fn (VenuePrefecture $record) => !$record->prefecture && isset(VenuePrefecture::inherited()[$record->venue]) ? '別名の組の都道府県' : null)
                    ->placeholder('未設定'),
                Tables\Columns\TextColumn::make('country')
                    ->label('国')
                    ->state(fn (VenuePrefecture $record) => static::effective($record)['country'])
                    ->color(fn (VenuePrefecture $record) => $record->prefecture ? null : 'gray')
                    ->placeholder('—'),
                Tables\Columns\ViewColumn::make('site')->label('')->view('filament.venue-prefectures.site'),
                Tables\Columns\ViewColumn::make('edit')->label('')->view('filament.venue-prefectures.edit'),
            ])
            // 1会場1行（未使用のタブは書き方ごと）
            ->modifyQueryUsing(fn ($query, $livewire) => ($livewire->activeTab ?? null) === 'unused' ? $query : $query->mains())
            ->recordClasses('venue-row')
            // 行を押しても何も開かない（編集は書き方ごとのボタンで。行全体がボタンになるとボタンの位置がずれる）
            ->recordAction(null)
            ->recordUrl(null)
            ->filters([
                Tables\Filters\TernaryFilter::make('assigned')
                    ->label('都道府県')
                    ->placeholder('すべて')
                    ->trueLabel('設定済み')
                    ->falseLabel('未設定')
                    ->queries(
                        true: fn ($query) => $query->where(fn ($q) => $q->whereNotNull('prefecture')->orWhereIn('venue', array_keys(VenuePrefecture::inherited()))),
                        false: fn ($query) => $query->withoutPrefecture(),
                    ),
                Tables\Filters\SelectFilter::make('prefecture')->label('都道府県で絞り込む')->options(VenuePrefecture::NAMES),
            ])
            // 都道府県ごとに分ける（北海道から沖縄、海外、未設定の順）
            ->groups([
                Tables\Grouping\Group::make('prefecture')
                    ->label('都道府県')
                    ->getKeyFromRecordUsing(fn (VenuePrefecture $record) => (string) static::effective($record)['prefecture'])
                    ->getTitleFromRecordUsing(fn (VenuePrefecture $record) => VenuePrefecture::NAMES[static::effective($record)['prefecture']] ?? '未設定')
                    // 別名の組の都道府県の書き方も、その都道府県の見出しに並べる
                    ->orderQueryUsing(fn ($query, string $direction) => $query->orderByRaw(static::effectiveSql() . ' ' . ($direction === 'desc' ? 'desc' : 'asc') . ' nulls last', array_merge(...array_map(fn ($v, $r) => [$v, $r['prefecture']], array_keys(VenuePrefecture::inherited()), VenuePrefecture::inherited()))))
                    ->titlePrefixedWithLabel(false)
                    ->collapsible(),
            ])
            ->defaultGroup('prefecture')
            // 「すべて」「未使用」のタブは都道府県で分けないので、グループ化の欄も出さない
            ->groupingSettingsHidden(fn ($livewire) => in_array($livewire->activeTab ?? null, ['all', 'unused'], true))
            // 「サイトで表示」（2つ以上のとき選ぶ画面）と「編集」のポップアップ。ボタンは表の欄の中（site・edit）に出すので、ここのボタンは隠す
            ->actions([
                Tables\Actions\Action::make('viewPage')
                    ->label('サイトで表示')
                    ->extraAttributes(['style' => 'display:none'])
                    ->modalHeading(fn (VenuePrefecture $record) => $record->venue)
                    ->modalContent(fn (VenuePrefecture $record) => view('filament.venue-prefectures.site-links', ['links' => static::siteLinks($record->venue)]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('閉じる'),
                // ポップアップで会場名・都道府県・国を直す。会場名を変えたら、その名前で書いてある公演も書き換える
                Tables\Actions\EditAction::make()
                    ->extraAttributes(['style' => 'display:none'])
                    ->modalHeading('会場を編集')
                    ->form([
                        Forms\Components\TextInput::make('venue')
                            ->label('会場名')
                            ->required()
                            ->maxLength(255)
                            ->helperText(fn (VenuePrefecture $record) => 'この会場名の公演（' . VenueUnifier::renameCount($record->venue) . '件）も新しい会場名に変更します'),
                        Forms\Components\Select::make('prefecture')
                            ->label('都道府県')
                            ->options(VenuePrefecture::NAMES)
                            ->placeholder('未設定')
                            ->live(),
                        Forms\Components\TextInput::make('country')
                            ->label('国')
                            ->maxLength(255)
                            ->visible(fn (Forms\Get $get) => $get('prefecture') === VenuePrefecture::OVERSEAS),
                        // どの公演で使っているか（会場の別名の内訳と同じ形。間違った書き方を探して直せるように）
                        Forms\Components\Placeholder::make('usage')
                            ->label('この会場名の公演')
                            ->content(fn (VenuePrefecture $record) => new \Illuminate\Support\HtmlString(VenueAliasResource::breakdownHtml(VenueUnifier::details([$record->venue])[$record->venue] ?? []))),
                    ])
                    ->using(fn (VenuePrefecture $record, array $data) => static::saveEdit($record, $data)),
                // 「削除」：どの公演でも使っていない書き方の行だけ消せる（公演で使っている名前は、消しても一覧を開くとまた出てくるので消さない）
                Tables\Actions\DeleteAction::make()
                    ->extraAttributes(['style' => 'display:none'])
                    ->modalHeading(fn (VenuePrefecture $record) => '「' . $record->venue . '」を削除')
                    ->modalSubmitAction(fn ($action, VenuePrefecture $record) => static::isUnused($record) ? $action : false)
                    ->modalCancelActionLabel(fn (VenuePrefecture $record) => static::isUnused($record) ? 'キャンセル' : '閉じる')
                    ->modalDescription(fn (VenuePrefecture $record) => !static::isUnused($record)
                        ? 'この会場名は公演で使用中のため削除できません。名前の修正は「編集」から行ってください'
                        : ($record->prefecture
                        ? '都道府県（' . (VenuePrefecture::NAMES[$record->prefecture] ?? $record->prefecture) . '）も削除されます。よろしいですか？'
                        : 'よろしいですか？'))
                    ->using(function (VenuePrefecture $record) {
                        if (!static::isUnused($record)) {
                            Notification::make()->title('公演で使用中のため削除できません')->danger()->send();

                            return false;
                        }

                        return $record->delete();
                    }),
            ])
            // 未使用のタブだけ、選んだ行をまとめて削除（公演で使われている名前は消さない）
            ->bulkActions([
                // 選んだ会場を1つの会場に統合する：会場名を選び、ほかの会場名をその別名として保存（類似会場名の「統合」と同じ）。未使用のタブでは出さない
                Tables\Actions\BulkAction::make('merge')
                    ->label('統合')
                    ->icon('heroicon-o-arrows-pointing-in')
                    ->visible(fn ($livewire) => ($livewire->activeTab ?? null) !== 'unused')
                    ->modalHeading('統合')
                    ->modalDescription(fn (\Illuminate\Support\Collection $records) => '「' . $records->pluck('venue')->unique()->implode('」「') . '」を1つの会場に統合します。')
                    ->form(fn (\Illuminate\Support\Collection $records) => [
                        // 開いたときは選んだ会場名、入力するとすでにある会場名からも候補を出す
                        Forms\Components\Select::make('venue')
                            ->label('会場名')
                            ->options($records->pluck('venue')->unique()->mapWithKeys(fn ($n) => [$n => $n])->all())
                            ->searchable()->native(false)
                            ->searchPrompt('入力して既存の会場名を検索')
                            ->getSearchResultsUsing(function (string $search) use ($records) {
                                $search = trim($search);
                                $own = $records->pluck('venue')->unique()->filter(fn ($n) => mb_stripos($n, $search) !== false);
                                $existing = VenuePrefecture::mains()->where('venue', 'ilike', '%' . addcslashes($search, '%_\\') . '%')
                                    ->orderBy('venue')->limit(50)->pluck('venue');

                                return $own->merge($existing)->unique()->mapWithKeys(fn ($n) => [$n => $n])->all();
                            })
                            ->getOptionLabelUsing(fn ($value) => $value)
                            ->required(),
                    ])
                    ->modalSubmitActionLabel('統合')
                    ->action(function (\Illuminate\Support\Collection $records, array $data, $livewire) {
                        $target = trim($data['venue']);
                        $names = $records->pluck('venue')->unique()->reject(fn ($n) => $n === $target)->values()->all();
                        if (!$names) {
                            Notification::make()->title('会場名と異なる会場を選択してください')->danger()->send();

                            return;
                        }
                        if ($errors = VenueAlias::conflicts($target, $names)) {
                            Notification::make()->title('統合できません')->body(implode("\n", $errors))->danger()->send();

                            return;
                        }
                        VenueAlias::saveGroup($target, [...VenueAlias::where('venue', $target)->pluck('alias')->all(), ...$names]);
                        Notification::make()->title("「{$target}」に統合しました")->success()->send();
                        // 統合した会場の画面（会場の別名の編集画面）へ
                        $record = VenueAlias::where('venue', $target)->orderBy('id')->first();
                        if ($record) {
                            $livewire->redirect(VenueAliasResource::getUrl('edit', ['record' => $record->id]));
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\BulkAction::make('deleteUnused')
                    ->label('削除')
                    ->icon('heroicon-m-trash')
                    ->color('danger')
                    ->visible(fn ($livewire) => ($livewire->activeTab ?? null) === 'unused')
                    ->requiresConfirmation()
                    ->modalHeading('選択した会場を削除')
                    ->modalDescription(function (\Illuminate\Support\Collection $records) {
                        $withPrefecture = $records->filter(fn (VenuePrefecture $r) => $r->prefecture)->count();

                        return $records->count() . '件を削除します。' . ($withPrefecture ? "（都道府県が設定されている{$withPrefecture}件は、都道府県も削除されます）" : '') . 'よろしいですか？';
                    })
                    ->modalSubmitActionLabel('削除')
                    ->action(function (\Illuminate\Support\Collection $records) {
                        $ids = VenuePrefecture::whereIn('id', $records->pluck('id'))->unused()->pluck('id');
                        VenuePrefecture::whereIn('id', $ids)->delete();
                        $skipped = $records->count() - $ids->count();
                        Notification::make()->title($ids->count() . '件を削除しました' . ($skipped ? "（公演で使用中の{$skipped}件は削除していません）" : ''))->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            // 登録した順の新しい順。未使用のタブは未使用になった（会場名を変更した）新しい順、変更の記録が無いものはその後に登録の新しい順
            ->defaultSort(fn ($query, $livewire) => ($livewire->activeTab ?? null) === 'unused'
                ? $query->orderByRaw('(select max(l.id) from venue_unify_logs l where jsonb_exists(l.names::jsonb, venue_prefectures.venue)) desc nulls last')->orderBy('id', 'desc')
                : $query->orderBy('id', 'desc'))
            // ページ分け。「すべて」は行ごとにサイトで表示のリンクを調べるので時間切れになる（約1300行）ため出さない
            ->paginated([25, 50, 100]);
    }

    // 未使用のタブの「編集」：変更後の会場名の行の id（その行の「編集」のポップアップをこの画面で開く）。変更の記録が無い・変更後の会場名の行が無いときは null
    public static function unifiedEditId(string $venue): ?int
    {
        $target = \App\Models\VenueUnifyLog::targets()[$venue] ?? null;

        return $target === null ? null : VenuePrefecture::where('venue', $target)->value('id');
    }

    private static function isUnused(VenuePrefecture $record): bool
    {
        return VenuePrefecture::whereKey($record->id)->unused()->exists();
    }

    // その行に並べる書き方：[['id', 'venue'], …]。未使用のタブは書き方ごとの行なのでその1つ
    public static function members(VenuePrefecture $record, $livewire): array
    {
        static $ids = null;
        $ids ??= VenuePrefecture::pluck('id', 'venue')->all();
        $names = ($livewire->activeTab ?? null) === 'unused' ? [$record->venue] : (VenuePrefecture::groups()[$record->venue] ?? [$record->venue]);

        return array_map(fn ($name) => ['id' => $ids[$name] ?? $record->id, 'venue' => $name], $names);
    }

    // 行のサイトで表示のリンク（同じ会場で共通）。未使用のタブの行には出さない
    public static function siteLinksFor(VenuePrefecture $record, $livewire): array
    {
        // 未使用のタブの行は、どの公演にも使われていない名前なので出さない（別名の組の会場名で、別名だけが使われているときも）
        if (($livewire->activeTab ?? null) === 'unused') {
            return [];
        }

        return static::siteLinks($record->venue);
    }

    // 検索：名前が当たった書き方の会場の行（未使用のタブでは書き方そのものも）
    private static function searchMatches(string $search): array
    {
        $hits = VenuePrefecture::where('venue', 'ilike', '%' . $search . '%')->pluck('venue');
        $mains = [];
        foreach (VenuePrefecture::groups() as $main => $names) {
            if ($hits->intersect($names)->isNotEmpty()) {
                $mains[] = $main;
            }
        }

        return array_values(array_unique(array_merge($mains, $hits->all())));
    }

    // その書き方の都道府県・国（空なら別名の組のもの）
    private static function effective(VenuePrefecture $record): array
    {
        return $record->prefecture
            ? ['prefecture' => $record->prefecture, 'country' => $record->country]
            : (VenuePrefecture::inherited()[$record->venue] ?? ['prefecture' => null, 'country' => $record->country]);
    }

    // 並べ替え用：空なら別名の組の都道府県（バインドは [書き方, 都道府県, …]）
    private static function effectiveSql(): string
    {
        $n = count(VenuePrefecture::inherited());

        return $n ? 'coalesce(prefecture, case venue ' . str_repeat('when ? then ? ', $n) . 'end)' : 'prefecture';
    }

    private static function saveEdit(VenuePrefecture $record, array $data): VenuePrefecture
    {
        $old = $record->venue;
        $new = trim((string) $data['venue']);
        $values = [
            'prefecture' => $data['prefecture'] ?: null,
            'country' => ($data['prefecture'] ?? null) === VenuePrefecture::OVERSEAS ? ($data['country'] ?? $record->country) : $record->country,
        ];

        return DB::transaction(function () use ($record, $old, $new, $values) {
            if ($new !== '' && $new !== $old) {
                $changed = VenueUnifier::rename($old, $new);
                \App\Models\VenueUnifyLog::record($new, [$old], $changed);
                // 未使用になった前の会場名は別名の組から外す
                VenueAlias::detachUnused([$old], $new);
                Notification::make()->title("「{$new}」に変更しました（{$changed}件 更新しました）")->success()->send();
                // 新しい名前がもう一覧にあれば、その行にまとめる
                if ($existing = VenuePrefecture::where('venue', $new)->first()) {
                    $existing->update($values);
                    $record->delete();

                    return $existing;
                }
                $values['venue'] = $new;
            }
            $record->update($values);

            return $record;
        });
    }

    // 会場のページ（別名もまとめて探す）
    private static function siteLinks(string $venue): array
    {
        $current = VenueAlias::resolve($venue);

        return VenueUnifier::siteLinks(array_values(array_unique([$venue, $current, ...(VenueAlias::aliasesByVenue()[$current] ?? [])])));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVenuePrefectures::route('/'),
        ];
    }
}
