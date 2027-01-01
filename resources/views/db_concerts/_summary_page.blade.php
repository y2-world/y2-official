        <div class="{{ $totalOlCount >= 3 ? 'container-fluid' : 'container' }} database-year-content">
            <div class="row justify-content-center">
                <div class="{{ $colClass }} setlist">
                    @if ($setlistSummaries->count())
                        @php
                            // スマホは段（row）ごとのタブにして、1段ずつ見せる。タブの名前・形は Setlists の段のタブと同じ
                            // （段のタイトル。無ければ段のパターンの公演日の最初と最後「9.26 - 10.26」、それも無ければ Row N）
                            $summaryRowTabs = $summaryRows->count() > 1
                                ? $summaryRows->keys()->mapWithKeys(function ($rowNum) use ($summaryRowTitles, $tourSetlists) {
                                    $titles = collect($summaryRowTitles[$rowNum] ?? [])->filter();
                                    if ($titles->count()) return [$rowNum => $titles->implode(' / ')];
                                    $dates = $tourSetlists->filter(fn ($m) => ($m->row ?? 1) == $rowNum)
                                        ->flatMap(fn ($p) => (array) ($p->schedule_dates ?? []))
                                        ->map(fn ($key) => substr((string) $key, 0, 10))
                                        ->filter(fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))
                                        ->sort()->values();
                                    if ($dates->isEmpty()) return [$rowNum => 'Row ' . $rowNum];
                                    $first = \Illuminate\Support\Carbon::parse($dates->first())->format('n.j');
                                    $last = \Illuminate\Support\Carbon::parse($dates->last())->format('n.j');
                                    return [$rowNum => $first === $last ? $first : $first . ' - ' . $last];
                                })
                                : collect();
                        @endphp
                        @if ($summaryRowTabs->isNotEmpty())
                            @php
                                // 段の全公演（選んでいる段のタブをもう一度押すと、タブの下に出す）。Setlists の見出しの公演日の行と同じ書き方・公演日の順
                                $summaryRowShows = $summaryRowTabs->keys()->mapWithKeys(fn ($rowNum) => [$rowNum => $tourSetlists->filter(fn ($m) => ($m->row ?? 1) == $rowNum)
                                    ->flatMap(fn ($p) => \App\Support\PatternTitle::dateLabelsByKey($p))->sortKeys()->values()->all()]);
                            @endphp
                            <div class="summary-row-tabs" role="tablist">
                                @foreach ($summaryRowTabs as $rowNum => $label)
                                    <button type="button" class="summary-row-tab{{ $loop->first ? ' is-active' : '' }}" data-summary-row-tab="{{ $rowNum }}" data-summary-row-shows="{{ json_encode($summaryRowShows[$rowNum] ?? [], JSON_UNESCAPED_UNICODE) }}">{{ $label }}</button>
                                @endforeach
                            </div>
                            <div class="summary-row-shows" hidden></div>
                        @endif
                        <div class="setlist-row{{ $summaryRowTabs->isNotEmpty() ? ' setlist-summary-tabbed' : '' }}" style="justify-content: safe center;">
                            @foreach ($summaryRows as $rowNum => $summary)
                                @php
                                    // rowが変わったら（=横並びの別グループに移ったら）曲番を1から
                                    // 数え直す。$summaryNumberはこの<ol>のスコープ内だけで完結する
                                    // 想定だが、Bladeの@phpはループをまたいで変数が残ってしまうため
                                    // 明示的にリセットする（例: tour121のRow2「スタジアム公演」が、
                                    // Row1「ドーム公演」からの続き番号になってしまっていた）。
                                    $summaryNumber = 0;
                                @endphp
                                <div class="live-column-wrap setlist-summary-wrap{{ $summaryRowTabs->keys()->first() == $rowNum ? ' is-active' : '' }}" data-summary-row-panel="{{ $rowNum }}" style="max-width: min(450px, 80vw);">
                                    @php
                                        $rowTitleList = $summaryRowTitles[$rowNum] ?? collect();
                                    @endphp
                                    @php
                                        // パターンの見出しの行（HTML）。公演日（1日1行の小さいグレー）とタイトル（PatternTitle）
                                        $patternLabelLines = fn ($pattern) => collect(\App\Support\PatternTitle::htmlLines($pattern));
                                        $pickedPattern = ($summaryPickedPatterns ?? [])[$rowNum] ?? null;
                                        // 選んだパターンに日付・会場の名前が無ければ、そのパターンの段のタイトル
                                        $pickedLabels = $pickedPattern
                                            ? $patternLabelLines($pickedPattern)->filter(fn ($line) => trim(strip_tags($line)) !== '')->values()
                                            : collect();
                                        if ($pickedPattern && $pickedLabels->isEmpty()) {
                                            $pickedRowTitle = ($pickedPattern instanceof \App\Models\DbSetlist ? \App\Models\DbSetlistRow::where('tour_id', $pickedPattern->tour_id) : \App\Models\UserSetlistRow::where('user_concert_id', $pickedPattern->user_concert_id))->where('row', $pickedPattern->row)->where('order_no', $pickedPattern->order_no)->value('title');
                                            if (filled($pickedRowTitle)) $pickedLabels = collect([e($pickedRowTitle)]);
                                        }
                                    @endphp
                                    @if ($pickedLabels->isNotEmpty())
                                        {{-- 曲目は同じで順番だけ違う row は、全公演がその順番ではないので、Summary に使ったパターンを見出しにする --}}
                                        <div class="setlist-subtitle-area">
                                            <h5 class="setlist-subtitle-heading setlist-subtitle-wrap setlist-subtitle-collapsible{{ $pickedLabels->count() === 1 ? ' setlist-summary-single-pattern-label' : '' }}"
                                                onclick="this.classList.toggle('is-expanded')">
                                                {!! $pickedLabels->map(fn ($line) => '<span class="setlist-summary-pattern-label">' . $line . '</span>')->implode(' ') !!}<span class="setlist-subtitle-toggle" aria-hidden="true"><i class="fa-solid fa-angle-down"></i><i class="fa-solid fa-angle-up"></i></span>
                                            </h5>
                                        </div>
                                    @elseif ($rowTitleList->count() === 1 && $summaryRows->count() > 1)
                                        {{-- 表示するrowが複数ある場合は、rowごとのグループ名を見出しにする。 --}}
                                        <div class="setlist-subtitle-area">
                                            {{-- 段のタイトルは、Setlists のパターンの見出しと同じ灰色の小さい1行 --}}
                                            <h5 class="setlist-subtitle-heading setlist-summary-group-title"><span class="setlist-schedule-date-line" style="display: block; font-size: 0.5em; line-height: 1.5; color: #999; font-weight: normal;">{{ $rowTitleList->first() }}</span></h5>
                                        </div>
                                    @elseif ($rowTitleList->count() >= 2 && $summaryRows->count() > 1)
                                        {{-- 段が1つのときは Summary が1つなので出さない（ほかの見出しと同じ）。
                                             rowの途中でグループタイトルが切り替わる場合（例:
                                             「アリーナ公演」→「ドーム・スタジアム公演」）、代表の
                                             1つだけを見出しにすると残りのグループの存在が分からなく
                                             なるため、全タイトルを列挙する。 --}}
                                        <div class="setlist-subtitle-area">
                                            <h5 class="setlist-subtitle-heading setlist-summary-group-title"><span class="setlist-schedule-date-line" style="display: block; font-size: 0.5em; line-height: 1.5; color: #999; font-weight: normal;">{!! $rowTitleList->map(fn ($title) => e($title))->implode(' / ') !!}</span></h5>
                                        </div>
                                    @else
                                        {{-- rowにDbSetlistRowのグループ名が設定されていない場合、代わりに
                                             このrowに属する全パターンの日付・会場ラベル（通常表示の
                                             live-column-wrapと同じsubtitle）を一覧表示する。row見出しが
                                             無いと、Summaryだけ見てもどの公演を元にした比較表なのか
                                             分からないため。 --}}
                                        @php
                                            // subtitleに改行が残っていても全行を拾えるよう、行配列をflattenする
                                            // 段のパターンの公演日をつなぎ、たたんだときは1行目と「他 N 公演」
                                            $rowPatternLabels = collect(\App\Support\PatternTitle::htmlLinesFor($tourSetlists
                                                ->filter(fn ($m) => ($m->row ?? 1) == $rowNum)
                                                ->sortBy('order_no')))
                                                ->filter(fn ($line) => trim(strip_tags($line)) !== '')
                                                ->map(fn ($line) => '<span class="setlist-summary-pattern-label">' . $line . '</span>')
                                                ->values();
                                        @endphp
                                        {{-- 表示するrowが複数ある場合に、グループ名が無いrowは
                                             パターンの日付・会場ラベルを見出しとして表示する。 --}}
                                        @if ($summaryRows->count() > 1 && $rowPatternLabels->count())
                                            <div class="setlist-subtitle-area">
                                                {{-- 未展開時はmax-heightで1行分だけに切り詰め、クリックで
                                                     全パターン分を折り返し表示する。1パターン目だけを別枠に
                                                     切り出さず全パターンを同じマークアップで出すことで、
                                                     未展開時から幅に収まる分だけ複数パターンが自然に見える。 --}}
                                                <h5 class="setlist-subtitle-heading setlist-subtitle-wrap setlist-subtitle-collapsible{{ $rowPatternLabels->count() === 1 ? ' setlist-summary-single-pattern-label' : '' }}"
                                                    onclick="this.classList.toggle('is-expanded')">
                                                    {!! $rowPatternLabels->implode(' ') !!}<span class="setlist-subtitle-toggle" aria-hidden="true"><i class="fa-solid fa-angle-down"></i><i class="fa-solid fa-angle-up"></i></span>
                                                </h5>
                                            </div>
                                        @endif
                                    @endif
                                    {{-- 通常のセットリスト表示（_setlist_rows.blade.php）と同じく、
                                         SETLIST/ENCOREで<ol>を分けず1つに統一し、間に見出しだけを
                                         挟むことで、ENCORE側もSETLISTからの続き番号にする。 --}}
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
                                                                <span style="color: #999; font-weight: 600; font-size: 0.9rem; letter-spacing: 2px;">{{ \App\Support\EncoreBlocks::label($rowEncoreBlock, $encoreBlockCount, $encoreArtistId ?? ($tours->artist_id ?? null)) }}</span>
                                                            </div>
                                                        @endif
                                                    @endif
                                                    @php
                                                        // is_extra: 基準パターン（最後、または曲数最多のパターン）に
                                                        // 存在しない曲。行内の全variantsがextraの場合だけ（＝この行
                                                        // 自体が「一部の公演限定で挟まれた追加曲」）、通常の曲番を
                                                        // 振らない「-」行として表示する。行内の一部だけがextraの
                                                        // 場合（同じ日替わり位置の他の候補は基準パターンにある）は
                                                        // 通常通り曲番付きの行として扱う。
                                                        // <ol>はvalue属性を持つ<li>もカウント対象にしてしまうため、
                                                        // 「-」行にも直前の通常行と同じvalueを指定し、次の通常行の
                                                        // 番号がずれないようにする。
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
                                                                // セットリストの表示と同じ形にする。タイトルのあるメドレーは、タイトルの行の下に曲を「~」なしで1行ずつ。
                                                                // タイトルのないメドレーも、2曲目から改行するだけで「~」は付けない
                                                                $medleyOpen = !empty($variant['medley_title']) ? e($variant['medley_title']) . '<br>' : '';
                                                                if (empty($variant['medley'])) { $inTitledMedley = $medleyOpen !== ''; }
                                                                $medleyClose = '';
                                                            @endphp
                                                            {{-- 1曲ずつが inline-block の箱なので、メドレーの改行は箱の外に置く（箱の中の改行では行が折り返さない） --}}
                                                            {{-- メドレーの前後で日替わりが変わるところも改行する（「ねぇ / レキシメドレー」と続けず、次の行の頭に「/ レキシメドレー」） --}}
                                                            @if (!$loop->first && (!empty($variant['medley']) || !empty(($row['variants'][$loop->index + 1] ?? [])['medley']) || !empty(($row['variants'][$loop->index - 1] ?? [])['medley'])))<br>@endif
                                                            <span class="setlist-song-featuring">
                                                                @if ($isExtraRow && $loop->first)
                                                                    <span class="setlist-extra-prefix">-&nbsp;</span>
                                                                @endif
                                                                @if (!$loop->first)
                                                                    @if (!empty($variant['medley']))
                                                                        {{-- メドレーの曲は改行だけで「~」を付けない --}}
                                                                    @else
                                                                        <span class="setlist-summary-variant-separator">/</span>
                                                                    @endif
                                                                @endif
                                                                @if (!($variant['is_common'] ?? true))
                                                                    <strong>
                                                                @endif
                                                                @if ($variant['song_id'])
                                                                    {!! $medleyOpen !!}<a href="{{ ($songUrl ?? fn ($id, $t = null) => \App\Models\DbSong::showUrl($id, $t))($variant['song_id'], $variant['title']) }}">{{ $variant['title'] }}</a>{!! $medleyClose !!}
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
                        @if ($summaryRowTabs->isNotEmpty())
                            <style>
                                .summary-row-tabs { display: none; }
                                @media (max-width: 767px) {
                                    /* 形・色は Setlists の段のタブ（.setlist-row-tab-btn）と同じ */
                                    /* 上下の間隔も Setlists の段のタブと同じ所に来るようにする（Summary は中身の上の余白が違うので、その分を差し引く） */
                                    .summary-row-tabs { display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin: -6px 0 4px; }
                                    .summary-row-tab { padding: 5px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 500; font-family: inherit; cursor: pointer; border: 1px solid #c3cbf3; background: white; color: #667eea; }
                                    .summary-row-tab.is-active { border-color: #667eea; background: #eef0fd; }
                                    .summary-row-shows { margin: 6px 0 4px; font-size: .75rem; color: #999; line-height: 1.6; }
                                    .summary-row-shows[hidden] { display: none; }
                                    /* 1段ずつ見せる。段の見出しの高さは段ごと（ほかの段に合わせない） */
                                    .setlist-summary-tabbed { justify-content: center !important; }
                                    .setlist-summary-tabbed .setlist-summary-wrap:not(.is-active) { display: none; }
                                    .setlist-summary-tabbed .setlist-subtitle-area { height: auto !important; }
                                    /* 段のタイトルの見出しはタブの名前と同じなので出さない（公演日の見出しは残す） */
                                    .setlist-summary-tabbed .setlist-subtitle-area:has(.setlist-summary-group-title) { display: none; }
                                    /* 公演日の見出しも出さない（段の全公演は、選んでいる段のタブをもう一度押すと出る）。公演日ではないタイトルの行は残す */
                                    .setlist-summary-tabbed .setlist-schedule-date-line[data-show-key] { display: none !important; }
                                    .setlist-summary-tabbed .setlist-subtitle-area:not(:has(.setlist-schedule-date-line:not([data-show-key]))) { display: none; }
                                }
                            </style>
                            <script>
                            (function () {
                                // Summary で開いている段（押した・Setlists から引き継いだ）。Setlists に戻るときにその段を開く
                                var summaryRowKey = null;
                                var summaryOpen = false;
                                function openSummaryRow(btn) {
                                    var key = btn.getAttribute('data-summary-row-tab');
                                    summaryRowKey = key;
                                    var box = btn.closest('.setlist');
                                    box.querySelectorAll('[data-summary-row-tab]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                                    box.querySelectorAll('[data-summary-row-panel]').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-summary-row-panel') === key); });
                                }
                                // 選んでいる段のタブをもう一度押したら、その段の全公演をタブの下に出す（もう一度押すと閉じる。別の段に移ると閉じる）
                                function toggleSummaryShows(btn) {
                                    var box = btn.closest('.setlist').querySelector('.summary-row-shows');
                                    if (!box) return;
                                    if (!box.hidden) { box.hidden = true; return; }
                                    var shows = [];
                                    try { shows = JSON.parse(btn.getAttribute('data-summary-row-shows') || '[]'); } catch (err) {}
                                    box.innerHTML = '';
                                    shows.forEach(function (text) { var line = document.createElement('div'); line.textContent = text; box.appendChild(line); });
                                    box.hidden = !shows.length;
                                    // セトリの左端にそろえる
                                    var panel = btn.closest('.setlist').querySelector('[data-summary-row-panel].is-active ol.live-column');
                                    box.style.paddingLeft = '0px';
                                    if (panel) box.style.paddingLeft = Math.max(0, panel.getBoundingClientRect().left - box.getBoundingClientRect().left) + 'px';
                                }
                                document.addEventListener('click', function (e) {
                                    var btn = e.target.closest('[data-summary-row-tab]');
                                    if (!btn) return;
                                    if (btn.classList.contains('is-active')) { toggleSummaryShows(btn); return; }
                                    var box = btn.closest('.setlist').querySelector('.summary-row-shows');
                                    if (box) box.hidden = true;
                                    openSummaryRow(btn);
                                });
                                // Setlists で開いていた段のまま Summary を開く（その段の Summary が無ければ今のまま）
                                document.addEventListener('live-tab-opened', function (e) {
                                    // Summary から Setlists に移ったときだけ（Setlists の中で段を替えたときも同じ知らせが来るので、それは除く）
                                    if (e.detail === 'setlist') {
                                        var fromSummary = summaryOpen;
                                        summaryOpen = false;
                                        if (fromSummary && summaryRowKey !== null && typeof openSetlistRow === 'function') openSetlistRow(summaryRowKey);
                                        return;
                                    }
                                    summaryOpen = e.detail === 'summary';
                                    if (e.detail !== 'summary') return;
                                    var setlistBtn = document.querySelector('.setlist-row-tab-btn.is-active');
                                    var btn = setlistBtn && document.querySelector('[data-summary-row-tab="' + setlistBtn.getAttribute('data-setlist-row-tab') + '"]');
                                    if (btn) openSummaryRow(btn);
                                });
                            })();
                            </script>
                        @endif
                    @else
                        <p>このライブにはSummaryがありません。</p>
                    @endif
                </div>
            </div>
        </div>
