{{-- 通知の1組の画面（会場の別名の編集画面と同じ形）：会場名、その下に内訳（行を選んで統合）。
     行を1つチェックすると、その名前を会場名の欄に入れる（統合すると、ほかの行がその名前に書き換わる）。チェックを外すと欄も空にする --}}
<x-filament-panels::page>
    <div
        x-data="{ names: @js($this->namesByKey()) }"
        x-on:change="
            if (!$event.target.classList.contains('fi-ta-record-checkbox') && !$event.target.closest('thead')) return;
            $nextTick(() => {
                // 1つだけチェックしたら、その名前を会場名の欄に入れる
                const checked = [...$el.querySelectorAll('tbody .fi-ta-record-checkbox:checked')].map(c => c.value);
                if (checked.length === 1 && names[checked[0]]) $wire.set('data.venue', names[checked[0]]);
                // チェックを全部外したら、会場名の欄も空にする
                if (checked.length === 0) $wire.set('data.venue', '');
            })
        "
        class="flex flex-col gap-y-6"
    >
        {{ $this->form }}

        {{ $this->table }}
    </div>

    <div class="flex gap-3">
        <x-filament::button color="gray" tag="a" :href="\App\Filament\Resources\VenueAliasResource::getUrl('notices')">キャンセル</x-filament::button>
        {{-- 別の会場とするは選べる操作の1つなので、通常の色 --}}
        {{ $this->markDifferentAction }}
    </div>
</x-filament-panels::page>
