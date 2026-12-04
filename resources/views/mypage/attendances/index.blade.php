@extends('layouts.app')
@php
    // user_id指定時は他ユーザーの一覧を見ている。全リンクにuser_idを引き継がないと
    // 「アーティストで絞り込んだ瞬間、閲覧者自身のデータに切り替わる」バグになる。
    $isSelf = $targetUser->id === \Illuminate\Support\Facades\Auth::guard('external')->id();
    $userIdParam = $isSelf ? [] : ['user_id' => $targetUser->id];
    // Yuki の一覧の「投稿あり」の絞り込み（?posted=1。絞り込みはページの JS で行を隠す）。アーティスト・年・会場などへ移っても続くよう、リンクに引き継ぐ
    $postedOnly = $targetUser->is_yuki && request()->boolean('posted');
    $userIdParam += $postedOnly ? ['posted' => 1] : [];

    // ブラウザのタブのタイトルは、本家（曲・アーティスト・年・会場のページ）と同じく絞り込みに合わせる
    $pageTitle = $song ? ($song->title)
        : ($filterArtist ? $filterArtist->name
        : ($year ? $year
        : ($venue ? 'Venue : ' . $venue
        : ($isSelf ? 'My Setlists' : ($targetUser->name ?: 'ゲスト') . "'s Setlists"))));
@endphp

@section('title', 'Yuki Official - ' . $pageTitle)

