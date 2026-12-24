<?php

namespace App\Filament\Resources\DbSetlistResource\Pages;

use App\Filament\Resources\DbConcertResource;
use App\Filament\Resources\DbSetlistResource;
use App\Support\AdminData;
use Filament\Actions;
use Filament\Forms;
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
        $groups = AdminData::query('setlistRow')->where(AdminData::column('setlistRow', 'tour_id'), $this->tourId)->get()->keyBy('id');
        $rowCount = AdminData::query('setlist')->ofTour($this->tourId)->distinct()->count('row');
        // 段が2つ以上か、グループがあるときだけ、段・グループの見出しで区切る
        $grouped = $rowCount > 1 || $groups->isNotEmpty();

        return DbSetlistResource::table($table)
            ->columns([
                // 公演日（最初の公演と「他 N 公演」。縦に長くしない）とタイトル。検索はタイトルの文字で
                Tables\Columns\TextColumn::make('subtitle')->label('公演日・タイトル')->state(fn ($record) => \App\Support\PatternTitle::compactHtml($record))->html()->wrap()->searchable(),
            ])
            ->filters([])
            ->defaultSort(fn ($query) => $query->orderBy('row')->orderBy('order_no'))
            ->groups($grouped ? [
                Tables\Grouping\Group::make('group_id')
                    ->label('グループ')
                    ->titlePrefixedWithLabel(false)
                    ->getKeyFromRecordUsing(fn ($record) => $record->row . '-' . ($groups->has($record->group_id) ? $record->group_id : 0))
                    // 見出しのチェックボックスで選ぶとき：印「段-グループ」から段とグループで探す（0 はグループなし）
                    ->scopeQueryByKeyUsing(function ($query, string $key) use ($groups) {
                        [$row, $groupId] = array_map('intval', explode('-', $key, 2) + [1 => 0]);
                        $query->where('row', $row);

                        return $groupId
                            ? $query->where('group_id', $groupId)
                            : $query->where(fn ($q) => $q->whereNull('group_id')->orWhereNotIn('group_id', $groups->keys()->all() ?: [0]));
                    })
                    // グループのタイトル。グループに入っていないパターンは、段が2つ以上なら段の名前（公開のページの段のタブと同じ）
                    ->getTitleFromRecordUsing(fn ($record) => $groups->get($record->group_id)?->title
                        ?? ($rowCount > 1 ? $this->rowLabel($record->row) : 'グループなし'))
                    ->orderQueryUsing(fn ($query) => $query->orderBy('row')->orderBy('order_no')),
            ] : [])
            ->defaultGroup($grouped ? 'group_id' : null)
            ->groupingSettingsHidden()
            ->headerActions([$this->editGroupsAction($groups)])
            ->bulkActions([
                Tables\Actions\BulkAction::make('assignGroup')
                    ->label('グループにまとめる')
                    ->icon('heroicon-o-rectangle-group')
                    ->form(fn () => [
                        Forms\Components\Select::make('group_id')
                            ->label('グループ')
                            ->options(fn () => AdminData::query('setlistRow')->where(AdminData::column('setlistRow', 'tour_id'), $this->tourId)->orderBy('row')->orderBy('order_no')->get()
                                ->mapWithKeys(fn ($g) => [$g->id => $g->title])->all() + ['new' => '新しいグループ'])
                            ->default('new')
                            ->required()
                            ->live()
                            ->native(false),
                        Forms\Components\TextInput::make('title')
                            ->label('グループタイトル')
                            ->placeholder('例: アリーナ公演')
                            ->maxLength(255)
                            ->required(fn (Forms\Get $get) => $get('group_id') === 'new')
                            ->visible(fn (Forms\Get $get) => $get('group_id') === 'new'),
                    ])
                    ->action(fn (\Illuminate\Support\Collection $records, array $data) => $this->assignGroup($records, $data))
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\BulkAction::make('removeGroup')
                    ->label('グループから外す')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->action(function (\Illuminate\Support\Collection $records) {
                        AdminData::query('setlist')->whereIn('id', $records->pluck('id'))->update(['group_id' => null]);
                        $records->pluck('row')->unique()->each(fn ($row) => \App\Support\PatternOrder::reorder($this->tourId, $row));
                    })
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\DeleteBulkAction::make(),
            ])
            // ドラッグでパターンの順を変える（番号を入れ直さなくてよい）。公演日があるパターンは公演日の順に戻る
            ->reorderable('order_no')
            ->reorderRecordsTriggerAction(fn ($action, bool $isReordering) => $action->button()->label($isReordering ? '完了' : 'ドラッグで並べ替え'));
    }

    // 段の名前（公開のページの段のタブと同じ：段のグループタイトル。無ければ段のパターンの公演日の最初と最後「9.26 - 10.26」、それも無ければ Row N）
    private function rowLabel($row): string
    {
        $titles = AdminData::query('setlistRow')->where(AdminData::column('setlistRow', 'tour_id'), $this->tourId)->where('row', $row)->orderBy('order_no')->pluck('title')->filter();
        if ($titles->isNotEmpty()) {
            return $titles->implode(' / ');
        }
        $dates = AdminData::query('setlist')->ofTour($this->tourId)->where('row', $row)->get()
            ->flatMap(fn ($p) => (array) ($p->schedule_dates ?? []))
            ->map(fn ($key) => substr((string) $key, 0, 10))
            ->filter(fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))
            ->sort()->values();
        if ($dates->isEmpty()) {
            return 'Row ' . $row;
        }
        $first = \Illuminate\Support\Carbon::parse($dates->first())->format('n.j');
        $last = \Illuminate\Support\Carbon::parse($dates->last())->format('n.j');

        return $first === $last ? $first : $first . ' - ' . $last;
    }

    // 選んだパターンをグループに入れる（新しいグループは、選んだパターンの段に作る）。グループは1つの段の中だけ
    private function assignGroup(\Illuminate\Support\Collection $records, array $data): void
    {
        $rows = $records->pluck('row')->unique();
        if ($rows->count() > 1) {
            \Filament\Notifications\Notification::make()->danger()->title('ちがう段のパターンは、同じグループにできません')->send();

            return;
        }
        $row = (int) $rows->first();
        if (($data['group_id'] ?? null) === 'new') {
            $model = AdminData::model('setlistRow');
            // 番号はあとで先頭のパターンの番号に合わせる（今はほかと重ならない仮の番号）
            $temporary = (int) AdminData::query('setlistRow')->where(AdminData::column('setlistRow', 'tour_id'), $this->tourId)->where('row', $row)->max('order_no') + 1000;
            $group = $model::create([AdminData::column('setlistRow', 'tour_id') => $this->tourId, 'row' => $row, 'order_no' => $temporary, 'title' => trim((string) $data['title'])]);
        } else {
            $group = AdminData::query('setlistRow')->where(AdminData::column('setlistRow', 'tour_id'), $this->tourId)->find($data['group_id']);
            if (!$group || (int) $group->row !== $row) {
                \Filament\Notifications\Notification::make()->danger()->title('ちがう段のグループには入れられません')->send();

                return;
            }
        }
        AdminData::query('setlist')->whereIn('id', $records->pluck('id'))->update(['group_id' => $group->id]);
        \App\Support\PatternOrder::reorder($this->tourId, $row);
    }

    // グループの名前・並び・削除（段ごと）。消したグループのパターンは、グループなしに
    private function editGroupsAction(\Illuminate\Support\Collection $groups): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('editGroups')
            ->label('グループを編集')
            ->icon('heroicon-o-rectangle-group')
            ->color('gray')
            ->visible($groups->isNotEmpty())
            ->fillForm(fn () => ['groups' => AdminData::query('setlistRow')->where(AdminData::column('setlistRow', 'tour_id'), $this->tourId)->orderBy('row')->orderBy('order_no')->get()
                ->map(fn ($g) => ['id' => $g->id, 'row' => $g->row, 'title' => $g->title])->all()])
            ->form([
                Forms\Components\Repeater::make('groups')
                    ->label('グループ')
                    ->schema([
                        Forms\Components\Hidden::make('id'),
                        Forms\Components\Hidden::make('row'),
                        Forms\Components\TextInput::make('title')->label('グループタイトル')->required()->maxLength(255),
                    ])
                    ->addable(false)
                    ->reorderable()
                    ->deletable(),
            ])
            ->action(function (array $data) {
                $kept = collect($data['groups'] ?? [])->filter(fn ($g) => !empty($g['id']));
                $all = AdminData::query('setlistRow')->where(AdminData::column('setlistRow', 'tour_id'), $this->tourId)->get()->keyBy('id');
                foreach ($all as $id => $group) {
                    if (!$kept->contains(fn ($g) => (int) $g['id'] === (int) $id)) {
                        AdminData::query('setlist')->ofTour($this->tourId)->where('group_id', $id)->update(['group_id' => null]);
                        $group->delete();
                    }
                }
                foreach ($kept as $g) {
                    $all->get((int) $g['id'])?->update(['title' => trim((string) $g['title'])]);
                }
                $kept->groupBy('row')->each(fn ($rowGroups, $row) => \App\Support\PatternOrder::reorder($this->tourId, $row, [], $rowGroups->pluck('id')->map(fn ($id) => (int) $id)->all()));
                $all->pluck('row')->unique()->each(fn ($row) => $kept->where('row', $row)->isEmpty() ? \App\Support\PatternOrder::reorder($this->tourId, $row) : null);
            });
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
