@php
    $livewire = $getLivewire();
    $sections = [['field' => 'fes_setlist', 'label' => null, 'rows' => $livewire->fesLineupRows('fes_setlist')]];
    // アンコール（2つ目からのアンコールは、そこで区切る）
    $encoreRows = $livewire->fesLineupRows('fes_encore');
    $encoreGroups = [];
    foreach ($encoreRows as $row) {
        $encoreGroups[$row['group']][] = $row;
    }
    $encoreGroups = array_values($encoreGroups);
@endphp
{{-- Yuki's Setlists のフェスの出演者（Database のイベントの編集と同じ形）。ドラッグで出演順（すぐ保存）。セットリストは出演者ごとのページで --}}
@if (!($livewire->record ?? null))
    <p class="text-sm text-gray-500">保存すると、出演者を追加できます。</p>
@else
<div class="space-y-6">
    <div>
        <div class="mb-2 flex flex-wrap items-center gap-3">
            <x-filament::button size="sm" color="gray" icon="heroicon-o-plus" class="ms-auto"
                wire:click="mountAction('addFesPerformer', { field: 'fes_setlist' })">
                出演者を追加
            </x-filament::button>
        </div>
        @include('filament.forms.yuki-fes-lineup-rows', ['field' => 'fes_setlist', 'rows' => $sections[0]['rows']])
    </div>

    @foreach ($encoreGroups as $g => $rows)
        <div>
            <div class="mb-2 flex flex-wrap items-center gap-3">
                <span class="text-base font-semibold">アンコール{{ count($encoreGroups) > 1 ? $g + 1 : '' }}</span>
                <x-filament::button size="sm" color="gray" icon="heroicon-o-plus" class="ms-auto"
                    wire:click="mountAction('addFesPerformer', { field: 'fes_encore', group: {{ $g }} })">
                    出演者を追加
                </x-filament::button>
            </div>
            @include('filament.forms.yuki-fes-lineup-rows', ['field' => 'fes_encore', 'rows' => $rows])
        </div>
    @endforeach

    <div>
        <x-filament::button size="sm" color="gray" icon="heroicon-o-plus"
            wire:click="mountAction('addFesPerformer', { field: 'fes_encore', newEncore: {{ $encoreGroups ? 'true' : 'false' }} })">
            アンコールを追加
        </x-filament::button>
    </div>
</div>
@endif