@section('content')
    @php
        // 行のリンク。Yuki の一覧（Yuki's Setlists の公演の行、YukiSetlistRows）は行が持っている URL（投稿した公演は参加記録のページ、投稿していない公演は Yuki's Setlists のページ）
        $attendanceUrl = fn ($attendance) => $attendance->url ?? route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'attendances']);
        // Yuki の一覧（Yuki's Setlists の公演の行）では、# の右に「投稿済み」の列（曲のページの DOUBLE ENCORE の列と同じ見た目）
        $showPostedCol = $targetUser->is_yuki;
        $postedHead = '<th class="mobile col-icon" title="投稿済み"><i class="fa-solid fa-pen-to-square"></i></th>';
        // 行の data-posted（「投稿あり」で隠す行を JS が見分ける）
        $postedAttr = fn ($attendance) => $showPostedCol ? ' data-posted="' . (($attendance->posted ?? false) ? '1' : '0') . '"' : '';
        // 投稿していない公演は、本人が見ているときだけ「+」（その日の公演から参加記録を追加する画面へ）。Database にその日のライブが無い公演には出さない
        // フェスは1組でも投稿していれば投稿済みのアイコン（投稿へのリンク。残りの出演者は参加記録のページの「+」から）
        $postedInner = function ($attendance) use ($isSelf, $yukiAddableDates) {
            $date = $attendance->attended_date?->format('Y-m-d');
            if ($attendance->posted ?? false) {
                return '<a href="' . e($attendance->url) . '" class="posted-link" title="投稿済み" aria-label="投稿済み"><i class="fa-solid fa-pen-to-square"></i></a>';
            }

            return $isSelf && $date && isset($yukiAddableDates[$date])
                ? '<a href="' . e(route('mypage.attendances.create', ['date' => $date])) . '" class="posted-add" title="投稿を追加" aria-label="投稿を追加"><i class="fa-solid fa-plus"></i></a>'
                : '';
        };
        $postedCell = fn ($attendance) => '<td class="mobile posted-cell">' . $postedInner($attendance) . '</td>';
    @endphp
    <div class="database-hero database-hero--nav">
        <div class="container" style="position: relative;">
            @if ($song)
                {{-- 曲単位の絞り込み：sl_songs/show.blade.php と全く同じシンプルな構造 --}}
                @include('database._breadcrumb', ['breadcrumbs' => [
                    ['label' => 'My Page', 'url' => route('mypage.index')],
                    ['label' => $song->title],
                ]])
                {{-- #（曲番）は選んでいるタブによって意味が変わる：Live Performances中はアーティスト内の
                     sort_order順位（常に存在）、My Live Attendances中は自分の参加記録での初登場順
                     （自分がまだ聴いた記録がなければ非表示）。両方をあらかじめ用意し、タブ切り替えJSで出し分ける。 --}}
                <p class="database-subtitle song-number-performances" style="{{ $secondTab === 'mine' ? 'display: none;' : '' }}">#{{ $songNumberPerformances }}</p>
                @if ($songNumberMine)
                    <p class="database-subtitle song-number-mine" style="{{ $secondTab === 'mine' ? '' : 'display: none;' }}">#{{ $songNumberMine }}</p>
                @endif
                <h1 class="database-title" style="">{{ $song->title }}</h1>

                <div style="font-size: 1rem; color: rgba(255, 255, 255, 0.9); line-height: 1.8;">
                    @if ($song->artist)
                        <div style="">
                            <a href="{{ route('mypage.attendances.index', $userIdParam + ['artist_id' => $songKind . '-' . $song->artist->id]) }}"
                                style="color: white; text-decoration: underline;">
                                {{ $song->artist->name }}
                            </a>
                        </div>
                    @endif
                </div>

                {{-- 入っているシングル・アルバム（曲のページと同じ）。公式の曲は Database、マイページで作った曲はマイページのページへ --}}
                @php
                    $songSingle = $song->singleFromTracklist;
                    $songAlbum = $song->albumFromTracklist;
                    $isOfficialSong = $songKind === 'official';
                    $songAlbumTitle = $songAlbum?->title;
                @endphp
                @if ($songSingle)
                    <p class="database-subtitle" style="font-weight: 400;"><strong>Single:</strong> <a href="{{ $isOfficialSong ? route('singles.show', $songSingle->id) : route('mypage.user_singles.show', $songSingle->id) }}" style="color: white; text-decoration: underline;">{{ $songSingle->title }}</a></p>
                    @if ($songSingle->date)
                        <p class="database-subtitle">Release: {{ \Carbon\Carbon::parse($songSingle->date)->format('Y.m.d') }}</p>
                    @endif
                @endif
                @if ($songAlbum)
                    <p class="database-subtitle" style="font-weight: 400;"><strong>Album:</strong> <a href="{{ $isOfficialSong ? route('albums.show', $songAlbum->id) : route('mypage.user_albums.show', $songAlbum->id) }}" style="color: white; text-decoration: underline;">{{ $songAlbumTitle }}</a></p>
                    @if ($songAlbum->date)
                        <p class="database-subtitle">Release: {{ \Carbon\Carbon::parse($songAlbum->date)->format('Y.m.d') }}</p>
                    @endif
                @elseif ($isOfficialSong || \App\Models\UserAlbum::where('user_artist_id', $song->user_artist_id)->exists())
                    <p class="database-subtitle">アルバム未収録</p>
                @endif

                {{-- 虫眼鏡アイコン（SP表示のみ、見出しブロックの右下）：押すとフォームが開き、ボタン自体は隠れる --}}
                <button type="button" id="spSearchButtonMyPageSong" class="sp" onclick="document.getElementById('spSearchButtonMyPageSong').style.display='none'; document.getElementById('spSearchFormMyPageSong').style.display='block';" style="position: absolute; bottom: 8px; right: 8px; background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                </button>

                {{-- 検索フォーム（SP表示） --}}
                <div class="sp" id="spSearchFormMyPageSong" style="margin-top: 10px; display: none;">
                    <div>
                        @livewire('my-page-song-search')
                        {{-- 閉じるボタン --}}
                        <div style="text-align: center; margin-top: 15px;">
                            <button type="button" onclick="document.getElementById('spSearchFormMyPageSong').style.display='none'; document.getElementById('spSearchButtonMyPageSong').style.display='inline-flex';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center;">
                                <i class="fa-solid fa-xmark" style="font-size: 16px;"></i>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- 検索フォーム（PC表示のみ） --}}
                <div class="database-search pc song-search-top-right">
                    <div>
                        @livewire('my-page-song-search')
                    </div>
                </div>
            @else
                {{-- 本家の Setlists（年・アーティスト・会場のページ）と同じく、パンくずを出す --}}
                @php
                    $setlistsCrumbLabel = $isSelf ? 'My Setlists' : ($targetUser->name ?: 'ゲスト') . "'s Setlists";
                    $filterCrumbLabel = $filterArtist ? $filterArtist->name : ($year ?: ($venue ?: null));
                @endphp
                @include('database._breadcrumb', ['breadcrumbs' => array_values(array_filter([
                    ['label' => 'My Page', 'url' => route('mypage.index')],
                    $filterCrumbLabel ? ['label' => $setlistsCrumbLabel, 'url' => route('mypage.attendances.index', $userIdParam)] : ['label' => $setlistsCrumbLabel],
                    $filterCrumbLabel ? ['label' => $filterCrumbLabel] : null,
                ]))])
                <div class="setlists-header-row">
                    <div style="flex-shrink: 0;">
                        @php
                            $viewerLabel = $isSelf ? 'すべてのセットリスト' : ($targetUser->name ?: 'ゲスト') . 'の参加記録';
                            $viewerLabelWithYear = $viewerLabel;
                        @endphp
                        @if ($filterArtist)
                            @php
                                // アーティスト名からアーティストのページへ（公式は Database にライブか曲があるときだけ、ユーザー登録はそのアーティストのページ）
                                $filterArtistLink = str_starts_with((string) $artistId, 'official-')
                                    ? ($filterArtist->visible && (\App\Models\DbConcert::where('artist_id', $filterArtist->id)->exists() || \App\Models\DbSong::where('artist_id', $filterArtist->id)->exists()) ? route('database.artist', $filterArtist->id) : null)
                                    : route('mypage.user_artists.show', $filterArtist->id);
                            @endphp
                            <h1 class="database-title" style="white-space: nowrap;">@if ($filterArtistLink)<a href="{{ $filterArtistLink }}" class="header-link">{{ $filterArtist->name }} <i class="fa-solid fa-chevron-right header-link-arrow" aria-hidden="true"></i></a>@else{{ $filterArtist->name }}@endif</h1>
                            <p class="database-subtitle" style="margin: 4px 0 0;">{{ $viewerLabel }}</p>
                        @elseif ($year)
                            <h1 class="database-title" style="white-space: nowrap;">{{ $year }}</h1>
                            <p class="database-subtitle" style="margin: 4px 0 0;">{{ $viewerLabelWithYear }}</p>
                        @elseif ($venue)
                            <h1 class="database-title" style="white-space: nowrap;">{{ $venue }}</h1>
                            <p class="database-subtitle" style="margin: 4px 0 0;">{{ $viewerLabel }}</p>
                        @else
                            {{-- 絞り込みなし：本家の Setlists と同じ作りの「My Setlists」。本人には参加記録の追加ボタンを出す --}}
                            <div style="display: flex; align-items: center; gap: 12px;">
                                <h1 class="database-title" style="white-space: nowrap;">{{ $isSelf ? 'My Setlists' : ($targetUser->name ?: 'ゲスト') . "'s Setlists" }}</h1>
                                @if ($isSelf)
                                    <a href="{{ route('mypage.attendances.create') }}" class="mypage-add-button" title="参加記録を追加" style="background: white; color: #764ba2; flex: 0 0 auto;">
                                        <i class="fa-solid fa-plus"></i>
                                    </a>
                                @endif
                            </div>
                            <p class="database-subtitle" style="margin: 4px 0 0;">すべてのセットリスト</p>
                        @endif
                    </div>
                    <div class="header-selects" style="display: flex; align-items: center; gap: 10px; flex-wrap: nowrap; overflow-x: auto; max-width: 100%;">
                        {{-- 虫眼鏡アイコン（SP表示のみ） --}}
                        <button type="button" id="spSearchButtonMyAttendances" class="sp" onclick="var form = document.getElementById('spSearchFormMyAttendances'); var icon = this.querySelector('i'); if (form.style.display === 'none' || form.style.display === '') { form.style.display='block'; icon.className='fa-solid fa-xmark'; } else { form.style.display='none'; icon.className='fa-solid fa-magnifying-glass'; }" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                        </button>
                        {{-- ライブの種別（Yuki's Setlists と同じ）：Live（ツアー・単発ライブ）/ Fes（フェス・イベント） --}}
                        <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value;">
                            <option value="" disabled>Live Type</option>
                            @foreach (['' => 'All', '1' => 'Live', '2' => 'Fes'] as $typeValue => $typeLabel)
                                <option value="{{ route('mypage.attendances.index', $userIdParam + array_filter(['artist_id' => $artistId, 'year' => $year, 'type' => $typeValue])) }}" {{ (string) $liveType === (string) $typeValue ? 'selected' : '' }}>{{ $typeLabel }}</option>
                            @endforeach
                        </select>
                        <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value; else window.location.href='{{ route('mypage.attendances.index', $userIdParam + array_filter(['year' => $year, 'type' => $liveType])) }}';">
                            <option value="" {{ $artistId ? '' : 'selected' }}>Artists</option>
                            {{-- Yuki's Setlists と同じく Live（単独のライブに行った）/ Fes（フェス・イベントでだけ見た）に分ける --}}
                            @php
                                $artistOptions = $officialArtists->map(fn ($artist) => ['ref' => 'official-' . $artist->id, 'name' => $artist->name])
                                    ->concat($myArtists->map(fn ($artist) => ['ref' => 'user-' . $artist->id, 'name' => $artist->name]))
                                    // 初めてライブに行った順。同じ日なら、Yuki は登録した順（Yuki's Setlists と同じ）、ほかの人は名前順
                                    ->values()->map(fn ($option, $index) => $option + ['index' => $index])
                                    ->sortBy(fn ($option) => [$artistFirstDates[$option['ref']] ?? '9999-12-31', $targetUser->is_yuki ? (int) substr($option['ref'], 9) : $option['index']])
                                    ->values();
                                [$liveOptions, $fesOptions] = $artistOptions->partition(fn ($option) => isset($liveArtistRefs[$option['ref']]));
                                $artistGroups = array_filter(['Live' => $liveOptions, 'Fes' => $fesOptions], fn ($options) => $options->isNotEmpty());
                            @endphp
                            @foreach ($artistGroups as $groupLabel => $options)
                                <optgroup label="{{ $groupLabel }}">
                                    @foreach ($options as $option)
                                        <option value="{{ route('mypage.attendances.index', $userIdParam + array_filter(['artist_id' => $option['ref'], 'year' => $year, 'type' => $liveType])) }}" {{ $artistId === $option['ref'] ? 'selected' : '' }}>{{ $option['name'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value; else window.location.href='{{ route('mypage.attendances.index', $userIdParam + array_filter(['artist_id' => $artistId, 'type' => $liveType])) }}';">
                            <option value="" {{ $year ? '' : 'selected' }}>Years</option>
                            @foreach ($years as $y)
                                <option value="{{ route('mypage.attendances.index', $userIdParam + array_filter(['artist_id' => $artistId, 'year' => $y, 'type' => $liveType])) }}" {{ (string)$year === (string)$y ? 'selected' : '' }}>{{ $y }}</option>
                            @endforeach
                        </select>
                        @if ($targetUser->is_yuki)
                            {{-- Yuki の一覧（Yuki's Setlists の全公演）を、マイページに投稿した公演だけにする。PC はプルダウンの右、スマホはプルダウンの下の行 --}}
                            @php
                                $postedCheckbox = '<label class="posted-filter"><input type="checkbox" class="posted-filter-input"' . ($postedOnly ? ' checked' : '') . '><span>投稿あり</span></label>';
                            @endphp
                            <span class="pc">{!! $postedCheckbox !!}</span>
                        @endif
                    </div>
                    <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0; display: none;">
                        {{-- 会場のページでは、本家の会場のページと同じく会場の検索（その人の参加記録の会場から） --}}
                        @if ($venue)
                            @livewire('venue-search', ['myPageUserId' => $targetUser->id, 'userIdParam' => $userIdParam['user_id'] ?? null], key('venue-search-pc'))
                        @else
                            @livewire('my-page-song-search', ['artistId' => str_starts_with((string) $artistId, 'official-') ? (int) substr($artistId, 9) : null])
                        @endif
                    </div>
                </div>

                @if ($targetUser->is_yuki)
                    <div class="sp posted-filter-sp">{!! $postedCheckbox !!}</div>
                @endif

                {{-- 検索フォーム（SP表示） --}}
                <div class="sp" id="spSearchFormMyAttendances" style="margin-top: 15px; display: none;">
                    @if ($venue)
                        @livewire('venue-search', ['myPageUserId' => $targetUser->id, 'userIdParam' => $userIdParam['user_id'] ?? null], key('venue-search-sp'))
                    @else
                        @livewire('my-page-song-search', ['artistId' => str_starts_with((string) $artistId, 'official-') ? (int) substr($artistId, 9) : null])
                    @endif
                </div>
            @endif
        </div>
    </div>

    <div class="container database-year-content">
        @if ($song && $secondTab)
            {{-- 曲単位の絞り込み：「Live Performances」（この曲が演奏された全ライブ）と
                 「My Live Attendances」（自分の参加記録）をタブで切り替える。
                 どちらを最初に見せるかはコントローラ側で遷移元によって決めている。 --}}
            <style>
                @media (max-width: 768px) {
                    .song-performance-tabs {
                        justify-content: center;
                    }
                }
            </style>
            <div class="row justify-content-center">
            <div class="col-xl-9">
            {{-- 別表記で演奏されたことがある曲は、曲のページと同じく「All / 表記1 / 表記2」で絞り込む --}}
            <div class="song-list-filters" @if ($secondTab === 'analyze') style="display: none;" @endif>
            @include('songs._title_filter', ['songTitle' => $song->title])
            </div>
            {{-- タブはほかの曲のページと共通（songs._tabs）。見出しはユーザー名（名前が無ければ My）。Analyze の #・Previous/Next は Live Performances と同じ --}}
            @include('songs._tabs', ['openTab' => $secondTab, 'songTabs' => array_values(array_filter([
                ['key' => 'performances', 'target' => 'live-performances-panel', 'label' => 'Live Performances', 'query' => 'performances', 'number' => 'song-number-performances', 'nav' => 'song-nav-performances', 'keepTab' => true],
                ['key' => 'mine', 'target' => 'second-tab-panel', 'label' => (filled($targetUser->name) ? $targetUser->name . "'s" : 'My') . ' Live Attendances', 'query' => 'mine', 'number' => 'song-number-mine', 'nav' => 'song-nav-mine'],
                $songStats ? ['key' => 'analyze', 'target' => 'song-analyze-panel', 'label' => 'Analyze', 'query' => 'analyze', 'number' => 'song-number-performances', 'nav' => 'song-nav-performances', 'keepTab' => true, 'filters' => false] : null,
            ]))])

            <div id="live-performances-panel" style="{{ $secondTab === 'performances' ? 'display: block;' : 'display: none;' }}">
                @include('songs._performance_tours', ['tourUrl' => fn ($tour) => $songKind === 'official' ? route('live.show', $tour->id) : route('mypage.user_concerts.show', $tour->id)])
            </div>

            @if ($songStats)
            <div id="song-analyze-panel" style="display: {{ $secondTab === 'analyze' ? 'block' : 'none' }};">
                @include('db_songs._analyze', ['songStats' => $songStats, 'songListens' => $songListens, 'listensLabel' => $listensLabel]
                    + ($songKind === 'official' ? [] : ['analyzeTourUrl' => fn ($id) => route('mypage.user_concerts.show', $id)]))
            </div>
            @endif

            <div id="second-tab-panel" style="{{ $secondTab === 'mine' ? 'display: block;' : 'display: none;' }}">
                @if ($attendances->isEmpty())
                    <p style="color: #718096; text-align: center;">参加記録がありません。</p>
                @else
                    <table class="table table-striped count">
                        <thead>
                            <tr>
                                <th class="mobile">#</th>
                                @if ($showPostedCol){!! $postedHead !!}@endif
                                <th class="mobile">開催日</th>
                                <th class="mobile">タイトル</th>
                                <th class="pc venue-col">会場</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($attendances as $attendance)
                                <tr data-titles="{{ json_encode($attendanceTitles[$attendance->id] ?? [], JSON_UNESCAPED_UNICODE) }}"{!! $postedAttr($attendance) !!}>
                                    <td></td>
                                    @if ($showPostedCol){!! $postedCell($attendance) !!}@endif
                                    <td>{{ $attendance->attended_date?->format('Y.m.d') ?? '-' }}</td>
                                    <td><a href="{{ $attendanceUrl($attendance) }}">{{ $attendance->attendedTour->title ?? '-' }}</a></td>
                                    <td class="pc venue-col">@if ($attendance->venue)<a href="{{ route('mypage.attendances.index', $userIdParam + ['venue' => $attendance->venue]) }}">{{ $attendance->venue }}</a>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            </div>
            </div>
        @endif

        @if (!$song || !$secondTab)
        @if ($attendances->isEmpty())
            <p style="text-align: center; color: #999; margin-top: 40px;">まだ参加したライブが記録されていません。</p>
        @endif
        @if (!$attendances->isEmpty() && !$song)
            {{-- 試し：一覧をカードにする。全件はこれからのライブと今までのライブ（新しい順）に分け、絞り込んだ一覧は今までどおり古い順。
                 1行目はアーティスト（フェスと、アーティストで絞り込んだ一覧では出さない）、2行目はタイトル、3行目は会場（会場で絞り込んだ一覧では出さない） --}}
            @php
                $today = now()->toDateString();
                $isUpcoming = fn ($a) => $a->attended_date && $a->attended_date->toDateString() > $today;
                $cardGroups = ($artistId || $year || $venue)
                    ? [['label' => null, 'rows' => $attendances]]
                    : array_values(array_filter([
                        $attendances->filter($isUpcoming)->isNotEmpty() ? ['label' => 'Upcoming Shows', 'rows' => $attendances->filter($isUpcoming)->values()] : null,
                        ['label' => 'Past Shows', 'rows' => $attendances->reject($isUpcoming)->reverse()->values()],
                    ]));
            @endphp
            @foreach ($cardGroups as $group)
                @if ($group['label'])
                    <h3 style="margin-top: {{ $loop->first ? '0' : '30px' }}; margin-bottom: 15px;">{{ $group['label'] }}</h3>
                @endif
                <div class="attendance-cards">
                    @foreach ($group['rows'] as $attendance)
                        @php
                            $tour = $attendance->attendedTour;
                            $isFes = in_array((int) ($tour?->type ?? 0), [2, 3, 4], true);
                            $artistRef = $tour?->artist ? ($attendance->is_official ? 'official' : 'user') . '-' . $tour->artist->id : null;
                            $cardPosted = $showPostedCol ? $postedInner($attendance) : '';
                        @endphp
                        <div class="attendance-card"{!! $postedAttr($attendance) !!}>
                            <div class="attendance-card-date">
                                <span class="attendance-card-year">{{ $attendance->attended_date?->format('Y') }}</span>
                                <span class="attendance-card-day">{{ $attendance->attended_date?->format('m.d') ?? '-' }}</span>
                            </div>
                            <div class="attendance-card-body">
                                @if ($tour?->artist && !$isFes && !$artistId)
                                    <a class="attendance-card-artist" href="{{ route('mypage.attendances.index', $userIdParam + ['artist_id' => $artistRef]) }}">{{ $tour->artist->name }}</a>
                                @endif
                                <a class="attendance-card-title" href="{{ $attendanceUrl($attendance) }}">{{ $tour->title ?? '-' }}</a>
                                @if ($attendance->venue && !$venue)
                                    <a class="attendance-card-venue" href="{{ route('mypage.attendances.index', $userIdParam + ['venue' => $attendance->venue]) }}">{{ $attendance->venue }}</a>
                                @endif
                            </div>
                            @if ($cardPosted !== '')
                                <div class="attendance-card-posted posted-cell">{!! $cardPosted !!}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        @elseif (!$attendances->isEmpty())
            @if ($artistId || $song)
                {{-- アーティスト単位（または曲単位）の絞り込み：artists.show と同じ4列構成 --}}
                <table class="table table-striped count">
                    <thead>
                        <tr>
                            <th class="mobile">#</th>
                            @if ($showPostedCol){!! $postedHead !!}@endif
                            <th class="mobile">開催日</th>
                            <th class="mobile">タイトル</th>
                            <th class="pc venue-col">会場</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attendances as $attendance)
                            <tr{!! $postedAttr($attendance) !!}>
                                <td></td>
                                @if ($showPostedCol){!! $postedCell($attendance) !!}@endif
                                <td>{{ $attendance->attended_date?->format('Y.m.d') ?? '-' }}</td>
                                <td><a href="{{ $attendanceUrl($attendance) }}">{{ $attendance->attendedTour->title ?? '-' }}</a></td>
                                <td class="pc venue-col">@if ($attendance->venue)<a href="{{ route('mypage.attendances.index', $userIdParam + ['venue' => $attendance->venue]) }}">{{ $attendance->venue }}</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @elseif ($year || $venue)
                {{-- 年単位・会場単位の絞り込み：years.show と同じ構成（table.count、pc:アーティストが先） --}}
                <table class="table table-striped count">
                    <thead>
                        <tr>
                            <th class="mobile">#</th>
                            @if ($showPostedCol){!! $postedHead !!}@endif
                            <th class="mobile">開催日</th>
                            <th class="pc">アーティスト</th>
                            <th class="sp">アーティスト / タイトル</th>
                            <th class="pc">タイトル</th>
                            {{-- 会場のページでは全部同じ会場なので、会場の列は出さない --}}
                            @unless ($venue)<th class="pc venue-col">会場</th>@endunless
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attendances as $attendance)
                            @php
                                $isOfficial = $attendance->is_official;
                                $tour = $attendance->attendedTour;
                                $isFes = in_array((int) ($tour?->type ?? 0), [2, 3, 4], true);
                                $artistRef = $tour?->artist ? ($isOfficial ? 'official' : 'user') . '-' . $tour->artist->id : null;
                            @endphp
                            <tr{!! $postedAttr($attendance) !!}>
                                <td></td>
                                @if ($showPostedCol){!! $postedCell($attendance) !!}@endif
                                <td>{{ $attendance->attended_date?->format('Y.m.d') ?? '-' }}</td>
                                @if ($tour?->artist && !$isFes)
                                    <td class="pc">
                                        <a href="{{ route('mypage.attendances.index', $userIdParam + ['artist_id' => $artistRef]) }}">{{ $tour->artist->name }}</a>
                                    </td>
                                    <td class="sp">
                                        <a href="{{ route('mypage.attendances.index', $userIdParam + ['artist_id' => $artistRef]) }}">{{ $tour->artist->name }}</a>
                                        /
                                        <a href="{{ $attendanceUrl($attendance) }}">{{ $tour->title ?? '-' }}</a>
                                    </td>
                                @else
                                    <td class="pc"></td>
                                    <td class="sp"><a href="{{ $attendanceUrl($attendance) }}">{{ $tour->title ?? '-' }}</a></td>
                                @endif
                                <td class="pc"><a href="{{ $attendanceUrl($attendance) }}">{{ $tour->title ?? '-' }}</a></td>
                                @unless ($venue)<td class="pc venue-col">@if ($attendance->venue)<a href="{{ route('mypage.attendances.index', $userIdParam + ['venue' => $attendance->venue]) }}">{{ $attendance->venue }}</a>@endif</td>@endunless
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                {{-- 全件表示：sl_setlists/index.blade.php（Setlistsトップ）と同じく、これからのライブと今までのライブに分け、
                     今までのライブは新しい順（# は大きい数から）。会場は会場で絞り込んだ一覧へ --}}
                @php
                    $today = now()->toDateString();
                    $isUpcoming = fn ($a) => $a->attended_date && $a->attended_date->toDateString() > $today;
                    $upcomingAttendances = $attendances->filter($isUpcoming)->values();
                    $pastAttendances = $attendances->reject($isUpcoming)->reverse()->values();
                    $attendanceGroups = array_filter([
                        $upcomingAttendances->isNotEmpty() ? ['label' => 'Upcoming Shows', 'rows' => $upcomingAttendances, 'countDown' => false] : null,
                        ['label' => 'Past Shows', 'rows' => $pastAttendances, 'countDown' => true],
                    ]);
                @endphp
                @foreach ($attendanceGroups as $group)
                    <h3 style="margin-top: {{ $loop->first ? '0' : '30px' }}; margin-bottom: 15px;">{{ $group['label'] }}</h3>
                    <table class="table table-striped fixed-cols" data-count-down="{{ $group['countDown'] ? '1' : '0' }}">
                        <thead>
                            <tr>
                                <th class="mobile col-no">#</th>
                                @if ($showPostedCol){!! $postedHead !!}@endif
                                <th class="mobile col-date">開催日</th>
                                <th class="sp">アーティスト / タイトル</th>
                                <th class="pc col-artist">アーティスト</th>
                                <th class="pc">タイトル</th>
                                <th class="pc col-venue">会場</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['rows'] as $index => $attendance)
                                @php
                                    $isOfficial = $attendance->is_official;
                                    $tour = $attendance->attendedTour;
                                    $isFes = in_array((int) ($tour?->type ?? 0), [2, 3, 4], true);
                                    $artistRef = $tour?->artist ? ($isOfficial ? 'official' : 'user') . '-' . $tour->artist->id : null;
                                    $showUrl = $attendanceUrl($attendance);
                                @endphp
                                <tr{!! $postedAttr($attendance) !!}>
                                    <td>{{ $group['countDown'] ? $group['rows']->count() - $index : $index + 1 }}</td>
                                    @if ($showPostedCol){!! $postedCell($attendance) !!}@endif
                                    <td>{{ $attendance->attended_date?->format('Y.m.d') ?? '-' }}</td>
                                    @if ($tour?->artist && !$isFes)
                                        <td class="sp">
                                            <a href="{{ route('mypage.attendances.index', $userIdParam + ['artist_id' => $artistRef]) }}">{{ $tour->artist->name }}</a>
                                            /
                                            <a href="{{ $showUrl }}">{{ $tour->title ?? '-' }}</a>
                                        </td>
                                        <td class="pc td_artist">
                                            <a href="{{ route('mypage.attendances.index', $userIdParam + ['artist_id' => $artistRef]) }}">{{ $tour->artist->name }}</a>
                                        </td>
                                    @else
                                        <td class="sp">
                                            <a href="{{ $showUrl }}">{{ $tour->title ?? '-' }}</a>
                                        </td>
                                        <td class="pc"></td>
                                    @endif
                                    <td class="pc">
                                        <a href="{{ $showUrl }}">{{ $tour->title ?? '-' }}</a>
                                    </td>
                                    <td class="pc">
                                        @if ($attendance->venue)
                                            <a href="{{ route('mypage.attendances.index', $userIdParam + ['venue' => $attendance->venue]) }}">{{ $attendance->venue }}</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endforeach
            @endif
        @endif
        @endif

        @if ($song)
            {{-- 前後リンクも#と同じくタブに応じて意味が変わる（Live Performances: sort_order順、
                 My Live Attendances: 初めて聴いた順）。両パターンを用意しJSで出し分ける。 --}}
            <div class="song-nav-performances" style="display: {{ $secondTab === 'mine' ? 'none' : 'flex' }}; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
                @if ($previousSongPerformances)
                    <a href="{{ route('mypage.attendances.index', $userIdParam + ['song_id' => $songKind . '-' . $previousSongPerformances->id, 'tab' => $secondTab === 'analyze' ? 'analyze' : 'performances']) }}" rel="prev"
                       style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                        <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                        Previous
                    </a>
                @else
                    <div></div>
                @endif
                @if ($nextSongPerformances)
                    <a href="{{ route('mypage.attendances.index', $userIdParam + ['song_id' => $songKind . '-' . $nextSongPerformances->id, 'tab' => $secondTab === 'analyze' ? 'analyze' : 'performances']) }}" rel="next"
                       style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                        Next
                        <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                    </a>
                @endif
            </div>
            <div class="song-nav-mine" style="display: {{ $secondTab === 'mine' ? 'flex' : 'none' }}; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
                @if ($previousSongMine)
                    <a href="{{ route('mypage.attendances.index', $userIdParam + ['song_id' => $songKind . '-' . $previousSongMine->id, 'tab' => 'mine']) }}" rel="prev"
                       style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                        <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                        Previous
                    </a>
                @else
                    <div></div>
                @endif
                @if ($nextSongMine)
                    <a href="{{ route('mypage.attendances.index', $userIdParam + ['song_id' => $songKind . '-' . $nextSongMine->id, 'tab' => 'mine']) }}" rel="next"
                       style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                        Next
                        <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                    </a>
                @endif
            </div>
        @endif
    </div>
@endsection

@section('page-script')
@if ($targetUser->is_yuki)
<script>
    // 「投稿あり」：マイページに投稿した公演の行だけにする（ページを読み直さずに行を隠す）。
    // # は CSS の連番（table.count）は隠した行を数えないので、そのまま詰まる。全件の一覧（fixed-cols）は番号を振り直す。
    // 1行も残らない表は、表（と Upcoming Shows などの見出し）を隠してメッセージを出す。
    // 状態は URL（?posted=1）と、ほかの絞り込みへのリンクに引き継ぐ
    document.addEventListener('DOMContentLoaded', function () {
        var inputs = document.querySelectorAll('.posted-filter-input');
        if (!inputs.length) return;

        function setPostedParam(href, on) {
            var url = new URL(href, window.location.href);
            if (on) { url.searchParams.set('posted', '1'); } else { url.searchParams.delete('posted'); }
            return url.toString();
        }

        function apply(on) {
            inputs.forEach(function (input) { input.checked = on; });
            document.querySelectorAll('table, .attendance-cards').forEach(function (table) {
                var rows = table.querySelectorAll('tbody tr[data-posted], .attendance-card[data-posted]');
                if (!rows.length) return;
                var visible = [];
                rows.forEach(function (row) {
                    var hide = on && row.dataset.posted !== '1';
                    row.classList.toggle('posted-hidden', hide);
                    if (!hide) visible.push(row);
                });
                if (table.dataset.countDown !== undefined) {
                    visible.forEach(function (row, i) {
                        row.cells[0].textContent = table.dataset.countDown === '1' ? visible.length - i : i + 1;
                    });
                }
                var message = table.nextElementSibling && table.nextElementSibling.classList.contains('posted-filter-empty') ? table.nextElementSibling : null;
                if (!message) {
                    message = document.createElement('p');
                    message.className = 'posted-filter-empty';
                    message.style.cssText = 'color: #718096; text-align: center;';
                    message.textContent = '投稿した公演がありません。';
                    table.parentNode.insertBefore(message, table.nextSibling);
                }
                var empty = visible.length === 0;
                table.classList.toggle('posted-hidden', empty);
                message.style.display = empty ? '' : 'none';
                var heading = table.previousElementSibling;
                if (heading && heading.tagName === 'H3') heading.classList.toggle('posted-hidden', empty);
            });
            document.querySelectorAll('a[href*="/mypage/attendances"], option[value*="/mypage/attendances"]').forEach(function (el) {
                if (el.tagName === 'A') { el.href = setPostedParam(el.href, on); } else { el.value = setPostedParam(el.value, on); }
            });
            history.replaceState(null, '', setPostedParam(window.location.href, on));
        }

        inputs.forEach(function (input) {
            input.addEventListener('change', function () { apply(input.checked); });
        });
        apply(inputs[0].checked);
    });
</script>
@endif
<script>
    // カードのリンク以外のところを押したら、タイトルと同じ行き先へ（文字の色はリンクの真上のときだけ変わる）。
    // Cmd / Ctrl を押しながらなら新しいタブで開く。文字を選んでいるときは進まない
    document.addEventListener('click', function (event) {
        var card = event.target.closest('.attendance-card');
        if (!card || event.target.closest('a') || (window.getSelection && String(window.getSelection()).length)) return;
        var title = card.querySelector('.attendance-card-title');
        if (!title) return;
        if (event.metaKey || event.ctrlKey) { window.open(title.href, '_blank'); } else { window.location.href = title.href; }
    });
</script>
@endsection
