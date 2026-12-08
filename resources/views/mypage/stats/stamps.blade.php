@extends('layouts.app')

@section('title', $artist->name . ' Stamp Book - My Statistics')
@section('og_title', $artist->name . ' Stamp Book - Yuki Official')

@section('content')
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div class="element js-fadein">
                    <h1 class="stats-title">{{ $artist->name }}</h1>
                    <p class="stats-subtitle">
                        @if ($isOwner)
                            My Live Stamp Book
                        @else
                            {{ $externalUser->name ?: 'ゲスト' }}'s Live Stamp Book
                        @endif
                    </p>

                    <div class="stamp-summary"
                        data-total="{{ $totalCount }}"
                        data-total-percentage="{{ $percentage }}"
                        data-performed="{{ $performedCount }}"
                        data-performed-percentage="{{ $performedPercentage }}">
                            @if ($canEditDeco)
                                {{-- テーマ（枠の色とタイトル）の編集は、この枠の右下（自分のスタンプ帳だけ） --}}
                                <button type="button" class="stamp-deco-edit-button" id="stampDecoEditButton" title="テーマのタイトルとスタンプの枠の色を編集" aria-label="テーマのタイトルとスタンプの枠の色を編集">
                                    <i class="fa-solid fa-palette"></i>
                                </button>
                            @endif
                        {{-- 「演奏曲のみ」は最初からチェックを入れておく（未演奏の曲が無いときは出さない）。最初の数も演奏曲のみで出す（stamp-book.js と同じ数え方） --}}
                        @php
                            $hasUnperformed = $stamps->contains('never_performed', true);
                            $initialStamps = $hasUnperformed ? $stamps->where('never_performed', false) : $stamps;
                            $initialTotal = $initialStamps->count();
                            $initialDone = $initialStamps->where('done', true)->count();
                            $initialPercentage = $initialTotal > 0 ? round($initialDone / $initialTotal * 100, 1) : 0;
                        @endphp
                        <div class="stamp-summary-count">
                            <span class="stamp-summary-done" id="stampSummaryDone">{{ $initialDone }}</span>
                            <span class="stamp-summary-slash">/</span>
                            <span class="stamp-summary-total" id="stampSummaryTotal">{{ $initialTotal }}</span>
                            <span class="stamp-summary-unit">songs</span>
                        </div>
                        <div class="stamp-summary-bar">
                            <div class="stamp-summary-bar-fill" id="stampSummaryBarFill" style="width: {{ $initialPercentage }}%;"></div>
                        </div>
                        <div class="stamp-summary-percentage" id="stampSummaryPercentage">{{ $initialPercentage }}% complete</div>

                        {{-- 未演奏の曲が無い（セトリの記録が無くて判断できないときも）なら、Unperformed と「演奏曲のみ」は出さない --}}
                        @include('stats._stamp_filter')

                        @if ($hasUnperformed)
                        <label class="unique-tour-label stamp-summary-toggle">
                            <input type="checkbox" id="stampPerformedOnlyCheckbox" class="unique-tour-checkbox" checked>
                            <span class="unique-tour-text">演奏曲のみ</span>
                        </label>
                        @endif
                    </div>

                    @if ($totalCount === 0)
                        <p class="stamp-empty">No songs registered in the database yet.</p>
                    @else
                        @include('stats._stamp_view_tabs')
                        <div class="stamp-book has-sort {{ $canEditDeco ? 'is-owner' : '' }}">
                            {{-- 色で絞り込んだときに、その色のタイトルを出す --}}
                            <p class="stamp-book-filter-title" id="stampBookFilterTitle" hidden></p>
                            {{-- 並べ替え：アイコンを押すとプルダウンが開く（Release Date：元の並び（発売順）／First Heard：初めて聴いた日の順／Most Heard：聴いた回数の多い順／Last Heard：最後に聴いた日の新しい順／Most Performed：アーティストがライブで演奏した回数（ツアーの数）の多い順／Last Performed：アーティストが最後にライブで演奏した日の新しい順） --}}
                            <div class="stamp-sort">
                                {{-- 見た目はアイコン。上に透明なブラウザ標準のセレクトを重ね、押すと標準のプルダウンが開く --}}
                                <span class="stamp-sort-button" id="stampSortButton" aria-hidden="true"><i class="fa-solid fa-arrow-down-wide-short"></i></span>
                                <select class="stamp-sort-select" id="stampSortSelect" title="並べ替え" aria-label="並べ替え">
                                    <option value="">Release Date</option>
                                    <option value="heard">First Heard</option>
                                    <option value="most-heard">Most Heard</option>
                                    <option value="last-heard">Last Heard</option>
                                    <option value="most-performed">Most Performed</option>
                                    <option value="last-performed">Last Performed</option>
                                </select>
                            </div>
                            {{-- Hanko の表の見出し「印」「タイトル」（Stamp のときは出さない） --}}
                            <div class="stamp-hanko-head" aria-hidden="true"><span>印</span><span>タイトル</span></div>
                            @foreach ($stamps as $stamp)
                                <div class="stamp-slot {{ $stamp['done'] ? 'is-stamped' : '' }} {{ $stamp['never_performed'] ? 'is-never-performed' : '' }} {{ $stamp['fes_only'] ? 'is-fes-only' : '' }} {{ !empty($stamp['hikigatari_only']) ? 'is-hikigatari-only' : '' }} {{ !empty($stamp['stamp_layers']) ? 'is-first-' . $stamp['stamp_layers'][0]['kind'] : '' }}"
                                    @if ($hasUnperformed && $stamp['never_performed']) hidden @endif
                                    data-filter-keys="{{ implode(' ', $stamp['filter_keys'] ?? []) }}"
                                    data-done="{{ $stamp['done'] ? 1 : 0 }}"
                                    data-never-performed="{{ $stamp['never_performed'] ? 1 : 0 }}"
                                    data-song-id="{{ $stamp['song_id'] }}"
                                    data-heard-order="{{ $stamp['heard_order'] ?? '' }}"
                                    data-performed-last="{{ $stamp['performed_last'] ?? '' }}"
                                    data-performed-count="{{ $stamp['performed_count'] ?? 0 }}"
                                    data-performed-last-title="{{ $stamp['performed_last_title'] ?? '' }}"
                                    data-heard-first-title="{{ $stamp['heard_first_title'] ?? '' }}"
                                    data-heard-last-title="{{ $stamp['heard_last_title'] ?? '' }}"
                                    data-heard-most-title="{{ $stamp['heard_most_title'] ?? '' }}"
                                    data-performed-most-title="{{ $stamp['performed_most_title'] ?? '' }}"
                                    data-last-heard="{{ $stamp['last_heard'] ?? '' }}"
                                    data-heard-count="{{ $stamp['heard_count'] ?? 0 }}"
                                    data-color-id="{{ $stamp['color_id'] ?? '' }}"
                                    data-base-title="{{ $stamp['base_title'] ?? $stamp['title'] }}"
                                    data-title-key="{{ $stamp['title_key'] ?? '' }}"
                                    @if (!empty($stamp['color_id']) && ($deco = $stampColors->firstWhere('id', $stamp['color_id']))) style="--stamp-deco: {{ $deco->color }};" @endif
                                    @if (!empty($stamp['versions'])) data-versions="{{ json_encode($stamp['versions'], JSON_UNESCAPED_UNICODE) }}" @endif
                                    @if (!empty($stamp['track_titles'])) data-track-titles="{{ json_encode($stamp['track_titles'], JSON_UNESCAPED_UNICODE) }}" @endif
                                    @if (!empty($stamp['track_orders'])) data-track-orders="{{ json_encode($stamp['track_orders']) }}" @endif>
                                    <div class="stamp-slot-frame js-stamp-tap" @if ($stamp['never_performed']) title="ライブで演奏されたことがない曲です" @endif>
                                        @if ($stamp['done'])
                                            @include('stats._stamp_marks')
                                        @endif
                                    </div>
                                    @if ($stamp['song_url'])
                                        <a href="{{ $stamp['song_url'] }}" class="stamp-slot-title">{{ $stamp['base_title'] ?? $stamp['title'] }}</a>@if (!empty($stamp['credit']))<span class="stamp-slot-credit">{{ $stamp['credit'] }}</span>@endif
                                    @else
                                        <span class="stamp-slot-title">{{ $stamp['base_title'] ?? $stamp['title'] }}</span>@if (!empty($stamp['credit']))<span class="stamp-slot-credit">{{ $stamp['credit'] }}</span>@endif
                                    @endif
                                </div>
                            @endforeach
                            {{-- 絞り込みで1曲も無いときのメッセージ（台紙の中に出す） --}}
                            <p class="stamp-empty stamp-empty-in-book" id="stampFilterNoMatch" hidden>No songs match this filter.</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@include('stats._stamp_deco_modals')
@endsection

@section('page-script')
<script src="{{ asset('/js/stamp-book.js?v=20261208a') }}"></script>
@include('stats._stamp_book_script')
@endsection
