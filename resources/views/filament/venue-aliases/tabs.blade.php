{{-- 会場の別名の一覧の上のタブ：別名 / 類似会場名（通知の、同じ会場かもしれない名前の組） / 未使用（どこにも使われていない別名） --}}
@php $noticeCount = \App\Filament\Widgets\DataNotices::venuePairCount(\App\Filament\Widgets\DataNotices::member()); @endphp
@php $q = filled($search ?? null) ? ['tableSearch' => $search] : []; @endphp
<x-filament::tabs>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('index', $q)" :active="$active === 'aliases'">別名</x-filament::tabs.item>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('notices', $q)" :active="$active === 'notices'" :badge="$noticeCount ?: null">類似会場名</x-filament::tabs.item>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('unused', $q)" :active="$active === 'unused'" :badge="count(\App\Support\VenueUnifier::unusedAliasIds()) ?: null">未使用</x-filament::tabs.item>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('unified', $q)" :active="$active === 'unified'">統合済み</x-filament::tabs.item>
</x-filament::tabs>
