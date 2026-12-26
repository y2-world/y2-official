{{-- パターンの一覧の1行（tour-setlists.blade.php）。左の「≡」をつかんでドラッグ --}}
<li data-pattern-item="{{ $pattern['id'] }}"
    class="flex items-center gap-3 rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-gray-900">
    <span data-pattern-handle class="cursor-move"><x-filament::icon icon="heroicon-m-bars-2" class="h-5 w-5 text-gray-400" /></span>
    <span class="min-w-0 flex-1 text-sm">{!! $pattern['html'] !!}</span>
    <span class="flex shrink-0 items-center gap-3">
        <x-filament::link tag="button" color="gray" icon="heroicon-m-square-2-stack" size="sm"
            wire:click="mountAction('replicatePattern', {{ \Illuminate\Support\Js::from(['id' => $pattern['id']]) }})">複製</x-filament::link>
        <x-filament::link :href="$pattern['editUrl']" icon="heroicon-o-pencil-square" size="sm">編集</x-filament::link>
        <x-filament::link tag="button" color="danger" icon="heroicon-m-trash" size="sm"
            wire:click="mountAction('deletePattern', {{ \Illuminate\Support\Js::from(['id' => $pattern['id']]) }})">削除</x-filament::link>
    </span>
</li>
