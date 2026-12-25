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

    public function getSubheading(): ?\Illuminate\Contracts\Support\Htmlable
    {
        return view('filament.venue-aliases.tabs', ['active' => 'unused', 'search' => $this->tableSearch]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => VenueAlias::query()->whereIn('id', VenueUnifier::unusedAliasIds()))
            ->columns([
                Tables\Columns\TextColumn::make('venue')->label('会場名')->sortable()->searchable()->wrap(),
                Tables\Columns\TextColumn::make('alias')->label('別名')->searchable()->wrap(),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make()
                    ->modalDescription(fn (VenueAlias $record) => '「' . $record->venue . '」の別名「' . $record->alias . '」を消します。よろしいですか？'),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make()
                    ->modalDescription('選んだ別名を消します。よろしいですか？'),
            ])
            ->defaultSort('venue')
            ->emptyStateHeading('未使用の別名はありません')
            ->paginated([25, 50, 100, 'all']);
    }
}
