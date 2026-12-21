<x-filament-panels::page>
    {{-- 日ごとの出演者。ドラッグして離すと、その日の順を保存する --}}
    @forelse ($this->getDays() as $day)
        <x-filament::section wire:key="day-{{ $day['date'] }}">
            <x-slot name="heading">{{ \Carbon\Carbon::parse($day['date'])->format('Y.m.d') }}</x-slot>
            <ul x-sortable x-on:end.stop="$wire.saveDay(@js($day['date']), $event.target.sortable.toArray())" class="space-y-2">
                @foreach ($day['concerts'] as $concert)
                    <li x-sortable-item="{{ $concert['id'] }}" x-sortable-handle wire:key="day-{{ $day['date'] }}-{{ $concert['id'] }}"
                        class="flex items-center gap-3 rounded-lg border border-gray-200 bg-white px-4 py-2 cursor-move dark:border-white/10 dark:bg-white/5">
                        <x-filament::icon icon="heroicon-m-bars-2" class="h-5 w-5 text-gray-400" />
                        <span>{{ $concert['name'] }}</span>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @empty
        <p>同じフェスのライブがありません。</p>
    @endforelse
</x-filament-panels::page>
