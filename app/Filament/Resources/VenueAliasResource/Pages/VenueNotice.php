<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use App\Filament\Widgets\DataNotices;
use App\Models\VenueAlias;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// 通知の1組（同じ会場かもしれない2つの名前）の画面。会場の別名の編集画面と同じ形。
// 内訳の行を1つチェックすると、その名前が会場名の欄に入る（打ち直してもよい）。そのあと
// ・統合：その名前で書いてある公演（アーティストを分けず全部。（Yuki's Setlists・Database のツアーとスケジュール）を会場名に書き換える
// ・保存：別名の編集画面と同じ。会場名の欄の表記を会場名、組のほかの表記を別名にする（公演はそのまま）
class VenueNotice extends Page implements HasForms, HasTable
{
    use InteractsWithForms;
    use InteractsWithTable;

    protected static string $resource = VenueAliasResource::class;

    protected static string $view = 'filament.venue-aliases.notice';

    public string $pair = '';

    public ?array $data = [];

    // 「＋」で追加した会場名（選択肢に足す）
    public array $addedNames = [];

    // この画面で並べる表記。表記を変更したら変更後の表記に置き換える（組が類似会場名から消えても、この画面で続けられるように）
    public array $pageNames = [];

    public function mount(string $pair): void
    {
        $this->pair = $pair;
        abort_unless((bool) DataNotices::member()?->is_yuki, 403);
        if (!$this->pairsData()) {
            Notification::make()->title('この通知はもうありません')->send();
            $this->redirect(VenueAliasResource::getUrl('notices'));

            return;
        }
        $this->pageNames = collect($this->pairsData())->flatMap(fn ($p) => [$p['a'], $p['b']])->unique()->values()->all();
        $this->form->fill();
    }

    // $pair は組の番号。いくつかの組をまとめるときは「.」でつなぐ
    private function pairsData(): array
    {
        return collect(explode('.', $this->pair))->map(fn ($id) => DataNotices::venuePair(['id' => $id]))->filter()->values()->all();
    }

    private function names(): array
    {
        return $this->pageNames;
    }

    // 表の行の番号（1, 2, …）と名前
    public function namesByKey(): array
    {
        return collect($this->names())->mapWithKeys(fn ($n, $i) => [(string) ($i + 1) => $n])->all();
    }

    public function getTitle(): string
    {
        return implode(' ／ ', $this->names());
    }

