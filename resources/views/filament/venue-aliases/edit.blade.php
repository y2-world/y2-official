{{-- 会場の別名の編集画面：会場名、その下に内訳（会場名と別名の表。行を1つチェックしてその表記に統合）、保存 --}}
<x-filament-panels::page>
    {{-- 行を1つチェックすると、その表記を会場名の欄に入れる。チェックを全部外すと、もとの会場名に戻す --}}
    <div
        x-data="{ names: @js($this->namesByKey()) }"
        x-on:change="
            if (!$event.target.classList.contains('fi-ta-record-checkbox') && !$event.target.closest('thead')) return;
            $nextTick(() => {
                const checked = [...$el.querySelectorAll('tbody .fi-ta-record-checkbox:checked')].map(c => c.value);
                if (checked.length === 1 && names[checked[0]] !== undefined) $wire.set('data.venue', names[checked[0]]);
                if (checked.length === 0) $wire.set('data.venue', names['0']);
            })
        "
        class="flex flex-col gap-y-6"
    >
        {{ $this->form }}

        {{ $this->table }}
    </div>

    <div class="flex gap-3">
        <x-filament::button wire:click="save">保存</x-filament::button>
        <x-filament::button color="gray" tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('index')">キャンセル</x-filament::button>
    </div>
</x-filament-panels::page>
