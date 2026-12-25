{{-- ダッシュボードの「通知」（DataNotices）。都道府県が未設定の会場・紐付いているのにタイトルが違う曲 --}}
<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">通知</x-slot>
        <style>
            .dn-list { display: flex; flex-direction: column; }
            .dn-row { display: flex; align-items: flex-start; gap: .75rem; padding: .75rem 0; border-top: 1px solid rgba(128,128,128,.2); }
            .dn-row:first-child { border-top: none; padding-top: 0; }
            .dn-icon { flex: none; width: 2rem; height: 2rem; border-radius: 9999px; display: flex; align-items: center; justify-content: center; }
            .dn-icon svg { width: 1.1rem; height: 1.1rem; }
            .dn-icon.is-venue { background: #fdeaea; color: #e53e3e; }
            .dn-icon.is-song { background: #fef3c7; color: #b45309; }
            .dn-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: .25rem; }
            .dn-msg { font-size: .875rem; font-weight: 600; }
            .dn-sub { font-size: .875rem; opacity: .8; overflow-wrap: anywhere; }
            .dn-link { text-align: left; cursor: pointer; }
            .dn-inputs { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
            .dn-select, .dn-country { font-size: .8rem; padding: .25rem .5rem; border: 1px solid rgba(128,128,128,.4); border-radius: .5rem; background: transparent; }
            .dn-country { width: 8em; }
            .dn-save, .dn-dismiss { flex: none; display: flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; border-radius: 9999px; opacity: .6; }
            .dn-save:hover, .dn-dismiss:hover { opacity: 1; background: rgba(128,128,128,.15); }
            .dn-save svg, .dn-dismiss svg { width: 1rem; height: 1rem; }
            .dn-empty { font-size: .875rem; opacity: .7; }
        </style>

        @if (empty($entries))
            <p class="dn-empty">通知はありません</p>
        @else
            <div class="dn-list">
                @foreach ($entries as $e)
                    <div class="dn-row" wire:key="{{ $e['key'] }}">
                        @if ($e['type'] === 'venue')
                            <span class="dn-icon is-venue"><x-filament::icon icon="heroicon-o-map-pin" /></span>
                            <div class="dn-main" x-data="{ overseas: false, country: '' }">
                                <span class="dn-msg">都道府県が未設定の会場があります</span>
                                <span class="dn-sub">{{ $e['venue'] }}</span>
                                <span class="dn-inputs">
                                    {{-- 選んだらすぐ保存して行が消えるので、先に確かめる（やめたら選ぶ前に戻す） --}}
                                    <select class="dn-select" aria-label="{{ $e['venue'] }} の都道府県"
                                        x-on:change="
                                            overseas = $event.target.value === @js(\App\Models\VenuePrefecture::OVERSEAS);
                                            if (overseas) { $nextTick(() => $refs.country.focus()); return; }
                                            if (window.confirm('「' + @js($e['venue']) + '」を' + $event.target.selectedOptions[0].text + 'で登録しますか？')) {
                                                $wire.savePrefecture(@js($e['venue']), $event.target.value, null);
                                            } else { $event.target.value = ''; }
                                        ">
                                        <option value="" selected disabled>選択</option>
                                        @foreach (\App\Models\VenuePrefecture::NAMES as $code => $name)
                                            <option value="{{ $code }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                        <span class="dn-inputs" x-show="overseas" x-cloak>
                                            <input type="text" class="dn-country" placeholder="国" x-ref="country" x-model="country"
                                                x-on:keydown.enter.prevent="$refs.saveCountry.click()">
                                            <button type="button" class="dn-save" aria-label="保存" x-ref="saveCountry"
                                                x-on:click="
                                                    if (!country.trim()) { $refs.country.focus(); return; }
                                                    if (window.confirm('「' + @js($e['venue']) + '」を' + @js(\App\Models\VenuePrefecture::NAMES[\App\Models\VenuePrefecture::OVERSEAS]) + '（' + country.trim() + '）で登録しますか？')) {
                                                        $wire.savePrefecture(@js($e['venue']), @js(\App\Models\VenuePrefecture::OVERSEAS), country.trim());
                                                    }
                                                "><x-filament::icon icon="heroicon-o-check" /></button>
                                        </span>
                                </span>
                            </div>
                        @else
                            <span class="dn-icon is-song"><x-filament::icon icon="heroicon-o-musical-note" /></span>
                            <a class="dn-main dn-link" href="{{ \App\Filament\Resources\SlSongResource::getUrl('edit', ['record' => $e['id']]) }}">
                                <span class="dn-msg">紐付いている曲のタイトルが違います</span>
                                <span class="dn-sub">{{ $e['from'] }} → {{ $e['to'] }}</span>
                            </a>
                        @endif
                        <button type="button" class="dn-dismiss" aria-label="消す" wire:click="dismiss(@js($e['key']))"><x-filament::icon icon="heroicon-o-x-mark" /></button>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
