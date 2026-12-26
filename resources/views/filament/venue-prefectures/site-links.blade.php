@if ($links === [])
    <p class="text-sm text-gray-500 dark:text-gray-400">この会場のページはありません</p>
@else
    <div class="flex flex-col gap-2">
        @foreach ($links as $label => $url)
            <x-filament::button tag="a" :href="$url" target="_blank" color="gray" icon="heroicon-o-arrow-top-right-on-square" icon-position="after" class="justify-between">
                {{ $label }}
            </x-filament::button>
        @endforeach
    </div>
@endif
