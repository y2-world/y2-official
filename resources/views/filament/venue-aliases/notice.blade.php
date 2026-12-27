{{-- 通知の1組の画面（会場の別名の編集画面と同じ形）：会場名、その下に内訳（行を選んで統合）。
     会場名の欄に統合先を入れ、チェックした行をその表記に書き換える（会場名の欄はチェックでは変わらない。別名の編集画面と同じ） --}}
<x-filament-panels::page>
    <div class="flex flex-col gap-y-6">
        {{ $this->form }}

        {{ $this->table }}
    </div>

    <div class="flex gap-3">
        {{-- 保存：別名の編集画面と同じ（会場名の欄を会場名、ほかの表記を別名にする） --}}
        <x-filament::button wire:click="save">保存</x-filament::button>
        <x-filament::button color="gray" tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('notices')">キャンセル</x-filament::button>
        {{-- 別の会場とするは選べる操作の1つなので、通常の色 --}}
        {{ $this->markDifferentAction }}
    </div>
</x-filament-panels::page>
