<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use App\Models\VenueAlias;
use App\Support\VenueUnifier;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

// 1つの会場の編集画面。record はその会場の行のどれか。
// 会場名の下に内訳（別名ごとの表）。行を選んで「統合」：その書き方を、データ（Yuki's Setlists の公演・
// Database のツアーとスケジュール・参加記録）の方で会場名にそろえ、その別名は消す。選ばなかった別名（旧名など）は残る
class EditVenueAlias extends EditRecord implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = VenueAliasResource::class;

    protected static string $view = 'filament.venue-aliases.edit';

    private ?array $detailsCache = null;

    // 「＋」で追加した会場名（選択肢に足す）
    public array $addedNames = [];

    public function getTitle(): string
    {
        return $this->getRecord()->venue;
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            // 会場名・別名から選ぶ。ほかの名前にするときは「＋」で追加（類似会場名の組の画面と同じ）
            Forms\Components\Select::make('venue')
                ->label('会場名')
                ->options(fn () => collect([...$this->allNames(), ...$this->addedNames])->unique()->mapWithKeys(fn ($n) => [$n => $n])->all())
                ->searchable()->native(false)
                // ボタンの「〜に変更」を欄に合わせる
                ->live()
                ->required()
                ->createOptionForm([Forms\Components\TextInput::make('name')->label('会場名')->required()->maxLength(255)])
                ->createOptionModalHeading('会場名を追加')
                ->createOptionUsing(function (array $data): string {
                    $name = trim($data['name']);
                    $this->addedNames[] = $name;

                    return $name;
                })
                ->rules([fn () => function (string $attribute, $value, \Closure $fail) {
                    foreach (VenueAlias::conflicts((string) $value, $this->aliasesAfterRename((string) $value), $this->getRecord()->venue) as $message) {
                        $fail($message);
                    }
                }]),
        ])->columns(1);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ['venue' => $this->getRecord()->venue];
    }

    private function aliasNames(): array
    {
        return VenueAlias::where('venue', $this->getRecord()->venue)->orderBy('alias')->pluck('alias')->all();
    }

    // 会場名を別名の表記に変えたときは入れ替える（新しい会場名は別名から外し、前の会場名を別名にする）
    private function aliasesAfterRename(string $newVenue): array
    {
        $newVenue = trim($newVenue);
        $old = $this->getRecord()->venue;
        $aliases = array_diff($this->aliasNames(), [$newVenue]);
        if ($newVenue !== $old) {
            $aliases[] = $old;
        }

        return array_values(array_unique($aliases));
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        VenueAlias::saveGroup($data['venue'], $this->aliasesAfterRename($data['venue']), $record->venue);

        return $this->savedRecord = VenueAlias::where('venue', trim($data['venue']))->orderBy('id')->first();
    }

    // 保存した会場の行（入れ替えると行の id が変わる）
    private ?VenueAlias $savedRecord = null;

    // 保存したら一覧に戻らず、保存後のこの会場の画面を開き直す（別名が無くなったときだけ一覧）
    protected function getRedirectUrl(): ?string
    {
        return $this->savedRecord ? VenueAliasResource::getUrl('edit', ['record' => $this->savedRecord->id]) : VenueAliasResource::getUrl('index');
    }

    private function details(): array
    {
        // 会場名そのものの内訳も
        return $this->detailsCache ??= VenueUnifier::details(array_values(array_unique([$this->getRecord()->venue, ...$this->aliasNames()])));
    }

    public function table(Table $table): Table
    {
        return $table
            // 表の呼び名（無いと英語のモデル名 venue alias が出る）
            ->modelLabel('別名')->pluralModelLabel('別名')
            // 1行目は会場名そのもの（id 0）、その下に別名。チェックした行を統合・別の会場とする（会場名の欄はチェックでは変わらない）
            ->query(fn () => VenueAlias::query()->fromSub(
                \Illuminate\Support\Facades\DB::query()->fromRaw('(select 0 as id, ?::text as alias, ?::text as venue union all select id, alias, venue from venue_aliases where venue = ?) as t', [$this->getRecord()->venue, $this->getRecord()->venue, $this->getRecord()->venue])->select('id', 'alias', 'venue'),
                'venue_aliases'
            ))
            ->columns([
                Tables\Columns\TextColumn::make('alias')->label('表記')
                    ->description(fn (VenueAlias $record) => (int) $record->id === 0 ? '会場名' : null)
                    ->weight('bold')->wrap()->verticalAlignment(\Filament\Support\Enums\VerticalAlignment::Start),
                // Database などの場所 ＞ アーティスト名 ＞ 日付　ツアー名
                Tables\Columns\TextColumn::make('breakdown')
                    ->label('公演')
                    ->html()
                    ->wrap()
                    ->state(function (VenueAlias $record) {
                        return VenueAliasResource::breakdownHtml($this->details()[$record->alias] ?? []);
                    }),
            ])
            ->bulkActions([
                // ボタンは「（会場名の欄）に変更」
                Tables\Actions\BulkAction::make('unify')
                    ->label(fn () => filled(trim((string) ($this->data['venue'] ?? ''))) ? '「' . trim((string) $this->data['venue']) . '」に変更' : '変更')
                    ->icon('heroicon-o-arrows-pointing-in')
                    ->requiresConfirmation()
                    ->modalHeading('変更')
                    // チェックした表記を、会場名の欄の表記にそろえる（会場名の欄はチェックでは変わらない）
                    ->modalDescription(function (Collection $records) {
                        $target = trim((string) ($this->data['venue'] ?? ''));
                        $names = collect($this->unifyNames($records->pluck('alias')->all(), $target));

                        return $target === '' ? '会場名を入力してください'
                            : ($names->isEmpty() ? '会場名と異なる表記を選択してください'
                            : new \Illuminate\Support\HtmlString(e('「' . $names->implode('」「') . '」を「' . $target . '」に変更します。') . '<br>よろしいですか？'));
                    })
                    ->modalSubmitActionLabel('変更')
                    ->action(fn (Collection $records) => $this->unify($records->pluck('alias')->all())),
                // 別の会場とする：ボタンは画面の下（キャンセルの隣）。表の上のボタンは隠し、下のボタンから押す
                Tables\Actions\BulkAction::make('separate')
                    ->label('別の会場とする')
                    ->color('gray')
                    ->extraAttributes(['data-separate-action' => true, 'style' => 'display:none'])
                    ->requiresConfirmation()
                    ->modalHeading('別の会場とする')
                    ->modalDescription(function (Collection $records) {
                        $names = $records->filter(fn ($r) => (int) $r->id !== 0)->pluck('alias');

                        return $names->isEmpty() ? '会場名の行は除外できません。別名の行を選択してください'
                            : new \Illuminate\Support\HtmlString(e('「' . $names->implode('」「') . '」を別の会場とします。') . '<br>よろしいですか？');
                    })
                    ->modalSubmitActionLabel('別の会場とする')
                    ->action(fn (Collection $records) => $this->separate($records->filter(fn ($r) => (int) $r->id !== 0)->pluck('alias')->all())),
            ])
            ->defaultSort(fn ($query) => $query->orderByRaw('(id = 0) desc')->orderBy('alias'))
            ->paginated(false);
    }

    // 会場名と別名（表の行の名前すべて）
    private function allNames(): array
    {
        return array_values(array_unique([$this->getRecord()->venue, ...$this->aliasNames()]));
    }

    // 表の行の番号（会場名は 0、別名はその id）と表記
    public function namesByKey(): array
    {
        return ['0' => $this->getRecord()->venue] + VenueAlias::where('venue', $this->getRecord()->venue)->pluck('alias', 'id')->mapWithKeys(fn ($a, $id) => [(string) $id => $a])->all();
    }

    // 会場名の欄の表記に、ほかの表記（会場名・別名）の公演をすべて書き換え、会場名をその表記にする。書き換えた別名は消す
    // 書き換える表記：チェックした別名。会場名の欄を今の会場名と違う表記にしたときは、今の会場名も
    private function unifyNames(array $selected, string $target): array
    {
        // チェックした行だけ（会場名の欄と同じ表記は除く）。チェックしていない今の会場名は書き換えない
        return array_values(array_unique(array_diff($selected, [$target])));
    }

    // チェックした表記の公演を会場名の欄の表記に書き換え、書き換えた表記は別名から消す。チェックしなかった表記（今の会場名・旧名など）は別名として残る。
    // 会場名はその欄の表記になる
    private function unify(array $selected): void
    {
        $venue = $this->getRecord()->venue;
        $target = trim((string) ($this->data['venue'] ?? ''));
        $names = $this->unifyNames($selected, $target);
        if ($target === '' || !$names) {
            Notification::make()->title($target === '' ? '会場名を入力してください' : '会場名と異なる表記を選択してください')->danger()->send();

            return;
        }
        $changed = VenueUnifier::rewrite($names, $target);
        \App\Models\VenueUnifyLog::record($target, $names, $changed);
        $left = array_values(array_diff([$venue, ...$this->aliasNames()], $names, [$target]));
        VenueAlias::where('venue', $venue)->delete();
        if ($left) {
            VenueAlias::saveGroup($target, $left, $venue);
        }
        Notification::make()->title("「{$target}」に変更しました（{$changed}件 更新しました）")->success()->send();
        // 別名が残れば、その会場の画面。残らなければ一覧へ
        $record = VenueAlias::where('venue', $target)->orderBy('id')->first();
        $this->redirect($record ? VenueAliasResource::getUrl('edit', ['record' => $record->id]) : VenueAliasResource::getUrl('index'));
    }

    // 別名を外して別の会場にする。類似会場名に、この会場名との組として出ないよう「確認済み」の印を付ける
    private function separate(array $names): void
    {
        if (!$names) {
            return;
        }
        $venue = $this->getRecord()->venue;
        VenueAlias::where('venue', $venue)->whereIn('alias', $names)->delete();
        $user = \App\Filament\Widgets\DataNotices::member();
        if ($user) {
            foreach ($names as $name) {
                \App\Models\MyPageNoticeRead::mark($user->id, 'venuepair:' . \App\Support\VenueMismatch::pairId($name, $venue));
            }
        }
        Notification::make()->title('「' . implode('」「', $names) . '」を別の会場としました')->success()->send();
        $record = VenueAlias::where('venue', $venue)->orderBy('id')->first();
        $this->redirect($record ? VenueAliasResource::getUrl('edit', ['record' => $record->id]) : VenueAliasResource::getUrl('index'));
    }

    protected function getHeaderActions(): array
    {
        return [
            // 公開側でこの会場を見られるページ（Database はこの会場に出たアーティストごと、Yuki's Setlists）。
            // 1つならそのまま開く。2つ以上なら押すと一覧から選ぶ
            ...(count($links = VenueUnifier::siteLinks($this->allNames())) === 1
                ? [Actions\Action::make('viewPage')->label('サイトで表示')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->url(reset($links))->openUrlInNewTab()]
                : [Actions\ActionGroup::make(collect($links)
                    ->map(fn ($url, $label) => Actions\Action::make('viewPage' . md5($label))->label($label)->url($url)->openUrlInNewTab())
                    ->values()->all())
                    ->label('サイトで表示')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->button()
                    ->visible($links !== [])]),
            Actions\DeleteAction::make()
                ->modalDescription(fn () => '「' . $this->getRecord()->venue . '」の別名をすべて削除します')
                ->using(fn () => VenueAlias::where('venue', $this->getRecord()->venue)->delete()),
        ];
    }
}
