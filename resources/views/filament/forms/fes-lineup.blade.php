@php
    $livewire = $getLivewire();
    $fesVenues = array_values(array_filter((array) ($livewire->data['fes_venues'] ?? [])));
@endphp
{{-- イベントの出演者（日付・会場ごとのまとまり）。ドラッグで出演順（すぐ保存）。まとまりの会場はイベントの会場から選ぶ（「保存」で出演者のライブに書き込む） --}}
<div class="space-y-6">
    @forelse ($livewire->fesLineup as $dayIndex => $day)
        @php
            $options = collect($fesVenues)->when(filled($day['venue']) && !in_array($day['venue'], $fesVenues, true), fn ($c) => $c->push($day['venue']))->unique()->values();
        @endphp
        <div wire:key="fes-day-{{ $dayIndex }}-{{ $day['date'] }}">
            <div class="mb-2 flex flex-wrap items-center gap-3">
                <span class="text-base font-semibold">{{ \Carbon\Carbon::parse($day['date'])->format('Y.m.d') }}</span>
                {{-- 会場が1つしか登録されていなくて、その日もその会場なら、選ばせずに文字だけ。違う書き方なら揃えられるように選ぶ欄 --}}
                @if (count($fesVenues) <= 1 && $options->count() <= 1)
                    <span class="text-sm text-gray-600 dark:text-gray-300">{{ $day['venue'] }}</span>
                @else
                    <select wire:model="fesLineup.{{ $dayIndex }}.venue" class="rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-white/5">
                        <option value=""></option>
                        @foreach ($options as $venue)
                            <option value="{{ $venue }}">{{ $venue }}</option>
                        @endforeach
                    </select>
                @endif
                <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-plus" class="ms-auto"
                    :href="\App\Filament\Resources\DbConcertResource::getUrl('create', ['fes_from' => $livewire->record->getKey(), 'date' => $day['date'], 'venue' => $day['venue'], 'continue_to_setlist' => 1])">
                    出演者を追加
                </x-filament::button>
            </div>
            <ul x-sortable x-on:end.stop="$wire.reorderFesDay({{ $dayIndex }}, $event.target.sortable.toArray())" class="space-y-2">
                @foreach ($day['concerts'] as $row)
                    {{-- 行はアーティストか、タブのパターン（絢香×コブクロ など）。どちらも1行ずつドラッグで出演順を並べる --}}
                    <li x-sortable-item="{{ $row['key'] }}" wire:key="fes-row-{{ $day['date'] }}-{{ $row['key'] }}"
                        class="flex flex-wrap items-center gap-3 rounded-lg border border-gray-200 bg-white px-4 py-2 dark:border-white/10 dark:bg-white/5">
                        <span x-sortable-handle class="cursor-move"><x-filament::icon icon="heroicon-m-bars-2" class="h-5 w-5 text-gray-400" /></span>
                        <span class="font-medium">{{ $row['name'] }}</span>
                        @unless ($row['hasSetlist'])
                            <x-filament::badge color="danger">セトリなし</x-filament::badge>
                        @endunless
                        <span class="ms-auto flex gap-3 text-sm">
                            {{-- そのライブのライブ情報（1組分の編集画面）と、その日のセットリスト（無ければ追加） --}}
                            <x-filament::link :href="$row['editUrl']" icon="heroicon-o-pencil-square">ライブ情報を編集</x-filament::link>
                            <x-filament::link :href="$row['setlistUrl']" icon="heroicon-o-queue-list">セットリストを編集</x-filament::link>
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    @empty
        <p>出演者がいません。</p>
    @endforelse
</div>
