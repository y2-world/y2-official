{{-- ライブ情報の編集画面の中のパターンの一覧（EmbeddedTourSetlists）。段・グループをまたいでドラッグで動かせる（すぐ保存） --}}
<div
    x-data="{
        // 画面の並びを段・グループごとに集めて送る
        send() {
            const rows = [...$root.querySelectorAll('[data-board-row]')].map((rowEl) => ({
                row: rowEl.dataset.boardRow,
                lists: [...rowEl.querySelectorAll('[data-pattern-list]')].map((listEl) => ({
                    group: listEl.dataset.patternList,
                    ids: [...listEl.querySelectorAll(':scope > [data-pattern-item]')].map((li) => li.dataset.patternItem),
                })),
            }));
            $wire.applyLayout(rows);
        },
        patternList(el) {
            window.Sortable.create(el, {
                group: 'tour-patterns-{{ $tourId }}',
                draggable: '[data-pattern-item]',
                handle: '[data-pattern-handle]',
                animation: 200,
                ghostClass: 'fi-sortable-ghost',
                onEnd: () => this.send(),
            });
        },
        groupList(el) {
            window.Sortable.create(el, {
                group: 'tour-groups-{{ $tourId }}',
                draggable: '[data-group-item]',
                handle: '[data-group-handle]',
                animation: 200,
                ghostClass: 'fi-sortable-ghost',
                onEnd: () => this.send(),
            });
        },
    }"
>
    <div wire:key="tour-setlist-board-{{ $version }}" class="space-y-4">
        @foreach ($rows as $row)
            {{-- 段は囲まない（外側の「セットリスト」の枠と入れ子にしない）。2段目からは上に線を引いて分ける --}}
            <div data-board-row="{{ $row['row'] }}" @class(['border-t border-gray-200 pt-4 dark:border-white/10' => !$loop->first])>
                <div class="mb-2 flex flex-wrap items-center gap-3">
                    {{-- 段の番号「Row 1」（「段を追加」で出した段は、保存したときの番号）。段が1つだけのときは出さない --}}
                    @if (count($rows) > 1)
                        <span class="text-sm font-semibold text-gray-950 dark:text-white">Row {{ $row['number'] ?? $row['row'] }}</span>
                    @endif
                    <span class="ms-auto flex items-center gap-3">
                        <x-filament::link tag="button" icon="heroicon-o-rectangle-group" size="sm"
                            wire:click="mountAction('addGroup', {{ \Illuminate\Support\Js::from(['row' => $row['row']]) }})">グループを追加</x-filament::link>
                        <x-filament::link :href="$row['addUrl']" icon="heroicon-o-plus" size="sm">セットリストを追加</x-filament::link>
                        {{-- 「段を追加」で出した空の段は消せる --}}
                        @if (str_starts_with($row['row'], 'new-'))
                            <x-filament::link tag="button" color="danger" icon="heroicon-m-trash" size="sm"
                                wire:click="mountAction('removeNewRow', {{ \Illuminate\Support\Js::from(['row' => (int) substr($row['row'], 4)]) }})">削除</x-filament::link>
                        @endif
                    </span>
                </div>

                {{-- グループに入っていないパターン（グループがある段では、あるときだけ「グループなし」の見出し） --}}
                @if ($row['groups'] !== [] && $row['ungrouped'] !== [])
                    <div class="mb-1 text-xs text-gray-500">グループなし</div>
                @endif
                <ul x-init="patternList($el)" data-pattern-list="0"
                    @if ($row['groups'] === []) style="min-height: 2.5rem;{{ $row['ungrouped'] === [] ? ' border-style: dashed;' : '' }}" @endif
                    @class(['space-y-2 rounded-lg', 'border border-gray-300 dark:border-white/10' => $row['groups'] === [] && $row['ungrouped'] === []])>
                    @foreach ($row['ungrouped'] as $pattern)
                        @include('filament.embedded.tour-setlist-item', ['pattern' => $pattern])
                    @endforeach
                </ul>

                <div x-init="groupList($el)" class="mt-3 space-y-3">
                    @foreach ($row['groups'] as $group)
                        @php $pending = $group['pending'] ?? false; @endphp
                        <div @unless ($pending) data-group-item="{{ $group['id'] }}" @endunless class="rounded-lg bg-gray-50 p-2 dark:bg-white/5">
                            <div class="mb-2 flex flex-wrap items-center gap-2">
                                @unless ($pending)
                                    <span data-group-handle class="cursor-move" title="ドラッグでグループごと移動"><x-filament::icon icon="heroicon-m-bars-2" class="h-5 w-5 text-gray-400" /></span>
                                @endunless
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $group['title'] }}</span>
                                <span class="ms-auto flex items-center gap-3">
                                    @if ($pending)
                                        <x-filament::link :href="$group['addUrl']" icon="heroicon-o-plus" size="sm">セットリストを追加</x-filament::link>
                                        <x-filament::link tag="button" icon="heroicon-o-pencil-square" size="sm"
                                            wire:click="mountAction('editNewGroup', {{ \Illuminate\Support\Js::from(['index' => (int) substr($group['id'], 8)]) }})">編集</x-filament::link>
                                        <x-filament::link tag="button" color="danger" icon="heroicon-m-trash" size="sm"
                                            wire:click="mountAction('removeNewGroup', {{ \Illuminate\Support\Js::from(['index' => (int) substr($group['id'], 8)]) }})">削除</x-filament::link>
                                    @else
                                        <x-filament::link :href="$group['addUrl']" icon="heroicon-o-plus" size="sm">セットリストを追加</x-filament::link>
                                        <x-filament::link tag="button" icon="heroicon-o-pencil-square" size="sm"
                                            wire:click="mountAction('editGroup', {{ \Illuminate\Support\Js::from(['group' => $group['id']]) }})">編集</x-filament::link>
                                        <x-filament::link tag="button" color="danger" icon="heroicon-m-trash" size="sm"
                                            wire:click="mountAction('deleteGroup', {{ \Illuminate\Support\Js::from(['group' => $group['id']]) }})">削除</x-filament::link>
                                    @endif
                                </span>
                            </div>
                            <ul x-init="patternList($el)" data-pattern-list="{{ $group['id'] }}"
                                style="min-height: 2.5rem;{{ $group['patterns'] === [] ? ' border-style: dashed;' : '' }}"
                                @class(['space-y-2 rounded-lg', 'border border-gray-300 dark:border-white/10' => $group['patterns'] === []])>
                                @foreach ($group['patterns'] as $pattern)
                                    @include('filament.embedded.tour-setlist-item', ['pattern' => $pattern])
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div>
            <x-filament::button size="sm" color="gray" icon="heroicon-o-plus" wire:click="addRow">段を追加</x-filament::button>
        </div>
    </div>

    {{-- ポップアップは、ライブ情報のフォームの中に入れ子にならないよう、ページの一番外（body）へ移す（入れ子だとポップアップやライブ情報の「保存」が効かない） --}}
    @teleport('body')
        <div>
            <x-filament-actions::modals />
        </div>
    @endteleport
</div>
