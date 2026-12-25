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

    // 2組以上出ているフェスは、どのアーティストの行から開いてもイベント全体と出演者の画面になるので、1行にまとめる（いちばん小さい id の行を残す）。
    // アーティストで絞り込んだときは、そのアーティストの行を出す
    protected function getTableQuery(): ?Builder
    {
        $hidden = $this->selectedArtistId() ? [] : $this->fesGroups()['hidden'];

        return AdminData::query('concert')->when($hidden !== [], fn ($q) => $q->whereNotIn('id', $hidden));
    }

    private ?array $fesGroupsCache = null;

    // フェスのまとまり（FesLineup::members・EditDbConcert::isFesMode と同じ決め方）。
    // hidden：まとめて出さない行の id、counts：残す行の id => 出演アーティストの数
    private function fesGroups(): array
    {
        if ($this->fesGroupsCache !== null) {
            return $this->fesGroupsCache;
        }
        if (AdminData::isMember()) {
            return $this->fesGroupsCache = ['hidden' => [], 'counts' => [], 'names' => []];
        }
        $concerts = \App\Models\DbConcert::query()->whereNotNull('artist_id')->get(['id', 'title', 'artist_id', 'type', 'fes', 'is_guest', 'guest_of'])
            ->groupBy(fn ($c) => \App\Support\FesLineup::key($c->title));
        $hidden = [];
        $counts = [];
        $names = [];
        $artistNames = \App\Models\Artist::pluck('name', 'id');
        foreach ($concerts as $group) {
            // ほかのアーティストのワンマンへのゲスト出演（フェスでない）は、出演者に数えない
            $artistIds = $group->reject(fn ($c) => $c->is_guest && !$c->fes)->sortBy('id')->pluck('artist_id')->unique();
            $artists = $artistIds->count();
            if ($artists < 2) {
                continue;
            }
            $fesRows = $group->filter(fn ($c) => (int) $c->type === 2 && $c->fes && !($c->is_guest && blank($c->guest_of)))->sortBy('id');
            if ($fesRows->count() < 1) {
                continue;
            }
            $counts[$fesRows->first()->id] = $artists;
            // 出演者の名前（登録した順）
            $names[$fesRows->first()->id] = $artistIds->map(fn ($id) => $artistNames[$id] ?? null)->filter()->values()->all();
            foreach ($fesRows->slice(1) as $c) {
                $hidden[] = $c->id;
            }
        }

        return $this->fesGroupsCache = ['hidden' => $hidden, 'counts' => $counts, 'names' => $names];
    }

    protected function getHeaderActions(): array
    {
        return [
            // 公開側のこのアーティストのライブ一覧（マイページの人はマイページの一覧）。アーティストを選んでいるときだけ
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => \App\Support\AdminData::isMember() ? route('mypage.user_artists.live', $this->selectedArtistId()) : route('database.live', $this->selectedArtistId()))
                ->visible(fn () => (bool) $this->selectedArtistId())
                ->openUrlInNewTab(),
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
                // まとめたフェスは出演者を全部（アーティストで絞り込んだときは、そのアーティスト）
                Tables\Columns\TextColumn::make('artist.name')
                    ->label('アーティスト')
                    ->state(fn ($record) => !$this->selectedArtistId() && isset($this->fesGroups()['names'][$record->id])
                        ? implode('、', $this->fesGroups()['names'][$record->id])
                        : $record->artist?->name)
                    ->wrap(),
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
