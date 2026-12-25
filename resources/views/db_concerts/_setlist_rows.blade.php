{{-- $tourSetlists（DbSetlistのコレクション）と $songs（全DbSongのコレクション）を受け取り、
     row でグルーピングした複数パターンのセットリストを横並びで描画する。
     db_concerts/show.blade.php と mypage/attendances/show.blade.php から共通で利用する。
     曲名のリンク先は既定でdatabase側の曲詳細だが、$songLinkResolver（fn($songModel, $alternativeTitle) => string|null）を
     渡すと呼び出し元でリンク先を差し替えられる（mypageでは自分の参加履歴一覧へ誘導するため）。
     $noSongLinks = true のときは曲名にリンクを付けない（参加登録のパターン選択画面など、選ぶための画面）。
     パターンの見出しは PatternTitle（スケジュールから選んだ公演日を「5.30 大阪城ホール」と1日1行、その下にタイトル）。
     $noGroupTitles = true のときは段のタイトル（グループの見出し）を出さない（パターン選択画面はカードの上に出しているので、プレビューには出さない）。
     $rowTabs = true のときは、段が2つ以上あれば段ごとのタブで切り替える（ライブのページの Setlists）。 --}}
@php
    $songLinkResolver = $songLinkResolver ?? null;
    $noSongLinks = $noSongLinks ?? false;
    $noGroupTitles = $noGroupTitles ?? false;
    $rowTabs = $rowTabs ?? false;
