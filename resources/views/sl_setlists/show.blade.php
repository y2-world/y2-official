@extends('layouts.app')
@section('title', 'Yuki Official - ' . $setlists->title)

{{-- LINE などで送ったときのリンクの名前：アーティスト - タイトル（フェスはタイトルだけ） --}}
@section('og_title', (!$setlists->fes && $setlists->artist ? $setlists->artist->name . ' - ' : '') . $setlists->title)
@section('og_description', date('Y.m.d', strtotime($setlists->date)) . ' - ' . $setlists->venue)
@section('og_type', 'article')
{{-- LINE などで送ったときのプレビュー画像：この公演のカバー写真（無ければサイトの画像） --}}
@section('og_image', \App\Support\YukiSetlistRows::coverFor($setlists->id) ?? '')

@section('content')
    {{-- この公演のカバー写真（公演に付けた写真、無ければこの公演の Yuki の投稿の写真）があれば、見出しの背景に出す（投稿のページと同じ。誰にでも） --}}
    @php
        $heroCover = \App\Support\YukiSetlistRows::coverFor($setlists->id);
        // Yuki 本人は、見出しの写真のアイコンからカバー写真を足せる（投稿していない公演にも。投稿の写真と共用）
        $canEditCover = (bool) \Illuminate\Support\Facades\Auth::guard('external')->user()?->is_yuki;
        // 編集ボタン（管理画面のこの公演の編集へ、別タブ）：Yuki でログインしているとき（マイページの Yuki か、管理画面の管理者 yuki。Database のライブのページと同じ）
        $canEditSetlist = $canEditCover || (auth('web')->check() && !auth('web')->user()->external_user_id);
    @endphp
    <div class="database-hero database-hero--detail{{ $heroCover ? ' has-cover-image cover-zoomable' : '' }}{{ $canEditSetlist ? ' has-hero-edit hero-edit-top has-hero-search' : '' }}" @if ($heroCover) style="--cover-image: url('{{ $heroCover }}');" @endif>
        @if ($canEditSetlist)
            {{-- 写真のアイコンで、カバー写真の欄（投稿の編集と同じ。右上の × で外す）を出す。見出しの角に置く（投稿のページの編集ボタンと同じ。スマホは右上、PC は右下） --}}
            <div class="hero-edit-actions">
                @if ($canEditCover)
                    {{-- 写真のアイコンの左に投稿の印（一覧のカードと同じ。投稿済みは投稿へ、投稿していなければ「+」で投稿を追加） --}}
                    @if ($postedLink = \App\Support\YukiSetlistRows::postedLink($setlists->date))
                        <a href="{{ $postedLink['url'] }}" class="hero-edit-btn hero-edit-btn--icon" title="{{ $postedLink['label'] }}" aria-label="{{ $postedLink['label'] }}"><i class="fa-solid {{ $postedLink['icon'] }}"></i></a>
                    @endif
                    <button type="button" class="hero-edit-btn hero-edit-btn--icon" id="coverDialogOpen" title="カバー写真" aria-label="カバー写真"><i class="fa-solid fa-image"></i></button>
                @endif
                <a href="{{ route('filament.admin.resources.sl-setlists.edit', ['record' => $setlists->id]) }}" class="hero-edit-btn hero-edit-btn--icon" target="_blank" rel="noopener" title="管理画面で編集" aria-label="管理画面で編集"><i class="fa-solid fa-pen"></i></a>
            </div>
        @endif
        <div class="container" style="position: relative;">
            @if (!$setlists->fes && $setlists->artist)
                <p class="database-subtitle" style="">
                    <a href="{{ url('/setlists/artists', $setlists->artist_id) }}" class="header-link">
                        {{ $setlists->artist->name }}
                    </a>
                </p>
            @elseif ($canEditCover)
                {{-- フェスはアーティスト名の行が無いので、スマホで右上の写真のボタンにタイトルが重ならないよう、その行の高さを空けておく（投稿のページと同じ） --}}
                <p class="database-subtitle is-artist-empty"></p>
            @endif
            {{-- Database のライブと結び付いているときは、ツアー名から Database のライブページへ --}}
            {{-- タイトルの最後の2文字と「>」は改行しない1つのかたまりにする（「>」や閉じかっこだけが次の行に落ちないように。splitTitleTail） --}}
            @php [$titleHead, $titleTail] = splitTitleTail($setlists->title ?? ''); @endphp
            <h1 class="database-title" style="">@if ($titleConcertId)<a href="{{ route('live.show', $titleConcertId) }}" class="header-link">{{ $titleHead }}@if (preg_match('/^[「『]/u', $titleTail))<wbr>@endif<span style="white-space: nowrap;">{{ $titleTail }}&nbsp;<i class="fa-solid fa-chevron-right header-link-arrow" aria-hidden="true"></i></span></a>@else{{ $setlists->title }}@endif</h1>
            <p class="database-subtitle" style="">
                {{ date('Y.m.d', strtotime($setlists->date)) }}@if (filled($setlists->note)) {{ $setlists->note }}@endif<br>
                <a href="{{ url('/venue?keyword=' . urlencode($setlists->venue)) }}" class="header-link">
                    {{ $setlists->venue }}
                </a>
            </p>
            @if ($errors->has('cover_image'))
                <p class="database-subtitle" style="color: #ffd7d7;">{{ $errors->first('cover_image') }}</p>
            @endif

            {{-- 曲の検索（セットリストの一覧・曲のページと同じ）。虫眼鏡アイコン（SP表示のみ、見出しブロックの右下）：押すとフォームが開き、ボタン自体は隠れる --}}
            <button type="button" id="spSearchButtonSetlist" class="sp hero-sp-search-btn" onclick="document.getElementById('spSearchButtonSetlist').style.display='none'; document.getElementById('spSearchFormSetlist').style.display='block';" style="position: absolute; bottom: -14px; right: 8px; background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
            </button>

            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormSetlist" style="margin-top: 10px; display: none;">
                <div>
                    @livewire('song-search')
                    {{-- 閉じるボタン --}}
                    <div style="text-align: center; margin-top: 15px;">
                        <button type="button" onclick="document.getElementById('spSearchFormSetlist').style.display='none'; document.getElementById('spSearchButtonSetlist').style.display='flex';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center;">
                            <i class="fa-solid fa-xmark" style="font-size: 16px;"></i>
                        </button>
                    </div>
                </div>
            </div>

            {{-- 検索フォーム（PC表示のみ） --}}
            <div class="database-search pc song-search-top-right">
                <div>
                    @livewire('song-search')
                </div>
            </div>
        </div>
    </div>

    <div class="container database-year-content">
        <div class="row justify-content-center">
            <div class="col-xl-9 live-detail-column">

                @php
                    $artistNameToId = [];
                    $artistIdToName = [];
                    foreach ($artists as $artist) {
                        $artistNameToId[$artist['name']] = $artist['id'];
                        $artistIdToName[$artist['id']] = $artist['name'];
                    }

                    if (!function_exists('splitAnnotation')) {
                        function splitAnnotation($song) {
                            preg_match('/^(.*?)(\s*\[[^\]]+\])?$/u', $song, $matches);
                            return [
                                'main' => trim($matches[1] ?? $song),
                                'annotation' => $matches[2] ?? '',
                            ];
                        }
                    }

                    if (!function_exists('hasAnnotation')) {
                        function hasAnnotation($song) {
                            return preg_match('/\[[^\]]+\]/u', $song);
                        }
                    }
                @endphp

                @php
                    // メドレー表示用関数
                    function renderSetlist($setlistItems, $artistId = null, $artistIdToName = [], $startNumber = 1, $closeOl = true) {
                        $count = 0;
                        if ($startNumber === 1) {
                            echo '<ol class="setlist">';
                        } else {
                            echo '<ol class="setlist" start="' . $startNumber . '">';
                        }
                        foreach (\App\Support\Medley::liftTitles((array) $setlistItems) as $data) {
                            // songフィールドの処理：数値ならSetlistSongのID、文字列なら直接曲名
                            $songValue = $data['song'] ?? '';
                            $isNumericId = is_numeric($songValue);

                            if ($isNumericId) {
                                // SetlistSongテーブルから曲名を取得
                                $song = \App\Models\SlSong::find($songValue);
                                $songTitle = $song ? $song->title : $songValue;
                                // SetlistSongの詳細ページにリンク
                                $url = url('/setlists/songs/' . $songValue);
                            } else {
                                // 文字列の場合はSetlistSongテーブルから検索
                                $songTitle = $songValue;
                                // タイトルから[xxx]の部分を削除して検索
                                $cleanTitle = preg_replace('/\s*\[[^\]]+\]/u', '', $songTitle);
                                $cleanTitle = trim($cleanTitle);

                                // SetlistSongを検索（タイトルとartist_idで）
                                $setlistSong = \App\Models\SlSong::where('title', $cleanTitle);
                                if ($artistId) {
                                    $setlistSong = $setlistSong->where('artist_id', $artistId);
                                }
                                $setlistSong = $setlistSong->first();

                                if ($setlistSong) {
                                    // 見つかった場合は詳細ページにリンク
                                    $url = url('/setlists/songs/' . $setlistSong->id);
                                } else {
                                    // 見つからない場合はテキストのみ（リンクなし）
                                    $url = '#';
                                }
                            }

                            $parts = splitAnnotation($songTitle);
                            $main = $parts['main'];
                            $annotation = $parts['annotation'];
                            $keyword = !empty($data['alternative_title']) ? $data['alternative_title'] : $main;
                            // 別表記で出している曲は、楽曲ページもその表記で絞り込んだ状態で開く
                            if (!empty($data['alternative_title']) && $url !== '#') { $url .= '?' . http_build_query(['title' => $data['alternative_title']]); }

                            // 共演者・別名義アーティストがある場合は曲名の後に追加
                            $featuringType = $data['featuring_type'] ?? 'guest';
                            if (!empty($data['featuring']) && $featuringType === 'artist') {
                                $featuring = ' <span style="color:#999;font-size:0.75em;">/ ' . $data['featuring'] . '</span>';
                            } elseif (!empty($data['featuring'])) {
                                $featuring = ' <span style="color:#999;font-size:0.75em;">' . $data['featuring'] . '</span>';
                            } elseif ($featuringType === 'credit' && ($credit = ($isNumericId ? $song : ($setlistSong ?? null))?->setlistCredit())) {
                                // 「アーティスト表記あり」の行だけ、曲のアーティスト表記で「曲名 / アーティスト」（Database のセトリと同じ）
                                $featuring = ' <span style="color:#999;font-size:0.75em;">/ ' . htmlspecialchars($credit, ENT_COMPAT, 'UTF-8') . '</span>';
                            } else {
                                $featuring = '';
                            }

                            $isMedley = !empty($data['medley']) && $data['medley'] == 1;
                            // タイトルのあるメドレー（1曲目に medley_title）：曲番はタイトルの行に付け、その下に曲を並べる（メドレーの曲には、タイトルがなくても「~」を付けない）
                            if (!$isMedley) { $titledMedley = false; }
                            $medleyTitle = !$isMedley ? trim((string) ($data['medley_title'] ?? '')) : '';
                            if ($medleyTitle !== '') { $count++; echo '<li>' . htmlspecialchars($medleyTitle, ENT_COMPAT, 'UTF-8') . '</li>'; $isMedley = true; $titledMedley = true; }

                            if ($isMedley) {
                                if ($url !== '#') {
                                    echo '<a href="' . $url . '">' . $keyword . '</a>';
                                } else {
                                    echo $keyword;
                                }
                                if (!empty($featuring)) {
                                    echo $featuring;
                                }
                                if (!empty($annotation)) {
                                    echo ' ' . $annotation;
                                }
                                echo '<br>';
                            } else {
                                $count++;
                                echo '<li>';
                                if ($url !== '#') {
                                    echo '<a href="' . $url . '">' . $keyword . '</a>';
                                } else {
                                    echo $keyword;
                                }
                                if (!empty($featuring)) {
                                    echo $featuring;
                                }
                                if (!empty($annotation)) {
                                    echo ' ' . $annotation;
                                }
                                echo '</li>';
                            }
                        }
                        if ($closeOl) {
                            echo '</ol>';
                        }
                        return $count;
                    }

                    // アンコールのみをレンダリングする関数（<ol>タグを開かない）
                    function renderEncoreSetlist($setlistItems, $artistId = null) {
                        $count = 0;
                        foreach (\App\Support\Medley::liftTitles((array) $setlistItems) as $data) {
                            // songフィールドの処理：数値ならSetlistSongのID、文字列なら直接曲名
                            $songValue = $data['song'] ?? '';
                            $isNumericId = is_numeric($songValue);

                            if ($isNumericId) {
                                // SetlistSongテーブルから曲名を取得
                                $song = \App\Models\SlSong::find($songValue);
                                $songTitle = $song ? $song->title : $songValue;
                                // SetlistSongの詳細ページにリンク
                                $url = url('/setlists/songs/' . $songValue);
                            } else {
                                // 文字列の場合はSetlistSongテーブルから検索
                                $songTitle = $songValue;
                                // タイトルから[xxx]の部分を削除して検索
                                $cleanTitle = preg_replace('/\s*\[[^\]]+\]/u', '', $songTitle);
                                $cleanTitle = trim($cleanTitle);

                                // SetlistSongを検索（タイトルとartist_idで）
                                $setlistSong = \App\Models\SlSong::where('title', $cleanTitle);
                                if ($artistId) {
                                    $setlistSong = $setlistSong->where('artist_id', $artistId);
                                }
                                $setlistSong = $setlistSong->first();

                                if ($setlistSong) {
                                    // 見つかった場合は詳細ページにリンク
                                    $url = url('/setlists/songs/' . $setlistSong->id);
                                } else {
                                    // 見つからない場合はテキストのみ（リンクなし）
                                    $url = '#';
                                }
                            }

                            $parts = splitAnnotation($songTitle);
                            $main = $parts['main'];
                            $annotation = $parts['annotation'];
                            $keyword = !empty($data['alternative_title']) ? $data['alternative_title'] : $main;
                            // 別表記で出している曲は、楽曲ページもその表記で絞り込んだ状態で開く
                            if (!empty($data['alternative_title']) && $url !== '#') { $url .= '?' . http_build_query(['title' => $data['alternative_title']]); }

                            // 共演者・別名義アーティストがある場合は曲名の後に追加
                            $featuringType = $data['featuring_type'] ?? 'guest';
                            if (!empty($data['featuring']) && $featuringType === 'artist') {
                                $featuring = ' <span style="color:#999;font-size:0.75em;">/ ' . $data['featuring'] . '</span>';
                            } elseif (!empty($data['featuring'])) {
                                $featuring = ' <span style="color:#999;font-size:0.75em;">' . $data['featuring'] . '</span>';
                            } elseif ($featuringType === 'credit' && ($credit = ($isNumericId ? $song : ($setlistSong ?? null))?->setlistCredit())) {
                                // 「アーティスト表記あり」の行だけ、曲のアーティスト表記で「曲名 / アーティスト」（Database のセトリと同じ）
                                $featuring = ' <span style="color:#999;font-size:0.75em;">/ ' . htmlspecialchars($credit, ENT_COMPAT, 'UTF-8') . '</span>';
                            } else {
                                $featuring = '';
                            }

                            $isMedley = !empty($data['medley']) && $data['medley'] == 1;
                            // タイトルのあるメドレー（1曲目に medley_title）：曲番はタイトルの行に付け、その下に曲を並べる（メドレーの曲には、タイトルがなくても「~」を付けない）
                            if (!$isMedley) { $titledMedley = false; }
                            $medleyTitle = !$isMedley ? trim((string) ($data['medley_title'] ?? '')) : '';
                            if ($medleyTitle !== '') { $count++; echo '<li>' . htmlspecialchars($medleyTitle, ENT_COMPAT, 'UTF-8') . '</li>'; $isMedley = true; $titledMedley = true; }

                            if ($isMedley) {
                                if ($url !== '#') {
                                    echo '<a href="' . $url . '">' . $keyword . '</a>';
                                } else {
                                    echo $keyword;
                                }
                                if (!empty($featuring)) {
                                    echo $featuring;
                                }
                                if (!empty($annotation)) {
                                    echo ' ' . $annotation;
                                }
                                echo '<br>';
                            } else {
                                $count++;
                                echo '<li>';
                                if ($url !== '#') {
                                    echo '<a href="' . $url . '">' . $keyword . '</a>';
                                } else {
                                    echo $keyword;
                                }
                                if (!empty($featuring)) {
                                    echo $featuring;
                                }
                                if (!empty($annotation)) {
                                    echo ' ' . $annotation;
                                }
                                echo '</li>';
                            }
                        }
                        return $count;
                    }
                @endphp

                {{-- その公演の stats があれば、Setlist / Analyze のタブで切り替える（マイページの参加記録のページと同じ） --}}
                @php
                    // Analyze：その公演の stats がある、Timeline：演奏した曲の発売年の年表がある（どちらもアーティストのどれか1組にあれば）
                    $artistHasAnalyze = fn ($artistStats) => collect($artistStats['stats'])->only(['mostListened', 'firstHeard', 'welcomeBack', 'notListenedSince', 'returns', 'debuts'])->contains(fn ($rows) => count($rows));
                    $artistHasTimeline = fn ($artistStats) => !empty($artistStats['stats']['releaseYears'] ?? []);
                    $hasLiveStats = collect($liveStatsByArtist ?? [])->contains($artistHasAnalyze);
                    $hasTimeline = collect($liveStatsByArtist ?? [])->contains($artistHasTimeline);
                @endphp
                @if ($hasLiveStats || $hasTimeline)
                    @include('mypage.attendances._live_tabs', ['liveTabsMarginTop' => '12px', 'liveTabs' => array_filter(['setlist' => 'Setlists', 'analyze' => $hasLiveStats ? 'Analyze' : null, 'timeline' => $hasTimeline ? 'Timeline' : null])])
                @endif
                {{-- タブがあるときは、セトリの上の 10px を差し引いて、タブの 27px 下に来るようにする --}}
                <div data-live-tab-panel="setlist" @if ($hasLiveStats || $hasTimeline) style="margin-top: -10px;" @endif>
                <div class="setlist-row setlist-row--single" style="justify-content: safe center;">
                <div class="live-column-wrap">
                <div class="live-column">

                {{-- 通常ライブ --}}
                @if (!$setlists->fes)
                    @php $count = renderSetlist($setlists->setlist, $setlists->artist_id, [], 1, empty($setlists->encore)); @endphp

                    {{-- アンコール（ENCORE / DOUBLE ENCORE … のブロックごとに見出しを挟む。番号は本編からの続き） --}}
                    @if (!empty($setlists->encore))
                        @foreach (array_slice(\App\Support\EncoreBlocks::sections([], (array) $setlists->encore, $setlists->artist_id), 1) as $encoreSection)
                            <br>
                            <div style="margin: 0;">
                                <span style="color: #999; font-weight: 400; font-size: 0.9rem; letter-spacing: 2px;">{{ $encoreSection['label'] }}</span>
                            </div>
                            @php $count += renderEncoreSetlist($encoreSection['items'], $setlists->artist_id); @endphp
                        @endforeach
                        @php echo '</ol>'; @endphp
                    @endif
                @endif

                {{-- フェス形式 --}}
                @if($setlists->fes)

                {{-- フェス（type:'block'と'song'の混合対応） --}}
                @if(true)
                    @php
                        // fes_setlistをレンダリング（type:'block'と'song'の混合対応）
                        function renderFesMixed($items, $artistIdToName, $setlistsTitle) {
                            $inSongList = false;
                            // 混合ブロックのコーナー名の見出しの中か（閉じるときに </div> も）
                            $inCorner = false;
                            foreach (\App\Support\Medley::liftTitles((array) $items) as $data) {
                                $type = $data['type'] ?? 'song';
                                if ($type === 'block') {
                                    // 開いているolを閉じる
                                    if ($inSongList) { echo '</ol>' . ($inCorner ? '</div>' : ''); $inSongList = false; $inCorner = false; }
                                    $blockArtistId = isset($data['artist']) ? (int)$data['artist'] : null;
                                    $blockArtistName = $artistIdToName[$blockArtistId] ?? '';
                                    if (stripos($setlistsTitle, 'ap') !== false && stripos($blockArtistName, '桜井') !== false) {
                                        $blockArtistName = str_ireplace('桜井', '櫻井', $blockArtistName);
                                    }
                                    echo '<div class="fes-block">';
                                    // 歌った人をボタンで並べて、それぞれのページへ（Database のフェスの参加アーティストのボタンと同じ形）。2人以上で歌ったところ（co_artists）は全員
                                    $blockCoArtistIds = array_slice(\App\Support\Performers::ids($data), 1);
                                    if (filled($data['label'] ?? null)) {
                                        // コーナー名（「櫻井和寿 × 小林武史」など）：歌った人と同じボタンの形。押すと歌った人（1人目）のページへ。アーティストのボタンは出さない
                                        $cornerLabel = htmlspecialchars((string) $data['label'], ENT_COMPAT, 'UTF-8');
                                        echo '<p class="fes-block-artist performer-pills">' . ($blockArtistId
                                            ? '<a href="' . url('/setlists/artists', $blockArtistId) . '" class="performer-pill">' . $cornerLabel . '</a>'
                                            : '<button type="button" class="performer-pill">' . $cornerLabel . '</button>') . '</p>';
                                    } elseif ($blockArtistName && $blockArtistId) {
                                        $performerLinks = collect(array_merge([$blockArtistId], $blockCoArtistIds))
                                            // 1人目は上で決めた名前（ap bank の「櫻井」など）
                                            ->map(fn ($id) => ($name = $id === $blockArtistId ? $blockArtistName : ($artistIdToName[$id] ?? null)) !== null ? '<a href="' . url('/setlists/artists', $id) . '" class="performer-pill">' . htmlspecialchars($name, ENT_COMPAT, 'UTF-8') . '</a>' : null)
                                            ->filter()->implode('');
                                        echo '<p class="fes-block-artist performer-pills">' . $performerLinks . '</p>';
                                    } elseif ($blockArtistName) {
                                        echo '<p class="fes-block-artist">' . htmlspecialchars($blockArtistName, ENT_COMPAT, 'UTF-8') . '</p>';
                                    }
                                    echo '<ol class="setlist">';
                                    foreach (\App\Support\Medley::liftTitles((array)($data['songs'] ?? [])) as $song) {
                                        $sv = $song['song'] ?? '';
                                        if (is_numeric($sv)) {
                                            $sm = \App\Models\SlSong::find($sv);
                                            $title = $sm ? $sm->title : $sv;
                                            $url = url('/setlists/songs/' . $sv);
                                        } else {
                                            $title = $sv;
                                            $clean = trim(preg_replace('/\s*\[[^\]]+\]/u', '', $title));
                                            $sm = \App\Models\SlSong::where('title', $clean)->when($blockArtistId, fn($q) => $q->where('artist_id', $blockArtistId))->first();
                                            $url = $sm ? url('/setlists/songs/' . $sm->id) : '#';
                                        }
                                        $parts = splitAnnotation($title);
                                        $keyword = !empty($song['alternative_title']) ? $song['alternative_title'] : $parts['main'];
                                        // 別表記で出している曲は、楽曲ページもその表記で絞り込んだ状態で開く
                                        if (!empty($song['alternative_title']) && $url !== '#') { $url .= '?' . http_build_query(['title' => $song['alternative_title']]); }
                                        $annotation = $parts['annotation'];
                                        $songFeaturingType = $song['featuring_type'] ?? 'guest';
                                        $songCredit = empty($song['featuring']) && $songFeaturingType === 'credit' ? $sm?->setlistCredit() : null;
                                        $feat = !empty($song['featuring'])
                                            ? ' <span style="color:#999;font-size:0.75em;">' . ($songFeaturingType === 'artist' ? '/ ' : '') . htmlspecialchars($song['featuring'], ENT_COMPAT, 'UTF-8') . '</span>'
                                            : ($songCredit ? ' <span style="color:#999;font-size:0.75em;">/ ' . htmlspecialchars($songCredit, ENT_COMPAT, 'UTF-8') . '</span>' : '');
                                        $isMedley = !empty($song['medley']) && $song['medley'] == 1;
                                        // タイトルのあるメドレー（1曲目に medley_title）：曲番はタイトルの行に付け、その下に曲を並べる（メドレーの曲には、タイトルがなくても「~」を付けない）
                                        if (!$isMedley) { $titledMedley = false; }
                            $medleyTitle = !$isMedley ? trim((string) ($song['medley_title'] ?? '')) : '';
                                        if ($medleyTitle !== '') { echo '<li>' . htmlspecialchars($medleyTitle, ENT_COMPAT, 'UTF-8') . '</li>'; $isMedley = true; $titledMedley = true; }
                                        if ($isMedley) {
                                            echo ($url !== '#') ? '<a href="' . $url . '">' . htmlspecialchars($keyword, ENT_COMPAT, 'UTF-8') . '</a>' : htmlspecialchars($keyword, ENT_COMPAT, 'UTF-8');
                                            echo $feat . (!empty($annotation) ? ' ' . $annotation : '') . '<br>';
                                        } else {
                                            echo '<li>';
                                            echo ($url !== '#') ? '<a href="' . $url . '">' . htmlspecialchars($keyword, ENT_COMPAT, 'UTF-8') . '</a>' : htmlspecialchars($keyword, ENT_COMPAT, 'UTF-8');
                                            echo $feat . (!empty($annotation) ? ' ' . $annotation : '') . '</li>';
                                        }
                                    }
                                    echo '</ol></div>';
                                } else {
                                    // type:'song' — インターリーブ
                                    // 混合ブロックの頭（mixed_block_start）でコーナー名があれば、出演者のコーナー名と同じ形で見出しを出す（押せない）
                                    $cornerName = !empty($data['mixed_block_start']) ? trim((string) ($data['corner_label'] ?? '')) : '';
                                    if ($cornerName !== '' && $inSongList) { echo '</ol>' . ($inCorner ? '</div>' : ''); $inSongList = false; $inCorner = false; }
                                    if (!empty($data['mixed_block_start']) && $cornerName === '' && $inCorner) { echo '</ol></div>'; $inSongList = false; $inCorner = false; }
                                    if (!$inSongList) {
                                        if ($cornerName !== '') {
                                            echo '<div class="fes-block"><p class="fes-block-artist performer-pills"><span class="performer-pill performer-pill--static">' . htmlspecialchars($cornerName, ENT_COMPAT, 'UTF-8') . '</span></p>';
                                            $inCorner = true;
                                        }
                                        echo '<ol class="setlist">'; $inSongList = true;
                                    }
                                    $artistId = isset($data['artist']) ? (is_numeric($data['artist']) ? (int)$data['artist'] : null) : null;
                                    $artistName = $artistIdToName[$artistId] ?? ($data['artist'] ?? '');
                                    if (stripos($setlistsTitle, 'ap') !== false && stripos($artistName, '桜井') !== false) {
                                        $artistName = str_ireplace('桜井', '櫻井', $artistName);
                                    }
                                    $sv = $data['song'] ?? '';
                                    if (is_numeric($sv)) {
                                        $sm = \App\Models\SlSong::find($sv);
                                        $title = $sm ? $sm->title : $sv;
                                        $url = url('/setlists/songs/' . $sv);
                                    } else {
                                        $title = $sv;
                                        $clean = trim(preg_replace('/\s*\[[^\]]+\]/u', '', $title));
                                        $sm = \App\Models\SlSong::where('title', $clean)->when($artistId, fn($q) => $q->where('artist_id', $artistId))->first();
                                        $url = $sm ? url('/setlists/songs/' . $sm->id) : '#';
                                    }
                                    $parts = splitAnnotation($title);
                                    $keyword = !empty($data['alternative_title']) ? $data['alternative_title'] : $parts['main'];
                                    // 別表記で出している曲は、楽曲ページもその表記で絞り込んだ状態で開く
                                    if (!empty($data['alternative_title']) && $url !== '#') { $url .= '?' . http_build_query(['title' => $data['alternative_title']]); }
                                    $annotation = $parts['annotation'];
                                    $isMedley = !empty($data['medley']) && $data['medley'] == 1;
                                    // タイトルのあるメドレー（1曲目に medley_title）：曲番はタイトルの行に付け、その下に曲を並べる（メドレーの曲には、タイトルがなくても「~」を付けない）
                                    if (!$isMedley) { $titledMedley = false; }
                            $medleyTitle = !$isMedley ? trim((string) ($data['medley_title'] ?? '')) : '';
                                    if ($medleyTitle !== '') { echo '<li>' . htmlspecialchars($medleyTitle, ENT_COMPAT, 'UTF-8') . '</li>'; $isMedley = true; $titledMedley = true; }
                                    $artistDisplay = '';
                                    // 表示形式（単独ライブ・出演者のまとまりと同じ）：スラッシュは「/ 共演者・アーティスト」（歌ったアーティスト）、アーティスト表記ありは曲のアーティスト欄
                                    $songFeaturingType = $data['featuring_type'] ?? 'guest';
                                    $songCredit = $songFeaturingType === 'credit' && empty($data['featuring']) ? $sm?->setlistCredit() : null;
                                    if ($songFeaturingType === 'artist' && !empty($data['featuring'])) {
                                        $artistDisplay = ' <span style="color:#999;font-size:0.75em;">/ ' . htmlspecialchars($data['featuring'], ENT_COMPAT, 'UTF-8') . '</span>';
                                    } elseif ($songCredit) {
                                        $artistDisplay = ' <span style="color:#999;font-size:0.75em;">/ ' . htmlspecialchars($songCredit, ENT_COMPAT, 'UTF-8') . '</span>';
                                    } elseif ($artistName && $artistId) {
                                        // 2人以上で歌った曲（co_artists）は「, 」でつなぐ（Database と同じ）
                                        $songSingers = collect(\App\Support\Performers::ids($data))->map(function ($sid) use ($artistIdToName, $setlistsTitle) {
                                            $sname = $artistIdToName[$sid] ?? \App\Models\Artist::whereKey($sid)->value('name');
                                            if (!$sname) return null;
                                            if (stripos($setlistsTitle, 'ap') !== false && stripos($sname, '桜井') !== false) $sname = str_ireplace('桜井', '櫻井', $sname);
                                            return '<a href="' . url('/setlists/artists', $sid) . '" style="color:#999;">' . htmlspecialchars($sname, ENT_COMPAT, 'UTF-8') . '</a>';
                                        })->filter()->implode(', ');
                                        $artistDisplay = ' <span style="color:#999;font-size:0.75em;">/ ' . $songSingers . '</span>';
                                    } elseif ($artistName) {
                                        $artistDisplay = ' <span style="color:#999;font-size:0.75em;">/ ' . htmlspecialchars($artistName, ENT_COMPAT, 'UTF-8') . '</span>';
                                    }
                                    if (!empty($data['featuring']) && $songFeaturingType !== 'artist') {
                                        $artistDisplay .= ' <span style="color:#999;font-size:0.75em;">' . htmlspecialchars($data['featuring'], ENT_COMPAT, 'UTF-8') . '</span>';
                                    }
                                    if ($isMedley) {
                                        echo ($url !== '#') ? '<a href="' . $url . '">' . htmlspecialchars($keyword, ENT_COMPAT, 'UTF-8') . '</a>' : htmlspecialchars($keyword, ENT_COMPAT, 'UTF-8');
                                        echo $artistDisplay . (!empty($annotation) ? ' ' . $annotation : '') . '<br>';
                                    } else {
                                        echo '<li>';
                                        echo ($url !== '#') ? '<a href="' . $url . '">' . htmlspecialchars($keyword, ENT_COMPAT, 'UTF-8') . '</a>' : htmlspecialchars($keyword, ENT_COMPAT, 'UTF-8');
                                        echo $artistDisplay . (!empty($annotation) ? ' ' . $annotation : '') . '</li>';
                                    }
                                }
                            }
                            if ($inSongList) echo '</ol>' . ($inCorner ? '</div>' : '');
                        }
                    @endphp

                    @php renderFesMixed($setlists->fes_setlist, $artistIdToName, $setlists->title); @endphp

                    @if (!empty($setlists->fes_encore))
                        @foreach (array_slice(\App\Support\EncoreBlocks::sections([], (array) $setlists->fes_encore, $setlists->artist_id), 1) as $encoreSection)
                            <div style="margin: 0;">
                                <span style="color: #999; font-weight: 400; font-size: 0.9rem; letter-spacing: 2px;">{{ $encoreSection['label'] }}</span>
                            </div>
                            @php renderFesMixed($encoreSection['items'], $artistIdToName, $setlists->title); @endphp
                        @endforeach
                    @endif

                @endif {{-- fes_type混合 終わり --}}

                @endif {{-- fes 終わり --}}

                </div>{{-- live-column --}}
                </div>{{-- live-column-wrap --}}
                </div>{{-- setlist-row --}}
                </div>{{-- data-live-tab-panel="setlist" --}}

                {{-- その公演の stats（アーティストごと。フェスで2組以上なら、アーティスト名を見出しに） --}}
                @if ($hasLiveStats)
                    <div data-live-tab-panel="analyze" hidden>
                        @php $analyzeArtists = collect($liveStatsByArtist)->filter($artistHasAnalyze)->values(); @endphp
                        @include('sl_setlists._artist_tabs', ['artistTabs' => $analyzeArtists])
                        @foreach ($analyzeArtists as $artistStats)
                            <div data-artist-panel="{{ $artistStats['artist']->id }}" @if ($analyzeArtists->count() > 1 && !$loop->first) hidden @endif>
                                @include('mypage.attendances._live_stats', ['liveStats' => $artistStats['stats'], 'liveStatsSongUrl' => $artistStats['songUrl'], 'liveStatsTourUrl' => $artistStats['tourUrl'], 'showMostListened' => true])
                            </div>
                        @endforeach
                    </div>
                @endif
                {{-- 演奏した曲の発売年の年表（アーティストごと） --}}
                @if ($hasTimeline)
                    <div data-live-tab-panel="timeline" hidden>
                        @php $timelineArtists = collect($liveStatsByArtist)->filter($artistHasTimeline)->values(); @endphp
                        @include('sl_setlists._artist_tabs', ['artistTabs' => $timelineArtists])
                        @foreach ($timelineArtists as $artistStats)
                            <div data-artist-panel="{{ $artistStats['artist']->id }}" @if ($timelineArtists->count() > 1 && !$loop->first) hidden @endif>
                                @include('mypage.attendances._live_timeline', ['releaseYears' => $artistStats['stats']['releaseYears'], 'hikigatariSongIds' => $artistStats['stats']['hikigatari'] ?? [], 'hikigatariBothSongIds' => $artistStats['stats']['hikigatariBoth'] ?? [], 'liveStatsSongUrl' => $artistStats['songUrl']])
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- 前後リンク --}}
                <div style="display: flex; justify-content: space-between; margin-top: 40px;">
                    @if (!empty($previous))
                        <a href="{{ route('setlists.show', $previous->id) }}{{ $from ? '?from=' . $from : '' }}" rel="prev"
                           style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                            <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                            Previous
                        </a>
                    @else
                        <div></div>
                    @endif
                    @if (!empty($next))
                        <a href="{{ route('setlists.show', $next->id) }}{{ $from ? '?from=' . $from : '' }}" rel="next"
                           style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                            Next
                            <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                        </a>
                    @endif
                </div>
                {{-- Back は、この公演を開く前に見ていたページ（一覧・アーティスト・年・曲のページなど）へ（投稿ページの Back と同じ）。
                     Previous / Next で公演を移っても、写真を保存しても（同じ公演のページに戻る）、その前のページを覚えておく。サイトの外から来たとき・覚えていないときは一覧へ --}}
                <div style="text-align: center; margin-top: 1.5rem; padding-bottom: 40px;">
                    <a href="{{ route('setlists.index') }}" id="setlistBackLink" style="color: #888; font-size: 0.9rem;">
                        <i class="fa-solid fa-arrow-left"></i> Back
                    </a>
                </div>
                <script>
                (function () {
                    var link = document.getElementById('setlistBackLink');
                    var ref = document.referrer;
                    var sameSite = ref.indexOf(location.origin + '/') === 0;
                    var path = sameSite ? new URL(ref).pathname : '';
                    var fromShowPages = /^\/setlists\/\d+(\/cover)?$/.test(path);
                    try {
                        if (sameSite && !fromShowPages) {
                            sessionStorage.setItem('setlistBackUrl', ref);
                        } else if (!sameSite) {
                            sessionStorage.removeItem('setlistBackUrl');
                        }
                        var saved = sessionStorage.getItem('setlistBackUrl');
                        if (saved) link.href = saved;
                    } catch (e) {}
                })();
                </script>
            </div>
        </div>
    </div>
    {{-- 曲のページから来たとき、その曲名を黄色で目立たせる（from=slsong-{曲ID} はその曲、from=song-{公式の曲ID} はその曲につながっている曲） --}}
    @php
        $highlightSlSongIds = [];
        if (preg_match('/^slsong-(\d+)$/', (string) $from, $fromSongMatch)) {
            $highlightSlSongIds = [(int) $fromSongMatch[1]];
        } elseif (preg_match('/^song-(\d+)$/', (string) $from, $fromSongMatch)) {
            $highlightSlSongIds = \App\Models\SlSong::where('db_song_id', $fromSongMatch[1])->pluck('id')->all();
        }
    @endphp
    @include('partials._song_highlight', ['highlightPaths' => array_map(fn ($id) => '/setlists/songs/' . $id, $highlightSlSongIds)])

    @if ($canEditCover)
        {{-- カバー写真の欄（投稿の編集と同じ）。保存でこの公演と、この公演の Yuki の投稿に --}}
        <div class="cover-dialog" id="coverDialog" hidden role="dialog" aria-modal="true" aria-label="カバー写真">
            <form method="POST" action="{{ route('setlists.cover', $setlists->id) }}" enctype="multipart/form-data" class="cover-dialog-body">
                @csrf
                @include('mypage.attendances._cover_field', ['coverUrl' => $heroCover])
                <div class="cover-dialog-actions">
                    <button type="button" class="btn btn-outline-secondary" id="coverDialogClose">キャンセル</button>
                    <button type="submit" class="btn btn-primary">保存</button>
                </div>
            </form>
        </div>
        <script>
        (function () {
            var dialog = document.getElementById('coverDialog');
            // 写真のポップアップはカバー写真の欄（_cover_field）に入っているので、窓が閉じていても出せるようにページ直下へ移す
            document.body.appendChild(document.getElementById('coverLightbox'));
            document.getElementById('coverDialogOpen').addEventListener('click', function () { dialog.hidden = false; });
            // キャンセル・外側を押したら閉じる（選んだ写真・× は元に戻す）
            var original = @json($heroCover);
            var close = function () {
                dialog.hidden = true;
                document.getElementById('cover_image').value = '';
                document.getElementById('remove_cover_image').value = '0';
                var preview = document.getElementById('coverPreview');
                preview.hidden = !original;
                preview.style.backgroundImage = original ? 'url("' + original + '")' : '';
            };
            document.getElementById('coverDialogClose').addEventListener('click', close);
            dialog.addEventListener('click', function (e) { if (e.target === dialog) close(); });
            // 保存は画面を移らずに送り、終わったらこのページを読み直す（履歴を増やさない）。
            // 写真を選んだ画面が履歴に残ると、iPhone で保存後にブラウザバックしたときにページが落ちることがあるため
            var form = dialog.querySelector('form');
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var submitButton = form.querySelector('button[type="submit"]');
                submitButton.disabled = true;
                fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (res) {
                        return res.json().catch(function () { return {}; }).then(function (data) {
                            if (!res.ok) throw new Error(data.errors ? Object.values(data.errors)[0][0] : (data.message || '保存できませんでした。'));
                        });
                    })
                    .then(function () { location.replace(location.href.split('#')[0]); })
                    .catch(function (err) {
                        submitButton.disabled = false;
                        alert(err.message || '保存できませんでした。');
                    });
            });
        })();
        </script>
    @endif
    @if ($heroCover)
        @unless ($canEditCover)
            @include('mypage.attendances._cover_lightbox')
        @endunless
        <script>
        // 見出しの写真のところ（リンク・ボタン以外）を押すと、カバー写真をポップアップで出す（投稿のページと同じ）
        document.querySelector('.database-hero.has-cover-image').addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, select, textarea, label')) return;
            openCoverLightbox(@json($heroCover));
        });
        </script>
    @endif
@endsection
