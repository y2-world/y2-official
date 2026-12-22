<?php

namespace App\Filament\Resources\DbSetlistResource\Pages;

use App\Filament\Resources\DbConcertResource;
use App\Filament\Resources\DbSetlistResource;
use App\Support\AdminData;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ManageTourSetlists extends ListRecords
{
    protected static string $resource = DbSetlistResource::class;

    public int $tourId = 0;

    // ライブ情報の編集画面の中（EmbeddedTourSetlists）では、ライブの id を受け取る。
    // この画面（/tour/{tourId}）は使わなくなったので、開いたらライブ情報の編集画面に移す（パターンの一覧はその中にある）
    public function mount(?int $embeddedTourId = null): void
    {
        if ($embeddedTourId === null) {
            $this->redirect(DbConcertResource::getUrl('edit', ['record' => (int) request()->route('tourId')]));

            return;
        }
        $this->tourId = $embeddedTourId;
        abort_unless(AdminData::query('concert')->whereKey($this->tourId)->exists(), 404);

        parent::mount();
    }

    public function getTitle(): string
    {
        return AdminData::query('concert')->find($this->tourId)?->title ?? '';
    }

    public function getSubheading(): ?string
    {
        $tour = AdminData::query('concert')->with('artist')->find($this->tourId);

        return $tour?->artist?->name;
    }

    protected function getTableQuery(): ?Builder
    {
        return AdminData::query('setlist')->ofTour($this->tourId);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('createConcert')
                ->label('ツアー・ライブ情報を追加')
                ->icon('heroicon-o-plus')
                ->url(fn () => DbConcertResource::getUrl('create', [
                    'artist_id' => AdminData::query('concert')->find($this->tourId)?->artist_id,
                    'continue_to_setlist' => 1,
                ])),
            Actions\Action::make('editTour')
                ->label('ツアー・ライブ情報を編集')
                ->icon('heroicon-o-pencil-square')
                ->url(DbConcertResource::getUrl('edit', ['record' => $this->tourId])),
            // イベントを管理：イベント全体と出演者はライブの編集画面で（公式のフェスのライブで、2組以上出ているときだけ）
            Actions\Action::make('fesLineupOrder')
                ->label('イベントを管理')
                ->icon('heroicon-o-cog-6-tooth')
                ->visible(function () {
                    $tour = AdminData::query('concert')->find($this->tourId);

                    return !AdminData::isMember() && $tour instanceof \App\Models\DbConcert && (int) $tour->type === 2 && $tour->fes
                        && \App\Support\FesLineup::members($tour)->count() >= 2;
                })
                ->url(fn () => DbConcertResource::getUrl('edit', ['record' => $this->tourId])),
            // 公開側のライブのページ（マイページの人はマイページのライブのページ）
            Actions\Action::make('viewPage')
                ->label('サイトで表示')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => AdminData::isMember()
                    ? route('mypage.user_concerts.show', $this->tourId)
                    : route('live.show', $this->tourId))
                ->openUrlInNewTab(),
            Actions\Action::make('createSetlist')
                ->label('セットリストを追加')
                ->icon('heroicon-o-plus')
                ->url(DbSetlistResource::getUrl('create', [
                    'tour_id' => $this->tourId,
                    'return_to_tour' => 1,
                ])),
        ];
    }

    public function table(Table $table): Table
    {
        return DbSetlistResource::table($table)
            ->columns([
                Tables\Columns\TextColumn::make('row')->label('段')->sortable(),
                Tables\Columns\TextColumn::make('order_no')->label('パターン')->sortable(),
                // 公演日（最初の公演と「他 N 公演」。縦に長くしない）とタイトル。検索はタイトルの文字で
                Tables\Columns\TextColumn::make('subtitle')->label('公演日・タイトル')->state(fn ($record) => \App\Support\PatternTitle::compactHtml($record))->html()->wrap()->searchable(),
                Tables\Columns\TextColumn::make('updated_at')->label('更新日')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->filters([])
            ->defaultSort(fn ($query) => $query->orderBy('row')->orderBy('order_no'))
            // ドラッグでパターンの順を変える（番号を入れ直さなくてよい）。公演日があるパターンは公演日の順に戻る
            ->reorderable('order_no')
            ->reorderRecordsTriggerAction(fn ($action, bool $isReordering) => $action->button()->label($isReordering ? '完了' : 'ドラッグで並べ替え'));
    }

    // 並べ替えの間も段・番号の順に出す（Filament は番号だけで並べるので、段が混ざる）
    protected function applySortingToTableQuery(Builder $query): Builder
    {
        if ($this->isTableReordering()) {
            return $query->orderBy('row')->orderBy('order_no');
        }

        return parent::applySortingToTableQuery($query);
    }

    // ドラッグした順を段ごとに番号に直す（ツアー・段・番号は重ならないので、Filament の一括の書き換えは使わない）
    public function reorderTable(array $order): void
    {
        $patterns = AdminData::query('setlist')->ofTour($this->tourId)->whereIn('id', $order)->get()->keyBy('id');
        collect($order)->map(fn ($id) => $patterns->get($id))->filter()
            ->groupBy('row')
            ->each(fn ($rowPatterns, $row) => \App\Support\PatternOrder::applyDraggedOrder($this->tourId, $row, $rowPatterns->pluck('id')->all()));
    }
}
