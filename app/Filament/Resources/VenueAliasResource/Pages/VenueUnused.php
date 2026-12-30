<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use App\Models\VenueAlias;
use App\Support\VenueUnifier;
use Filament\Resources\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

// 会場の別名の「未使用」タブ：Yuki's Setlists・Database・参加記録のどれにも使われていない別名（内訳が「使われていません」のもの）。
// 1行に1つの別名。削除・選んでまとめて削除ができる
class VenueUnused extends Page implements HasTable
{
    use InteractsWithTable;

    // 検索語を URL に持つ（タブを変えても検索を残す）
    #[\Livewire\Attributes\Url]
    public $tableSearch = '';

    protected static string $resource = VenueAliasResource::class;

    protected static string $view = 'filament.venue-aliases.unused';

    protected static ?string $title = '会場の別名';

    public function getBreadcrumb(): ?string
    {
        return '未使用';
    }

    // 一覧の上のタブ（ほかの一覧と同じくまん中に出すため、見出しではなく AdminPanelProvider の差し込みで出す）
    public const VENUE_TAB = 'unused';

    public function table(Table $table): Table
    {
        // 未使用の会場名の組の行（組の最初の行）。それ以外の行は未使用の別名
        $isMain = fn (VenueAlias $record) => in_array($record->id, VenueUnifier::unusedMainIds(), true);

        return $table
            // 表の呼び名（無いと英語のモデル名 venue alias が出る）
            ->modelLabel('別名')->pluralModelLabel('別名')
            ->query(fn () => VenueAlias::query()->whereIn('id', [...VenueUnifier::unusedAliasIds(), ...VenueUnifier::unusedMainIds()]))
            ->columns([
                Tables\Columns\TextColumn::make('venue')->label('会場名')->sortable()->searchable()->wrap(),
                // 未使用の会場名の組は、その組の別名を全部
                Tables\Columns\TextColumn::make('alias')->label('別名')->searchable()->wrap()->html()
                    ->state(fn (VenueAlias $record) => $isMain($record)
                        ? VenueAlias::where('venue', $record->venue)->orderBy('id')->pluck('alias')->map(fn ($a) => e($a))->implode('<br>')
                        : e($record->alias)),
                Tables\Columns\TextColumn::make('unused_kind')->label('未使用')
                    ->state(fn (VenueAlias $record) => $isMain($record) ? '会場名' : '別名'),
            ])
            ->actions([
                // 会場名が未使用の組：別名から会場名を選び直す（未使用の会場名は組から外す）
                Tables\Actions\Action::make('chooseVenue')->label('会場名を選択')->icon('heroicon-m-check-circle')
                    ->visible($isMain)
                    ->modalHeading('会場名を選択')
                    ->modalDescription(fn (VenueAlias $record) => '「' . $record->venue . '」はどの公演にも使われていません。別名から会場名を選択してください。「' . $record->venue . '」は組から外します。')
                    ->form(fn (VenueAlias $record) => [
                        \Filament\Forms\Components\Select::make('venue')->label('会場名')
                            ->options(VenueAlias::where('venue', $record->venue)->orderBy('id')->pluck('alias', 'alias')->all())
                            ->native(false)->required(),
                    ])
                    ->modalSubmitActionLabel('保存')
                    ->action(function (VenueAlias $record, array $data) {
                        $old = $record->venue;
                        $chosen = $data['venue'];
                        $others = VenueAlias::where('venue', $old)->pluck('alias')->reject(fn ($a) => $a === $chosen)->values()->all();
                        \Illuminate\Support\Facades\DB::transaction(function () use ($old, $chosen, $others) {
                            VenueAlias::where('venue', $old)->delete();
                            if ($others) {
                                VenueAlias::saveGroup($chosen, $others);
                            }
                        });
                        VenueAlias::flushCache();
                        \Filament\Notifications\Notification::make()->title("会場名を「{$chosen}」にしました")->success()->send();
                    }),
                // その会場の画面（会場の別名の編集画面）
                Tables\Actions\Action::make('edit')->label('編集')->icon('heroicon-m-pencil-square')
                    ->url(fn (VenueAlias $record) => VenueAliasResource::getUrl('edit', ['record' => VenueAlias::where('venue', $record->venue)->orderBy('id')->value('id') ?? $record->id])),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (VenueAlias $record) => !$isMain($record))
                    ->modalHeading('別名を削除')
                    ->modalDescription(fn (VenueAlias $record) => '「' . $record->venue . '」の別名「' . $record->alias . '」を削除します。よろしいですか？'),
            ])
            ->bulkActions([
                // 未使用の別名だけ削除する（未使用の会場名の組の行は消さない）
                Tables\Actions\BulkAction::make('delete')
                    ->label('削除')->icon('heroicon-m-trash')->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('選択中の別名を削除')
                    ->modalDescription('選択した別名を削除します。よろしいですか？')
                    ->modalSubmitActionLabel('削除')
                    ->action(function (\Illuminate\Support\Collection $records) {
                        $ids = $records->pluck('id')->intersect(VenueUnifier::unusedAliasIds())->diff(VenueUnifier::unusedMainIds())->values()->all();
                        VenueAlias::whereIn('id', $ids)->delete();
                        VenueAlias::flushCache();
                        \Filament\Notifications\Notification::make()->title(count($ids) . '件を削除しました')->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->defaultSort('venue')
            ->emptyStateHeading('未使用の別名はありません')
            ->paginated([25, 50, 100, 'all']);
    }
}
