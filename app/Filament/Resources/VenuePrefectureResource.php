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
    protected static ?string $model = VenuePrefecture::class;

    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationGroup = 'General';

    protected static ?int $navigationSort = 13;

    protected static ?string $navigationLabel = '会場';

    protected static ?string $modelLabel = '会場';

    public static function canAccess(): bool
    {
        return !AdminData::isMember();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('venue')->label('会場')->searchable()->sortable()->wrap(),
                // 直すのは「編集」のポップアップで（一覧では変えない）
                Tables\Columns\TextColumn::make('prefecture')
                    ->label('都道府県')
                    ->formatStateUsing(fn ($state) => VenuePrefecture::NAMES[$state] ?? $state)
                    ->placeholder('未設定'),
                Tables\Columns\TextColumn::make('country')
                    ->label('国')
                    ->placeholder('—'),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('assigned')
                    ->label('都道府県')
                    ->placeholder('すべて')
                    ->trueLabel('設定済み')
                    ->falseLabel('未設定')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('prefecture'),
                        false: fn ($query) => $query->whereNull('prefecture'),
                    ),
                Tables\Filters\SelectFilter::make('prefecture')->label('都道府県で絞り込む')->options(VenuePrefecture::NAMES),
            ])
            // 都道府県ごとに分ける（北海道から沖縄、海外、未設定の順）
            ->groups([
                Tables\Grouping\Group::make('prefecture')
                    ->label('都道府県')
                    ->getTitleFromRecordUsing(fn (VenuePrefecture $record) => VenuePrefecture::NAMES[$record->prefecture] ?? '未設定')
                    ->titlePrefixedWithLabel(false)
                    ->collapsible(),
            ])
            ->defaultGroup('prefecture')
            // サイトで表示（押したときにだけ、その会場の公演があるページを探す）
            ->actions([
                // ポップアップで会場名・都道府県・国を直す。会場名を変えたら、その名前で書いてある公演も書き換える
                Tables\Actions\EditAction::make()
                    ->modalHeading('会場を編集')
                    ->form([
                        Forms\Components\TextInput::make('venue')
                            ->label('会場名')
                            ->required()
                            ->maxLength(255)
                            ->helperText(fn (VenuePrefecture $record) => 'この会場名の公演（' . VenueUnifier::renameCount($record->venue) . '件）も新しい名前に書き換えます'),
                        Forms\Components\Select::make('prefecture')
                            ->label('都道府県')
                            ->options(VenuePrefecture::NAMES)
                            ->placeholder('未設定')
                            ->live(),
                        Forms\Components\TextInput::make('country')
                            ->label('国')
                            ->maxLength(255)
                            ->visible(fn (Forms\Get $get) => $get('prefecture') === VenuePrefecture::OVERSEAS),
                    ])
                    ->using(fn (VenuePrefecture $record, array $data) => static::saveEdit($record, $data)),
                Tables\Actions\Action::make('viewPage')
                    ->label('サイトで表示')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->modalHeading(fn (VenuePrefecture $record) => $record->venue)
                    ->modalContent(fn (VenuePrefecture $record) => view('filament.venue-prefectures.site-links', ['links' => static::siteLinks($record->venue)]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('閉じる'),
            ])
            // 登録した順の新しい順
            ->defaultSort('id', 'desc')
            // 都道府県の見出しがページで切れないよう、最初は全部出す（100件ほど）
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption('all');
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
                Notification::make()->title("「{$new}」に変更しました（{$changed}件 書き換えました）")->success()->send();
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
