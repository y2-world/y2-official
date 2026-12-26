{{-- サイトで表示：同じ会場で共通なので1つ（行の真ん中）。リンク先が1つならそのまま開く、2つ以上なら選ぶ画面 --}}
@php($record = $getRecord())
@php($links = \App\Filament\Resources\VenuePrefectureResource::siteLinksFor($record, $getLivewire()))
<div class="venue-buttons px-3 py-4">
    @if (count($links) === 1)
        <x-filament::link :href="reset($links)" target="_blank" color="gray" icon="heroicon-o-arrow-top-right-on-square" size="sm">サイトで表示</x-filament::link>
    @elseif (count($links) > 1)
        <x-filament::link tag="button" color="gray" icon="heroicon-o-arrow-top-right-on-square" size="sm"
            wire:click="mountTableAction('viewPage', '{{ $record->getKey() }}')">サイトで表示</x-filament::link>
    @endif
</div>
