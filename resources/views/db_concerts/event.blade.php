@extends('layouts.app')
@section('title', 'Yuki Official - ' . $concert->title)
@section('og_title', $concert->title . ' - Yuki Official')
@section('content')
    {{-- イベント全体のページ：出演者を日付・会場ごとに、出演順で。出演者を押すとそのアーティストのライブのページへ --}}
    <div class="database-hero database-hero--nav">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'Database', 'url' => '/database'],
                ['label' => $concert->title],
            ]])
            {{-- 編集ボタン：管理画面のイベントの編集へ（ライブのページと同じく、Yuki でログインしているときだけ） --}}
            @if (\App\Support\YukiSetlistRows::viewerIsYuki() || (auth('web')->check() && !auth('web')->user()->external_user_id))
                <a href="{{ route('filament.admin.resources.db-concerts.edit', ['record' => $concert->id]) }}" class="database-edit-button" target="_blank" rel="noopener" aria-label="管理画面で編集" title="管理画面で編集">
                    <i class="fa-solid fa-pen"></i>
                </a>
            @endif
            {{-- 年号だけ違うライブがあれば、タイトルからシリーズのページへ（LiveSeries。ライブのページのタイトルのリンクと同じ形） --}}
            @php [$titleHead, $titleTail] = splitTitleTail($concert->title ?? ''); @endphp
            <h1 class="database-title">@if (\App\Support\LiveSeries::dbRows($concert)->isNotEmpty())<a href="{{ route('database.series', $concert->id) }}" class="header-link">{{ $titleHead }}@if (preg_match('/^[「『]/u', $titleTail))<wbr>@endif<span style="white-space: nowrap;">{{ $titleTail }}&nbsp;<i class="fa-solid fa-chevron-right header-link-arrow" aria-hidden="true"></i></span></a>@else{{ $concert->title }}@endif</h1>
            <p class="database-subtitle" style="margin: 4px 0 0;">
                @if ($firstDate)
                    {{ date('Y.m.d', strtotime($firstDate)) }}@if ($lastDate && $lastDate !== $firstDate) - {{ date('Y.m.d', strtotime($lastDate)) }}@endif
                @endif
                @if ($singleVenue)
                    <br>{{ $singleVenue }}
                @endif
            </p>
        </div>
    </div>

    {{-- 日付・会場ごとの見出しの下に、出演者1組ずつのカード（参加記録のパターン選択と同じ形）。出演順。
         カードを押すとその日のセトリを開く（ライブのページと同じ部品）。開いた中にそのアーティストのライブのページへのボタン --}}
    <div class="container database-content">
        <div class="row justify-content-center">
            {{-- 幅はライブ・曲のページと同じ（PC は最大 770px で中央。live-detail-column） --}}
            <div class="col-lg-8 live-detail-column">
                {{-- 日付の見出しの下に、会場ごとの小見出し。日付が1つなら日付の見出しは出さない。会場が1つなら会場の小見出しは出さない --}}
                @php $singleDate = collect($groups)->pluck('date')->unique()->count() === 1; $prevDate = null; @endphp
                @foreach ($groups as $group)
                    @php $newDate = $group['date'] !== $prevDate; $prevDate = $group['date']; @endphp
                    @if (!$singleDate && $newDate)
                    <h4 class="setlist-pick-group-title" style="text-align: center; font-size: 1rem; margin: {{ $loop->first ? '0 0 10px' : '32px 0 10px' }};">
                        {{-- 年はページの上の期間にあるので、月.日だけ（パターンのタイトルと同じ 8.16） --}}
                        {{ date('n.j', strtotime($group['date'])) }}
                    </h4>
                    @endif
                    @if (!$singleVenue && filled($group['venue']))
                    <div class="event-venue-title" style="margin: {{ $newDate ? '0 0 8px' : '18px 0 8px' }};">{{ $group['venue'] }}</div>
                    @endif
                    @foreach ($group['concerts'] as $row)
                        @php
                            // 行はアーティストか、タブのパターン（絢香×コブクロ など。押すとライブのページのそのタブ）
                            $rowSetlists = $setlistsFor($row);
                            $rowUrl = route('live.show', $row['id']) . ($row['setlistId'] ? '?part=part' . strtr((string) $row['setlistId'], '0123456789', 'abcdefghij') : '');
                            $songCount = $rowSetlists->sum(fn ($model) => countActualSongs($model->setlist ?? []) + countActualSongs($model->encore ?? []));
                        @endphp
                        <div class="pick-card">
                            {{-- 出演者名はライブのページへのリンク。ほかの所を押すとセトリを開閉（リンクをボタンの中に入れられないので div） --}}
                            <div role="button" tabindex="0" class="pick-card-header setlist-pick-expand" aria-expanded="false" onclick="toggleEventSetlist(this)" onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggleEventSetlist(this); }" style="width: 100%; cursor: pointer; text-align: left;">
                                <span class="select-card-icon"><i class="fa-solid fa-music"></i></span>
                                <span class="select-card-body">
                                    <a class="select-card-title event-artist-link" href="{{ $rowUrl }}" onclick="event.stopPropagation()">{{ $row['name'] }}&nbsp;<i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
                                    <span class="select-card-meta">{{ $songCount }}曲</span>
                                </span>
                                <i class="fa-solid fa-chevron-down"></i>
                            </div>
                            <div class="setlist-pick-body" hidden>
                                @if ($rowSetlists->isNotEmpty())
                                    @include('db_concerts._setlist_rows', ['tourSetlists' => $rowSetlists, 'songs' => $songs, 'noGroupTitles' => true])
                                @endif
                            </div>
                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>
    </div>

    <style>
        /* リンクは名前と「>」の幅だけ（select-card-title は横幅いっぱいなので、カードのほかの所を押しても飛ばないように） */
        .event-venue-title { text-align: center; font-size: .85rem; color: #888; }
        .event-artist-link { display: inline-block; color: inherit; text-decoration: none; }
        /* ホバーはカードのアーティスト・会場のリンク（live-list-card-artist）と同じ色。下線なし */
        .event-artist-link:hover, .event-artist-link:hover i { text-decoration: none; color: #667eea; }
        .event-artist-link i { font-size: .75em; color: #999; }
    </style>

    <script>
    function toggleEventSetlist(button) {
        const body = button.closest('.pick-card').querySelector('.setlist-pick-body');
        const isExpanded = button.getAttribute('aria-expanded') === 'true';
        button.setAttribute('aria-expanded', isExpanded ? 'false' : 'true');
        body.hidden = isExpanded;
    }
    </script>
@endsection
