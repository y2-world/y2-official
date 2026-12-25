{{-- 会場の別名の一覧の上のタブ：別名 / 会場名未設定（通知の、同じ会場かもしれない名前の組） / 未使用（どこにも使われていない別名） --}}
@php $noticeCount = collect(\App\Filament\Widgets\DataNotices::entriesFor(\App\Filament\Widgets\DataNotices::member()))->where('type', 'venuepair')->unique('key')->count(); @endphp
@php $q = filled($search ?? null) ? ['tableSearch' => $search] : []; @endphp
<x-filament::tabs>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('index', $q)" :active="$active === 'aliases'">別名</x-filament::tabs.item>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('notices', $q)" :active="$active === 'notices'" :badge="$noticeCount ?: null">会場名未設定</x-filament::tabs.item>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('unused', $q)" :active="$active === 'unused'" :badge="count(\App\Support\VenueUnifier::unusedAliasIds()) ?: null">未使用</x-filament::tabs.item>
    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('unified', $q)" :active="$active === 'unified'">統合済み</x-filament::tabs.item>
</x-filament::tabs>
