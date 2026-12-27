<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VenueAliasResource\Pages;
use App\Models\VenueAlias;
use App\Support\AdminData;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

// 会場の別名（改称する前の名前・書き方の違い => 今の会場名）。画面は1つの会場に別名をいくつも（一覧は1行に1会場、押すと編集画面）。Database の会場のページ・会場検索・stats の Top Venues で同じ会場として数える。
// 建て替えた会場は別の会場なので入れない。公式の管理者だけ
class VenueAliasResource extends Resource
{
    protected static ?string $model = VenueAlias::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'General';

    protected static ?int $navigationSort = 14;

    protected static ?string $navigationLabel = '会場の別名';

    // メニューに類似会場名と未使用の件数の合計（ダッシュボードと同じ赤いバッジ）
    public static function getNavigationBadge(): ?string
    {
        $count = \App\Filament\Widgets\DataNotices::venuePairCount(\App\Filament\Widgets\DataNotices::member())
            + count(\App\Support\VenueUnifier::unusedAliasIds());

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    protected static ?string $modelLabel = '会場の別名';

    public static function canAccess(): bool
    {
        return !AdminData::isMember();
    }

    // 1行に1つの会場。会場名と、その別名（いくつでも）
    public static function form(Form $form): Form
    {
        // 新しく作る画面（編集画面は EditVenueAlias で会場名と内訳の表）
        return $form->schema(static::groupFields());
    }

    // 内訳の表の「公演」の欄：Database などの場所 ＞ アーティスト名 ＞ 日付　ツアー名
    public static function breakdownHtml(array $byWhere): string
    {
        if (!$byWhere) {
            return '<span style="opacity:.5">未使用</span>';
        }

        return collect($byWhere)->map(fn ($byArtist, $where) => '<div>' . e($where) . '</div>'
            // アーティスト名が空（フェス・イベント）は見出しを出さない
            . collect($byArtist)->map(fn ($list, $artist) => ($artist === '' ? '' : '<div style="margin-left:1rem;opacity:.85">' . e($artist) . '</div>')
                // 行は文字か ['text', 'url']。url があればその公演の編集画面へ
                . collect($list)->map(function ($r) use ($artist) {
                    $text = e(is_array($r) ? $r['text'] : $r);
                    $url = is_array($r) ? ($r['url'] ?? null) : null;

                    return '<div style="margin-left:' . ($artist === '' ? '1rem' : '2rem') . ';opacity:.7">'
                        . ($url ? '<a href="' . e($url) . '" style="color:inherit;text-decoration:none" onclick="event.stopPropagation()">' . $text . '</a>' : $text) . '</div>';
                })->implode(''))->implode(''))->implode('');
    }

    // 会場名・別名の欄。$oldVenue：直す前の会場名（新しく作るときは null）
    public static function groupFields(?\Closure $oldVenue = null): array
    {
        $oldVenue ??= fn () => null;

        return [
            Forms\Components\TextInput::make('venue')
                ->label('会場名')
                ->required()
                ->maxLength(255),
            Forms\Components\TagsInput::make('aliases')
                ->label('別名')
                ->placeholder('別名を追加')
                ->required()
                ->splitKeys(['Tab'])
                ->rules([fn (Forms\Get $get) => function (string $attribute, $value, \Closure $fail) use ($get, $oldVenue) {
                    foreach (VenueAlias::conflicts((string) $get('venue'), (array) $value, $oldVenue()) as $message) {
                        $fail($message);
                    }
                }]),
        ];
    }

    private static function siteLinks(VenueAlias $record): array
    {
        return \App\Support\VenueUnifier::siteLinks(array_values(array_unique([$record->venue, ...VenueAlias::where('venue', $record->venue)->orderBy('alias')->pluck('alias')->all()])));
    }

    public static function table(Table $table): Table
    {
        return $table
            // 会場名ごとに1行（別名は改行でつないで1つの欄に）
            ->query(VenueAlias::query()
                ->selectRaw("min(id) as id, venue, string_agg(alias, E'\\n' order by alias) as alias_list, count(*) as alias_count")
                ->groupBy('venue'))
            ->columns([
                Tables\Columns\TextColumn::make('venue')->label('会場名')->sortable()->wrap()
                    ->searchable(query: fn ($query, string $search) => $query->whereIn('venue', VenueAlias::where('venue', 'ilike', "%{$search}%")->orWhere('alias', 'ilike', "%{$search}%")->select('venue'))),
                Tables\Columns\TextColumn::make('alias_list')->label('別名')
                    ->formatStateUsing(fn ($state) => collect(explode("\n", (string) $state))->map(fn ($a) => e($a))->implode('<br>'))
                    ->html()->wrap(),
            ])
            // 行を押すとその会場の編集画面
            ->recordUrl(fn (VenueAlias $record) => static::getUrl('edit', ['record' => $record->id]))
            ->actions([
                // サイトで表示：会場名と別名で会場のページを開く（リンク先が無い会場は出さない）
                Tables\Actions\Action::make('viewPage')->label('サイトで表示')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (VenueAlias $record) => collect(static::siteLinks($record))->first())
                    ->openUrlInNewTab()
                    ->visible(fn (VenueAlias $record) => static::siteLinks($record) !== []),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription(fn (VenueAlias $record) => '「' . $record->venue . '」の別名をすべて削除します')
                    ->using(fn (VenueAlias $record) => VenueAlias::where('venue', $record->venue)->delete()),
            ])
            // 選んだ行を1つの会場にまとめる（まとめ先の会場名を選ぶ。ほかの行の会場名と別名は、まとめ先の別名になる）
            ->bulkActions([
                Tables\Actions\BulkAction::make('merge')
                    ->label('統合')
                    ->icon('heroicon-o-arrows-pointing-in')
                    ->modalHeading('選択した会場を統合')
                    ->modalSubmitActionLabel('統合')
                    ->form(fn (\Illuminate\Support\Collection $records) => [
                        Forms\Components\Radio::make('target')
                            ->label('統合先の会場名')
                            ->options($records->pluck('venue', 'venue')->all())
                            ->required(),
                    ])
                    ->action(function (\Illuminate\Support\Collection $records, array $data, $livewire) {
                        $others = $records->pluck('venue')->reject(fn ($v) => $v === $data['target'])->values()->all();
                        if (!$others) {
                            return;
                        }
                        VenueAlias::saveGroup($data['target'], array_merge(VenueAlias::where('venue', $data['target'])->pluck('alias')->all(), $others));
                        \Filament\Notifications\Notification::make()->title('「' . $data['target'] . '」に統合しました')->success()->send();
                        // 統合先の編集画面へ
                        $record = VenueAlias::where('venue', $data['target'])->orderBy('id')->first();
                        $livewire->redirect(static::getUrl('edit', ['record' => $record->id]));
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->defaultSort('venue')
            ->paginated([25, 50, 100, 'all']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVenueAliases::route('/'),
            'create' => Pages\CreateVenueAlias::route('/create'),
            'edit' => Pages\EditVenueAlias::route('/{record}/edit'),
            'notices' => Pages\VenueNotices::route('/notices'),
            'notice' => Pages\VenueNotice::route('/notices/{pair}'),
            'unused' => Pages\VenueUnused::route('/unused'),
            'unified' => Pages\VenueUnified::route('/unified'),
        ];
    }
}
