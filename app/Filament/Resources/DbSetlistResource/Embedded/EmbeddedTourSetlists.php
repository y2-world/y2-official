<?php

namespace App\Filament\Resources\DbSetlistResource\Embedded;

use App\Filament\Resources\DbSetlistResource;
use App\Support\AdminData;
use App\Support\PatternOrder;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

// ライブ情報の編集画面の中に出す、パターンが2つ以上のときのパターンの一覧。
// 段ごとの枠の中に、グループに入っていないパターン、そのあとグループ。パターンは段・グループをまたいでドラッグで動かせる（すぐ保存）。
// グループの見出しをつかむと、グループごと動かせる。「グループを追加」「段を追加」で空のグループ・段を出し、そこへドラッグで移す
// （空のグループ・段は保存しない。パターンが入ったときに作る）。
// 公演日のあるパターンは、動かしたあと同じグループの中で公演日の順に並び直る（PatternOrder）
class EmbeddedTourSetlists extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    public int $tourId = 0;

    // 一覧を作り直すたびに増やす（ドラッグで動いた画面の要素を残さず、保存した並びで描き直す）
    public int $version = 0;

    // 「段を追加」で出した、まだパターンが無い段の数（保存しない）
    public int $newRows = 0;

    // 「グループを追加」で出した、まだパターンが無いグループ（保存しない）：[[row => 段の番号か 'new-1' など, title]]
    public array $newGroups = [];

    public function mount(int $embeddedTourId): void
    {
        $this->tourId = $embeddedTourId;
        abort_unless(AdminData::query('concert')->whereKey($this->tourId)->exists(), 404);
    }

    public function render()
    {
        return view('filament.embedded.tour-setlists', ['rows' => $this->rows()]);
    }

    // 段ごとの中身：[row, label, addUrl, ungrouped => [パターン], groups => [[id, title, addUrl, patterns]]]
    private function rows(): array
    {
        $patterns = AdminData::query('setlist')->ofTour($this->tourId)->orderBy('row')->orderBy('order_no')->get();
        $groups = $this->groupsQuery()->orderBy('order_no')->get();
        // 上からの番号（タイトルも公演日も無いパターンの「セットリスト 2」に使う）
        $this->patternNumbers = $patterns->pluck('id')->values()->flip()->map(fn ($i) => $i + 1)->all();
        $rows = [];
        foreach ($patterns->groupBy('row') as $row => $rowPatterns) {
            $rowGroups = $groups->where('row', $row)->keyBy('id');
            $rows[] = [
                'row' => (string) (int) $row,
                'label' => $this->rowLabel($rowGroups, $rowPatterns, (int) $row),
                'addUrl' => $this->addUrl((int) $row),
                'ungrouped' => $rowPatterns->reject(fn ($p) => $rowGroups->has($p->group_id))->map(fn ($p) => $this->patternItem($p))->values()->all(),
                'groups' => $rowGroups->map(fn ($g) => [
                    'id' => (int) $g->id,
                    'title' => (string) $g->title,
                    'addUrl' => $this->addUrl((int) $row, (int) $g->id),
                    'patterns' => $rowPatterns->where('group_id', $g->id)->map(fn ($p) => $this->patternItem($p))->values()->all(),
                ])->values()->all(),
            ];
        }
        $maxRow = (int) $patterns->max('row');
        for ($k = 1; $k <= $this->newRows; $k++) {
            $rows[] = ['row' => 'new-' . $k, 'number' => $maxRow + $k, 'label' => '', 'addUrl' => $this->addUrl($maxRow + $k), 'ungrouped' => [], 'groups' => []];
        }
        // まだパターンが無いグループは、その段のグループの最後に
        foreach ($rows as &$rowData) {
            foreach ($this->newGroups as $i => $newGroup) {
                if ((string) $newGroup['row'] === $rowData['row']) {
                    $number = $rowData['number'] ?? (int) $rowData['row'];
                    $rowData['groups'][] = ['id' => 'pending-' . $i, 'title' => (string) $newGroup['title'], 'addUrl' => $this->addUrl($number, null, (string) $newGroup['title']), 'patterns' => [], 'pending' => true];
                }
            }
        }
        unset($rowData);

        return $rows;
    }

    // 「段を追加」：空の段を出す
    public function addRow(): void
    {
        $this->newRows++;
    }

    // 「グループを追加」：名前を入れて、その段に空のグループを出す
    public function addGroupAction(): Action
    {
        return Action::make('addGroup')
            ->modalHeading('グループを追加')
            ->modalWidth('md')
            ->form([
                \Filament\Forms\Components\TextInput::make('title')->label('グループ名')->required()->maxLength(255)->autofocus(),
            ])
            ->modalSubmitActionLabel('追加')
            ->action(function (array $data, array $arguments) {
                $row = (string) ($arguments['row'] ?? '');
                if (preg_match('/^(\d+|new-\d+)$/', $row)) {
                    $this->newGroups[] = ['row' => $row, 'title' => trim((string) $data['title'])];
                }
            });
    }

    // 「段を追加」で出した空の段を消す（その段に出したグループも。うしろの段の番号を詰める）
    private function removeNewRow(int $k): void
    {
        if ($k < 1 || $k > $this->newRows) {
            return;
        }
        foreach ($this->newGroups as $i => $newGroup) {
            if (preg_match('/^new-(\d+)$/', (string) $newGroup['row'], $m)) {
                if ((int) $m[1] === $k) {
                    unset($this->newGroups[$i]);
                } elseif ((int) $m[1] > $k) {
                    $this->newGroups[$i]['row'] = 'new-' . ((int) $m[1] - 1);
                }
            }
        }
        $this->newRows--;
    }

    // まだパターンが無いグループの名前を変える
    public function editNewGroupAction(): Action
    {
        return Action::make('editNewGroup')
            ->modalHeading('グループ名を編集')
            ->modalWidth('md')
            ->fillForm(fn (array $arguments) => ['title' => $this->newGroups[(int) ($arguments['index'] ?? -1)]['title'] ?? null])
            ->form([
                \Filament\Forms\Components\TextInput::make('title')->label('グループ名')->required()->maxLength(255)->autofocus(),
            ])
            ->modalSubmitActionLabel('保存')
            ->action(function (array $data, array $arguments) {
                $i = (int) ($arguments['index'] ?? -1);
                if (isset($this->newGroups[$i])) {
                    $this->newGroups[$i]['title'] = trim((string) $data['title']);
                }
            });
    }

    // まだパターンが無いグループを消す
    private function removeNewGroup(int $index): void
    {
        unset($this->newGroups[$index]);
    }

    private array $patternNumbers = [];

    private function patternItem($pattern): array
    {
        $html = \App\Support\PatternTitle::compactHtml($pattern);
        // タイトルも公演日も出演者（フェスのアーティスト・コーナー名）も無いときは「セットリスト 1」「セットリスト 2」（上からの番号）。
        // フェス・イベントは同じ日に何回か出ることがあるので番号にせず、アーティスト名
        if ($html === '') {
            $tour = $pattern->tour;
            $html = $tour && (int) $tour->type === 2 && ($tour->fes || $tour->is_guest) && filled($tour->stageName())
                ? e($tour->stageName())
                : 'セットリスト ' . ($this->patternNumbers[$pattern->id] ?? '');
        }

        return [
            'id' => (int) $pattern->id,
            'html' => $html,
            'editUrl' => DbSetlistResource::getUrl('edit', ['record' => $pattern]),
        ];
    }

    // その段・グループに入れる「セットリストを追加」の行き先（保存したら、この画面に戻る）
    // $groupTitle：まだ保存していないグループの名前（保存のときにグループを作る）
    public function addUrl(int $row, ?int $groupId = null, ?string $groupTitle = null): string
    {
        return DbSetlistResource::getUrl('create', array_filter([
            'tour_id' => $this->tourId,
            'return_to_tour' => 1,
            'row' => $row,
            'group_id' => $groupId,
            'group_title' => $groupTitle,
        ]));
    }

    // 段の名前（公開のページの段のタブと同じ：段のグループタイトル。無ければ段のパターンの公演日の最初と最後「9.26 - 10.26」、それも無ければ Row N）
    private function rowLabel(Collection $rowGroups, Collection $rowPatterns, int $row): string
    {
        $titles = $rowGroups->sortBy('order_no')->pluck('title')->filter();
        if ($titles->isNotEmpty()) {
            return $titles->implode(' / ');
        }
        $dates = $rowPatterns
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

    private function groupsQuery()
    {
        return AdminData::query('setlistRow')->where(AdminData::column('setlistRow', 'tour_id'), $this->tourId);
    }

    // ドラッグしたあとの並び。$rows：[[row => 段の番号か 'new-1' など（段を追加で出した段）, lists => [[group => グループの id・0（グループなし）・'pending-N'（グループを追加で出したグループ）, ids => [パターンの id を上から]]]]]
    public function applyLayout(array $rows): void
    {
        $patterns = AdminData::query('setlist')->ofTour($this->tourId)->get()->keyBy('id');
        $groups = $this->groupsQuery()->get()->keyBy('id');
        $oldRows = $patterns->pluck('row')->map(fn ($r) => (int) $r)->unique();
        $nextRow = (int) $oldRows->max() + 1;

        $newRowNumbers = [];
        $usedNewGroups = [];
        DB::transaction(function () use ($rows, $patterns, $groups, $oldRows, &$nextRow, &$newRowNumbers, &$usedNewGroups) {
            $plan = [];
            $seen = [];
            foreach ($rows as $rowData) {
                $lists = array_values(array_filter((array) ($rowData['lists'] ?? []), fn ($l) => is_array($l)));
                $ids = collect($lists)->flatMap(fn ($l) => (array) ($l['ids'] ?? []))->map(fn ($id) => (int) $id)->filter(fn ($id) => $patterns->has($id));
                if ($ids->isEmpty()) {
                    continue;
                }
                $rowKey = (string) ($rowData['row'] ?? '');
                if (str_starts_with($rowKey, 'new-')) {
                    $row = $newRowNumbers[$rowKey] = $nextRow++;
                } else {
                    $row = (int) $rowKey;
                }
                if ($row < 1) {
                    continue;
                }
                $groupOrder = [];
                $ordered = [];
                foreach ($lists as $list) {
                    $listIds = collect((array) ($list['ids'] ?? []))->map(fn ($id) => (int) $id)
                        ->filter(fn ($id) => $patterns->has($id) && !isset($seen[$id]))->values();
                    if ($listIds->isEmpty()) {
                        continue;
                    }
                    $groupId = $this->resolveGroup($list['group'] ?? 0, $row, $groups, $usedNewGroups);
                    if ($groupId) {
                        $groupOrder[] = $groupId;
                    }
                    foreach ($listIds as $id) {
                        $seen[$id] = true;
                        $ordered[] = $id;
                        $plan[$id] = [$row, $groupId];
                    }
                }
                $plan['__rows'][$row] = [$ordered, $groupOrder];
            }
            $rowPlans = $plan['__rows'] ?? [];
            unset($plan['__rows']);

            // 段・グループを変える。番号は重なりが許されない（ツアー・段・番号で1つ）ので、いったんほかと重ならないマイナスの番号に
            foreach ($plan as $id => [$row, $groupId]) {
                AdminData::query('setlist')->ofTour($this->tourId)->whereKey($id)
                    ->update(['row' => $row, 'group_id' => $groupId, 'order_no' => -1000000 - $id]);
            }
            foreach ($rowPlans as $row => [$ordered, $groupOrder]) {
                PatternOrder::applyDraggedOrder($this->tourId, $row, $ordered, $groupOrder);
            }
            // パターンが無くなった段（グループも消える）
            foreach ($oldRows->diff(array_keys($rowPlans)) as $row) {
                PatternOrder::reorder($this->tourId, $row);
            }
            $this->compactRows();
        });

        // パターンが入った空の段・グループは、もう保存された。残りの空の段は番号を詰めて残す
        foreach ($usedNewGroups as $i) {
            unset($this->newGroups[$i]);
        }
        $keep = [];
        for ($k = 1; $k <= $this->newRows; $k++) {
            if (!isset($newRowNumbers['new-' . $k])) {
                $keep['new-' . $k] = 'new-' . (count($keep) + 1);
            }
        }
        foreach ($this->newGroups as $i => $newGroup) {
            if (str_starts_with((string) $newGroup['row'], 'new-')) {
                if (isset($keep[$newGroup['row']])) {
                    $this->newGroups[$i]['row'] = $keep[$newGroup['row']];
                } else {
                    unset($this->newGroups[$i]);
                }
            }
        }
        $this->newRows = count($keep);
        $this->version++;
    }

    // ドラッグで落としたグループ。0 はグループなし、'pending-N' は「グループを追加」で出したグループ（ここで作る）。ほかの段へ動かしたグループは、その段に移す
    private function resolveGroup($group, int $row, Collection $groups, array &$usedNewGroups): ?int
    {
        if (is_string($group) && preg_match('/^pending-(\d+)$/', $group, $m)) {
            $newGroup = $this->newGroups[(int) $m[1]] ?? null;
            if (!$newGroup) {
                return null;
            }
            $model = AdminData::model('setlistRow');
            $created = $model::create([
                AdminData::column('setlistRow', 'tour_id') => $this->tourId,
                'row' => $row,
                'order_no' => -1000000 - (int) (AdminData::query('setlistRow')->max('id') + 1),
                'title' => (string) $newGroup['title'],
            ]);
            $usedNewGroups[] = (int) $m[1];

            return (int) $created->id;
        }
        $group = $groups->get((int) $group);
        if (!$group) {
            return null;
        }
        if ((int) $group->row !== $row) {
            $group->newQuery()->whereKey($group->id)->update(['row' => $row, 'order_no' => -1000000 - (int) $group->id]);
            $group->row = $row;
        }

        return (int) $group->id;
    }

    // 段の番号を 1 から詰める（パターンが無くなった段を残さない）
    private function compactRows(): void
    {
        $rows = AdminData::query('setlist')->ofTour($this->tourId)->distinct()->orderBy('row')->pluck('row')->map(fn ($r) => (int) $r)->values();
        foreach ($rows as $i => $row) {
            if ($row !== $i + 1) {
                AdminData::query('setlist')->ofTour($this->tourId)->where('row', $row)->update(['row' => $i + 1]);
                $this->groupsQuery()->where('row', $row)->update(['row' => $i + 1]);
            }
        }
    }

    // グループの名前を変える（見出しの鉛筆）
    public function editGroupAction(): Action
    {
        $find = fn (array $arguments) => $this->groupsQuery()->find((int) ($arguments['group'] ?? 0));

        return Action::make('editGroup')
            ->modalHeading('グループ名を編集')
            ->modalWidth('md')
            ->fillForm(fn (array $arguments) => ['title' => $find($arguments)?->title])
            ->form([
                \Filament\Forms\Components\TextInput::make('title')->label('グループ名')->required()->maxLength(255)->autofocus(),
            ])
            ->modalSubmitActionLabel('保存')
            ->action(function (array $data, array $arguments) use ($find) {
                $find($arguments)?->update(['title' => trim((string) $data['title'])]);
                $this->version++;
            });
    }

    // グループを消す（パターンはグループなしに）
    private function deleteGroup(int $groupId): void
    {
        $group = $this->groupsQuery()->find($groupId);
        if (!$group) {
            return;
        }
        AdminData::query('setlist')->ofTour($this->tourId)->where('group_id', $groupId)->update(['group_id' => null]);
        $group->delete();
        PatternOrder::reorder($this->tourId, $group->row);
        $this->version++;
    }

    // 削除の確認（パターンの削除と同じポップアップ）：グループ（パターンはグループなしに）、まだ空のグループ・段
    public function deleteGroupAction(): Action
    {
        return Action::make('deleteGroup')
            ->requiresConfirmation()
            ->modalHeading('グループを削除')
            ->color('danger')
            ->action(fn (array $arguments) => $this->deleteGroup((int) ($arguments['group'] ?? 0)));
    }

    public function removeNewGroupAction(): Action
    {
        return Action::make('removeNewGroup')
            ->requiresConfirmation()
            ->modalHeading('グループを削除')
            ->color('danger')
            ->action(fn (array $arguments) => $this->removeNewGroup((int) ($arguments['index'] ?? -1)));
    }

    public function removeNewRowAction(): Action
    {
        return Action::make('removeNewRow')
            ->requiresConfirmation()
            ->modalHeading('段を削除')
            ->color('danger')
            ->action(fn (array $arguments) => $this->removeNewRow((int) ($arguments['row'] ?? 0)));
    }

    // パターンを複製する（セットリストの一覧の「複製」と同じ：同じ段の最後に置き、タイトルと公演日は空にする）。複製したパターンの編集画面を開く
    public function replicatePatternAction(): Action
    {
        return Action::make('replicatePattern')
            ->action(function (array $arguments) {
                $pattern = AdminData::query('setlist')->ofTour($this->tourId)->find((int) ($arguments['id'] ?? 0));
                if (!$pattern) {
                    return;
                }
                $replica = $pattern->replicate();
                $replica->order_no = (int) AdminData::query('setlist')->ofTour($this->tourId)->where('row', $pattern->row)->max('order_no') + 1;
                $replica->subtitle = null;
                $replica->schedule_dates = null;
                $replica->save();
                $this->redirect(DbSetlistResource::getUrl('edit', ['record' => $replica]));
            });
    }

    // パターンを消す（参加記録も一緒に消えるので、確かめてから）
    public function deletePatternAction(): Action
    {
        return Action::make('deletePattern')
            ->requiresConfirmation()
            ->modalHeading('セットリストを削除')
            ->color('danger')
            ->action(function (array $arguments) {
                $pattern = AdminData::query('setlist')->ofTour($this->tourId)->find((int) ($arguments['id'] ?? 0));
                if (!$pattern) {
                    return;
                }
                $row = $pattern->row;
                $pattern->delete();
                PatternOrder::reorder($this->tourId, $row);
                $this->compactRows();
                $this->version++;
            });
    }
}
