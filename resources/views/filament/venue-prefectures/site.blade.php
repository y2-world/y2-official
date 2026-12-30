{{-- サイトで表示：同じ会場で共通なので1つ（行の真ん中）。リンク先が1つならそのまま開く、2つ以上なら選ぶ画面。
     別名の組の会場は「別名」：会場の別名の編集画面（表記ごとの公演から、特定の表記を直せる） --}}
@php($record = $getRecord())
@php($links = \App\Filament\Resources\VenuePrefectureResource::siteLinksFor($record, $getLivewire()))
@php($aliasId = ($getLivewire()->activeTab ?? null) === 'unused' ? null : \App\Models\VenueAlias::where('venue', \App\Models\VenueAlias::resolve($record->venue))->orderBy('id')->value('id'))
<div class="venue-buttons px-3 py-4" style="display: flex; flex-direction: column; gap: 0.5rem;">
    @if ($aliasId)
        <x-filament::link :href="\App\Filament\Resources\VenueAliasResource::getUrl('edit', ['record' => $aliasId])" color="gray" icon="heroicon-o-arrows-right-left" size="sm">別名</x-filament::link>
    @endif
    @if (count($links) === 1)
        <x-filament::link :href="reset($links)" target="_blank" color="gray" icon="heroicon-o-arrow-top-right-on-square" size="sm">サイトで表示</x-filament::link>
    @elseif (count($links) > 1)
        <x-filament::link tag="button" color="gray" icon="heroicon-o-arrow-top-right-on-square" size="sm"
            wire:click="mountTableAction('viewPage', '{{ $record->getKey() }}')">サイトで表示</x-filament::link>
    @endif
</div>
