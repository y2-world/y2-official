@extends('layouts.app')
@php
    // user_id指定時は他ユーザーの一覧を見ている。全リンクにuser_idを引き継がないと
    // 「アーティストで絞り込んだ瞬間、閲覧者自身のデータに切り替わる」バグになる。
    $isSelf = $targetUser->id === \Illuminate\Support\Facades\Auth::guard('external')->id();
    $userIdParam = $isSelf ? [] : ['user_id' => $targetUser->id];
    // Yuki の一覧の「投稿あり」の絞り込み（?posted=1。絞り込みはページの JS で行を隠す）。アーティスト・年・会場などへ移っても続くよう、リンクに引き継ぐ
    // Posted（Yuki が投稿した公演だけ）は、Yuki 本人が自分の一覧を見ているときだけ
    $postedOnly = $targetUser->is_yuki && $isSelf && request()->boolean('posted');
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
        // 曲で絞り込んでいるとき（曲の詳細）は、移った先でその曲の位置へ移る（App\Support\FromSong）
        if ($song) {
            $attendanceUrlBase = $attendanceUrl;
            $attendanceUrl = fn ($attendance) => \App\Support\FromSong::url($attendanceUrlBase($attendance), $songKind, (int) $song->id);
        }
        // Yuki の一覧（Yuki's Setlists の公演の行）では、ライブの一覧のカードに投稿の印（表には出さない）
        $showPostedCol = $targetUser->is_yuki;
        // 行・カードの data-posted（Posted で隠す行を JS が見分ける）
        $postedAttr = fn ($attendance) => $showPostedCol ? ' data-posted="' . (($attendance->posted ?? false) ? '1' : '0') . '"' : '';
        // 投稿していない公演は、本人が見ているときだけ「+」（その日の公演から参加記録を追加する画面へ）。Database にライブが無い公演は Yuki's Setlists の公演のまま投稿する
        // 投稿した公演は、カードを押すと投稿のページが開くので印は出さない（フェスは1組でも投稿していれば投稿済み。残りの出演者は参加記録のページの「+」から）
        $postedInner = function ($attendance) use ($isSelf, $yukiAddableDates) {
            $date = $attendance->attended_date?->format('Y-m-d');
            if ($attendance->posted ?? false) {
                return '';
            }

            return $isSelf && $date && isset($yukiAddableDates[$date])
                ? '<a href="' . e(route('mypage.attendances.create', ['date' => $date])) . '" class="posted-add" title="投稿を追加" aria-label="投稿を追加"><i class="fa-solid fa-plus"></i></a>'
                : '';
        };
    @endphp
    <div class="database-hero database-hero--nav">
        {{-- カードの一覧（曲で絞り込んでいないとき）は、PC の見出しも Yuki's Setlists の一覧と同じくカードの列の幅にそろえる --}}
        <div class="container{{ $song ? '' : ' live-list-page' }}" style="position: relative;">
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
                            {{-- 件数も出す（Yuki's Setlists の会場のページと同じ） --}}
                            <p class="database-subtitle" style="margin: 4px 0 0;">{{ $viewerLabel }}・全{{ $attendances->count() }}件</p>
                        @else
                            {{-- 絞り込みなし：本家の Setlists と同じ作りの「My Setlists」。本人には参加記録の追加ボタンを出す --}}
                            <h1 class="database-title" style="white-space: nowrap;">{{ $isSelf ? 'My Setlists' : ($targetUser->name ?: 'ゲスト') . "'s Setlists" }}</h1>
                            <p class="database-subtitle" style="margin: 4px 0 0;">すべてのセットリスト</p>
                        @endif
                    </div>
                    <div class="header-selects" style="display: flex; align-items: center; gap: 10px; flex-wrap: nowrap; overflow-x: auto; max-width: 100%;">
                        {{-- 虫眼鏡アイコン（SP表示のみ） --}}
                        <button type="button" id="spSearchButtonMyAttendances" class="sp" onclick="var form = document.getElementById('spSearchFormMyAttendances'); var icon = this.querySelector('i'); if (form.style.display === 'none' || form.style.display === '') { form.style.display='block'; icon.className='fa-solid fa-xmark'; } else { form.style.display='none'; icon.className='fa-solid fa-magnifying-glass'; }" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
                        </button>
                        {{-- 参加記録の追加（本人の、絞り込みなしの My Setlists だけ）。Yuki's Setlists の Stats のアイコンと同じ位置・形 --}}
                        @if ($isSelf && !$filterArtist && !$year && !$venue)
                            <a class="year-select year-select-link year-select-icon" href="{{ route('mypage.attendances.create') }}" title="参加記録を追加" aria-label="参加記録を追加"><i class="fa-solid fa-plus"></i></a>
                        @endif
                        {{-- Stats・スタンプ帳・地図（Yuki's Setlists の一覧と同じアイコン）。アーティストで絞り込んだときはそのアーティストの統計・スタンプ帳で、地図は出さない。
                             ほかの人の一覧はその人のもの --}}
                        @php
                            $statsBase = $isSelf ? route('mypage.stats') : route('mypage.users.stats', ['user' => $targetUser->id]);
                            $withQuery = fn ($url, $query) => $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
                            $userQuery = $isSelf ? [] : ['user' => $targetUser->id];
                        @endphp
                        @if ($artistId)
                            @include('sl_setlists._stats_icons', [
                                'statsUrl' => route('mypage.stats.artist', ['artistId' => $artistId] + $userQuery),
                                'stampsUrl' => route('mypage.stats.stamps', ['artistId' => $artistId] + $userQuery),
                                'showMap' => false,
                            ])
                        @else
                            @include('sl_setlists._stats_icons', [
                                'statsUrl' => $statsBase,
                                'stampsUrl' => $withQuery($statsBase, ['stats_tab' => 'stamps', 'only' => 'stamps']),
                                'mapUrl' => $isSelf ? $withQuery($statsBase, ['stats_tab' => 'map', 'only' => 'map']) : route('mypage.users.stats.map', ['user' => $targetUser->id]),
                            ])
                        @endif
                        {{-- カード ⇔ 一覧（細いカード）の切り替え。Yuki's Setlists の一覧と同じボタンで、選んだ表示も共通 --}}
                        @include('sl_setlists._view_toggle', ['order' => null, 'defaultOrder' => null])
                        {{-- ツアーごとにまとめる切り替え（アーティストで絞り込んだ一覧で、同じツアーに2公演以上あるときだけ。Posted の絞り込みのときは出さない）。
                             まとめる一覧（$tourItems）もここで作る（Yuki's Setlists のアーティストのページと同じく古い順で、番号はツアーごと。同じツアー（Database・マイページのツアー、
                             Yuki's Setlists の公演はつながっている Database のツアー）をまとめる。ツアーの無いフェスは同じタイトルで、それ以外は1公演ずつ） --}}
                        @php $tourItems = []; @endphp
                        @if ($artistId && !$postedOnly && !$song)
                        @php
                            $tourKeyOf = function ($attendance) {
                                // Yuki の一覧の行（Yuki's Setlists の公演から作った行。YukiSetlistRows）
                                if (is_string($attendance->id) && str_starts_with($attendance->id, 'sl-')) {
                                    return $attendance->sl_db_concert_id ? 'official-' . $attendance->sl_db_concert_id : ($attendance->sl_fes_title ? 'fes-' . $attendance->sl_fes_title : 'one-' . $attendance->id);
                                }
                                if ($attendance->is_sl_post) {
                                    $slSetlist = $attendance->slSetlist;
                                    return $slSetlist?->db_concert_id ? 'official-' . $slSetlist->db_concert_id : ($slSetlist?->fes ? 'fes-' . $slSetlist->title : 'one-' . $attendance->id);
                                }
                                $tour = $attendance->attendedTour;
                                return $tour?->id ? ($tour instanceof \App\Models\DbConcert ? 'official-' : 'user-') . $tour->id : 'one-' . $attendance->id;
                            };
                            $tourGroupsOfAttendances = $attendances->sortBy(fn ($a) => [$a->attended_date?->toDateString(), $a->id])->groupBy($tourKeyOf)->values();
                            $tourItems = $tourGroupsOfAttendances->map(function ($rows, $groupIndex) use ($attendanceUrl, $postedAttr, $showPostedCol, $postedInner, $venue, $userIdParam) {
                                $first = $rows->first();
                                $tour = $first->attendedTour;
                                return [
                                    'number' => $groupIndex + 1,
                                    'ids' => $rows->pluck('id')->all(),
                                    'title' => ($first->sl_tour_title ?? null) ?: ($tour->title ?? '-'),
                                    'card' => $rows->count() === 1 ? [
                                        'date' => $first->attended_date?->toDateString(),
                                        'title' => $tour->title ?? '-', 'url' => $attendanceUrl($first),
                                        'venue' => !$venue ? $first->venue : null,
                                        'venueUrl' => $first->venue ? route('mypage.attendances.index', $userIdParam + ['venue' => $first->venue]) : null,
                                        'cardAttrs' => $postedAttr($first),
                                        'cardExtra' => $showPostedCol ? $postedInner($first) : '',
                                        'coverUrl' => $first->cover_image_url ?? null,
                                    ] : null,
                                    'shows' => $rows->map(fn ($attendance) => [
                                        'date' => $attendance->attended_date?->toDateString(), 'venue' => $attendance->venue,
                                        'url' => $attendanceUrl($attendance),
                                        'extra' => $showPostedCol ? $postedInner($attendance) : '',
                                    ])->all(),
                                ];
                            })->all();
                        @endphp
                        @endif
                        @php $canGroupTours = collect($tourItems)->contains(fn ($item) => count($item['ids']) > 1); @endphp
                        @if ($canGroupTours)
                            @include('sl_setlists._group_toggle')
                        @endif
                        {{-- ライブの種別（Yuki's Setlists と同じ）：Live（ツアー・単発ライブ）/ Fes（フェス・イベント） --}}
                        <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value;">
                            <option value="" disabled>Live Type</option>
                            {{-- All / Live / Fes を選ぶと Posted は外す --}}
                            @php $userIdParamNoPosted = array_diff_key($userIdParam, ['posted' => true]); @endphp
                            @foreach (['' => 'All', '1' => 'Live', '2' => 'Fes'] as $typeValue => $typeLabel)
                                <option value="{{ route('mypage.attendances.index', $userIdParamNoPosted + array_filter(['artist_id' => $artistId, 'year' => $year, 'type' => $typeValue])) }}" {{ !$postedOnly && (string) $liveType === (string) $typeValue ? 'selected' : '' }}>{{ $typeLabel }}</option>
                            @endforeach
                            {{-- Posted（Yuki 本人が自分の一覧を見ているときだけ）：マイページに投稿した公演だけ --}}
                            @if ($targetUser->is_yuki && $isSelf)
                                <option value="{{ route('mypage.attendances.index', $userIdParamNoPosted + array_filter(['artist_id' => $artistId, 'year' => $year, 'posted' => 1])) }}" {{ $postedOnly ? 'selected' : '' }}>Posted</option>
                            @endif
                        </select>
                        <select class="year-select" name="select" onchange="if (this.value) window.location.href=this.value; else window.location.href='{{ route('mypage.attendances.index', $userIdParam + array_filter(['year' => $year, 'type' => $liveType])) }}';">
                            <option value="" {{ $artistId ? '' : 'selected' }}>All Artists</option>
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
                            <option value="" {{ $year ? '' : 'selected' }}>All Years</option>
                            @foreach ($years as $y)
                                <option value="{{ route('mypage.attendances.index', $userIdParam + array_filter(['artist_id' => $artistId, 'year' => $y, 'type' => $liveType])) }}" {{ (string)$year === (string)$y ? 'selected' : '' }}>{{ $y }}</option>
                            @endforeach
                        </select>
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

    {{-- カードの一覧（曲で絞り込んでいないとき）は、Yuki's Setlists の一覧と同じく PC で幅を狭めて脇をあける --}}
    <div class="container database-year-content{{ $song ? '' : ' live-list-page' }}">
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
            {{-- タブはほかの曲のページと共通（songs._tabs）。見出しはユーザー名（名前が無ければ My）。Analyze の #・Previous/Next は Live Performances と同じ --}}
            @include('songs._tabs', ['openTab' => $secondTab, 'songTabs' => array_values(array_filter([
                ['key' => 'performances', 'target' => 'live-performances-panel', 'label' => 'Live Performances', 'query' => 'performances', 'number' => 'song-number-performances', 'nav' => 'song-nav-performances', 'keepTab' => true],
                ['key' => 'mine', 'target' => 'second-tab-panel', 'label' => (filled($targetUser->name) ? $targetUser->name . "'s" : 'My') . ' Live Attendances', 'query' => 'mine', 'number' => 'song-number-mine', 'nav' => 'song-nav-mine'],
                $songStats ? ['key' => 'analyze', 'target' => 'song-analyze-panel', 'label' => 'Analyze', 'query' => 'analyze', 'number' => 'song-number-performances', 'nav' => 'song-nav-performances', 'keepTab' => true, 'filters' => false] : null,
            ]))])
{{-- 表記の絞り込みは一覧のタブだけで使う（Analyze では隠す）ので、タブの下に置く --}}
            <div class="song-list-filters" @if ($secondTab === 'analyze') style="display: none;" @endif>
            @include('songs._title_filter', ['songTitle' => $song->title])
            </div>

            <div id="live-performances-panel" style="{{ $secondTab === 'performances' ? 'display: block;' : 'display: none;' }}">
                @include('songs._performance_tours', ['tourUrl' => fn ($tour) => \App\Support\FromSong::url($songKind === 'official' ? route('live.show', $tour->id) : route('mypage.user_concerts.show', $tour->id), $songKind, (int) $song->id)])
            </div>

            @if ($songStats)
            <div id="song-analyze-panel" style="display: {{ $secondTab === 'analyze' ? 'block' : 'none' }};">
                @include('db_songs._analyze', ['songStats' => $songStats, 'songListens' => $songListens, 'listensLabel' => $listensLabel]
                    + ($songKind === 'official' ? [] : ['analyzeTourUrl' => fn ($id) => route('mypage.user_concerts.show', $id)])
                    + ['analyzeFromSong' => ['kind' => $songKind, 'id' => $song->id]])
            </div>
            @endif

            <div id="second-tab-panel" style="{{ $secondTab === 'mine' ? 'display: block;' : 'display: none;' }}">
                @if ($attendances->isEmpty())
                    <p style="color: #718096; text-align: center; margin: 0; padding: 0 0 25px;">参加記録がありません。</p>
                @else
                    <table class="table table-striped count">
                        <thead>
                            <tr>
                                <th class="mobile">#</th>
                                <th class="mobile">開催日</th>
                                <th class="mobile">タイトル</th>
                                <th class="pc venue-col">会場</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($attendances as $attendance)
                                <tr data-titles="{{ json_encode($attendanceTitles[$attendance->id] ?? [], JSON_UNESCAPED_UNICODE) }}"{!! $postedAttr($attendance) !!}>
                                    <td></td>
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
            {{-- 一覧のカード（Yuki's Setlists の一覧と同じ sl_setlists._card）。全件はこれからのライブと今までのライブ（新しい順）に分ける。
                 アーティスト・年・会場で絞り込んだ一覧は古い順。# は全件の Past Shows は大きい数から、アーティスト・会場の一覧は上から数える。
                 アーティストはフェスと、アーティストで絞り込んだ一覧では出さない。会場は会場で絞り込んだ一覧では出さない --}}
            @php
                $today = now()->toDateString();
                $isUpcoming = fn ($a) => $a->attended_date && $a->attended_date->toDateString() > $today;
                $cardGroups = ($artistId || $year || $venue)
                    ? [$artistId
                        // アーティストの一覧は古い順（Yuki's Setlists のアーティストのページ・ツアーごとのまとめ表示と同じ）
                        ? ['label' => null, 'rows' => $attendances->values(), 'countDown' => false]
                        // 会場・年も古い順で、# は上から（Yuki's Setlists の会場のページと同じ）
                        : ['label' => null, 'rows' => $attendances->values(), 'countDown' => false]]
                    : array_values(array_filter([
                        $attendances->filter($isUpcoming)->isNotEmpty() ? ['label' => 'Upcoming Shows', 'rows' => $attendances->filter($isUpcoming)->values(), 'countDown' => false] : null,
                        ['label' => 'Past Shows', 'rows' => $attendances->reject($isUpcoming)->reverse()->values(), 'countDown' => true],
                    ]));
            @endphp
            {{-- ツアーごとにまとめる表示（まとめるの切り替えがあるときだけ。一覧の表示でまとめるを選んだときだけ CSS で出す。$tourItems は上の見出しで作る） --}}
            @if ($canGroupTours)
                @include('sl_setlists._tour_groups', ['tourItems' => $tourItems])
            @endif
            @foreach ($cardGroups as $group)
                {{-- Upcoming Shows / Past Shows は見出しを押すと折りたたむ（Yuki's Setlists の一覧と同じ） --}}
                @php $isAccordion = (bool) $group['label']; @endphp
                @if ($isAccordion)
                    <details class="live-list-accordion" open>
                    <summary><h3 style="margin-top: {{ $loop->first ? '0' : '30px' }}; margin-bottom: 15px;">{{ $group['label'] }} <i class="fa-solid fa-chevron-down live-list-accordion-icon"></i></h3></summary>
                @elseif ($group['label'])
                    <h3 style="margin-top: {{ $loop->first ? '0' : '30px' }}; margin-bottom: 15px;">{{ $group['label'] }}</h3>
                @endif
                <div class="live-list-cards live-list-venue-pc{{ $canGroupTours ? ' live-list-by-show' : '' }}" data-count-down="{{ $group['countDown'] ? '1' : '0' }}">
                    @foreach ($group['rows'] as $attendance)
                        @php
                            $tour = $attendance->attendedTour;
                            $isFes = in_array((int) ($tour?->type ?? 0), [2], true);
                            $artistRef = $tour?->artist ? ($attendance->is_official ? 'official' : 'user') . '-' . $tour->artist->id : null;
                        @endphp
                        @include('sl_setlists._card', [
                            'date' => $attendance->attended_date?->toDateString(),
                            'number' => $group['countDown'] ? $group['rows']->count() - $loop->index : $loop->iteration,
                            // カードは投稿のページへ。Yuki の一覧で投稿していない公演は Yuki's Setlists のセットリストのページへ
                            'title' => $tour->title ?? '-', 'url' => $attendanceUrl($attendance),
                            'artistName' => $tour?->artist && !$isFes && !$artistId ? $tour->artist->name : null,
                            'artistUrl' => $artistRef ? route('mypage.attendances.index', $userIdParam + ['artist_id' => $artistRef]) : null,
                            'venue' => !$venue ? $attendance->venue : null,
                            'venueUrl' => $attendance->venue ? route('mypage.attendances.index', $userIdParam + ['venue' => $attendance->venue]) : null,
                            'cardAttrs' => ' data-setlist-ids="' . $attendance->id . '"' . $postedAttr($attendance),
                            'cardExtra' => $showPostedCol ? $postedInner($attendance) : '',
                            'coverUrl' => $attendance->cover_image_url ?? null,
                        ])
                    @endforeach
                </div>
                @if ($isAccordion)
                    </details>
                @endif
            @endforeach
        @elseif (!$attendances->isEmpty())
            @if ($artistId || $song)
                {{-- アーティスト単位（または曲単位）の絞り込み：artists.show と同じ4列構成 --}}
                <table class="table table-striped count">
                    <thead>
                        <tr>
                            <th class="mobile">#</th>
                            <th class="mobile">開催日</th>
                            <th class="mobile">タイトル</th>
                            <th class="pc venue-col">会場</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attendances as $attendance)
                            <tr{!! $postedAttr($attendance) !!}>
                                <td></td>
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
                                $isFes = in_array((int) ($tour?->type ?? 0), [2], true);
                                $artistRef = $tour?->artist ? ($isOfficial ? 'official' : 'user') . '-' . $tour->artist->id : null;
                            @endphp
                            <tr{!! $postedAttr($attendance) !!}>
                                <td></td>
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
                                    $isFes = in_array((int) ($tour?->type ?? 0), [2], true);
                                    $artistRef = $tour?->artist ? ($isOfficial ? 'official' : 'user') . '-' . $tour->artist->id : null;
                                    $showUrl = $attendanceUrl($attendance);
                                @endphp
                                <tr{!! $postedAttr($attendance) !!}>
                                    <td>{{ $group['countDown'] ? $group['rows']->count() - $index : $index + 1 }}</td>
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
            {{-- Previous / Next は、曲の表と同じ幅の列に置く（Database の曲のページと同じ。画面の端まで広げない） --}}
            <div class="row justify-content-center">
            <div class="col-xl-9">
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
            </div>
            </div>
        @endif
    </div>
@endsection

@section('page-script')
@if ($postedOnly)
<script>
    // Posted（Live Type のプルダウン。?posted=1）：マイページに投稿した公演の行・カードだけにする。
    // # は CSS の連番（table.count）は隠した行を数えないので、そのまま詰まる。新しい順・全件の一覧（data-count-down）は番号を振り直す。
    // 1行も残らない表は、表（と Upcoming Shows などの見出し）を隠してメッセージを出す。
    // ほかの絞り込みへのリンクには、サーバーで ?posted=1 を付けてある（$userIdParam）
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('table, .live-list-cards').forEach(function (table) {
            var rows = table.querySelectorAll('tbody tr[data-posted], .live-list-card[data-posted]');
            if (!rows.length) return;
            var visible = [];
            rows.forEach(function (row) {
                var hide = row.dataset.posted !== '1';
                row.classList.toggle('posted-hidden', hide);
                if (!hide) visible.push(row);
            });
            if (table.dataset.countDown !== undefined) {
                visible.forEach(function (row, i) {
                    var n = table.dataset.countDown === '1' ? visible.length - i : i + 1;
                    var no = row.querySelector('.live-list-card-no');
                    if (no) { no.innerHTML = '<span class="live-list-card-hash">#</span>' + n; } else { row.cells[0].textContent = n; }
                });
            }
            if (visible.length === 0) {
                var message = document.createElement('p');
                message.style.cssText = 'color: #718096; text-align: center;';
                message.textContent = '投稿した公演がありません。';
                table.parentNode.insertBefore(message, table.nextSibling);
                table.classList.add('posted-hidden');
                var heading = table.previousElementSibling;
                if (heading && heading.tagName === 'H3') heading.classList.add('posted-hidden');
                // 折りたためる見出し（Upcoming Shows / Past Shows）は、見出しごと隠す
                var accordion = table.closest('.live-list-accordion');
                if (accordion) accordion.classList.add('posted-hidden');
            }
        });
    });
</script>
@endif
{{-- Analyze の Stamp：Database の曲のページと同じく、画面に入ったら押し、タップで押し直す --}}
@if (!empty($songStamp) || !empty($songStampLists))
@include('stats._stamp_book_script')
@endif
@endsection
