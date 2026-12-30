{{-- 書き方ごとの「編集」（会場の欄の行とそろえる）。未使用のタブは「編集」（変更後の会場名の編集のポップアップ。変更の記録があるときだけ）と「削除」 --}}
<div class="venue-buttons py-4 ps-3 pe-6 text-sm">
    @foreach (\App\Filament\Resources\VenuePrefectureResource::members($getRecord(), $getLivewire()) as $member)
        <div class="venue-line" style="display: flex; align-items: center; gap: 0.75rem;">
            @if (($getLivewire()->activeTab ?? null) === 'unused')
                @if ($editId = \App\Filament\Resources\VenuePrefectureResource::unifiedEditId($member['venue']))
                    <x-filament::link tag="button" icon="heroicon-m-pencil-square" size="sm"
                        wire:click="mountTableAction('edit', '{{ $editId }}')">編集</x-filament::link>
                @endif
                <x-filament::link tag="button" color="danger" icon="heroicon-m-trash" size="sm"
                    wire:click="mountTableAction('delete', '{{ $member['id'] }}')">削除</x-filament::link>
            @else
                <x-filament::link tag="button" icon="heroicon-m-pencil-square" size="sm"
                    wire:click="mountTableAction('edit', '{{ $member['id'] }}')">編集</x-filament::link>
            @endif
        </div>
    @endforeach
</div>
