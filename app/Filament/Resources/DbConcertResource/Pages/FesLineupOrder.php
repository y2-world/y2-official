<?php

namespace App\Filament\Resources\DbConcertResource\Pages;

use App\Filament\Resources\DbConcertResource;
use App\Models\DbConcert;
use App\Support\AdminData;
use App\Support\FesLineup;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;

// フェスの出演順（日ごと）をドラッグで並べる。ライブのページの出演者のボタンはこの順（出た日 → その日の出演順）
class FesLineupOrder extends Page
{
    use InteractsWithRecord;

    protected static string $resource = DbConcertResource::class;

    protected static string $view = 'filament.pages.fes-lineup-order';

    public function mount(int | string $record): void
    {
        // フェスの出演者のボタンは公式（Database）のライブだけ
        abort_if(AdminData::isMember(), 403);
        $this->record = $this->resolveRecord($record);
        abort_unless($this->record instanceof DbConcert, 404);
    }

    public function getTitle(): string
    {
        return '出演順を並べ替え：' . $this->record->title;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('back')
                ->label('ライブの編集に戻る')
                ->icon('heroicon-o-arrow-left')
                ->url(DbConcertResource::getUrl('edit', ['record' => $this->record->getKey()])),
        ];
    }

    public function getDays(): array
    {
        return FesLineup::days($this->record);
    }

    // ドラッグを離したときに、その日の順を保存する
    public function saveDay(string $date, array $concertIds): void
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return;
        }
        FesLineup::saveDay($this->record, $date, $concertIds);
        Notification::make()->title('出演順を保存しました')->success()->send();
    }
}