@endphp
@if ($tourSetlists->count())
    @php
        $setlistsByRow = $tourSetlists->groupBy(fn($m) => $m->row ?? 1)->sortKeys();
        // (row, order_no) => title のマップ。同じrow内で複数のグループタイトルを
        // order_no単位で持てるようにし、そのorder_no以降を新しいグループとして扱う。
        // 公式のパターンは db_setlist_rows、マイページのパターンは user_setlist_rows（同じ作り）
        $groupTitlesByRowAndOrderNo = ($tourSetlists->first() instanceof \App\Models\DbSetlist
            ? \App\Models\DbSetlistRow::where('tour_id', $tourSetlists->first()->tour_id)
            : \App\Models\UserSetlistRow::where('user_concert_id', $tourSetlists->first()->user_concert_id))
                ->get()
                ->groupBy('row')
                ->map(fn($rows) => $rows->pluck('title', 'order_no'));
        // アンコールの見出し（福山雅治は ENCORE / DOUBLE ENCORE）を決めるためのアーティスト。UserSetlistには無い
        $encoreArtistId = $tourSetlists->first() instanceof \App\Models\DbSetlist
            ? \App\Models\DbConcert::whereKey($tourSetlists->first()->tour_id)->value('artist_id')
            : null;
        // order_noにグループタイトルが設定されているパターンから、次にタイトルが
        // 設定されているパターンの手前までを1つのグループとしてまとめる（段ごと）
        $groupsByRow = [];
        foreach ($setlistsByRow as $rowNum => $rowSetlists) {
            $rowTitles = $groupTitlesByRowAndOrderNo[$rowNum] ?? collect();
            $groups = [];
            foreach ($rowSetlists->sortBy('order_no') as $setlistModel) {
                if ($rowTitles->has($setlistModel->order_no) || empty($groups)) {
                    $groups[] = ['title' => $rowTitles[$setlistModel->order_no] ?? null, 'items' => collect()];
                }
                $groups[array_key_last($groups)]['items']->push($setlistModel);
            }
            $groupsByRow[$rowNum] = $groups;
        }
        // 段のタブ（段が2つ以上のときだけ。段の中のグループではタブにしない）。
        // 見出しは段のタイトル（いくつかあれば「 / 」でつなぐ）。タイトルが無ければ、段のパターンの公演日の最初と最後（「9.26 - 10.26」）
        $rowSegments = [];
        foreach ($groupsByRow as $rowNum => $groups) {
            $rowSegments[] = ['key' => (string) $rowNum, 'rowNum' => $rowNum, 'groups' => $groups, 'label' => collect($groups)->pluck('title')->filter()->implode(' / ') ?: null, 'setlists' => $setlistsByRow[$rowNum]];
        }
        $useRowTabs = $rowTabs && count($rowSegments) > 1;
        $rowTabLabel = function ($segment) {
            if ($segment['label']) {
                return $segment['label'];
            }
            $rowNum = $segment['rowNum'];
            $rowSetlists = $segment['setlists'];
            $dates = $rowSetlists->flatMap(fn ($p) => (array) ($p->schedule_dates ?? []))
                ->map(fn ($key) => substr((string) $key, 0, 10))
                ->filter(fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))
                ->sort()->values();
            if ($dates->isEmpty()) {
                return 'Row ' . $rowNum;
            }
            $first = \Illuminate\Support\Carbon::parse($dates->first())->format('n.j');
            $last = \Illuminate\Support\Carbon::parse($dates->last())->format('n.j');

            return $first === $last ? $first : $first . ' - ' . $last;
        };
    @endphp
    @if ($useRowTabs)
        <div class="setlist-row-tabs">
            @foreach ($rowSegments as $segment)
                <button type="button" class="setlist-row-tab-btn{{ $loop->first ? ' is-active' : '' }}" data-setlist-row-tab="{{ $segment['key'] }}">{{ $rowTabLabel($segment) }}</button>
            @endforeach
        </div>
    @endif
    @foreach ($setlistsByRow as $rowNum => $rowSetlists)
        @php
            // この行（同時に見比べる列同士）に共通する曲IDを計算
            $commonSongs = null;
            if ($rowSetlists->count() >= 2) {
                foreach ($rowSetlists as $setlistModel) {
                    $allSongs = array_merge(
                        is_array($setlistModel->setlist) ? $setlistModel->setlist : [],
                        is_array($setlistModel->encore) ? $setlistModel->encore : []
                    );
                    $songIds = array_map(fn($s) => $s['song'] ?? '', $allSongs);
                    $songIds = array_filter($songIds, fn($s) => $s !== '');
                    if ($commonSongs === null) {
                        $commonSongs = array_flip($songIds);
                    } else {
                        $commonSongs = array_intersect_key($commonSongs, array_flip($songIds));
                    }
                }
                $commonSongs = array_keys($commonSongs ?? []);
            }

            // order_noにグループタイトルが設定されているパターンから、次にタイトルが
            // 設定されているパターンの手前までを1つのグループとしてまとめる。
            // .setlist-row自体は分割せず、その内側に小さな横並びラッパーを並べることで
            // 段（row）を変えずにグループの見出しだけをグループの中央に出す。
            // ライブのページ（$rowTabs）で、1つの段がグループの見出しで2つ以上に分けてある（B'z の「ホール公演 | ドーム公演」など）ときは、
            // グループの見出しを出さずに、パターンの見出しの灰色の1行目にグループのタイトルを入れる
            $groupTitleInLine = $rowTabs && !$noGroupTitles && collect($groupsByRow[$rowNum])->filter(fn ($g) => filled($g['title']))->count() >= 2;
            // 段のタブがあるときは、段のタイトルはタブに出しているので出さない
            $showGroupTitles = !$noGroupTitles && !$useRowTabs && !$groupTitleInLine;
            $rowHasGroupTitle = $showGroupTitles && collect($groupsByRow[$rowNum])->contains(fn($g) => !empty($g['title']));
        @endphp
        {{-- タブ1つぶん（段、またはグループ）ごとに .setlist-row を作る。タブが無いときは段に1つ --}}
        @foreach (collect($rowSegments)->where('rowNum', $rowNum)->values()->all() ?: [['key' => (string) $rowNum, 'groups' => $groupsByRow[$rowNum]]] as $segment)
        @if ($useRowTabs)
            <div class="setlist-row-panel" data-setlist-row-panel="{{ $segment['key'] }}" @unless ($segment['key'] === $rowSegments[0]['key']) hidden @endunless>
        @endif
        @if ($rowHasGroupTitle)
            <h4 class="setlist-group-title-sticky"></h4>
        @endif
        <div class="setlist-row" data-row-num="{{ $rowNum }}" style="justify-content: safe center;">
            @foreach ($segment['groups'] as $group)
                <div class="setlist-group-wrap" data-group-title="{{ $group['title'] }}">
                    @if ($group['title'] && $showGroupTitles)
                        <h4 class="setlist-group-title">{{ $group['title'] }}</h4>
                    @endif
                    <div class="setlist-group-columns {{ $group['title'] && $showGroupTitles && $group['items']->count() === 1 ? 'setlist-row-single' : '' }}" style="display: flex; justify-content: safe center;">
                        @foreach ($group['items'] as $setlistModel)
                            @php
                                $setlist = is_array($setlistModel->setlist) ? $setlistModel->setlist : [];
                                $encore = is_array($setlistModel->encore) ? $setlistModel->encore : [];
                                $totalItems = count($setlist) + count($encore);
                            @endphp

                            @php
                                // 公演日（1公演1行の小さいグレー）とタイトル
                                $subtitleHtml = implode(' ', \App\Support\PatternTitle::htmlLines($setlistModel));
                                // グループのタイトルを、グループの1つ目のパターンの見出しの灰色の1行目に（たたんでも隠さない。パターンのタイトルの行と同じ形）
                                if ($groupTitleInLine && filled($group['title']) && $loop->first) {
                                    // グループのパターンが1つだけ（そのタイトルの全公演）なら、1公演目の行（「4.17 釧路 他4公演」）は出さない。
                                    // 公演日の行はたたんだときに隠す行にして残す（見出しを押すと全部出る。会場のページから来たときの目立たせにも使う）
                                    if ($group['items']->count() === 1) {
                                        $subtitleHtml = preg_replace('/<span class="setlist-subtitle-more">[^<]*<\/span>/u', '', $subtitleHtml);
                                        $subtitleHtml = preg_replace('/<span class="setlist-schedule-date-text">([^<]*)<\/span>/u', '$1', $subtitleHtml);
                                        $subtitleHtml = preg_replace('/class="setlist-schedule-date-line"(?= data-show-key)/u', 'class="setlist-schedule-date-line setlist-schedule-date-line--rest"', $subtitleHtml);
                                    }
                                    $subtitleHtml = '<span class="setlist-schedule-date-line setlist-schedule-date-line--title" style="display: block; font-size: 0.5em; line-height: 1.5; color: #999; font-weight: normal;">' . e($group['title']) . '</span> ' . $subtitleHtml;
                                }
                                // プルダウンは、最初の公演（会場名はフル）と「他 N 公演」（「12.16 北海道立総合体育センター 北海きたえーる 他1公演」）。地名の短い形は shortText
                                $patternLabel = \App\Support\PatternTitle::oneLine($setlistModel) ?: 'パターン' . $loop->iteration;
                            @endphp
                            @if (count($setlist) || count($encore))
                                <div class="live-column-wrap setlist-pattern-wrap" id="setlist-pattern-{{ $setlistModel->id }}" data-pattern-label="{{ $patternLabel }}">
                                    <div class="setlist-subtitle-area">
                                        @if ($subtitleHtml)
                                            <h5 class="setlist-subtitle-heading setlist-subtitle-auto"
                                                onclick="if (this.classList.contains('setlist-subtitle-collapsible')) this.classList.toggle('is-expanded')">
                                                {!! $subtitleHtml !!}<span class="setlist-subtitle-toggle" aria-hidden="true"><i class="fa-solid fa-angle-down"></i><i class="fa-solid fa-angle-up"></i></span>
                                            </h5>
                                        @endif
                                    </div>
                                <ol class="live-column {{ $totalItems >= 20 ? 'live-column-two-col' : '' }}">
                                    {{-- アンコールは ENCORE / DOUBLE ENCORE … のブロックごとに見出しを挟む（番号は本編からの続き） --}}
                                    @foreach (\App\Support\EncoreBlocks::sections($setlist, $encore, $encoreArtistId) as $encoreSection)
                                        @php
                                            $section = \App\Support\Medley::liftTitles($encoreSection['items']);
                                            // 日替わりの候補は、前の曲と同じ行に「曲A / 曲B」と並べる（前の曲がメドレーの曲・タイトルのあるメドレーのときは、今までどおり次の行に「-」）
                                            $grouped = [];
                                            foreach ($section as $sectionItem) {
                                                $last = count($grouped) - 1;
                                                if (!empty($sectionItem['is_daily']) && empty($sectionItem['medley']) && $last >= 0
                                                    && empty($grouped[$last]['medley']) && trim((string) ($grouped[$last]['medley_title'] ?? '')) === '') {
                                                    $grouped[$last]['_daily_songs'][] = $sectionItem;
                                                    continue;
                                                }
                                                $grouped[] = $sectionItem;
                                            }
                                            $section = $grouped;
                                        @endphp
                                        @if ($encoreSection['label'] && count($section))
                                            <div style="margin: 20px 0 0 0;">
                                                <span style="color: #999; font-weight: 600; font-size: 0.9rem; letter-spacing: 2px;">{{ $encoreSection['label'] }}</span>
                                            </div>
                                        @endif

                                        @foreach ($section as $data)
                                            @php
                                                $isDaily = isset($data['is_daily']) && $data['is_daily'];
                                                $isMedley = isset($data['medley']) && $data['medley'];
                                                $isInline = $isDaily || $isMedley;
                                                $featuringType = $data['featuring_type'] ?? 'guest';
                                                $featuring = isset($data['featuring']) ? $data['featuring'] : '';
                                                $featuringDisplay = $featuring !== '' && $featuringType === 'artist' ? '/ ' . $featuring : $featuring;
                                                $alternativeTitle = isset($data['alternative_title']) ? $data['alternative_title'] : '';
                                                // is_numericだけでは、"20180908"のような数字だけの曲名（DbSongとして
                                                // 登録せず生文字列のまま保存された曲）を誤ってDbSong.idの参照と
                                                // 解釈してしまい、該当id不在でUnknown Songになる。数字かどうかではなく、
                                                // 実際にそのidのDbSongが存在するかどうかで判定する。
                                                $songModel = is_numeric($data['song'] ?? '') ? $songs->find($data['song']) : null;
                                                $title = '';
                                                $link = null;
                                                $isUnique = $commonSongs !== null && !in_array($data['song'] ?? '', $commonSongs);

                                                if ($songModel) {
                                                    $title = !empty($alternativeTitle) ? $alternativeTitle : $songModel->title;
                                                    // 「アーティスト表記あり」を選んだ行だけ、曲のアーティスト表記で「曲名 / アーティスト」（共演はまれなので、ふだんは出さない）
                                                    if ($featuring === '' && $featuringType === 'credit' && $songModel->setlistCredit()) {
                                                        $featuring = $songModel->setlistCredit();
                                                        $featuringDisplay = '/ ' . $featuring;
                                                    }
                                                    $link = $noSongLinks ? null : ($songLinkResolver ? $songLinkResolver($songModel, $alternativeTitle) : \App\Models\DbSong::showUrl($data['song'], $alternativeTitle));
                                                } else {
                                                    $title = !empty($alternativeTitle) ? $alternativeTitle : $data['song'];
                                                    $link = null;
                                                }
                                            @endphp

                                            @php
                                                $medleyTitle = !$isInline ? trim((string) ($data['medley_title'] ?? '')) : '';
                                                // タイトルのあるメドレーの曲には「~」を付けない（メドレー以外の曲が来たら戻す）
                                                if (!$isMedley) { $inTitledMedley = $medleyTitle !== ''; }
                                            @endphp
                                            @if ($medleyTitle !== '')
                                                {{-- タイトルのあるメドレー：曲番はタイトルの行に付け、その下に曲を「~」なしで並べる --}}
                                                <li>{{ $medleyTitle }}</li>
                                                <span class="setlist-song-featuring">
                                                    @if ($link)
                                                        <a href="{{ $link }}" @if($isUnique) style="font-weight:900;" @endif>{{ $title }}</a>
                                                    @else
                                                        @if($isUnique)<span style="font-weight:900;">{{ $title }}</span>@else{{ $title }}@endif
                                                    @endif
                                                    @if(!empty($featuring))
                                                        <span class="setlist-featuring">{{ $featuringDisplay }}</span>
                                                    @endif
                                                </span>
                                                <br>
                                            @elseif ($isInline)
                                                {{-- 日替わりの候補は「-」。メドレーの曲は（タイトルがあってもなくても）「~」を付けない --}}
                                                @unless ($isMedley)-@endunless
                                                <span class="setlist-song-featuring">
                                                    @if ($link)
                                                        <a href="{{ $link }}" @if($isUnique) style="font-weight:900;" @endif>{{ $title }}</a>
                                                    @else
                                                        @if($isUnique)<span style="font-weight:900;">{{ $title }}</span>@else{{ $title }}@endif
                                                    @endif
                                                    @if(!empty($featuring))
                                                        <span class="setlist-featuring">{{ $featuringDisplay }}</span>
                                                    @endif
                                                </span>
                                                <br>
                                            @elseif (!empty($data['_daily_songs']))
                                                {{-- 日替わりの候補のある曲：「曲A / 曲B / 曲C」と1行に並べる（太字は曲ごと） --}}
                                                <li>
                                                    @foreach (array_merge([$data], $data['_daily_songs']) as $partIndex => $part)
                                                        @php
                                                            $partSong = is_numeric($part['song'] ?? '') ? $songs->find($part['song']) : null;
                                                            $partAlt = (string) ($part['alternative_title'] ?? '');
                                                            $partTitle = $partAlt !== '' ? $partAlt : ($partSong ? $partSong->title : ($part['song'] ?? ''));
                                                            $partLink = $partSong && !$noSongLinks ? ($songLinkResolver ? $songLinkResolver($partSong, $partAlt) : \App\Models\DbSong::showUrl($part['song'], $partAlt)) : null;
                                                            $partUnique = $commonSongs !== null && !in_array($part['song'] ?? '', $commonSongs);
                                                            $partFeaturing = (string) ($part['featuring'] ?? '');
                                                            $partFeaturingType = $part['featuring_type'] ?? 'guest';
                                                            $partFeaturingDisplay = $partFeaturing !== '' && $partFeaturingType === 'artist' ? '/ ' . $partFeaturing : $partFeaturing;
                                                            if ($partSong && $partFeaturing === '' && $partFeaturingType === 'credit' && $partSong->setlistCredit()) {
                                                                $partFeaturingDisplay = '/ ' . $partSong->setlistCredit();
                                                            }
                                                        @endphp
                                                        @if ($partIndex > 0) / @endif<span class="setlist-song-featuring" @if($partUnique) style="font-weight:900;" @endif>
                                                            @if ($partLink)
                                                                <a href="{{ $partLink }}">{{ $partTitle }}</a>
                                                            @else
                                                                {{ $partTitle }}
                                                            @endif
                                                            @if($partFeaturingDisplay !== '')
                                                                <span class="setlist-featuring">{{ $partFeaturingDisplay }}</span>
                                                            @endif
                                                        </span>
                                                    @endforeach
                                                </li>
                                            @else
                                                <li @if($isUnique) style="font-weight:900;" @endif>
                                                    <span class="setlist-song-featuring">
                                                        @if ($link)
                                                            <a href="{{ $link }}">{{ $title }}</a>
                                                        @else
                                                            {{ $title }}
                                                        @endif
                                                        @if(!empty($featuring))
                                                            <span class="setlist-featuring">{{ $featuringDisplay }}</span>
                                                        @endif
                                                    </span>
                                                </li>
                                            @endif
                                        @endforeach
                                    @endforeach
                                </ol>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        @if ($useRowTabs)
            </div>{{-- setlist-row-panel --}}
        @endif
        @endforeach
    @endforeach
    @if ($useRowTabs)
        @once
        <style>
        .setlist-row-tabs { display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin: -12px 0 14px; }
        .setlist-row-tab-btn { padding: 5px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 500; cursor: pointer; border: 1px solid #c3cbf3; background: white; color: #667eea; }
        .setlist-row-tab-btn.is-active { border-color: #667eea; background: #eef0fd; }
        .setlist-row-panel[hidden] { display: none !important; }
        </style>
        <script>
        // 段のタブ。開いた段の中身は隠れていた間に測れていないので、開いたあとに測り直す（見出しの高さ・横並びの寄せ）
        function openSetlistRow(rowNum) {
            var panel = document.querySelector('.setlist-row-panel[data-setlist-row-panel="' + rowNum + '"]');
            if (!panel || !panel.hidden) return;
            document.querySelectorAll('.setlist-row-panel').forEach(function (p) { p.hidden = p !== panel; });
            document.querySelectorAll('.setlist-row-tab-btn').forEach(function (btn) {
                btn.classList.toggle('is-active', btn.getAttribute('data-setlist-row-tab') === String(rowNum));
            });
            panel.querySelectorAll('.setlist-row').forEach(function (row) {
                row.style.justifyContent = row.scrollWidth > row.clientWidth ? 'flex-start' : 'safe center';
                row.dispatchEvent(new Event('scroll'));
            });
            document.dispatchEvent(new CustomEvent('live-tab-opened', { detail: 'setlist' }));
        }
        // パターン・公演の行へ移るとき（パターンのプルダウン・SCHEDULE の日付・?pattern=）、その段が隠れていれば先に開く
        function openSetlistRowOf(el) {
            var panel = el && el.closest ? el.closest('.setlist-row-panel') : null;
            if (panel) openSetlistRow(panel.getAttribute('data-setlist-row-panel'));
        }
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.setlist-row-tab-btn');
            if (btn) openSetlistRow(btn.getAttribute('data-setlist-row-tab'));
        });
        </script>
        @endonce
    @endif
@endif
