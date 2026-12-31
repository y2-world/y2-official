<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DbConcertResource\Pages;
use App\Models\DbConcert;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use App\Support\AdminData;

class DbConcertResource extends Resource
{
    protected static ?string $model = DbConcert::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar';

    protected static ?string $navigationLabel = 'ツアー・ライブ情報';

    protected static ?string $modelLabel = 'ツアー・ライブ情報';

    protected static ?string $navigationGroup = 'Database';

    protected static ?int $navigationSort = 20;

    // 管理者は公式のツアー、マイページの人は自分のツアー（AdminData）
    public static function getModel(): string
    {
        return AdminData::model('concert');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('基本情報')
                    ->schema([
                        Forms\Components\Select::make('artist_id')
                            ->label('アーティスト')
                            ->default(fn () => request()->query('artist_id'))
                            ->options(fn() => AdminData::artistOptions())
                            // 選択肢（読み書きしてよいアーティスト）にあるものだけ
                            ->in(fn () => array_keys(AdminData::artistOptions()))
                            ->required()
                            ->native(false)
                            ->searchable()
                            // 作成画面：中のセットリストに伝える（CreateDbConcert::updated）
                            ->live(condition: fn ($livewire) => $livewire instanceof \App\Filament\Resources\DbConcertResource\Pages\CreateDbConcert)
                            ->columnSpanFull(),
                        // フェスのライブの編集画面（出演者がまだ1組）：アーティストの下に「出演者を追加」
                        Forms\Components\Actions::make([
                            Forms\Components\Actions\Action::make('addFesPerformer')
                                ->label('出演者を追加')
                                ->icon('heroicon-o-plus')
                                ->color('gray')
                                ->size('sm')
                                ->url(fn ($livewire) => $livewire->addFesPerformerUrl()),
                        ])
                            // フェスを選んでいるときだけ（タイプ・フェスの欄は保存前の選択に合わせる）
                            ->visible(fn ($livewire, Forms\Get $get) => $livewire instanceof \App\Filament\Resources\DbConcertResource\Pages\EditDbConcert && $livewire->canAddFesPerformer()
                                && (string) $get('type') === '2' && $get('fes') && !($get('is_guest') && blank($get('guest_of'))))
                            ->columnSpanFull(),
                        TextInput::make('title')
                            ->label('タイトル')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Radio::make('type')
                            ->label('タイプ')
                            ->options([
                                0 => 'ツアー',
                                1 => '単発ライブ',
                                2 => 'イベント',
                            ])
                            // 初めはどれも選ばない（選び忘れたまま「ツアー」で登録されないように）
                            ->required()
                            ->live()
                            // イベントでなくなったらゲスト出演を外す。ほかのタイプからイベントにしたらフェスにチェックを入れる
                            ->afterStateUpdated(function ($state, $old, Forms\Set $set) {
                                if ((string) $state !== '2') {
                                    $set('is_guest', false);
                                    $set('guest_of', null);
                                } elseif ((string) $old !== '2') {
                                    $set('fes', true);
                                }
                            })
                            ->columnSpanFull(),

                        // フェス：イベントのうちフェスのもの（チェックなしの配信・リリースイベントなどはアーティストのタブを出さない）
                        Forms\Components\Checkbox::make('fes')
                            ->label('フェス')
                            ->default(true)
                            ->live()
                            ->visible(fn (Forms\Get $get) => !AdminData::isMember() && (string) $get('type') === '2')
                            ->columnSpanFull(),

                        // ゲスト出演：ほかのアーティストのステージに出たライブ。メインのアーティスト名を入れると、フェスのアーティストのタブにその名前で出す（空でもよい）
                        Forms\Components\Checkbox::make('is_guest')
                            ->label('混合フェス・ゲスト出演')
                            ->live()
                            ->afterStateUpdated(fn ($state, Forms\Set $set) => $state ? null : $set('guest_of', null))
                            ->visible(fn (Forms\Get $get) => !AdminData::isMember() && (string) $get('type') === '2')
                            ->dehydratedWhenHidden(fn () => !AdminData::isMember())
                            ->columnSpanFull(),
                        TextInput::make('guest_of')
                            ->label('メインアーティスト')
                            ->maxLength(255)
                            ->visible(fn (Forms\Get $get) => !AdminData::isMember() && (string) $get('type') === '2' && $get('is_guest'))
                            ->dehydratedWhenHidden(fn () => !AdminData::isMember())
                            ->columnSpanFull(),

                        \App\Filament\Forms\TypedDate::make('date1', '開始日')
                            ->required()
                            ->live(onBlur: true, condition: fn ($livewire) => $livewire instanceof \App\Filament\Resources\DbConcertResource\Pages\CreateDbConcert),

                        // ツアーは開始日と終了日の両方が要る
                        \App\Filament\Forms\TypedDate::make('date2', '終了日')
                            ->required(fn (Forms\Get $get) => (string) $get('type') === '0')
                            ->validationMessages(['required' => 'ツアーは終了日も入力してください。'])
                            // 終了日は開始日より後の日だけ（1日だけのときは空）
                            ->rules([\App\Filament\Forms\TypedDate::afterStart()])
                            ->live(onBlur: true, condition: fn ($livewire) => $livewire instanceof \App\Filament\Resources\DbConcertResource\Pages\CreateDbConcert),

                        Forms\Components\Select::make('venue')
                            ->label('会場')
                            ->live(condition: fn ($livewire) => $livewire instanceof \App\Filament\Resources\DbConcertResource\Pages\CreateDbConcert)
                            ->searchable()
                            ->native(false)
                            ->options(function (Forms\Get $get) {
                                // 今の会場（まだどこにも無い会場でも出す）
                                $venues = collect(filled($get('venue')) ? [$get('venue')] : []);

                                // Setlistから会場を取得（Yuki's Setlists は公式だけ）
                                $setlistVenues = AdminData::supports('slSong') ? \App\Models\SlSetlist::query()
                                    ->whereNotNull('venue')
                                    ->where('venue', '!=', '')
                                    ->distinct()
                                    ->pluck('venue') : collect();

                                // Tourから会場を取得（マイページの人は自分のツアー）
                                $tourVenues = AdminData::query('concert')
                                    ->whereNotNull('venue')
                                    ->where('venue', '!=', '')
                                    ->distinct()
                                    ->pluck('venue');

                                // マージしてソート
                                return $venues->merge($setlistVenues)
                                    ->merge($tourVenues)
                                    ->unique()
                                    ->sort()
                                    ->mapWithKeys(fn($v) => [$v => $v]);
                            })
                            ->createOptionForm([
                                Forms\Components\TextInput::make('venue')
                                    ->label('新しい会場名')
                                    ->required()
                                    ->maxLength(255),
                            ])
                            ->createOptionUsing(function (array $data): string {
                                return $data['venue'];
                            })
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('詳細情報')
                    ->schema([
                        Textarea::make('schedule')
                            ->label('スケジュール')
                            ->live(onBlur: true, condition: fn ($livewire) => $livewire instanceof \App\Filament\Resources\DbConcertResource\Pages\CreateDbConcert)
                            ->rows(10)
                            ->columnSpanFull(),

                        // テキストはほとんど使わないので、チェックを入れたときだけ入力欄を出す（もう入っているライブは出したまま）
                        Forms\Components\Checkbox::make('_show_text')
                            ->label('テキスト')
                            ->afterStateHydrated(fn (Forms\Components\Checkbox $component, Forms\Get $get) => $component->state(filled($get('text'))))
                            ->dehydrated(false)
                            ->live()
                            ->hidden(fn (Forms\Get $get) => filled($get('text')))
                            ->columnSpanFull(),

                        Textarea::make('text')
                            ->label('テキスト')
                            ->rows(10)
                            ->visible(fn (Forms\Get $get) => $get('_show_text') || filled($get('text')))
                            ->columnSpanFull(),
                    ])
                    ->collapsible()
                    // 編集画面で、スケジュールもテキストも空なら閉じて開く（作成画面はスケジュールを入れることが多いので開いておく）
                    ->collapsed(fn ($livewire, Forms\Get $get) => $livewire instanceof \App\Filament\Resources\DbConcertResource\Pages\EditDbConcert
                        && blank($get('schedule')) && blank($get('text'))),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('artist.name')
                    ->label('アーティスト')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                Tables\Columns\TextColumn::make('title')
                    ->label('タイトル')
                    ->searchable()
                    ->sortable(),
                ...static::typeColumns(),
                Tables\Columns\TextColumn::make('date1')
                    ->label('開始日')
                    ->date('Y.m.d')
                    ->sortable(),
                Tables\Columns\TextColumn::make('date2')
                    ->label('終了日')
                    ->date('Y.m.d')
                    ->sortable(),
                static::updatedAtColumn(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('artist_id')
                    ->label('アーティスト')
                    ->options(fn() => AdminData::artistOptionsWithLives())
                    // マイページのテーブルは項目名が違うので、どちらのモデルにもある ofArtist で絞る
                    ->query(fn ($query, array $data) => filled($data['value']) ? $query->ofArtist($data['value']) : $query)
                    ->searchable(),
                Tables\Filters\SelectFilter::make('type')
                    ->label('タイプ')
                    ->options(fn () => static::typeFilterOptions())
                    ->query(fn ($query, array $data) => static::whereTypeFilter($query, $data['value'] ?? null)),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            // 更新日時の新しい順。PostgreSQL は新しい順だと更新日時が空の行（古いデータ）をいちばん上に出すので、最後に回す
            ->defaultSort(fn ($query) => $query->orderByRaw($query->getModel()->getTable() . '.updated_at desc nulls last'));
    }

    // 一覧の種別の絞り込みの選択肢。フェス（イベントで「フェス」にチェックがあるもの）はイベントと分ける。
    // マイページのライブにはフェスのチェックが無いので、フェスは出さない
    public static function typeFilterOptions(): array
    {
        return AdminData::isMember()
            ? [0 => 'ツアー', 1 => '単発ライブ', 2 => 'イベント']
            : [0 => 'ツアー', 1 => '単発ライブ', 2 => 'イベント', 'fes' => 'フェス'];
    }

    // 種別の絞り込み（ライブのクエリ）。イベントはフェスを除く（マイページは全部のイベント）
    public static function whereTypeFilter($query, $value)
    {
        if (blank($value)) return $query;
        if ($value === 'fes') return $query->where('type', 2)->where('fes', true);
        $query->where('type', (int) $value);
        if ((int) $value === 2 && !AdminData::isMember()) {
            $query->where(fn ($q) => $q->where('fes', false)->orWhereNull('fes'));
        }

        return $query;
    }

    // タイプの列（ライブ一覧とアーティストごとのライブで同じもの）
    public static function typeColumns(): array
    {
        return [
            Tables\Columns\TextColumn::make('type')
                ->label('タイプ')
                // イベントでフェスのチェックがあるものは「フェス」
                ->formatStateUsing(fn ($state, $record) => match((int) $state) {
                    0 => 'ツアー',
                    1 => '単発ライブ',
                    2 => !empty($record->fes) ? 'フェス' : 'イベント',
                    default => '-',
                })
                ->sortable(),
        ];
    }

    // 更新日時の列（ライブ一覧とアーティストごとのライブで同じもの）
    public static function updatedAtColumn(): Tables\Columns\TextColumn
    {
        return Tables\Columns\TextColumn::make('updated_at')
            ->label('更新日時')
            ->dateTime('Y.m.d H:i')
            ->sortable();
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return AdminData::query('concert');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageArtistConcerts::route('/manage'),
            'manage-artist' => Pages\ManageArtistConcerts::route('/manage/{artistId}'),
            'all' => Pages\ListDbConcerts::route('/'),
            'create' => Pages\CreateDbConcert::route('/create'),
            'edit' => Pages\EditDbConcert::route('/{record}/edit'),
        ];
    }
}
