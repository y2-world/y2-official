<?php

namespace App\Filament\Resources\DbSetlistResource\Pages;

use App\Filament\Concerns\HasDraftAutosave;
use App\Filament\Resources\DbSetlistResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\HtmlString;

class CreateDbSetlist extends CreateRecord
{
    use HasDraftAutosave;
    use \App\Filament\Concerns\MovesSetlistSongs;

    protected static string $resource = DbSetlistResource::class;

    // 入力されたパターン番号（日付が無いパターンの置き場所。空なら段の最後）
    public ?int $returnToTourId = null;
    // Yuki's Setlists の「パターンを追加」から開いたとき、その参加記録（曲を入れた状態で開き、保存のときにまとめて登録する）
    public ?int $fromSlSetlistId = null;
    // フェスの「DBに反映」で、同じアーティストの出番が続くとき：保存したら次の出番（'field|key'）の作成画面を開く
    public array $fesNext = [];

    public function mount(): void
    {
        $this->returnToTourId = request()->boolean('return_to_tour') && request()->query('tour_id')
            ? (int) request()->query('tour_id')
            : null;

        parent::mount();

        $slSetlist = request()->query('from_sl_setlist') ? \App\Models\SlSetlist::find((int) request()->query('from_sl_setlist')) : null;
        // フェスの出演者の「DBに反映」「セットリストを追加」から開いたときは、その出演者の曲だけを入れる
        if ($slSetlist && filled(request()->query('fes_key'))) {
            $block = \App\Filament\Resources\SlSetlistResource::fesBlockSetlist($slSetlist, (string) request()->query('fes_field'), (string) request()->query('fes_key'));
            $tour = \App\Models\DbConcert::find((int) request()->query('tour_id'));
            if ($block && $tour) {
                $this->fromSlSetlistId = $slSetlist->id;
                $this->fesNext = array_values(array_filter(explode(',', (string) request()->query('fes_next'))));
                $this->form->fill(array_merge($this->form->getRawState(), DbSetlistResource::formDataFromSlSetlist($block['setlist'], $tour->artist_id), $this->scheduleDatesFor($slSetlist, $tour)));
            }

            return;
        }
        $tour = $slSetlist?->dbConcert;
        if ($slSetlist && $tour) {
            $this->fromSlSetlistId = $slSetlist->id;
            $this->form->fill(array_merge($this->form->getRawState(), DbSetlistResource::formDataFromSlSetlist($slSetlist, $tour->artist_id), $this->scheduleDatesFor($slSetlist, $tour)));
        }
    }

    // 公演日は、Yuki's Setlists の参加日に合うスケジュールの日を選んでおく（ほかのパターンで選んだ日は除く）。
    // 合う日が無い・1部と2部のように2つ以上あるときは選ばない
    private function scheduleDatesFor(\App\Models\SlSetlist $slSetlist, \App\Models\DbConcert $tour): array
    {
        $date = substr((string) $slSetlist->date, 0, 10);
        $keys = array_values(array_filter(array_keys(DbSetlistResource::scheduleOptions($tour->id, [], null)),
            fn ($key) => $key === $date || str_starts_with((string) $key, $date . ' ')));

        return count($keys) === 1 ? ['schedule_dates' => $keys] : [];
    }

    protected function getCreateFormAction(): Action
    {
        // 登録ボタンはふつう「フォームを送る」ボタン（submit）で、それだと確認のダイアログが出ずにすぐ登録される。
        // 押したら処理を呼ぶボタン（action）にして、合致しない曲があるときだけダイアログを出す
        return $this->configureUnmatchedConfirmation(parent::getCreateFormAction()->submit(null)->action(fn () => $this->create()));
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return $this->configureUnmatchedConfirmation(parent::getCreateAnotherFormAction()->action(fn () => $this->createAnother()));
    }

