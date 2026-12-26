{{-- 会場の別名の編集画面：会場名、その下に会場名と別名の表（チェックした表記を会場名に統合・別の会場とする）、保存 --}}
<x-filament-panels::page>
    <div class="flex flex-col gap-y-6">
        {{ $this->form }}

        {{ $this->table }}
    </div>

    <div class="flex gap-3">
        <x-filament::button wire:click="save">保存</x-filament::button>
        <x-filament::button color="gray" tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('index')">キャンセル</x-filament::button>
        {{-- 別の会場とする：表で選んだ別名に対して、表の上の（隠した）ボタンを押す --}}
        <x-filament::button color="gray" x-data x-on:click="
            if (!document.querySelector('tbody .fi-ta-record-checkbox:checked')) { new FilamentNotification().title('別の会場にする別名を選択してください').warning().send(); return; }
            document.querySelector('[data-separate-action]')?.click();
        ">別の会場とする</x-filament::button>
    </div>
</x-filament-panels::page>
