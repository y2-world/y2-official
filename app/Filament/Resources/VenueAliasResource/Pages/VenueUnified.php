<?php

namespace App\Filament\Resources\VenueAliasResource\Pages;

use App\Filament\Resources\VenueAliasResource;
use App\Models\VenueUnifyLog;
use Filament\Resources\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

// 会場の別名の「統合済み」タブ：統合した記録（新しい順）
class VenueUnified extends Page implements HasTable
{
    use InteractsWithTable;

    // 検索語を URL に持つ（タブを変えても検索を残す）
    #[\Livewire\Attributes\Url]
    public $tableSearch = '';

    protected static string $resource = VenueAliasResource::class;

    protected static string $view = 'filament.venue-aliases.unified';

    protected static ?string $title = '会場の別名';

    public function getBreadcrumb(): ?string
    {
        return '統合済み';
    }

    public function getSubheading(): ?\Illuminate\Contracts\Support\Htmlable
    {
        return view('filament.venue-aliases.tabs', ['active' => 'unified', 'search' => $this->tableSearch]);
    }

    public function table(Table $table): Table
    {
        return $table
            // 表の呼び名（無いと英語のモデル名 venue alias が出る）
            ->modelLabel('統合の記録')->pluralModelLabel('統合の記録')
            ->query(VenueUnifyLog::query())
            ->columns([
                Tables\Columns\TextColumn::make('target')->label('会場名')->searchable()->wrap(),
                Tables\Columns\TextColumn::make('names')->label('変更した表記')
                    ->state(fn (VenueUnifyLog $record) => collect($record->names)->map(fn ($n) => e($n))->implode('<br>'))
                    ->html()->wrap(),
                Tables\Columns\TextColumn::make('changed')->label('件数')->alignCenter(),
                Tables\Columns\TextColumn::make('created_at')->label('日時')->dateTime('Y.m.d H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('統合した記録はありません')
            ->paginated([25, 50, 100, 'all']);
    }
}