    private function configureUnmatchedConfirmation(Action $action): Action
    {
        // 合わない曲があれば、共演者・アーティストを入れた曲（曲名の文字のまま入れる）も含めて確かめる
        $confirm = fn (): bool => DbSetlistResource::shouldConfirmUnmatchedBulkSongs($this->form->getRawState());

        return $action
            ->requiresConfirmation($confirm)
            // 見出し・文を設定するとダイアログ付きのボタンになるので、合致しない曲が無いときはダイアログを出さずにそのまま登録する
            ->modalHidden(fn (): bool => !$confirm())
            ->modalHeading('未一致の楽曲があります')
            ->modalDescription(fn () => $this->unmatchedModalDescription($this->form->getRawState()))
            ->modalSubmitActionLabel('この内容で登録');
    }

    // 「パターンを追加」から開いたときは、新しい曲として登録する曲と、曲名の文字のまま入れる曲（共演者・アーティストを入れた曲）を分けて出す
    private function unmatchedModalDescription(array $state): HtmlString
    {
        if (!$this->fromSlSetlistId) {
            return DbSetlistResource::unmatchedBulkSongsModalDescription($state);
        }
        $create = DbSetlistResource::unmatchedBulkSongs($state, true);
        $asText = array_values(array_diff(DbSetlistResource::unmatchedBulkSongs($state), $create));
        $parts = [];
        if ($create !== []) {
            $parts[] = '以下の楽曲がデータベースの楽曲と合致しませんでした。<br>' . implode('<br>', array_map('e', $create))
                . '<br>新たに楽曲を登録します。<br>新たに楽曲として登録したくない場合は、共演者・アーティストにカバーアーティスト名を入力してください。';
        }
        if ($asText !== []) {
            $parts[] = '以下の楽曲は、共演者・アーティストが含まれているため、楽曲として登録せず曲名のまま登録します。<br>' . implode('<br>', array_map('e', $asText));
        }

        return new HtmlString(implode('<br><br>', $parts) . '<br>よろしいですか？');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // フェスのライブから開いて別のアーティストを選び、そのアーティストの同じフェスのライブがまだ無いとき（「new:元のライブ」）は、ここで作る
        if (DbSetlistResource::fesSourceId($data['tour_id'] ?? null)) {
            $created = DbSetlistResource::createFesTour($data['tour_id'], $this->form->getRawState()['_artist_id'] ?? null);
            if (!$created) {
                throw \Illuminate\Validation\ValidationException::withMessages(['data.tour_id' => 'ライブを作れませんでした。']);
            }
            $data['tour_id'] = $created;
        }
        // 「パターンを追加」から開いたときは、合わなかった曲をここで新しい曲として登録してつなぐ（保存するまで何も登録しない）
        if ($this->fromSlSetlistId && ($tour = \App\Models\DbConcert::find($data['tour_id'] ?? null))) {
            $state = $this->form->getRawState();
            $ids = [];
            foreach (DbSetlistResource::slSetlistSongsToCreate($state) as $title) {
                $ids[$title] = (string) \App\Models\DbSong::firstOrCreate(['artist_id' => $tour->artist_id, 'title' => $title])->id;
            }
            $link = fn (array $items) => array_map(fn ($item) => isset($ids[trim((string) ($item['song'] ?? ''))]) && empty($item['featuring'])
                ? ['song' => $ids[trim((string) $item['song'])]] + $item : $item, $items);
            $data['setlist'] = $link((array) ($data['setlist'] ?? []));
            $data['_encore_groups'] = array_map(fn ($group) => ['songs' => $link((array) ($group['songs'] ?? []))] + (array) $group, (array) ($data['_encore_groups'] ?? []));
        }

        // 曲を入れていない行は外す
        $data['setlist'] = DbSetlistResource::withoutEmptySongs((array) ($data['setlist'] ?? []));
        $data['_encore_groups'] = array_filter(array_map(fn ($group) => ['songs' => DbSetlistResource::withoutEmptySongs((array) ($group['songs'] ?? []))] + (array) $group, (array) ($data['_encore_groups'] ?? [])), fn ($group) => $group['songs'] !== []);
        $data = DbSetlistResource::mergeEncoreFormData($data);
        // 段・グループは一覧の「セットリストを追加」から渡されたもの。グループはその段のものだけ
        $data['row'] = max(1, (int) ($data['row'] ?? 1));
        if (!empty($data['group_id']) && !\App\Support\PatternOrder::groups($data['tour_id'] ?? null, $data['row'])->has((int) $data['group_id'])) {
            $data['group_id'] = null;
        }
        $data['group_id'] = !empty($data['group_id']) ? (int) $data['group_id'] : null;
        // 一覧で追加したばかりのグループ（名前だけ）は、ここで作る
        $groupTitle = trim((string) ($data['_group_title'] ?? ''));
        unset($data['_group_title']);
        if (!$data['group_id'] && $groupTitle !== '' && mb_strlen($groupTitle) <= 255 && !empty($data['tour_id'])
            && \App\Support\AdminData::query('concert')->whereKey($data['tour_id'])->exists()) {
            $model = \App\Support\AdminData::model('setlistRow');
            $data['group_id'] = (int) $model::create([
                \App\Support\AdminData::column('setlistRow', 'tour_id') => (int) $data['tour_id'],
                'row' => $data['row'],
                // 番号はあとで先頭のパターンの番号に合わせる（今はほかと重ならない仮の番号）
                'order_no' => -1000000 - (int) (\App\Support\AdminData::query('setlistRow')->max('id') + 1),
                'title' => $groupTitle,
            ])->id;
        }
        $data['order_no'] = \App\Support\PatternOrder::temporaryNumber($data['tour_id'] ?? null, $data['row']);

        // マイページの人が作るセットリストは、その人のもの
        return $data + \App\Support\AdminData::ownerAttributes('setlist');
    }

