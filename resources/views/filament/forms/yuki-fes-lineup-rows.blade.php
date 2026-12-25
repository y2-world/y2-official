{{-- 出演者の行（Database のイベントの編集と同じ形）。$field：fes_setlist か fes_encore。曲ごとにアーティストを付けたまとまりも1行 --}}
@if ($rows !== [])
    <ul x-sortable x-on:end.stop="$wire.reorderFesLineup('{{ $field }}', $event.target.sortable.toArray(), {{ (int) ($rows[0]['group'] ?? 0) }})" class="space-y-2">
        @foreach ($rows as $row)
            <li x-sortable-item="{{ $row['key'] }}" wire:key="yuki-fes-row-{{ $field }}-{{ $row['key'] }}"
                class="flex flex-wrap items-center gap-3 rounded-lg border border-gray-200 bg-white px-4 py-2 dark:border-white/10 dark:bg-white/5">
                <span x-sortable-handle class="cursor-move"><x-filament::icon icon="heroicon-m-bars-2" class="h-5 w-5 text-gray-400" /></span>
                <span class="font-medium">{{ $row['name'] }}</span>
                <span class="ms-auto flex gap-3 text-sm">
                    @if ($row['db'] ?? null)
                        @if ($row['db']['added'] ?? false)
                            {{-- 同じ曲順のパターンがもう Database にある --}}
                            <span class="flex items-center gap-1 text-gray-400"><x-filament::icon icon="heroicon-o-check-circle" class="h-5 w-5 text-success-600" style="color: rgb(22 163 74)" />DB反映済み</span>
                        @elseif ($row['db']['concert'])
                            <x-filament::link tag="button" color="gray" icon="heroicon-o-plus-circle"
                                wire:click="mountAction('fesAddPattern', { field: '{{ $field }}', key: '{{ $row['key'] }}' })">セットリストを追加</x-filament::link>
                        @else
                            <x-filament::link tag="button" color="gray" icon="heroicon-o-document-duplicate"
                                wire:click="mountAction('fesToDatabase', { field: '{{ $field }}', key: '{{ $row['key'] }}' })">DBに反映</x-filament::link>
                        @endif
                    @endif
                    <x-filament::link :href="$row['url']" icon="heroicon-o-queue-list">セットリストを編集</x-filament::link>
                </span>
            </li>
        @endforeach
    </ul>
@endif
