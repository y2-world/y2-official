{{-- ダッシュボードの「通知」（DataNotices）。種類ごとのタブ：都道府県が未設定の会場・会場名・公演名・曲名の違い --}}
<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">通知</x-slot>
        <style>
            .dn-list { display: flex; flex-direction: column; }
            .dn-row { display: flex; align-items: flex-start; gap: .75rem; padding: .75rem 0; border-top: 1px solid rgba(128,128,128,.2); }
            .dn-icon { flex: none; width: 2rem; height: 2rem; border-radius: 9999px; display: flex; align-items: center; justify-content: center; }
            .dn-icon svg { width: 1.1rem; height: 1.1rem; }
            .dn-icon.is-venue { background: #fdeaea; color: #e53e3e; }
            .dn-icon.is-song { background: #fef3c7; color: #b45309; }
            .dn-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: .25rem; }
            .dn-msg { font-size: .875rem; font-weight: 600; }
            .dn-sub { font-size: .875rem; opacity: .8; overflow-wrap: anywhere; }
            .dn-link { text-align: left; cursor: pointer; }
            .dn-inputs { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
            .dn-select, .dn-country { font-size: .8rem; padding: .25rem .5rem; border: 1px solid rgba(128,128,128,.4); border-radius: .5rem; background-color: transparent; }
            /* 矢印は Filament の右端の矢印だけ（iPhone の標準の矢印は消す）。文字と重ならないよう右に矢印の分をあける */
            .dn-select { -webkit-appearance: none; appearance: none; padding-right: 1.75rem; background-position: right .4rem center; background-size: 1.1em 1.1em; }
            .dn-country { width: 8em; }
            .dn-save, .dn-dismiss { flex: none; display: flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; border-radius: 9999px; opacity: .6; }
            .dn-save:hover, .dn-dismiss:hover { opacity: 1; background: rgba(128,128,128,.15); }
            .dn-save svg, .dn-dismiss svg { width: 1rem; height: 1rem; }
            .dn-artist { font-size: .8rem; font-weight: 600; opacity: .7; padding: 1rem 0 .25rem; }
            .dn-artist:first-child { padding-top: 0; }
            .dn-note { font-size: .75rem; opacity: .6; }
            .dn-empty { font-size: .875rem; opacity: .7; text-align: center; }
        </style>

        @php
            $tabs = ['venue' => '都道府県', 'tourtitle' => '公演名', 'songtitle' => '曲名'];
            $counts = collect($entries)->unique('key')->countBy('type');
            $tabActive = collect($tabs)->map(fn ($label, $type) => "tab === '{$type}'")->all();
            $first = collect(array_keys($tabs))->first(fn ($t) => ($counts[$t] ?? 0) > 0) ?? 'venue';
        @endphp
        {{-- 選んだタブはブラウザに覚えておく（画面を開き直しても同じタブ） --}}
        <div x-data="{ tab: (@js(array_keys($tabs)).includes(localStorage.getItem('dataNoticesTab')) ? localStorage.getItem('dataNoticesTab') : @js($first)) }" x-init="$watch('tab', v => localStorage.setItem('dataNoticesTab', v))">
            <x-filament::tabs style="margin-bottom: 1rem; width: fit-content">
                @foreach ($tabs as $type => $label)
                    <x-filament::tabs.item :alpine-active="$tabActive[$type]" x-on:click="tab = '{{ $type }}'" :badge="($counts[$type] ?? 0) ?: null">{{ $label }}</x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
            @foreach ($tabs as $type => $label)
                @if (!($counts[$type] ?? 0))
                    <p class="dn-empty" x-show="tab === @js($type)" x-cloak>通知はありません</p>
                @endif
            @endforeach
            <div class="dn-list">
                @php $lastArtist = null; @endphp
                @foreach ($entries as $e)
                    {{-- 会場名・公演名・曲名はアーティストごとの見出しで区切る --}}
                    @if (isset($e['artist']) && $e['type'] . '|' . $e['artist'] !== $lastArtist)
                        @php $lastArtist = $e['type'] . '|' . $e['artist']; @endphp
                        <div class="dn-artist" wire:key="artist-{{ md5($lastArtist) }}" x-show="tab === @js($e['type'])">{{ $e['artist'] !== '' ? $e['artist'] : 'アーティストなし' }}</div>
                    @endif
                    <div class="dn-row" wire:key="{{ $e['key'] }}{{ isset($e['artist']) ? '-' . md5($e['artist']) : '' }}" x-show="tab === @js($e['type'])">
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
                        @elseif ($e['type'] === 'tourtitle')
                            <span class="dn-icon is-song"><x-filament::icon icon="heroicon-o-ticket" /></span>
                            {{-- 公演名（とメッセージ）はセットリストの編集、ツアー名はそのツアーの編集へ --}}
                            @php $slUrl = \App\Filament\Resources\SlSetlistResource::getUrl('edit', ['record' => $e['id']]); @endphp
                            <div class="dn-main">
                                <a class="dn-msg dn-link" href="{{ $slUrl }}">紐付いているツアーと公演名が違います</a>
                                <span class="dn-sub"><a class="dn-link" href="{{ $slUrl }}">{{ $e['from'] }}</a> → <a class="dn-link" href="{{ route('filament.admin.resources.db-concerts.edit', ['record' => $e['concert_id']]) }}">{{ $e['to'] }}</a></span>
                            </div>
                        @elseif ($e['type'] === 'venuepair')
                            <span class="dn-icon is-venue"><x-filament::icon icon="heroicon-o-map-pin" /></span>
                            <a class="dn-main dn-link" href="{{ \App\Filament\Resources\VenueAliasResource::getUrl('notice', ['pair' => \App\Support\VenueMismatch::pairId($e['a'], $e['b'])]) }}">
                                <span class="dn-msg">{{ $e['reason'] === 'schedule' ? 'スケジュールと会場名が違います' : '同じ会場かもしれない名前があります' }}</span>
                                <span class="dn-sub">{{ $e['a'] }} ／ {{ $e['b'] }}</span>
                                @if ($e['note'])<span class="dn-note">{{ $e['note'] }}</span>@endif
                            </a>
                        @else
                            <span class="dn-icon is-song"><x-filament::icon icon="heroicon-o-musical-note" /></span>
                            <a class="dn-main dn-link" href="{{ \App\Filament\Resources\SlSongResource::getUrl('edit', ['record' => $e['id']]) }}">
                                <span class="dn-msg">紐付いている曲のタイトルが違います</span>
                                <span class="dn-sub">{{ $e['from'] }} → {{ $e['to'] }}</span>
                            </a>
                        @endif
                        <button type="button" class="dn-dismiss" aria-label="削除" wire:click="dismiss(@js($e['key']))"><x-filament::icon icon="heroicon-o-x-mark" /></button>
                    </div>
                @endforeach
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
