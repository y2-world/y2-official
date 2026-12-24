<?php

namespace App\Filament\Resources\DbConcertResource\Pages;

use App\Filament\Resources\DbConcertResource;
use App\Support\AdminData;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ManageArtistConcerts extends ListRecords
{
    protected static string $resource = DbConcertResource::class;

    public ?int $artistId = null;

    public function mount(): void
    {
        $artistId = request()->route('artistId');
        $this->artistId = filled($artistId) ? (int) $artistId : null;
        abort_if($this->artistId && !AdminData::query('artist')->whereKey($this->artistId)->exists(), 404);

        parent::mount();
    }

    public function getTitle(): string
    {
        $selectedArtistId = $this->selectedArtistId();
        $artistName = $selectedArtistId ? AdminData::query('artist')->find($selectedArtistId)?->name : null;

        return $artistName ? $artistName . ' ツアー・ライブ情報' : 'ツアー・ライブ情報';
    }

    private function selectedArtistId(): ?int
    {
        $filterState = $this->tableFilters ?? [];
        if (array_key_exists('value', $filterState['artist_id'] ?? [])) {
            return filled($filterState['artist_id']['value']) ? (int) $filterState['artist_id']['value'] : null;
        }

        return $this->artistId;
    }

    protected function getTableQuery(): ?Builder
    {
        return AdminData::query('concert');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('createConcert')
                ->label('ツアー・ライブ情報を追加')
                ->icon('heroicon-o-plus')
                ->url(fn () => DbConcertResource::getUrl('create', array_filter([
                    'artist_id' => $this->selectedArtistId(),
                    'continue_to_setlist' => 1,
                ], fn ($value) => $value !== null))),
        ];
    }

    public function table(Table $table): Table
    {
        return DbConcertResource::table($table)
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('ツアー・ライブ情報')
                    ->width('18rem')
                    ->limit(32)
                    ->tooltip(fn ($state) => $state)
                    ->searchable()
                    ->sortable(),
                ...DbConcertResource::typeColumns(),
                Tables\Columns\TextColumn::make('date1')->label('開始日')->date('Y.m.d')->sortable(),
                Tables\Columns\TextColumn::make('date2')->label('終了日')->date('Y.m.d')->sortable(),
                DbConcertResource::updatedAtColumn(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('artist_id')
                    ->label('アーティスト')
                    // ライブが登録されているアーティスト（開いているアーティストはまだライブがなくても出す）
                    ->options(fn () => AdminData::artistOptionsWithLives()
                        + collect(AdminData::artistOptions())->only([(int) $this->artistId])->all())
                    ->default($this->artistId)
                    ->searchable()
                    ->preload()
                    ->query(fn ($query, array $data) => filled($data['value']) ? $query->ofArtist($data['value']) : $query),
                Tables\Filters\SelectFilter::make('type')
                    ->label('種別')
                    ->options(fn () => \App\Filament\Resources\DbConcertResource::typeFilterOptions())
                    ->query(fn ($query, array $data) => \App\Filament\Resources\DbConcertResource::whereTypeFilter($query, $data['value'] ?? null)),
                Tables\Filters\SelectFilter::make('year')
                    ->label('年')
                    ->options(fn () => AdminData::query('concert')
                        ->whereNotNull('date1')
                        ->pluck('date1')
                        ->map(fn ($date) => \Illuminate\Support\Carbon::parse($date)->year)
                        ->unique()
                        ->sortDesc()
                        ->mapWithKeys(fn ($year) => [$year => (string) $year])
                        ->all())
                    ->query(fn ($query, array $data) => filled($data['value']) ? $query->whereYear('date1', $data['value']) : $query),
            ])
            ->actions([
                // ライブ情報の編集（セットリストはその画面の中で）
                Tables\Actions\Action::make('manageTour')
                    ->label('編集')
                    ->icon('heroicon-m-pencil-square')
                    ->url(fn ($record) => \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $record->id])),
                Tables\Actions\DeleteAction::make(),
            ])
            // 更新日時の新しい順。PostgreSQL は新しい順だと更新日時が空の行（古いデータ）をいちばん上に出すので、最後に回す
            ->defaultSort(fn ($query) => $query->orderByRaw($query->getModel()->getTable() . '.updated_at desc nulls last'));
    }
}
