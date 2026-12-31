{{-- ライブ情報の画面の「日替わり情報」（EditDbConcert::dailyNotesSection）。段ごとに、パターン（各日）を横に並べる（多いときは横にスクロール）。
     本編・ENCORE・DOUBLE ENCORE…の何曲目かごとに、横の高さをそろえる（グリッドの行を曲順の位置ごとに分け、その位置に曲が無い日は空ける）。
     見出しは1公演1行で、日付を太字、会場名をその右に少し小さく。上揃え（下の線はどの列も同じ高さ）。
     段の中の全パターンに入っている曲は出さない（EditDbConcert::dailyNoteRows）。入力は EditDbConcert の $dailyNotes に入り、「変更を保存」で保存する --}}
@php $groups = $getLivewire()->dailyNoteRows(); @endphp
<div style="display: flex; flex-direction: column; gap: 24px;">
    @foreach ($groups as $group)
        <div>
            @if (count($groups) > 1)
                <div style="font-weight: 600; font-size: 0.8rem; color: rgba(128, 128, 128, 1); margin-bottom: 6px;">row {{ $group['row'] }}</div>
            @endif
            <div style="overflow-x: auto; padding-bottom: 6px;">
                <div style="display: grid; grid-template-columns: repeat({{ count($group['patterns']) }}, 15rem); column-gap: 16px; width: max-content;">
                    @foreach ($group['patterns'] as $pattern)
                        <div style="padding: 0 2px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.35);">
                            @foreach ($pattern['lines'] as $line)
                                <div style="font-size: 0.875rem; line-height: 1.5;">
                                    @if ($line['date'] !== '')<span style="font-weight: 600;">{{ $line['date'] }}</span>@endif
                                    @if ($line['venue'] !== '')<span style="margin-left: 4px; font-size: 0.8rem; opacity: 0.85;">{{ $line['venue'] }}</span>@endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                    @foreach ($group['parts'] as $part)
                        @foreach ($group['slots'][$part] as $slot)
                            @foreach ($group['patterns'] as $pattern)
                                @php $row = $pattern['parts'][$part][$slot] ?? null; @endphp
                                {{-- 区切りの最初の曲の上は少しあける --}}
                                <div style="{{ $loop->parent->first && !$loop->parent->parent->first ? 'margin-top: 12px;' : '' }} border-bottom: 1px solid rgba(128, 128, 128, 0.15);">
                                    @if ($row)
                                        <label style="display: block; padding: 6px 2px;">
                                            {{-- 区切りの名前が数字で終わるとき（ENCORE 1）は、何曲目かをハイフンでつなぐ（「ENCORE 1-1」。「ENCORE 1 1」は読みにくい） --}}
                                            <span style="display: block; font-size: 0.75rem; color: rgba(128, 128, 128, 1);">{{ $row['part'] }}{{ preg_match('/\d$/', $row['part']) ? '-' : ' ' }}{{ $row['no'] }}</span>
                                            <span style="display: flex; align-items: center; gap: 8px;">
                                                <span style="flex: 1; font-size: 0.875rem; min-width: 0; overflow-wrap: anywhere;">{{ $row['title'] }}</span>
                                                {{-- 数字だけ（2桁まで）。全角の数字は保存のときに半角にする（DbSetlistResource::dailyNoteInput と同じ決まり） --}}
                                                <input type="text" maxlength="2" inputmode="numeric"
                                                    x-on:beforeinput="if ($event.data && !$event.isComposing && /[^0-9０-９]/.test($event.data)) $event.preventDefault()"
                                                    x-on:blur="if (/[^0-9０-９]/.test($el.value)) { $el.value = $el.value.replace(/[^0-9０-９]/g, ''); $el.dispatchEvent(new Event('input')) }"
                                                    wire:model="dailyNotes.{{ $pattern['id'] }}.{{ $row['section'] }}.{{ $row['index'] }}"
                                                    aria-label="{{ $pattern['label'] }} {{ $row['part'] }} {{ $row['no'] }}曲目 {{ $row['title'] }} の日替わり情報"
                                                    style="flex: 0 0 2.5rem; width: 2.5rem; padding: 3px 6px; border: 1px solid rgba(128, 128, 128, 0.4); border-radius: 6px; font-size: 0.875rem; background: transparent;">
                                            </span>
                                        </label>
                                    @endif
                                </div>
                            @endforeach
                        @endforeach
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach
</div>
