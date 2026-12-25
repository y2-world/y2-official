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
class VenueNotice extends Page implements HasForms, HasTable
{
    use InteractsWithForms;
    use InteractsWithTable;

    protected static string $resource = VenueAliasResource::class;

    protected static string $view = 'filament.venue-aliases.notice';

    public string $pair = '';

    public ?array $data = [];

    public function mount(string $pair): void
    {
        $this->pair = $pair;
        abort_unless((bool) DataNotices::member()?->is_yuki, 403);
        if (!$this->pairsData()) {
            Notification::make()->title('この通知はもうありません')->send();
            $this->redirect(VenueAliasResource::getUrl('notices'));

            return;
        }
        $this->form->fill();
    }

    // $pair は組の番号。いくつかの組をまとめるときは「.」でつなぐ
    private function pairsData(): array
    {
        return collect(explode('.', $this->pair))->map(fn ($id) => DataNotices::venuePair(['id' => $id]))->filter()->values()->all();
    }

    private function names(): array
    {
        return collect($this->pairsData())->flatMap(fn ($p) => [$p['a'], $p['b']])->unique()->values()->all();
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
        return '会場名未設定';
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('venue')
                ->label('会場名')
                ->datalist(fn () => $this->names())
                ->required()
                ->maxLength(255),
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
            ->query(fn () => VenueAlias::query()->fromSub($sub, 'venue_aliases'))
            ->heading('内訳')
            ->columns([
                Tables\Columns\TextColumn::make('alias')->label('表記')->weight('bold')->wrap()->verticalAlignment(\Filament\Support\Enums\VerticalAlignment::Start),
                Tables\Columns\TextColumn::make('breakdown')
                    ->label('公演')
                    ->html()
                    ->wrap()
                    ->state(fn (VenueAlias $record) => VenueAliasResource::breakdownHtml($details[$record->alias] ?? [])),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('unify')
                    ->label('統合')
                    ->icon('heroicon-o-arrows-pointing-in')
                    ->requiresConfirmation()
                    ->modalHeading('統合')
                    ->modalDescription(function () {
                        $target = trim((string) ($this->data['venue'] ?? ''));
                        $others = array_values(array_diff($this->names(), [$target]));

                        return $target === ''
                            ? '会場名を入れてください'
                            : new \Illuminate\Support\HtmlString(e('「' . implode('」「', $others) . '」を「' . $target . '」に統合します。') . '<br>よろしいですか？');
                    })
                    ->modalSubmitActionLabel('統合')
                    ->action(fn (Collection $records) => $this->unify($records->pluck('alias')->all())),
            ])
            ->defaultSort('id')
            ->paginated(false);
    }

    private function unify(array $names): void
    {
        // 会場名の欄の名前と違う名前の公演を、すべて会場名に書き換える（チェックは会場名を選ぶため）
        $target = trim($this->form->getState()['venue']);
        $rows = array_filter($this->rows(), fn ($r) => $r['name'] !== $target);
        $changed = DataNotices::rewriteVenueRows(array_values($rows), $target);
        \App\Models\VenueUnifyLog::record($target, array_values(array_unique(array_column($rows, 'name'))), $changed);
        Notification::make()->title("{$changed}件 書き換えました")->success()->send();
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

    // この画面の組を会場名未設定から消す（通知の × と同じ。データはそのまま）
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

    // 組が通知から消えたら一覧へ。残っていれば画面はそのまま
    private function afterChange(): void
    {
        if (!$this->pairsData()) {
            $this->redirect(VenueAliasResource::getUrl('notices'));

            return;
        }
        $this->deselectAllTableRecords();
    }
}
