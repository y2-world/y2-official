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
        return $table
            // 表の呼び名（無いと英語のモデル名 venue alias が出る）
            ->modelLabel('別名')->pluralModelLabel('別名')
            ->query(fn () => VenueAlias::query()->whereIn('id', VenueUnifier::unusedAliasIds()))
            ->columns([
                Tables\Columns\TextColumn::make('venue')->label('会場名')->sortable()->searchable()->wrap(),
                Tables\Columns\TextColumn::make('alias')->label('別名')->searchable()->wrap(),
            ])
            ->actions([
                // その会場の画面（会場の別名の編集画面）
                Tables\Actions\Action::make('edit')->label('編集')->icon('heroicon-m-pencil-square')
                    ->url(fn (VenueAlias $record) => VenueAliasResource::getUrl('edit', ['record' => VenueAlias::where('venue', $record->venue)->orderBy('id')->value('id') ?? $record->id])),
                Tables\Actions\DeleteAction::make()
                    ->modalHeading('別名を削除')
                    ->modalDescription(fn (VenueAlias $record) => '「' . $record->venue . '」の別名「' . $record->alias . '」を削除します。よろしいですか？'),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make()
                    ->label('削除')
                    ->modalHeading('選択中の別名を削除')
                    ->modalDescription('選択した別名を削除します。よろしいですか？'),
            ])
            ->defaultSort('venue')
            ->emptyStateHeading('未使用の別名はありません')
            ->paginated([25, 50, 100, 'all']);
    }
}