    public function getBreadcrumb(): ?string
    {
        return '類似会場名';
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            // 組の表記から選ぶ。ほかの名前にするときは「＋」で追加
            Forms\Components\Select::make('venue')
                ->label('会場名')
                ->options(fn () => collect([...$this->names(), ...$this->addedNames])->unique()->mapWithKeys(fn ($n) => [$n => $n])->all())
                // 入力すると、組の表記に加えて、すでにある会場名（会場の一覧の会場名）からも候補を出す
                ->searchable()->native(false)
                ->searchPrompt('入力して既存の会場名を検索')
                ->getSearchResultsUsing(function (string $search) {
                    $search = trim($search);
                    $own = collect([...$this->names(), ...$this->addedNames])->filter(fn ($n) => mb_stripos($n, $search) !== false);
                    $existing = \App\Models\VenuePrefecture::mains()->where('venue', 'ilike', '%' . addcslashes($search, '%_\\') . '%')
                        ->orderBy('venue')->limit(50)->pluck('venue');

                    return $own->merge($existing)->unique()->mapWithKeys(fn ($n) => [$n => $n])->all();
                })
                ->getOptionLabelUsing(fn ($value) => $value)
                // ボタンの「〜に変更」を欄に合わせる
                ->live()
                ->required()
                ->createOptionForm([Forms\Components\TextInput::make('name')->label('会場名')->required()->maxLength(255)])
                ->createOptionModalHeading('会場名を追加')
                // 組の表記のうち、別名タブの会場名になっているもの
                ->helperText(function () {
                    $registered = VenueAlias::whereIn('venue', $this->names())->distinct()->pluck('venue');
                    $lines = $registered->map(fn ($v) => e('「' . $v . '」はすでに会場名として登録されています。'));

                    return $lines->isEmpty() ? null : new \Illuminate\Support\HtmlString($lines->implode('<br>'));
                })
                ->createOptionUsing(function (array $data): string {
                    $name = trim($data['name']);
                    $this->addedNames[] = $name;

                    return $name;
                }),
        ])->statePath('data');
    }

    private function rows(): array
    {
        return DataNotices::venueRows(['names' => $this->names()]);
    }

    public function table(Table $table): Table
    {
        // 名前を表の行にする
        $names = $this->names() ?: [''];
        $sub = DB::query()->fromRaw('(values ' . implode(', ', array_fill(0, count($names), '(?::int, ?::text)')) . ') as t(id, alias)',
            collect($names)->flatMap(fn ($n, $i) => [$i + 1, $n])->all())->select('id', 'alias');
        $details = collect($this->rows())->groupBy('name')
            ->map(fn ($rows) => $rows->groupBy('where')->map(fn ($r) => $r->groupBy(fn ($x) => (string) ($x['artist'] ?? ''))->sortKeys()->map(fn ($y) => $y->map(fn ($x) => ['text' => $x['label'], 'url' => $x['url'] ?? null])->all())->all())->all())->all();

        return $table
            // 表の呼び名（無いと英語のモデル名 venue alias が出る）
            ->modelLabel('表記')->pluralModelLabel('表記')
            ->query(fn () => VenueAlias::query()->fromSub($sub, 'venue_aliases'))
            ->columns([
                Tables\Columns\TextColumn::make('alias')->label('表記')->weight('bold')->wrap()->verticalAlignment(\Filament\Support\Enums\VerticalAlignment::Start),
                Tables\Columns\TextColumn::make('breakdown')
                    ->label('公演')
                    ->html()
                    ->wrap()
                    ->state(fn (VenueAlias $record) => VenueAliasResource::breakdownHtml($details[$record->alias] ?? [])),
            ])
            ->bulkActions([
                // ボタンは「（会場名の欄）に変更」
                Tables\Actions\BulkAction::make('unify')
                    ->label(fn () => filled(trim((string) ($this->data['venue'] ?? ''))) ? '「' . trim((string) $this->data['venue']) . '」に変更' : '変更')
                    ->icon('heroicon-o-arrows-pointing-in')
                    ->requiresConfirmation()
                    ->modalHeading('変更')
                    ->modalDescription(function (Collection $records) {
                        $target = trim((string) ($this->data['venue'] ?? ''));
                        $others = array_values(array_diff($records->pluck('alias')->all(), [$target]));

                        if ($target === '') {
                            return '会場名を入力してください';
                        }
                        if (!$others) {
                            return '会場名と異なる表記を選択してください';
                        }

                        return new \Illuminate\Support\HtmlString(e('「' . implode('」「', $others) . '」を「' . $target . '」に変更します。') . '<br>よろしいですか？');
                    })
                    ->modalSubmitActionLabel('変更')
                    ->action(fn (Collection $records) => $this->unify($records->pluck('alias')->all())),
            ])
            ->defaultSort('id')
            ->paginated(false);
    }

    private function unify(array $names): void
    {
        // チェックした表記の公演を、会場名の欄の表記に書き換える
        $target = trim($this->form->getState()['venue']);
        $names = array_values(array_diff($names, [$target]));
        if (!$names) {
            Notification::make()->title('会場名と異なる表記を選択してください')->danger()->send();

            return;
        }
        // 別名の編集画面の「変更」と同じ範囲で書き換える（参加記録・マイページのライブも）。表に出ている書き方（空白などの違い）も一緒に
        $rows = array_filter($this->rows(), fn ($r) => in_array($r['name'], $names, true));
        $spellings = array_values(array_unique([...$names, ...array_column($rows, 'venue')]));
        $changed = \App\Support\VenueUnifier::rewrite($spellings, $target);
        \App\Models\VenueUnifyLog::record($target, array_values(array_diff($spellings, [$target])), $changed);
        // 未使用になった表記は別名の組から外す
        VenueAlias::detachUnused($spellings, $target);
        Notification::make()->title("「{$target}」に変更しました（{$changed}件 更新しました）")->success()->send();
        // 変更した表記を変更後の表記に置き換える
        $this->pageNames = collect($this->pageNames)->map(fn ($n) => in_array($n, $spellings, true) ? $target : $n)->unique()->values()->all();
        $this->afterChange($target);
    }

    // 保存（確認のダイアログを出す）
    public function saveAction(): \Filament\Actions\Action
    {
        return \Filament\Actions\Action::make('save')
            ->label('保存')
            ->requiresConfirmation()
            ->modalHeading('保存')
            ->modalDescription(function () {
                $target = trim((string) ($this->data['venue'] ?? ''));
                if ($target === '') {
                    return '会場名を入力してください';
                }

                return new \Illuminate\Support\HtmlString(e('「' . implode('」「', array_diff($this->names(), [$target])) . '」を「' . $target . '」の別名として保存します。') . '<br>よろしいですか？');
            })
            ->modalSubmitActionLabel('保存')
            ->action(fn () => $this->save());
    }

    // 保存（別名の編集画面と同じ）：会場名の欄の表記を会場名にし、組のほかの表記をその別名にする。公演の会場名は変えない
    private function save(): void
    {
        $target = trim($this->form->getState()['venue']);
        $names = array_values(array_diff($this->names(), [$target]));
        if ($errors = VenueAlias::conflicts($target, $names)) {
            Notification::make()->title('保存できません')->body(implode("\n", $errors))->danger()->send();

            return;
        }
        VenueAlias::saveGroup($target, $names);
        Notification::make()->title('「' . implode('」「', $names) . "」を「{$target}」の別名として保存しました")->success()->send();
        // 会場名を決めた会場の画面（別名タブの編集画面）へ
        $record = VenueAlias::where('venue', $target)->orderBy('id')->first();
        if ($record) {
            $this->redirect(VenueAliasResource::getUrl('edit', ['record' => $record->id]));

            return;
        }
        $this->afterChange();
    }

    // 別の会場とする（確認のダイアログを出す）
    public function markDifferentAction(): \Filament\Actions\Action
    {
        return \Filament\Actions\Action::make('markDifferent')
            ->label('別の会場とする')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('別の会場とする')
            ->modalDescription(fn () => new \Illuminate\Support\HtmlString(e('「' . implode('」「', $this->names()) . '」を別の会場とします。') . '<br>よろしいですか？'))
            ->modalSubmitActionLabel('別の会場とする')
            ->action(fn () => $this->markDifferent());
    }

    // この画面の組を類似会場名から消す（通知の × と同じ。データはそのまま）
    private function markDifferent(): void
    {
        $user = DataNotices::member();
        if ($user) {
            foreach ($this->pairsData() as $p) {
                \App\Models\MyPageNoticeRead::mark($user->id, 'venuepair:' . \App\Support\VenueMismatch::pairId($p['a'], $p['b']));
            }
        }
        Notification::make()->title('別の会場としました')->success()->send();
        $this->redirect(VenueAliasResource::getUrl('notices'));
    }

    // この画面の表記どうしの組が類似会場名のタブから外れたら一覧へ。残っていれば画面はそのまま
    // （表記を変更すると組の番号が変わるので、今の表記の組の番号にして URL も合わせる）
    // $target：変更先の会場名。組が外れたとき、その会場が別名タブにあればその会場の画面へ（無ければ一覧）
    private function afterChange(?string $target = null): void
    {
        $ids = collect(DataNotices::entriesFor(DataNotices::member()))
            ->where('type', 'venuepair')
            ->filter(fn ($e) => in_array($e['a'], $this->pageNames, true) && in_array($e['b'], $this->pageNames, true))
            ->map(fn ($e) => \App\Support\VenueMismatch::pairId($e['a'], $e['b']))
            ->unique()->values();
        if ($ids->isEmpty()) {
            $record = $target !== null ? VenueAlias::where('venue', $target)->orderBy('id')->first() : null;
            $this->redirect($record ? VenueAliasResource::getUrl('edit', ['record' => $record->id]) : VenueAliasResource::getUrl('notices'));

            return;
        }
        $pair = $ids->implode('.');
        if ($pair !== $this->pair) {
            $this->pair = $pair;
            $this->js('history.replaceState(null, "", ' . json_encode(VenueAliasResource::getUrl('notice', ['pair' => $pair])) . ')');
        }
        $this->deselectAllTableRecords();
    }
}