    // 「保存して次を作成」の直後だけ、続けて同じツアー・段のパターンを登録しやすいよう
    // 選択内容を引き継ぐ。一覧から改めて新規作成を開いた場合は未選択に戻る。
    public function create(bool $another = false): void
    {
        $state = $another ? $this->form->getRawState() : [];
        $artistId = $state['_artist_id'] ?? null;
        $tourId = $state['tour_id'] ?? null;
        $row = $state['row'] ?? 1;
        $groupId = $state['group_id'] ?? null;

        parent::create($another);

        if ($another && $artistId && $tourId) {
            $this->form->fill([
                '_artist_id' => $artistId,
                'tour_id' => $tourId,
                'row' => $row,
                // 保存のときに作ったグループにも、続けて入れる
                'group_id' => $this->createdGroupId ?? $groupId,
            ]);
        }
    }

    // 保存したパターンのグループ（「保存して次を作成」で引き継ぐ）
    private ?int $createdGroupId = null;

    protected function afterCreate(): void
    {
        $this->clearDraftAutosave();
        $this->createdGroupId = $this->record->group_id ? (int) $this->record->group_id : null;

        // 公演日が無いパターンは段の最後に
        \App\Support\PatternOrder::reorder($this->record->tour_id, $this->record->row, [$this->record->id => null]);
    }

    protected function getRedirectUrl(): string
    {
        if ($this->fesNext !== [] && $this->fromSlSetlistId && $this->record) {
            [$field, $key] = array_pad(explode('|', (string) $this->fesNext[0], 2), 2, '');

            return DbSetlistResource::getUrl('create', ['tour_id' => $this->record->tour_id, 'from_sl_setlist' => $this->fromSlSetlistId,
                'fes_field' => $field, 'fes_key' => $key] + ($this->returnToTourId ? ['return_to_tour' => 1] : [])
                + (count($this->fesNext) > 1 ? ['fes_next' => implode(',', array_slice($this->fesNext, 1))] : []));
        }
        if ($this->returnToTourId && $this->record) {
            // ライブ情報の編集画面に戻る（パターンの一覧・編集はその中）
            return \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $this->returnToTourId]);
        }

        return parent::getRedirectUrl();
    }
}
