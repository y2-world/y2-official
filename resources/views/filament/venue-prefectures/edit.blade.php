{{-- 書き方ごとの「編集」（会場の欄の行とそろえる） --}}
<div class="px-3 py-2 text-sm">
    @foreach (\App\Filament\Resources\VenuePrefectureResource::members($getRecord(), $getLivewire()) as $member)
        <div class="venue-line">
            <x-filament::link tag="button" icon="heroicon-m-pencil-square" size="sm"
                wire:click="mountTableAction('edit', '{{ $member['id'] }}')">編集</x-filament::link>
        </div>
    @endforeach
</div>
