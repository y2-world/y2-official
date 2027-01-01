@extends('layouts.app')
@section('title', 'Yuki Official - ' . $tours->title)

@section('og_title', $tours->title . ' - Yuki Official')
@section('og_description', 'Tour: ' . $tours->title . ($tours->date1 ? ' (' . date('Y', strtotime($tours->date1)) . ')' : ''))
@section('og_type', 'article')

@section('content')
    @php
        // Previous/Nextで移動してもtype絞り込み一覧の範囲・Summary専用表示を
        // 維持できるよう、現在のfrom/tabをクエリとして引き継ぐ
        // Summaryで見ている間は、Summaryの無いライブを通っても ?tab=summary を引き継ぐ
        // （Summaryの無いライブは通常の表示で開き、その先にSummaryがあればまたSummaryで開く）
        $normalPrevNextQuery = !empty($from) ? '?from=' . $from : '';
        $previousQuery = $nextQuery = !empty($summaryMode)
            ? '?tab=summary' . (!empty($from) ? '&from=' . urlencode($from) : '')
            : $normalPrevNextQuery;
        $standardViewQuery = '?view=standard' . (!empty($from) ? '&from=' . urlencode($from) : '');

        // このページはマイページのライブのページ（UserConcertController）でも使う。リンク先などは渡されたものを使い、無ければ公式のもの
        $liveUrl ??= fn ($id) => route('live.show', $id);
        $artistUrl ??= route('database.artist', $artist->id);
        $breadcrumbs ??= [
            ['label' => 'Database', 'url' => '/database'],
            ['label' => $artist->name, 'url' => route('database.artist', $artist->id)],
            // 絞り込んだ一覧から来たときは、その絞り込みの名前（Fes・Events など）と、絞り込んだ一覧へのリンク
            ['label' => \App\Http\Controllers\DbConcertController::listLabel($fromListType = \App\Http\Controllers\DbConcertController::fromListType($from)),
                'url' => route('database.live', $artist->id) . ($fromListType ? '?type=' . $fromListType : '')],
            ['label' => $tours->title],
        ];
        // 曲のリンク（Summary）。$songLinkResolver はセットリスト（_setlist_rows）の曲のリンク
        $songUrl ??= fn ($songId, $title = null) => \App\Models\DbSong::showUrl($songId, $title);
        $songLinkResolver ??= null;
        // アンコールの見出し（福山の DOUBLE ENCORE など）を決めるアーティスト。マイページのアーティストは公式の決まりを使わない
        $encoreArtistId ??= $tours->artist_id ?? null;
        // 曲のページから来たときに目立たせる曲のページの頭
        $songPathPrefix ??= '/database/songs/';

        // 関数の重複定義を防ぐためにチェック
        if (!function_exists('getTotalOlCount')) {
            function getTotalOlCount($tourSetlists)
            {
                $totalOlCount = 0;

                foreach ($tourSetlists as $setlist) {
                    if (!empty($setlist)) {
                        foreach ($setlist as $data) {
                            $totalOlCount++;
                            $hasDate = true;
                        }
                    }
                }

                return $totalOlCount;
            }
        }

        // 各セットリストの <ol> 数を集計
        $totalOlCount = $tourSetlists
            ->filter(function ($model) {
                return is_array($model->setlist) && count($model->setlist) > 0;
            })
            ->count();

        // レイアウト用クラスを調整
        $colClass = $totalOlCount <= 2 ? 'col-xl-9' : 'col-xl-12';
        // 一度に並ぶパターンの数（タブのパターンは、タブごとに1つずつ見える。featuring を次の行に送るかを決める）
        $hasSongs = fn ($model) => is_array($model->setlist) && count($model->setlist) > 0;
        $visiblePatternCount = max($totalOlCount, (int) collect($setlistTabs ?? [])->map(fn ($t) => collect($t['setlists'])->filter($hasSongs)->count())->max());
    @endphp

    <div class="database-hero database-hero--detail">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => $breadcrumbs])
            {{-- 編集ボタン：管理画面のこのライブの編集へ。公式のライブは Yuki でログインしているときだけ（マイページの Yuki か、管理画面の管理者 yuki）、
                 マイページのライブは作った人だけ（管理画面ではマイページの人として入ると、その人のライブが同じ id で開く） --}}
            @php
                $canEditLive = $tours instanceof \App\Models\UserConcert
                    ? (int) auth('external')->id() === (int) $tours->external_user_id
                    : (\App\Support\YukiSetlistRows::viewerIsYuki() || (auth('web')->check() && !auth('web')->user()->external_user_id));
            @endphp
            {{-- アーティスト名はタイトルの上。参加アーティストのボタン（タブの上）が出るフェスでは出さない（参加記録のページと同じ）。
             ゲスト出演でメインアーティストの名前が空のときも出さない --}}
            @php
                // ゲスト出演で、ほかに並ぶアーティストもタブも無いときは、メインアーティスト（guest_of）をタイトルの上に単独のライブと同じ形で出す（ボタンにしない。参加記録のページと同じ）
                $guestStageHost = filled($tours->guest_of ?? null) && collect($fesLineup ?? [])->count() <= 1 && collect($setlistTabs ?? [])->isEmpty() ? $tours->guest_of : null;
            @endphp
            @if ($guestStageHost || ((empty($fesLineup) || $fesLineup->isEmpty()) && !($tours->is_guest && blank($tours->guest_of))))
                <p class="database-subtitle" style="">
                    {{-- メインアーティストはこのデータベースのアーティストではないので、リンクにしない --}}
                    @if ($guestStageHost){{ $guestStageHost }}@else<a href="{{ $artistUrl }}">{{ $artist->name }}</a>@endif
                </p>
            @endif
            {{-- 公式のイベントは、タイトルからイベント全体のページへ。それ以外で年号だけ違うライブがあれば、タイトルからシリーズのページへ（LiveSeries） --}}
            @php
                [$eventTitleHead, $eventTitleTail] = splitTitleTail($tours->title ?? '');
                $titleLink = !($tours instanceof \App\Models\DbConcert) ? null
                    : (!empty($eventLinked) ? route('database.event', $tours->id)
                    : (\App\Support\LiveSeries::dbRows($tours)->isNotEmpty() ? route('database.series', $tours->id) : null));
            @endphp
            <h1 class="database-title" style="">@if ($titleLink)<a href="{{ $titleLink }}" class="header-link">{{ $eventTitleHead }}@if (preg_match('/^[「『]/u', $eventTitleTail))<wbr>@endif<span style="white-space: nowrap;">{{ $eventTitleTail }}&nbsp;<i class="fa-solid fa-chevron-right header-link-arrow" aria-hidden="true"></i></span></a>@else{{ $tours->title }}@endif</h1>
            <p class="database-subtitle" style="">
                @if (isset($tours->date1) && isset($tours->date2))
                    {{ date('Y.m.d', strtotime($tours->date1)) }} - {{ date('Y.m.d', strtotime($tours->date2)) }}
                @elseif(isset($tours->date1) && !isset($tours->date2))
                    {{ date('Y.m.d', strtotime($tours->date1)) }}
                @endif
                <br>
                {{-- 会場名から Database の会場のページへ --}}
                @if ($venueKeyword = \App\Models\DbConcert::linkableVenue($tours->artist_id, $tours->venue))
                    <a href="{{ route('database.venues', [$tours->artist_id, 'keyword' => $venueKeyword]) }}" class="header-link">{{ $tours->venue }}</a>
                @else
                    {{ $tours->venue }}
                @endif
            </p>

            {{-- 見出しブロックの右下のアイコン（編集・パターン一覧）は横に並べる --}}
            <div class="database-hero-icons">
            @if ($canEditLive)
                <a href="{{ route('filament.admin.resources.db-concerts.edit', ['record' => $tours->id]) }}" class="database-edit-button" target="_blank" rel="noopener" aria-label="管理画面で編集" title="管理画面で編集">
                    <i class="fa-solid fa-pen"></i>
                </a>
            @endif
            @if ($totalOlCount >= 2)
                {{-- パターン一覧アイコン（SP表示のみ）：ネイティブのselectを重ねて、タップするとOS標準の選択メニューが開く --}}
                <div class="sp" style="position: relative; width: 36px; height: 36px;">
                    <div style="pointer-events: none; background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; border-radius: 50%; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                        <i class="fa-solid fa-bars" style="font-size: 14px;"></i>
                    </div>
                    <select id="spPatternListSelect" style="position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; border: none; cursor: pointer;">
                        <option value="" selected disabled>パターンを選択</option>
                    </select>
                </div>
                {{-- パターン一覧アイコン（PC表示）：横スクロールが発生している時だけJSで表示する --}}
                <div id="pcPatternListIconWrap" style="position: relative; width: 36px; height: 36px;">
                    <div style="pointer-events: none; background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; border-radius: 50%; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                        <i class="fa-solid fa-bars" style="font-size: 14px;"></i>
                    </div>
                    <select id="pcPatternListSelect" style="position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; border: none; cursor: pointer;">
                        <option value="" selected disabled>パターンを選択</option>
                    </select>
                </div>
            @endif
            </div>
            {{-- フェス・イベント：参加アーティスト（同じ名前のライブを持っているアーティスト。タブの上。押すとそのアーティストのライブへ）。
             開いているライブと同じ日・同じ会場に出たアーティスト（スケジュールで決める）は濃く、別の日だけのアーティストは薄く --}}
        @php
            // タブのパターン（共演コーナーなど、同じ公演の一部）：アーティストのタブ（参加アーティストの並び）で、このライブのアーティストの右隣に出す。
            // 押すとページの中でそのセトリに切り替わる。タブを設定していないパターンは、このライブのアーティストのタブ
            $setlistTabs = $setlistTabs ?? collect();
            $hasSetlistTabs = $setlistTabs->isNotEmpty();
            // タブでないパターンに曲が無いとき（パターンが全部タブなど）は、このライブのアーティストのタブを出さず、最初のタブを開いておく
            // 同じ日の別々の出番を1つずつのボタンにしたとき（$setlistMainHidden）も、本編のボタンは出さない
            $mainEmpty = !empty($setlistMainHidden) || $tourSetlists->every(fn ($model) => empty($model->setlist) && empty($model->encore));
            // ボタン（このライブのアーティストとタブ）はパターン番号の順。このライブのアーティストのボタンは、タブを付けていないパターンの最初の位置に出す。
            // 開いたときは、いちばん左のボタンのセトリ
            // 公式のライブは、イベントの出演順が入っていればその順（$setlistButtonOrder）
            $setlistButtons = $setlistTabs->map(fn ($tab) => ['key' => $tab['key'], 'name' => $tab['name'],
                'position' => $setlistButtonOrder[(int) $tab['setlists']->first()->id] ?? [0, $tab['position'] ?? 0]]);
            if (!$mainEmpty) {
                $setlistButtons->push(['key' => 'main', 'name' => null, 'position' => $setlistButtonOrder['main'] ?? [0, $setlistMainPosition ?? -1]]);
            }
            $setlistButtons = $setlistButtons->sortBy('position')->values();
            $defaultSetlistTab = $hasSetlistTabs ? ($setlistButtons->first()['key'] ?? 'main') : 'main';
            $lineupRows = $guestStageHost ? collect() : ((!empty($fesLineup) && $fesLineup->isNotEmpty())
                ? $fesLineup
                : ($hasSetlistTabs ? collect([['name' => $tours instanceof \App\Models\DbConcert ? $tours->stageName() : $artist->name, 'current' => true]]) : collect()));
        @endphp
        @if ($lineupRows->isNotEmpty())
                @php
                    // ボタンが1つだけ（ほかのアーティストもタブも無い）ときは押せないようにする（指のマーク・反転なし）
                    $lineupPillCount = $lineupRows->sum(fn ($row) => $row['current'] && $hasSetlistTabs ? ($mainEmpty ? 0 : 1) + count($setlistTabs) : 1 + count($row['tabs'] ?? []));
                @endphp
                <div class="fes-lineup fes-lineup--hero{{ $lineupPillCount === 1 ? ' fes-lineup--single' : '' }}">
                    @php
                        // ボタンを1列に並べる：出た日 → 出演順（入っていればボタンごと。オープニングだけ先に出た人などはほかの人と交互になる）→ アーティストの並び → パターン番号の順
                        $lineupButtons = collect();
                        foreach ($lineupRows->values() as $rowIndex => $row) {
                            $sortOf = function ($position) use ($row, $rowIndex) {
                                $position = is_array($position) ? $position : [0, $position];
                                return [(string) ($row['first'] ?? ''), !empty($row['eventOrdered']) ? $position[0] : ($row['rowPosition'] ?? PHP_INT_MAX), $rowIndex, $position[1] ?? 0];
                            };
                            if ($row['current'] && $hasSetlistTabs) {
                                foreach ($setlistButtons as $setlistButton) {
                                    $lineupButtons->push(['kind' => 'tab', 'row' => $row, 'button' => $setlistButton, 'sort' => $sortOf($setlistButton['position'])]);
                                }
                            } elseif ($row['current']) {
                                $lineupButtons->push(['kind' => 'current', 'row' => $row, 'sort' => $sortOf($setlistButtonOrder['main'] ?? [0, -1])]);
                            } else {
                                $otherButtons = collect($row['tabs'] ?? []);
                                if ($row['hasMain'] ?? true) {
                                    $otherButtons->push(['name' => $row['name'], 'url' => $row['url'], 'position' => $row['mainPosition'] ?? -1]);
                                }
                                foreach ($otherButtons as $otherButton) {
                                    $lineupButtons->push(['kind' => 'other', 'row' => $row, 'button' => $otherButton, 'sort' => $sortOf($otherButton['position'])]);
                                }
                            }
                        }
                        $lineupButtons = $lineupButtons->sortBy('sort')->values();
                    @endphp
                    @foreach ($lineupButtons as $lineupButton)
                        @php $row = $lineupButton['row']; @endphp
                        @if ($lineupButton['kind'] === 'tab')
                            @php $setlistButton = $lineupButton['button']; @endphp
                            <button type="button" class="fes-lineup-artist{{ $setlistButton['key'] === $defaultSetlistTab ? ' fes-lineup-artist--current' : '' }}" data-setlist-tab="{{ $setlistButton['key'] }}">{{ $setlistButton['key'] === 'main' ? $row['name'] : $setlistButton['name'] }}</button>
                        @elseif ($lineupButton['kind'] === 'current')
                            <button type="button" class="fes-lineup-artist fes-lineup-artist--current">{{ $row['name'] }}</button>
                        @else
                            @php $otherButton = $lineupButton['button']; @endphp
                            <a href="{{ $otherButton['url'] }}" class="fes-lineup-artist{{ $row['sameDay'] ? '' : ' fes-lineup-artist--other-day' }}"
                               title="{{ $row['sameDay'] ? '同じ日に出演' : '別の日に出演' }}">{{ $otherButton['name'] }}</a>
                        @endif
                    @endforeach
                </div>
                <script>
                // スマホは編集ボタンが見出しの左下・パターン一覧が右下にある。アーティストのボタンが重なるときだけ、
                // 左右に角のボタンの分を空ける（名前はボタンの中で折り返す）。重ならなければ横幅をそのまま使う。
                // 左右を空けてもまだ重なるとき（角のボタンの高さに並びが届くとき）は、重なる分だけ下を空ける
                (function () {
                    var lineup = document.currentScript.previousElementSibling;
                    var box = lineup.parentElement;
                    function corners() {
                        return Array.prototype.filter.call(box.children, function (el) {
                            return el !== lineup && el.offsetParent && getComputedStyle(el).position === 'absolute';
                        });
                    }
                    // 重なっている分の高さ（重なっていなければ 0）
                    function overlap() {
                        var need = 0;
                        corners().forEach(function (btn) {
                            var b = btn.getBoundingClientRect();
                            lineup.querySelectorAll('.fes-lineup-artist').forEach(function (pill) {
                                var p = pill.getBoundingClientRect();
                                if (p.right > b.left - 4 && p.left < b.right + 4 && p.bottom + 6 > b.top && p.top < b.bottom) {
                                    need = Math.max(need, p.bottom + 6 - b.top);
                                }
                            });
                        });
                        return need;
                    }
                    function update() {
                        lineup.style.padding = '';
                        if (!overlap()) return;
                        lineup.style.padding = '0 44px';
                        var need = overlap();
                        if (need > 0) lineup.style.paddingBottom = Math.ceil(need) + 'px';
                    }
                    update();
                    window.addEventListener('resize', update);
                    window.addEventListener('load', update);
                })();
                </script>
            @endif
        </div>
    </div>

    @if ($lineupRows->isNotEmpty())
        <style>
            .fes-lineup { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; margin: 27px 0 0; }
            .fes-lineup-label { color: #718096; font-size: 0.85rem; margin-right: 2px; }
            /* 名前が長くて折り返すときは、ボタンの高さを文字に合わせて伸ばす（はみ出さないように） */
            .fes-lineup-artist { display: inline-flex; align-items: center; justify-content: center; min-height: 30px; max-width: 100%; padding: 4px 14px; border-radius: 15px;
                border: 1px solid #764ba2; background: white; color: #764ba2; font-size: 0.85rem; line-height: 1.4; text-align: center; text-decoration: none; }
            .fes-lineup-artist:hover { background: #764ba2; color: white; text-decoration: none; }
            .fes-lineup-artist--current { background: #764ba2; color: white; }
            .fes-lineup-artist--other-day { border-color: #cbd5e0; color: #718096; }
            .fes-lineup-artist--other-day:hover { background: #718096; border-color: #718096; color: white; }
            button.fes-lineup-artist { cursor: pointer; font-family: inherit; }
            /* 見出しの中（紫の上）：白抜き。開いているのは白地に紫 */
            .fes-lineup--hero { margin: 16px 0 4px; }
            .fes-lineup--hero .fes-lineup-artist { border-color: rgba(255, 255, 255, 0.7); background: transparent; color: white; }
            .fes-lineup--hero .fes-lineup-artist:hover,
            .fes-lineup--hero .fes-lineup-artist--current { background: white; border-color: white; color: #764ba2; }
            /* 開いているアーティストは、重ねても（スマホで押しても）白地のまま（反転すると表示中のボタンの色が変わって見える） */
            .fes-lineup--hero .fes-lineup-artist--current:hover { background: white; border-color: white; color: #764ba2; }
            /* ページの中で切り替えるタブ（パターンのタブ）は、押した直後もマウスが重なったままなので、開いているものは重ねても白地のまま（反転すると切り替わっていないように見える） */
            .fes-lineup--hero button[data-setlist-tab].fes-lineup-artist--current:hover { background: white; border-color: white; color: #764ba2; }
            /* ボタンが1つだけのときは押せない（指のマークも、重ねたときの反転も出さない） */
            .fes-lineup--single .fes-lineup-artist { cursor: default; pointer-events: none; }
            .fes-lineup--hero .fes-lineup-artist--other-day { border-color: rgba(255, 255, 255, 0.35); color: rgba(255, 255, 255, 0.6); }
            .fes-lineup--hero .fes-lineup-artist--other-day:hover { background: rgba(255, 255, 255, 0.85); border-color: transparent; color: #764ba2; }
        </style>
        @if ($hasSetlistTabs)
            <script>
            // アーティストのタブ：押したタブのセトリだけを出す（Setlists 以外のタブを開いていたら Setlists に戻す）。
            // 開いたタブは URL（?part=）に残し、更新しても同じタブで開く（このライブのアーティストのタブのときは消す）
            (function () {
                function openSetlistTab(btn) {
                    var key = btn.getAttribute('data-setlist-tab');
                    document.querySelectorAll('[data-setlist-tab]').forEach(function (b) { b.classList.toggle('fes-lineup-artist--current', b === btn); });
                    document.querySelectorAll('[data-setlist-tab-panel]').forEach(function (panel) { panel.hidden = panel.getAttribute('data-setlist-tab-panel') !== key; });
                }
                document.addEventListener('click', function (e) {
                    var btn = e.target.closest('[data-setlist-tab]');
                    if (!btn) return;
                    openSetlistTab(btn);
                    var setlistPanel = document.querySelector('[data-live-tab-panel="setlist"]');
                    var setlistBtn = document.querySelector('.live-tab-btn[data-live-tab="setlist"]');
                    if (setlistBtn && setlistPanel && setlistPanel.hidden) setlistBtn.click();
                    var url = new URL(window.location.href);
                    var key = btn.getAttribute('data-setlist-tab');
                    if (key === 'main') {
                        url.searchParams.delete('part');
                    } else {
                        url.searchParams.set('part', key);
                    }
                    history.replaceState(history.state, '', url);
                });
                document.addEventListener('DOMContentLoaded', function () {
                    var wanted = new URLSearchParams(window.location.search).get('part');
                    var btn = wanted && document.querySelector('[data-setlist-tab="' + wanted.replace(/[^a-z]/g, '') + '"]');
                    if (btn) openSetlistTab(btn);
                });
            })();
            </script>
        @endif
    @endif

    {{-- ライブのページ（公式・マイページとも $liveStats がある）は、Summary を Setlists の右隣のタブにする（?tab=summary はそのタブを開く）。
         $liveStats を渡さないときは、今までどおり Summary だけの表示 --}}
    @php $liveTabsMode = !empty($liveStats); @endphp
    @if (($tab ?? null) === 'summary' && !$liveTabsMode)
        {{-- Live一覧の「Summary」タブから遷移してきた場合、ページ本文には
             Summarizeの内容をそのままテキスト表示する。ただし、タイトル右の
             パターン一覧アイコン（fa-bars、見出し内で先に描画済み）はDOM上の
             .live-column-wrap[data-pattern-label]を探して選択肢を作るため、
             通常のセットリスト自体も非表示のまま埋め込んでおき、アイコンから
             引き続きパターンジャンプ・Summarize呼び出しを使えるようにする。 --}}
        <div class="setlist" style="display: none;">
            @include('db_concerts._setlist_rows', ['tourSetlists' => $tourSetlists, 'songs' => $songs, 'songLinkResolver' => $songLinkResolver])
        </div>
        @include('db_concerts._summary_page')
    @else
        {{-- Setlists / Summary / Analyze / Timeline のタブ（公式のライブで、中身があるときだけ）。Summary はパターンに違いのあるライブ、
             Analyze はアーティストの stats と同じ決まりのそのライブの stats、Timeline は演奏した曲の発売年の年表。
             SCHEDULE は Setlists のタブにだけ、前後のリンクはどのタブでも出す。
             スマホで Summary を最初に開くのは、特定のセトリ（?view=standard・?pattern=）を開くとき以外 --}}
        @php
            $hasSummaryTab = $liveTabsMode && isset($setlistSummaries) && $setlistSummaries->count();
            // Analyze：General（ライブの stats）と Personal（ログインしている人の参戦歴と Yet to Hear）。どちらかがあればタブを出す
            $hasGeneralStats = !empty($liveStats) && collect($liveStats)->only(['returns', 'debuts', 'lateDebuts', 'onlyHere', 'notPlayedSince', 'yetToHear'])->contains(fn ($rows) => count($rows));
            // 曲を1曲も登録していないライブは、参戦歴があっても Analyze を出さない
            $hasSongs = $tourSetlists->contains(fn ($model) => !empty($model->setlist) || !empty($model->encore));
            $hasPersonalStats = $hasSongs && !empty($personalStats) && (count($personalStats['attendances']) || count($personalStats['yetToHear']));
            $hasLiveStats = $hasGeneralStats || $hasPersonalStats;
            $hasTimeline = !empty($liveStats['releaseYears'] ?? []);
        @endphp
        @if ($hasSummaryTab || $hasLiveStats || $hasTimeline)
            {{-- 見出し（ライブ名・日付）とタブの間をあける --}}
            <div class="container" style="padding-top: 27px;">
                @include('mypage.attendances._live_tabs', ['liveTabs' => array_filter(['setlist' => 'Setlists', 'summary' => $hasSummaryTab ? 'Summary' : null, 'analyze' => $hasLiveStats ? 'Analyze' : null, 'timeline' => $hasTimeline ? 'Timeline' : null]), 'liveMobileDefault' => $hasSummaryTab && request()->query('view') !== 'standard' && !request()->filled('pattern') ? 'summary' : null])
            </div>
        @endif
        {{-- タブがあるときは、セトリの上の 19px を差し引いて、最初の見出しがタブの 27px 下に来るようにする --}}
        <div data-live-tab-panel="setlist" @if ($hasSummaryTab || $hasLiveStats || $hasTimeline) style="margin-top: -19px;" @endif>
        <div data-setlist-tab-panel="main" @if (($defaultSetlistTab ?? 'main') !== 'main') hidden @endif>
        <div class="setlist-standard-page{{ $totalOlCount === 1 ? ' is-single-pattern' : '' }}{{ !$liveTabsMode && isset($setlistSummaries) && $setlistSummaries->count() ? ' has-responsive-summary' : '' }}{{ request()->query('view') === 'standard' ? ' is-mobile-selected' : '' }}">
        <div class="{{ $totalOlCount >= 3 ? 'container-fluid' : 'container' }} database-year-content">
            <div class="row justify-content-center">
                <div class="{{ $colClass }}">
                    <div class="setlist" style="width: 100%;">
                        @include('db_concerts._setlist_rows', ['tourSetlists' => $tourSetlists, 'songs' => $songs, 'songLinkResolver' => $songLinkResolver, 'rowTabs' => true])
                    </div>
                </div>
            </div>
        </div>
        </div>

        </div>{{-- data-setlist-tab-panel="main" --}}

        {{-- スマホで Summary を初めに出す表示は、タブの無いライブ（マイページのライブのページ）だけ。公式のライブは Summary のタブ --}}
        @if (!$liveTabsMode && isset($setlistSummaries) && $setlistSummaries->count())
            <div class="setlist-responsive-summary-page{{ request()->query('view') === 'standard' ? ' is-mobile-hidden' : '' }}">
                @include('db_concerts._summary_page')
            </div>
        @endif
        @if ($hasSetlistTabs)
            @foreach ($setlistTabs as $setlistTab)
                @php $tabColumns = $setlistTab['setlists']->filter(fn ($model) => is_array($model->setlist) && count($model->setlist) > 0)->count(); @endphp
                <div data-setlist-tab-panel="{{ $setlistTab['key'] }}" @if ($setlistTab['key'] !== $defaultSetlistTab) hidden @endif>
                    {{-- 1パターンのタブは本編と同じく、列を中身に合わせて広げる（曲名と featuring を1行に） --}}
                    <div class="setlist-standard-page{{ $tabColumns === 1 ? ' is-single-pattern' : '' }}">
                    <div class="{{ $tabColumns >= 3 ? 'container-fluid' : 'container' }} database-year-content">
                        <div class="row justify-content-center">
                            <div class="{{ $tabColumns <= 2 ? 'col-xl-9' : 'col-xl-12' }}">
                                {{-- 既存のアーティストを選んだタブは、そのアーティストのページへのリンク --}}
                                @if ($setlistTab['url'])
                                    <p class="setlist-tab-artist-link"><a href="{{ $setlistTab['url'] }}">{{ $setlistTab['name'] }} <i class="fa-solid fa-chevron-right"></i></a></p>
                                @endif
                                <div class="setlist" style="width: 100%;">
                                    @include('db_concerts._setlist_rows', ['tourSetlists' => $setlistTab['setlists'], 'songs' => $songs, 'songLinkResolver' => $songLinkResolver])
                                </div>
                            </div>
                        </div>
                    </div>
                    </div>
                </div>
            @endforeach
        @endif
        </div>{{-- data-live-tab-panel="setlist" --}}
        @if ($hasSummaryTab)
            <div data-live-tab-panel="summary" hidden style="margin-top: -25px;">
                @include('db_concerts._summary_page')
            </div>
        @endif
        @if ($hasLiveStats)
            <div data-live-tab-panel="analyze" hidden>
                {{-- タブと最初の枠の間は、参加記録・Yuki's Setlists のページと同じ 8px（タブの下の余白だけ） --}}
                <div class="container database-year-content" style="padding-top: 0;">
                    <div class="row justify-content-center">
                        {{-- Analyze・Timeline は1列なので、Yuki's Setlists・参加記録のページと同じ幅（PC は最大 770px で中央。live-detail-column） --}}
                        <div class="col-xl-9 live-detail-column">
                            @php $analyzeDefault = $hasGeneralStats ? 'general' : 'personal'; @endphp
                            @if ($hasPersonalStats)
                                {{-- General / Personal のタブ（フェスのアーティストのタブと同じ形） --}}
                                <div class="live-analyze-tabs" style="display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin-bottom: 20px;">
                                    @foreach (['general' => 'General', 'personal' => 'Personal'] as $analyzeKey => $analyzeLabel)
                                        @if ($analyzeKey === 'personal' || $hasGeneralStats)
                                            <button type="button" class="live-analyze-tab-btn{{ $analyzeKey === $analyzeDefault ? ' is-active' : '' }}" data-analyze-tab="{{ $analyzeKey }}">{{ $analyzeLabel }}</button>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                            @if ($hasGeneralStats)
                                <div data-analyze-panel="general" @if ($analyzeDefault !== 'general') hidden @endif>
                                    @include('mypage.attendances._live_stats', ['liveStats' => $liveStats, 'liveStatsSongUrl' => fn ($id) => $songUrl($id), 'liveStatsTourUrl' => $liveUrl])
                                </div>
                            @endif
                            @if ($hasPersonalStats)
                                <div data-analyze-panel="personal" @if ($analyzeDefault !== 'personal') hidden @endif>
                                    @include('db_concerts._personal_stats', ['personalStats' => $personalStats, 'liveStatsSongUrl' => fn ($id) => $songUrl($id), 'liveStatsTourUrl' => $liveUrl])
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endif
        @if ($hasTimeline)
            <div data-live-tab-panel="timeline" hidden>
                <div class="container database-year-content" style="padding-top: 0;">
                    <div class="row justify-content-center">
                        {{-- Analyze・Timeline は1列なので、Yuki's Setlists・参加記録のページと同じ幅（PC は最大 770px で中央。live-detail-column） --}}
                        <div class="col-xl-9 live-detail-column">
                            @include('mypage.attendances._live_timeline', ['releaseYears' => $liveStats['releaseYears'], 'hikigatariSongIds' => $liveStats['hikigatari'] ?? [], 'hikigatariBothSongIds' => $liveStats['hikigatariBoth'] ?? [], 'liveStatsSongUrl' => fn ($id) => $songUrl($id)])
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @if (isset($setlistSummaries) && $setlistSummaries->count())
            <div id="setlistSummaryOverlay" style="display: none; position: fixed; inset: 0; background: rgba(20,22,30,0.5); z-index: 1050; align-items: center; justify-content: center;">
                @foreach ($setlistSummaries as $rowNum => $summary)
                    @php $summaryNumber = 0; @endphp
                    <div class="setlist setlist-summary-popup" data-summary-row="{{ $rowNum }}" style="display: none; background: white; border-radius: 15px; overflow: hidden; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); padding: 30px; max-width: 560px; width: calc(100% - 32px); max-height: 80vh; overflow-y: auto; position: relative;">
                        <button type="button" class="setlist-summary-close" style="position: absolute; top: 16px; right: 16px; border: none; background: #f0f1f6; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; color: #718096; font-size: 16px; line-height: 1; flex-shrink: 0;">&times;</button>
                        <h3 style="margin: 0 44px 20px 0; font-size: 18px;">{{ $tours->title }}</h3>
                        <ol class="live-column">
                            @foreach (['setlist' => $summary['setlist'], 'encore' => $summary['encore']] as $section => $rows)
                                @if (count($rows))
                                    @php $currentEncoreBlock = null; $encoreBlockCount = $section === 'encore' ? collect($rows)->flatMap(fn ($r) => $r['variants'])->max(fn ($v) => (int) ($v['encore_block'] ?? 0)) + 1 : 1; @endphp
                                    @foreach ($rows as $row)
                                        {{-- アンコールは行ごとのブロック（ENCORE / DOUBLE ENCORE …）が変わるところに見出しを挟む --}}
                                        @if ($section === 'encore')
                                            @php $rowEncoreBlock = min(array_map(fn ($v) => (int) ($v['encore_block'] ?? 0), $row['variants'] ?: [[]])); @endphp
                                            @if ($rowEncoreBlock !== $currentEncoreBlock)
                                                @php $currentEncoreBlock = $rowEncoreBlock; @endphp
                                                <div style="margin: 20px 0 10px;">
                                                    <span style="color: #999; font-weight: 600; font-size: 0.9rem; letter-spacing: 2px;">{{ \App\Support\EncoreBlocks::label($rowEncoreBlock, $encoreBlockCount, $encoreArtistId) }}</span>
                                                </div>
                                            @endif
                                        @endif
                                        @php
                                            $isExtraRow = collect($row['variants'])->every(fn ($v) => $v['is_extra'] ?? false);
                                            if (!$isExtraRow) {
                                                $summaryNumber = ($summaryNumber ?? 0) + 1;
                                            }
                                        @endphp
                                        @if ($isExtraRow)
                                            <li class="live-column-extra" value="{{ $summaryNumber ?? 0 }}" style="list-style: none;">
                                        @else
                                            <li value="{{ $summaryNumber }}">
                                        @endif
                                            @foreach ($row['variants'] as $variant)
                                                @php
                                                    $featuring = $variant['featuring'] ?? '';
                                                    $featuringType = $variant['featuring_type'] ?? 'guest';
                                                    $featuringDisplay = $featuring !== '' && $featuringType === 'artist'
                                                        ? '/ ' . $featuring
                                                        : $featuring;
                                                    // Summary のページと同じ形にする。タイトルのあるメドレーは、タイトルの行の下に曲を1行ずつ（かっこは付けない）
                                                    $medleyOpen = !empty($variant['medley_title']) ? e($variant['medley_title']) . '<br>' : '';
                                                    $medleyClose = '';
                                                @endphp
                                                {{-- メドレーの曲は2曲目から改行し、「~」は付けない（Summary のページと同じ） --}}
                                                {{-- メドレーの前後で日替わりが変わるところも改行する（「ねぇ / レキシメドレー」と続けず、次の行の頭に「/ レキシメドレー」） --}}
                                                @if (!$loop->first && (!empty($variant['medley']) || !empty(($row['variants'][$loop->index + 1] ?? [])['medley']) || !empty(($row['variants'][$loop->index - 1] ?? [])['medley'])))<br>@endif
                                                <span class="setlist-song-featuring">
                                                    @if ($isExtraRow && $loop->first)
                                                        <span class="setlist-extra-prefix">-&nbsp;</span>
                                                    @endif
                                                    @if (!$loop->first && empty($variant['medley']))
                                                        <span class="setlist-summary-variant-separator">/</span>
                                                    @endif
                                                    @if (!($variant['is_common'] ?? true))
                                                        <strong>
                                                    @endif
                                                    @if ($variant['song_id'])
                                                        {!! $medleyOpen !!}<a href="{{ $songUrl($variant['song_id'], $variant['title']) }}">{{ $variant['title'] }}</a>{!! $medleyClose !!}
                                                    @else
                                                        {!! $medleyOpen !!}{{ $variant['title'] }}{!! $medleyClose !!}
                                                    @endif
                                                    @if (!($variant['is_common'] ?? true))
                                                        </strong>
                                                    @endif
                                                    @if ($featuringDisplay !== '')
                                                        <span class="setlist-featuring setlist-featuring-summary">{{ $featuringDisplay }}</span>
                                                    @endif
                                                </span>
                                            @endforeach
                                        </li>
                                    @endforeach
                                @endif
                            @endforeach
                        </ol>
                    </div>
                @endforeach
            </div>
        @endif
    @endif
    <div class="container database-year-content" style="padding-top: 0;">
        <div class="row justify-content-center">
            <div class="col-xl-9">
                {{-- SCHEDULE はセトリ（Setlist のタブ）の下にだけ出す。タブの無いライブ・Summary の表示ではいつも出る --}}
                <div class="schedule-text" data-live-tab-panel="setlist">
                    <!-- Additional content -->
                    @if (!is_null($tours->schedule))
                        @if ($tourSetlists->count())
                            <hr>
                        @endif
                        <h5>SCHEDULE</h5>
                        @php
                            // SCHEDULE の行（何行目か）=> その公演の公演日とパターン。日付を押すと、そのパターンへ移って公演の行を目立たせる。
                            // 公式のライブは公演日の無いパターンも PatternShows で当てる。マイページのライブは公演日（schedule_dates）だけ
                            $showPatterns = [];
                            $shownSetlists = $tourSetlists->filter(fn ($s) => count((array) $s->setlist) || count((array) $s->encore))->sortBy([['row', 'asc'], ['order_no', 'asc']]);
                            $patternKeys = $tours instanceof \App\Models\DbConcert
                                ? array_map(fn ($keys) => array_map(fn ($key) => substr($key, strpos($key, '|') + 1), $keys), \App\Support\PatternShows::of($shownSetlists))
                                : $shownSetlists->mapWithKeys(fn ($s) => [$s->id => array_map('strval', (array) ($s->schedule_dates ?? []))])->all();
                            foreach ($shownSetlists as $shownSetlist) {
                                foreach ($patternKeys[$shownSetlist->id] ?? [] as $key) {
                                    $showPatterns[$key] ??= $shownSetlist->id;
                                }
                            }
                            $scheduleShows = [];
                            // セトリが1パターンだけ、または1公演だけのライブは、日付にリンクを付けない（飛んでも同じパターンしか無い）
                            $scheduleEntries = $tours->parseScheduleEntries(true);
                            foreach ($shownSetlists->count() > 1 && count($scheduleEntries) > 1 ? $scheduleEntries : [] as $entry) {
                                $key = \App\Support\PatternTitle::key($entry);
                                if (isset($entry['line'], $showPatterns[$key])) {
                                    $scheduleShows[$entry['line']] ??= [
                                        'key' => $key,
                                        'pattern' => 'setlist-pattern-' . $showPatterns[$key],
                                        'url' => $liveUrl($tours->id) . $standardViewQuery . '&' . http_build_query(['pattern' => 'setlist-pattern-' . $showPatterns[$key], 'show' => $key]),
                                    ];
                                }
                            }
                        @endphp
                        @include('partials._schedule', ['schedule' => $tours->schedule, 'venueArtistId' => $tours->artist_id, 'scheduleShows' => $scheduleShows])
                    @endif
                    @if (!is_null($tours->text))
                        <hr>
                        {!! nl2br(e($tours->text)) !!}
                    @endif
                </div>
                {{-- 前後リンク（幅は Yuki's Setlists・参加記録のページと同じ。PC は最大 770px で中央） --}}
                <div style="display: flex; justify-content: space-between; margin-top: 40px; padding-bottom: 40px; max-width: 770px; margin-left: auto; margin-right: auto;">
                    @php
                        // 会場のページから来たときは、同じ会場の前後の公演のリンク（コントローラーで作る）
                        $previousUrl ??= isset($previous) ? $liveUrl($previous->id) . $previousQuery : null;
                        $nextUrl ??= isset($next) ? $liveUrl($next->id) . $nextQuery : null;
                    @endphp
                    @if ($previousUrl)
                        <a href="{{ $previousUrl }}" rel="prev"
                           style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                            <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                            Previous
                        </a>
                    @else
                        <div></div>
                    @endif
                    @if ($nextUrl)
                        <a href="{{ $nextUrl }}" rel="next"
                           style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                            Next
                            <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>



@section('page-script')
<script>
// Summaryページからのハッシュ付き遷移（#setlist-pattern-ID）で、ブラウザ標準の
// スクロール位置復元・アンカージャンプがJSでの正確な位置計算より後から効いて
// しまい、タイトルや1曲目が隠れる位置までずれてしまう。スクリプト読み込み直後
// （DOMContentLoadedより前）にscrollRestorationを明示的にmanualへ切り替え、
// ブラウザ自身による自動スクロール調整を止める。
if ('scrollRestoration' in history) {
    history.scrollRestoration = 'manual';
}
document.addEventListener('DOMContentLoaded', function () {
    function updateSongFeaturingWrap() {
        // 1パターンのときは、PCでもスマホでも featuring を次の行に送らない（横に並ぶ列が無いので、自然な折り返しに任せる）
        var isSinglePatternOnDesktop = {{ $visiblePatternCount <= 1 ? 'true' : 'false' }};

        document.querySelectorAll('.setlist-song-featuring').forEach(function (item) {
            item.classList.remove('is-feature-wrap');
            if (isSinglePatternOnDesktop) {
                return;
            }
            if (!item.querySelector('.setlist-featuring')) {
                return;
            }

            var measure = item.cloneNode(true);
            measure.style.cssText = 'position:fixed;left:-10000px;top:0;display:inline-block;width:max-content;max-width:none;white-space:nowrap;visibility:hidden;';
            measure.querySelectorAll('.setlist-featuring').forEach(function (featuring) {
                featuring.style.cssText += ';display:inline;max-width:none;white-space:nowrap;';
            });
            document.body.appendChild(measure);
            var width = measure.getBoundingClientRect().width;
            measure.remove();

            if (width > 350) {
                item.classList.add('is-feature-wrap');
            }
        });
    }

    // 公演日の見出しをたたむ行数（これより少なければ全部出す）。たたむと1行目だけ出す（PatternTitle::VISIBLE_LINES）
    var SUBTITLE_COLLAPSE_LINES = 2;

    // 公演日の見出しの1行目が、長い会場名で折り返しているか（そのときも、1公演でもたたんで1行にする）
    function firstDateLineWraps(el) {
        var line = el.querySelector('.setlist-schedule-date-line:not(.setlist-schedule-date-line--title)');
        if (!line) {
            return false;
        }
        var lineHeight = parseFloat(window.getComputedStyle(line).lineHeight);
        if (!Number.isFinite(lineHeight)) {
            lineHeight = parseFloat(window.getComputedStyle(line).fontSize) * 1.5;
        }
        return line.getBoundingClientRect().height > lineHeight * 1.5;
    }

    function updatePatternSubtitleAccordions() {
        document.querySelectorAll('.setlist-pattern-wrap .setlist-subtitle-auto').forEach(function (heading) {
            // 作り直しても、開いている見出しは開いたままにする
            var wasExpanded = heading.classList.contains('is-expanded');
            heading.classList.remove('setlist-subtitle-collapsible', 'is-expanded');

            // 改行位置を固定せず出力した見出し自身の実高さを見る。
            // max-heightを外した状態で1行分より十分高ければ、実際に折り返している。
            var style = window.getComputedStyle(heading);
            var lineHeight = parseFloat(style.lineHeight);
            if (!Number.isFinite(lineHeight)) {
                lineHeight = parseFloat(style.fontSize) * 1.2;
            }
            // 公演日の見出しは、2行（公演）以上か、1行目が長い会場名で折り返しているならたたむ（1行目と「他 N 公演」）
            var dateLines = heading.querySelectorAll('.setlist-schedule-date-line:not(.setlist-schedule-date-line--title)').length;
            var wrapsNaturally = dateLines ? dateLines >= SUBTITLE_COLLAPSE_LINES || firstDateLineWraps(heading) : heading.scrollHeight > lineHeight * 1.5;
            if (wrapsNaturally) {
                heading.classList.add('setlist-subtitle-collapsible');
                heading.classList.toggle('is-expanded', wasExpanded);
                heading.onclick = function () {
                    heading.classList.toggle('is-expanded');
                };
            } else {
                heading.onclick = null;
            }
        });
    }

    // スマホでスクロールしてアドレスバーが出入りしたとき（高さだけが変わる）にも resize が来るので、横の幅が変わったときだけ作り直す
    var onWidthResize = function (callback) {
        var lastWidth = window.innerWidth;
        window.addEventListener('resize', function () {
            if (window.innerWidth === lastWidth) {
                return;
            }
            lastWidth = window.innerWidth;
            callback();
        });
    };

    // PC：段の並び（Setlists のパターン・Summary の段）を見た目で中央に寄せる。列の幅・間隔は今までどおり（350px・450px の列）で、
    // いちばん右の列の右の空き（列の幅と、その段でいちばん長い曲名の幅の差）だけ、右の余白を詰める（決まった幅のままだと右の列の右側が空いて、全体が左に寄って見えるため）。
    // スマホは今までどおり。隠れている段は開いたときに測る
    function fitColumnWidths() {
        var isPc = window.matchMedia('(min-width: 768px)').matches;
        document.querySelectorAll('.setlist-row').forEach(function (row) {
            if (row.closest('.is-single-pattern')) return;
            var cols = Array.prototype.filter.call(row.querySelectorAll('.setlist-pattern-wrap, .setlist-summary-wrap'), function (col) {
                return col.closest('.setlist-row') === row;
            });
            if (!cols.length) return;
            if (!isPc) {
                cols.forEach(function (col) {
                    col.style.width = ''; col.style.minWidth = ''; col.style.maxWidth = ''; col.style.marginRight = '';
                    var list = col.querySelector('ol.live-column');
                    if (list) list.style.minWidth = '';
                });
                return;
            }
            if (row.offsetParent === null) return;
            cols.forEach(function (col) { col.style.minWidth = '0'; col.style.maxWidth = ''; col.style.width = 'max-content'; });
            // Setlists のパターンは曲目（ol）の幅で測る（公演日の見出しは、その幅の中でたたむ）。Summary は段のタイトルも含めた列の幅
            var maxWidth = 0;
            cols.forEach(function (col) {
                var list = col.classList.contains('setlist-pattern-wrap') ? col.querySelector('ol.live-column') : null;
                // 曲目の欄にも最小幅（350px）があるので、PC では外す
                if (list) { list.style.minWidth = '0'; list.style.width = 'max-content'; }
                maxWidth = Math.max(maxWidth, (list || col).getBoundingClientRect().width);
                if (list) list.style.width = '';
            });
            cols.forEach(function (col) {
                var list = col.querySelector('ol.live-column');
                col.style.minWidth = ''; col.style.width = ''; col.style.maxWidth = ''; col.style.marginRight = '';
                if (list) list.style.minWidth = '';
            });
            // 公演日の見出しが曲名より長いときは、見出しの幅（列の幅まで）も入れる（見出しが右にはみ出して、全体が右に寄って見えるため）
            cols.forEach(function (col) {
                var heading = col.querySelector('.setlist-subtitle-heading');
                if (!heading) return;
                // 文字の幅（見出しの中の文字の左端から右端まで）
                var left = Infinity, right = -Infinity;
                var walker = document.createTreeWalker(heading, NodeFilter.SHOW_TEXT);
                while (walker.nextNode()) {
                    if (!walker.currentNode.textContent.trim()) continue;
                    var range = document.createRange();
                    range.selectNodeContents(walker.currentNode);
                    Array.prototype.forEach.call(range.getClientRects(), function (rect) {
                        if (rect.width) { left = Math.min(left, rect.left); right = Math.max(right, rect.right); }
                    });
                }
                if (right > left) maxWidth = Math.max(maxWidth, Math.min(right - left, col.getBoundingClientRect().width));
            });
            var last = cols[cols.length - 1];
            var overflows = row.scrollWidth > row.clientWidth;
            var gap = last.getBoundingClientRect().width - Math.ceil(maxWidth);
            // はみ出す段（左から並べる）は詰めない
            // 右の余りは列の幅を縮めて詰める（右の余白をマイナスにすると、列の箱がはみ出して横スクロールが出る）
            if (!overflows && gap > 0) {
                var trimmed = (last.getBoundingClientRect().width - gap) + 'px';
                last.style.minWidth = '0'; last.style.width = trimmed; last.style.maxWidth = trimmed;
                var lastList = last.querySelector('ol.live-column');
                if (lastList) lastList.style.minWidth = '0';
            }
            row.style.justifyContent = overflows ? 'flex-start' : 'safe center';
        });
    }

    updateSongFeaturingWrap();
    fitColumnWidths();
    updatePatternSubtitleAccordions();
    // タブ（Setlists / Summary・段のタブ）を開いたら測り直す（見出しの高さをそろえる処理より先に）
    document.addEventListener('live-tab-opened', fitColumnWidths);
    onWidthResize(fitColumnWidths);
    onWidthResize(updateSongFeaturingWrap);
    onWidthResize(updatePatternSubtitleAccordions);
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(function () {
            updateSongFeaturingWrap();
            fitColumnWidths();
            updatePatternSubtitleAccordions();
        });
    }

    // Summaryタイトルはフォント読込後・画面幅変更後にも実際の高さを比較し、
    // 複数行が切り詰められる場合だけアコーディオンを有効にする。
    function updateSummarySubtitleAccordions() {
        document.querySelectorAll('.setlist-subtitle-wrap').forEach(function (el) {
            var wasExpanded = el.classList.contains('is-expanded');
            el.classList.add('setlist-subtitle-collapsible');
            el.classList.remove('is-expanded');
            var clampedHeight = el.getBoundingClientRect().height;
            el.classList.add('is-expanded');
            var fullHeight = el.getBoundingClientRect().height;
            var firstLineWraps = firstDateLineWraps(el);
            el.classList.remove('is-expanded');
            // 公演日の見出しは、ツアーのページと同じく2行（公演）以上か、1行目が折り返しているならたたむ
            var dateLines = el.querySelectorAll('.setlist-schedule-date-line:not(.setlist-schedule-date-line--title)').length;

            if (dateLines ? dateLines >= SUBTITLE_COLLAPSE_LINES || firstLineWraps : fullHeight > clampedHeight + 1) {
                el.classList.toggle('is-expanded', wasExpanded);
                el.onclick = function () {
                    el.classList.toggle('is-expanded');
                };
            } else {
                el.classList.remove('setlist-subtitle-collapsible');
                el.onclick = null;
            }
        });
    }

    updateSummarySubtitleAccordions();
    onWidthResize(updateSummarySubtitleAccordions);
    // タブ（Setlists / Summary など）を開いたら測り直す（隠れていた間は高さが0で、見出しが消えたままになるため）
    document.addEventListener('live-tab-opened', updateSummarySubtitleAccordions);
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(updateSummarySubtitleAccordions);
    }
    document.querySelectorAll('.setlist-row').forEach(function (row) {
        // はみ出す段は左から並べる（スマホ）。PC は fitColumnWidths で決める（ここで上書きすると、詰めた段が右に寄る）
        if (!window.matchMedia('(min-width: 768px)').matches && row.scrollWidth > row.clientWidth) {
            row.style.justifyContent = 'flex-start';
        }
        var areas = row.querySelectorAll('.setlist-subtitle-area');
        var recalcSubtitleHeights = function () {
            var maxH = 0;
            areas.forEach(function (a) { a.style.height = 'auto'; maxH = Math.max(maxH, a.scrollHeight); });
            // 隠れているタブの中（高さが測れない）は書き込まない。0 を入れると、見出しが消える・見切れる
            if (maxH === 0) return;
            areas.forEach(function (a) { a.style.height = maxH + 'px'; });
        };
        recalcSubtitleHeights();
        // タブ（Setlists / Summary など）を開いたら、見出しの折りたたみを測り直してから高さをそろえ直す
        document.addEventListener('live-tab-opened', function () {
            updatePatternSubtitleAccordions();
            recalcSubtitleHeights();
        });

        // 日付・地名を1行目のみ表示している見出しを展開/折りたたみしたら、
        // カード間で揃えている高さも再計算する
        row.querySelectorAll('.setlist-subtitle-collapsible').forEach(function (heading) {
            heading.addEventListener('click', function () {
                recalcSubtitleHeights();
            });
        });

        // 横スクロール中、画面中央に見えているグループのタイトルを追従表示する
        // （PC幅では各グループの見出し(h4)を固定表示するので不要。モバイル幅のみ使う）
        var stickyTitle = row.previousElementSibling;
        if (window.innerWidth <= 767 && stickyTitle && stickyTitle.classList.contains('setlist-group-title-sticky')) {
            var groupWraps = row.querySelectorAll('.setlist-group-wrap[data-group-title]');
            var updateStickyTitle = function () {
                var rowRect = row.getBoundingClientRect();
                var centerX = rowRect.left + rowRect.width / 2;
                var currentTitle = '';
                groupWraps.forEach(function (wrap) {
                    var rect = wrap.getBoundingClientRect();
                    if (rect.left <= centerX && rect.right >= centerX) {
                        currentTitle = wrap.getAttribute('data-group-title') || '';
                    }
                });
                if (!currentTitle && groupWraps.length) {
                    currentTitle = groupWraps[0].getAttribute('data-group-title') || '';
                }
                stickyTitle.textContent = currentTitle;
            };
            updateStickyTitle();
            row.addEventListener('scroll', updateStickyTitle, { passive: true });
        }
    });

    function setupPatternSelect(selectId) {
        var patternSelect = document.getElementById(selectId);
        if (!patternSelect) {
            return;
        }
        // タブのパターン（共演コーナーなど）は、本編のパターンの一覧に入れない

        var wraps = document.querySelectorAll('.live-column-wrap[data-pattern-label]:not([data-live-tab-panel^="part"] *)');
        // タブのあるページ（公式のライブ）は Summary がタブなので、パターン一覧に Summarize・Summaryに移動 を出さない
        var summaryRowNums = @json(!empty($liveStats)) ? [] : Array.prototype.map.call(
            document.querySelectorAll('.setlist-summary-popup[data-summary-row]'),
            function (popup) { return popup.getAttribute('data-summary-row'); }
        );

        var rowNums = [];
        var groupTitlesByRow = {};
        wraps.forEach(function (wrap) {
            var rowEl = wrap.closest('.setlist-row');
            var rowNum = rowEl ? rowEl.getAttribute('data-row-num') : null;
            if (rowNum !== null && rowNums.indexOf(rowNum) === -1) {
                rowNums.push(rowNum);
            }
            var groupWrap = wrap.closest('.setlist-group-wrap');
            var groupTitle = groupWrap ? (groupWrap.getAttribute('data-group-title') || '') : '';
            if (rowNum !== null && groupTitle) {
                groupTitlesByRow[rowNum] = groupTitlesByRow[rowNum] || [];
                if (groupTitlesByRow[rowNum].indexOf(groupTitle) === -1) {
                    groupTitlesByRow[rowNum].push(groupTitle);
                }
            }
        });
        var hasMultipleRows = rowNums.length > 1;

        var currentContainer = patternSelect;
        var currentRowNum = null;
        var currentGroupTitle = null;
        var summaryShownForRow = {};
        wraps.forEach(function (wrap, index) {
            var rowEl = wrap.closest('.setlist-row');
            var rowNum = rowEl ? rowEl.getAttribute('data-row-num') : null;
            var groupWrap = wrap.closest('.setlist-group-wrap');
            var groupTitle = groupWrap ? groupWrap.getAttribute('data-group-title') : null;
            var rowChanged = rowNum !== null && rowNum !== currentRowNum;
            var groupChanged = groupTitle !== currentGroupTitle;

            // row内のグループ名が複数種類ある場合、Summarizeはどのグループにも属さない
            // row全体の先頭に入れる（特定のサブグループのoptgroupの中に入れるのは意味的に誤り）。
            // row内のグループ名が1種類だけ（またはグループ名が無い）場合は、そのグループの
            // optgroupの中に入れてよい（実質row全体を覆う唯一のグループのため）。
            var groupTitleCountInRow = (groupTitlesByRow[rowNum] || []).length;
            var summarizeGoesOutsideGroup = groupTitleCountInRow > 1;

            if (rowChanged) {
                currentRowNum = rowNum;
                if (summarizeGoesOutsideGroup && !summaryShownForRow[rowNum] && summaryRowNums.indexOf(rowNum) !== -1) {
                    summaryShownForRow[rowNum] = true;
                    var summaryOption = document.createElement('option');
                    summaryOption.value = '__summary_' + rowNum + '__';
                    summaryOption.textContent = 'Summarize';
                    patternSelect.appendChild(summaryOption);
                }
            }

            // rowまたはグループ名（同じrow内の曲順グループ見出し）が切り替わるたびに
            // 新しいoptgroupを作る。
            if (rowChanged || groupChanged) {
                currentGroupTitle = groupTitle;

                // グループ名が無い段は、段のタブと同じ名前（タブが無ければ Row N）
                var rowTabBtn = document.querySelector('.setlist-row-tab-btn[data-setlist-row-tab="' + rowNum + '"]');
                var label = groupTitle ? groupTitle : (hasMultipleRows ? (rowTabBtn ? rowTabBtn.textContent.trim() : 'Row ' + rowNum) : '');

                if (label) {
                    var rowOptgroup = document.createElement('optgroup');
                    rowOptgroup.label = label;
                    patternSelect.appendChild(rowOptgroup);
                    currentContainer = rowOptgroup;
                } else {
                    currentContainer = patternSelect;
                }

                if (!summarizeGoesOutsideGroup && !summaryShownForRow[rowNum] && summaryRowNums.indexOf(rowNum) !== -1) {
                    summaryShownForRow[rowNum] = true;
                    var summaryOptionInGroup = document.createElement('option');
                    summaryOptionInGroup.value = '__summary_' + rowNum + '__';
                    summaryOptionInGroup.textContent = 'Summarize';
                    currentContainer.appendChild(summaryOptionInGroup);
                }
            }

            var option = document.createElement('option');
            option.value = String(index);
            option.textContent = wrap.getAttribute('data-pattern-label');
            currentContainer.appendChild(option);
        });
        @if (!(($tab ?? null) === 'summary' && !$liveTabsMode))
            var isMobileSummaryView = window.matchMedia('(max-width: 767px)').matches
                && document.querySelector('.setlist-responsive-summary-page:not(.is-mobile-hidden)');
            if (summaryRowNums.length && !isMobileSummaryView) {
                var summarySeparator = document.createElement('hr');
                patternSelect.appendChild(summarySeparator);

                var summaryPageOption = document.createElement('option');
                summaryPageOption.value = '__summary_page__';
                summaryPageOption.textContent = 'Summaryに移動';
                patternSelect.appendChild(summaryPageOption);
            }
        @endif
        patternSelect.addEventListener('change', function () {
            if (patternSelect.value === '__summary_page__') {
                // Summary のタブがあれば、そのタブを開く
                var summaryTabBtn = document.querySelector('.live-tab-btn[data-live-tab="summary"]');
                if (summaryTabBtn) {
                    summaryTabBtn.click();
                    patternSelect.value = '';
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    return;
                }
                window.location.href = '{{ $liveUrl($tours->id) }}?tab=summary{{ !empty($from) ? '&from=' . urlencode($from) : '' }}';
                return;
            }
            if (patternSelect.value.indexOf('__summary_') === 0) {
                var rowNum = patternSelect.value.replace('__summary_', '').replace('__', '');
                openSetlistSummary(rowNum);
                patternSelect.value = '';
                return;
            }
            var wrap = wraps[Number(patternSelect.value)];
            // タブのあるページで Setlists 以外のタブを開いていたら、Setlists のタブに戻してからそのパターンへ
            var setlistTabBtn = document.querySelector('.live-tab-btn[data-live-tab="setlist"]');
            if (setlistTabBtn) {
                setlistTabBtn.click();
            }
            @if (($tab ?? null) === 'summary' && !$liveTabsMode)
                // Summaryテキスト表示ページでは通常のセットリスト自体を非表示で
                // 埋め込んでいるだけなので、その場でスクロールしても意味が無い。
                // 通常表示に切り替え、選択したパターンの位置へ移動する。
                if (wrap && wrap.id) {
                    var standardViewUrl = '{{ $liveUrl($tours->id) }}{{ $standardViewQuery }}';
                    window.location.href = standardViewUrl + '&pattern=' + encodeURIComponent(wrap.id) + '&picked=1';
                }
                return;
            @else
                // モバイルではSummaryを初期表示し、通常セットリストはCSSで隠しているため、
                // 選択したパターンの位置へスクロールする通常表示に遷移する。
                if (isMobileSummaryView) {
                    if (wrap && wrap.id) {
                        window.location.href = '{{ $liveUrl($tours->id) }}{{ $standardViewQuery }}&pattern=' + encodeURIComponent(wrap.id) + '&picked=1';
                    }
                    return;
                }
            @endif
            if (wrap) {
                highlightPatternLines(wrap);
                scrollToPatternWrap(wrap);
                patternSelect.value = '';
            }
        });
    }

    setupPatternSelect('spPatternListSelect');
    setupPatternSelect('pcPatternListSelect');

    // Summaryから通常表示へ移るとき、URLハッシュを使うとブラウザ標準の
    // アンカージャンプと独自スクロールが競合する。patternクエリを使い、
    // 通常表示のレイアウトが確定してから独自スクロールだけを実行する。
    var patternTargetId = new URLSearchParams(window.location.search).get('pattern');
    if (!patternTargetId && window.location.hash.indexOf('#setlist-pattern-') === 0) {
        patternTargetId = window.location.hash.slice(1);
    }
    if (patternTargetId) {
        var patternTarget = document.getElementById(patternTargetId);
        if (patternTarget) {
            window.scrollTo(0, 0);
            var pageAssetsReady = new Promise(function (resolve) {
                if (document.readyState === 'complete') {
                    resolve();
                } else {
                    window.addEventListener('load', resolve, { once: true });
                }
            });
            var fontsReady = document.fonts && document.fonts.ready
                ? document.fonts.ready
                : Promise.resolve();
            Promise.all([pageAssetsReady, fontsReady]).then(function () {
                // load/font完了後に2フレーム待ち、画像・フォント反映後の位置で計算する。
                requestAnimationFrame(function () {
                    requestAnimationFrame(function () {
                        scrollToPatternWrap(patternTarget, 'auto');
                    });
                });
            });
        }
    }


    var summaryOverlay = document.getElementById('setlistSummaryOverlay');
    if (summaryOverlay) {
        summaryOverlay.addEventListener('click', function (e) {
            if (e.target === summaryOverlay) {
                closeSetlistSummary();
            }
        });
        summaryOverlay.querySelectorAll('.setlist-summary-close').forEach(function (btn) {
            btn.addEventListener('click', closeSetlistSummary);
        });
    }
});

function scrollToPatternWrap(wrap, behavior) {
    // 段のタブで隠れている段なら、先に開く
    if (typeof openSetlistRowOf === 'function') openSetlistRowOf(wrap);
    var header = document.querySelector('nav.fixed-top');
    var headerBottom = header ? header.getBoundingClientRect().bottom : 0;
    var wrapRect = wrap.getBoundingClientRect();

    // グループ見出しを含むグループ全体（.setlist-group-wrap）の先頭を
    // 基準にスクロールする（PCは見出しが子要素として表示され、モバイルは
    // 見出し自体は隠れていてもラッパーの位置は変わらない）。
    // 見出しが無いグループは、その分オフセットを少なくする。
    var groupWrap = wrap.closest('.setlist-group-wrap');
    var hasGroupTitle = groupWrap && !!groupWrap.querySelector('.setlist-group-title');
    var scrollAnchorRect = groupWrap ? groupWrap.getBoundingClientRect() : wrapRect;
    var row = wrap.closest('.setlist-row');
    var stickyTitle = row ? row.previousElementSibling : null;
    var hasMobileStickyTitle = window.matchMedia('(max-width: 767px)').matches
        && stickyTitle
        && stickyTitle.classList.contains('setlist-group-title-sticky');
    var stickyTitleMarginTop = hasMobileStickyTitle
        ? (parseFloat(window.getComputedStyle(stickyTitle).marginTop) || 0)
        : 0;
    var extraOffset = hasMobileStickyTitle
        ? stickyTitle.offsetHeight + stickyTitleMarginTop + 4
        : (hasGroupTitle ? 30 : 12);

    var targetTop = window.scrollY + scrollAnchorRect.top - (headerBottom + extraOffset);
    window.scrollTo({ top: targetTop, behavior: behavior || 'smooth' });

    var scrollParent = row;
    if (scrollParent) {
        var parentRect = scrollParent.getBoundingClientRect();
        var targetLeft = scrollParent.scrollLeft + wrapRect.left - parentRect.left
            - (parentRect.width - wrapRect.width) / 2;
        scrollParent.scrollTo({ left: targetLeft, behavior: behavior || 'smooth' });
    }
}

function openSetlistSummary(rowNum) {
    var overlay = document.getElementById('setlistSummaryOverlay');
    if (!overlay) {
        return;
    }
    overlay.querySelectorAll('.setlist-summary-popup').forEach(function (popup) {
        popup.style.display = popup.getAttribute('data-summary-row') === String(rowNum) ? 'block' : 'none';
    });
    overlay.style.display = 'flex';
}

function closeSetlistSummary() {
    var overlay = document.getElementById('setlistSummaryOverlay');
    if (overlay) {
        overlay.style.display = 'none';
    }
}
</script>
{{-- 曲のページから来たとき（from=song-{曲ID}）、その曲名を黄色で目立たせる --}}
@include('partials._song_highlight', ['highlightPaths' => preg_match('/^song-(\d+)$/', (string) $from, $fromSongMatch) ? [$songPathPrefix . $fromSongMatch[1]] : []])
{{-- 公演の行を目立たせる。会場のページから来たとき（?show=公演日）と、SCHEDULE の表の日付を押したとき。
     パターンの見出しのその公演の行（日付と会場名）を、曲と同じ黄色にする。たたんだ見出しで隠れている行なら、見出しを開く。数秒で消える --}}
<style>
    /* 見出しブロックの右下のアイコン（編集・パターン一覧）：横に並べる（スマホも右下） */
    .database-hero-icons { position: absolute; bottom: -14px; right: 8px; display: flex; gap: 8px; z-index: 2; }
    .database-hero-icons .database-edit-button { position: relative; top: auto; right: auto; bottom: auto; left: auto; }
    /* パターン一覧アイコンは、スマホ用（.sp：991px まで）と PC 用（992px から）のどちらか1つだけ出す */
    #pcPatternListIconWrap { display: none; }
    @media (min-width: 992px) { #pcPatternListIconWrap { display: block; } }
    .venue-find-highlight {
        background: #ffe95c;
        color: #333;
        border-radius: 3px;
        box-shadow: 0 0 0 2px #ffe95c;
        transition: background-color 1s ease, box-shadow 1s ease, color 1s ease;
    }
    .venue-find-highlight.is-fading {
        background: transparent;
        box-shadow: 0 0 0 2px transparent;
        color: inherit;
    }
</style>
<script>
// 公演日（「2000-04-06 1部」）の行を目立たせ、その行を返す。scope はパターンの枠（無ければページ全体から探す）。行が無ければ null
function highlightShowLine(showKey, scope) {
    var line = Array.prototype.find.call((scope || document).querySelectorAll('.setlist-schedule-date-line[data-show-key]'), function (el) {
        return el.getAttribute('data-show-key') === showKey;
    });
    if (!line) return null;
    if (typeof openSetlistRowOf === 'function') openSetlistRowOf(line);
    if (line.classList.contains('setlist-schedule-date-line--rest')) {
        var heading = line.closest('.setlist-subtitle-heading');
        if (heading) heading.classList.add('is-expanded');
        // 段のパターンの見出しの高さは、たたんだ高さでそろえてあるので、開いた高さでそろえ直す（見出しを押して開いたときと同じ）
        var row = line.closest('.setlist-row');
        var areas = row ? row.querySelectorAll('.setlist-subtitle-area') : [];
        var maxH = 0;
        areas.forEach(function (a) { a.style.height = 'auto'; maxH = Math.max(maxH, a.scrollHeight); });
        areas.forEach(function (a) { a.style.height = maxH + 'px'; });
    }
    // 行（幅いっぱい）ではなく文字だけを囲む。「他 N 公演」の付いた行は日付と会場名の部分だけ
    var mark = line.querySelector('.setlist-schedule-date-text, .venue-find-mark');
    if (!mark) {
        mark = document.createElement('span');
        mark.className = 'venue-find-mark';
        while (line.firstChild) mark.appendChild(line.firstChild);
        line.appendChild(mark);
    }
    flashShowMark(mark);
    return mark;
}

// 文字を黄色で囲んで、少ししたら消す
function flashShowMark(mark) {
    clearTimeout(mark._fadeTimer);
    clearTimeout(mark._removeTimer);
    mark.classList.remove('is-fading');
    mark.classList.add('venue-find-highlight');
    mark._fadeTimer = setTimeout(function () { mark.classList.add('is-fading'); }, 3500);
    mark._removeTimer = setTimeout(function () { mark.classList.remove('venue-find-highlight', 'is-fading'); }, 4700);
}

// パターンを選ぶプルダウンで選んだとき：そのパターンの見出しの公演の行を全部目立たせ（たたんだ見出しは開く）、最初の行を返す
function highlightPatternLines(wrap) {
    var first = null;
    wrap.querySelectorAll('.setlist-schedule-date-line[data-show-key]').forEach(function (line) {
        var mark = highlightShowLine(line.getAttribute('data-show-key'), wrap);
        first = first || mark;
    });
    return first;
}

// スマホの横に1つずつ並ぶ表示：カードの公演日は隠しているので、そのパターンへ移る。公演が複数あるタブだけ、タブの下に全公演を出し、その公演を目立たせる。
// 横に並ぶ表示でなければ false
function snapShowLine(wrap, showKey, behavior) {
    var snapRow = wrap && wrap.closest('.setlist-row.is-snap-slider');
    var snap = snapRow && snapRow._snapShowOf ? snapRow._snapShowOf(wrap, showKey) : null;
    if (!snap) return false;
    if (snap.mark) flashShowMark(snap.mark);
    var header = document.querySelector('nav.fixed-top');
    var headerBottom = header ? header.getBoundingClientRect().bottom : 0;
    window.scrollTo({ top: Math.max(0, window.scrollY + snap.box.getBoundingClientRect().top - headerBottom - 8), behavior: behavior });
    return true;
}

// 目立たせた行が上の固定メニューに隠れていたら、見えるところまで戻す
function revealShowLine(mark) {
    var header = document.querySelector('nav.fixed-top');
    var headerBottom = header ? header.getBoundingClientRect().bottom : 0;
    var top = mark.getBoundingClientRect().top;
    if (top < headerBottom + 8) {
        window.scrollTo(0, Math.max(0, window.scrollY + top - headerBottom - 8));
    }
}

document.addEventListener('DOMContentLoaded', function () {
    // SCHEDULE の日付：同じページのその日のパターンへ移って、その公演の行を目立たせる。
    // パターンが見えていない（スマホの Summary の表示など）ときは、リンクのとおり通常の表示で開き直す
    document.querySelectorAll('.schedule-show-link').forEach(function (link) {
        link.addEventListener('click', function (e) {
            var wrap = document.getElementById(link.getAttribute('data-pattern'));
            if (wrap && typeof openSetlistRowOf === 'function') openSetlistRowOf(wrap);
            if (!wrap || wrap.offsetParent === null) return;
            e.preventDefault();
            // スマホの横に1つずつ並ぶ表示：カードの公演日は隠しているので、タブの下に全公演を出して、その公演を目立たせる
            if (snapShowLine(wrap, link.getAttribute('data-show-key'), 'smooth')) return;
            highlightShowLine(link.getAttribute('data-show-key'), wrap);
            scrollToPatternWrap(wrap, 'smooth');
        });
    });

    var params = new URLSearchParams(window.location.search);
    var showKey = params.get('show');
    var patternId = params.get('pattern');
    // Summary の表示のプルダウンで選んで通常の表示に移ってきたとき（picked=1）は、そのパターンの公演の行
    var pickedWrap = !showKey && params.get('picked') && patternId ? document.getElementById(patternId) : null;
    if (!showKey && !pickedWrap) return;
    var mark = pickedWrap ? highlightPatternLines(pickedWrap) : highlightShowLine(showKey, patternId && document.getElementById(patternId));
    if (!mark) return;
    var loaded = new Promise(function (resolve) {
        if (document.readyState === 'complete') resolve(); else window.addEventListener('load', resolve, { once: true });
    });
    var fontsReady = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
    Promise.all([loaded, fontsReady]).then(function () {
        // パターンへのジャンプ（load とフォントのあと2フレーム）のあとで
        requestAnimationFrame(function () { requestAnimationFrame(function () { requestAnimationFrame(function () {
            if (showKey && snapShowLine(mark.closest('.setlist-pattern-wrap'), showKey, 'auto')) return;
            revealShowLine(mark);
        }); }); });
    });
});
</script>
@endsection

@endsection
