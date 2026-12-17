@extends('layouts.app')
@section('title', 'Yuki Official - 参加記録を追加')

@section('content')
    @php
        // My Setlists の「+」から来たとき（その日の公演だけ）は、カードに共通の項目（ライブ・会場・日付）を見出しにまとめ、カードにはアーティストと違う項目だけを出す
        $matchedCards = collect($yukiCandidates['matched'] ?? [])->flatMap(fn ($candidate) => collect($candidate['patterns'])->map(fn ($choice, $index) => [
            'artist' => $candidate['artist'],
            'showTitle' => $candidate['title'],
            'rawDate' => $candidate['date'],
            'tour' => $candidate['tour']->title . (count($candidate['patterns']) > 1 ? ' ／ ' . (\App\Support\PatternTitle::oneLine($choice['pattern']) ?: 'パターン ' . ($index + 1)) : ''),
            'venue' => $candidate['venue'],
            'date' => \Illuminate\Support\Carbon::parse($candidate['date'])->format('Y.m.d'),
            'url' => route('mypage.attendances.form', ['setlistId' => 'official-' . $choice['pattern']->id, 'date' => $candidate['date'], 'venue' => $candidate['venue'], 'selected_daily_songs' => $choice['daily']]),
        ]))
            // Database にライブが無い公演：Yuki's Setlists の公演のまま投稿する（ライブ名は Yuki's Setlists の公演名）
            ->concat(collect($yukiCandidates['slOnly'] ?? [])->map(fn ($candidate) => [
                'artist' => $candidate['artist'],
                'showTitle' => $candidate['title'],
                'rawDate' => $candidate['date'],
                'tour' => $candidate['title'],
                'venue' => $candidate['venue'],
                'date' => \Illuminate\Support\Carbon::parse($candidate['date'])->format('Y.m.d'),
                'url' => route('mypage.attendances.sl_form', ['slSetlistId' => $candidate['setlist']->id, 'artistId' => $candidate['artist_id']] + (filled($candidate['label'] ?? null) ? ['label' => $candidate['label']] : [])),
            ]))
            // 新しい公演が上（Database のある公演と無い公演が混ざっても日付の順）
            ->sortByDesc('rawDate')->values();
        $commonKeys = !empty($filterDate) && ($matchedCards->count() > 1 || !empty($chooseMode)) && empty($yukiCandidates['planned']) && empty($yukiCandidates['slPlanned'])
            // 波ダッシュ（〜・～・~）の違いだけのものは同じとみなす（Database のライブ名で書き方が揃っていないことがある）
            ? array_values(array_filter(['tour', 'venue', 'date'], fn ($key) => $matchedCards->map(fn ($card) => preg_replace('/[〜～~]/u', '~', \App\Support\ArtistLink::normalize((string) $card[$key])))->unique()->count() === 1))
            : [];
        $common = $commonKeys ? collect($matchedCards->first())->only($commonKeys)->all() : [];
        // 共通の項目を見出しにまとめて、カードがアーティストごとになるときは「アーティストを選択」
        $chooseArtist = $common && $matchedCards->pluck('artist')->unique()->count() === $matchedCards->count();
        // 日を絞っていない一覧では、フェス（同じ日に2組以上のアーティスト）はフェスごとに1枚にまとめ、押すとその日のアーティストを選ぶ画面へ
        $listCards = !empty($filterDate) ? $matchedCards : $matchedCards->groupBy('rawDate')->flatMap(fn ($cards, $date) => $cards->pluck('artist')->unique()->count() > 1
            ? [['fes' => true, 'artists' => $cards->pluck('artist')->unique()->implode('・'), 'showTitle' => $cards->first()['showTitle'],
                'venue' => $cards->first()['venue'], 'date' => $cards->first()['date'], 'url' => route('mypage.attendances.create', ['date' => $date])]]
            : $cards->all())->values();
        // フェスのアーティストを選ぶ画面：もう投稿したアーティストもグレーで出す（並びは Yuki's Setlists のステージの順）
        if (!empty($chooseMode)) {
            $common = $common ?: array_filter($fesHeading ?? []);
            $listCards = $listCards->concat($registeredCards ?? [])
                ->sortBy(fn ($card) => [$stageOrder[\App\Support\ArtistLink::normalize((string) ($card['artist'] ?? ''))] ?? 9999, empty($card['registered']) ? 0 : 1])->values();
        }
    @endphp
    <div class="database-hero database-hero--detail manage-page">
        <div class="container">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => '参加記録を追加'],
            ]])
            <p class="database-subtitle" style="text-align: center; margin-bottom: 0;">参加記録を追加</p>
            {{-- Yuki 本人のアカウントは Yuki's Setlists の公演から選ぶので「セットリストを選択」 --}}
            <h1 class="database-title" style="text-align: center;">{{ (!empty($yukiCandidates['matched']) || !empty($yukiCandidates['planned']) || !empty($yukiCandidates['slOnly']) || !empty($yukiCandidates['slPlanned'])) && !$chooseArtist ? 'セットリストを選択' : 'アーティストを選択' }}</h1>
            @if ($common)
                @isset($common['tour'])<p class="database-subtitle" style="text-align: center; margin-bottom: 0;">{{ $common['tour'] }}</p>@endisset
                @if (isset($common['venue']) || isset($common['date']))
                    <p class="database-subtitle" style="text-align: center;">{{ implode('・', array_filter([$common['venue'] ?? null, $common['date'] ?? null])) }}</p>
                @endif
            @endif
        </div>
    </div>

    <div class="container database-content">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                @if ($errors->any())
                    <div class="alert alert-danger">
                        <ul style="margin-bottom: 0; padding-left: 20px;">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Yuki 本人のアカウントだけ：Yuki's Setlists の公演（まだ登録していない日）から選ぶ。選ぶと、パターン・参加日・日替わりの曲を入れた状態で
                     参加日・会場の入力画面へ（パターンが2つ以上ある公演は、パターンごとに出す） --}}
                @if (!empty($yukiCandidates['matched']) || !empty($yukiCandidates['planned']) || !empty($yukiCandidates['slOnly']) || !empty($yukiCandidates['slPlanned']) || (!empty($chooseMode) && $listCards->isNotEmpty()))
                    {{-- 一覧はツアーを選ぶ画面と同じ形（1行ずつ縦に並べる）。1行目はアーティスト、2行目はツアータイトル、3行目は会場と日付 --}}
                    @if (!empty($yukiCandidates['planned']) || !empty($yukiCandidates['slPlanned']))
                        <div data-hide-while-adding style="margin-bottom: 32px;">
                            <div class="setlist-card-section-label" style="margin-top: 0;">参加予定</div>
                            <div class="select-card-list">
                                {{-- これからの公演（Yuki's Setlists に日付・会場があるもの）は、「参加予定」の見出しを付けていちばん上に。押すと、その日付・会場の参加予定の登録へ --}}
                                {{-- Database にライブが無い公演は、Yuki's Setlists の公演のまま参加予定に（日付の近い順に混ぜる） --}}
                                @foreach (collect($yukiCandidates['planned'] ?? [])->map(fn ($candidate) => $candidate + ['url' => route('mypage.attendances.planned', ['tourId' => 'official-' . $candidate['tour']->id, 'date' => $candidate['date'], 'venue' => $candidate['venue']]), 'tourTitle' => $candidate['tour']->title])
                                    ->concat(collect($yukiCandidates['slPlanned'] ?? [])->map(fn ($candidate) => $candidate + ['url' => route('mypage.attendances.sl_form', ['slSetlistId' => $candidate['setlist']->id, 'artistId' => $candidate['artist_id']] + (filled($candidate['label'] ?? null) ? ['label' => $candidate['label']] : [])), 'tourTitle' => $candidate['title']]))
                                    ->sortBy('date')->values() as $candidate)
                                    <a href="{{ $candidate['url'] }}" class="select-card">
                                        <span class="select-card-body">
                                            <span class="select-card-meta">{{ $candidate['artist'] }}</span>
                                            <span class="select-card-title">{{ $candidate['tourTitle'] }}</span>
                                            <span class="select-card-meta">{{ $candidate['venue'] }}・{{ \Illuminate\Support\Carbon::parse($candidate['date'])->format('Y.m.d') }}</span>
                                        </span>
                                        <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                        {{-- 参加予定と、Yuki's Setlists の公演（もう行った公演）のあいだの仕切り --}}
                        <hr data-hide-while-adding style="border: 0; border-top: 1px solid #e4e7f6; margin: 0 0 32px; opacity: 1;">
                    @endif
                    <div data-hide-while-adding style="margin-bottom: 40px;">
                        <div class="select-card-list">
                            @foreach ($listCards as $card)
                                @if (!empty($card['registered']))
                                    <div class="select-card select-card--done" aria-disabled="true">
                                        <span class="select-card-body">
                                            <span class="select-card-title">{{ $card['artist'] }}</span>
                                            <span class="select-card-meta">投稿済み</span>
                                        </span>
                                    </div>
                                    @continue
                                @endif
                                <a href="{{ $card['url'] }}" class="select-card">
                                    <span class="select-card-body">
                                        @if (!empty($card['fes']))
                                            {{-- フェス：1行目は出演アーティスト、2行目はフェス名、3行目は会場と日付 --}}
                                            <span class="select-card-meta">{{ $card['artists'] }}</span>
                                            <span class="select-card-title">{{ $card['showTitle'] }}</span>
                                            <span class="select-card-meta">{{ $card['venue'] }}・{{ $card['date'] }}</span>
                                        @elseif ($common)
                                            {{-- 共通の項目は見出しにあるので、アーティストを大きく、違う項目だけ下に --}}
                                            <span class="select-card-title">{{ $card['artist'] }}</span>
                                            @unless (isset($common['tour']))<span class="select-card-meta">{{ $card['tour'] }}</span>@endunless
                                            @php $place = implode('・', array_filter([isset($common['venue']) ? null : $card['venue'], isset($common['date']) ? null : $card['date']])); @endphp
                                            @if ($place !== '')<span class="select-card-meta">{{ $place }}</span>@endif
                                        @else
                                            <span class="select-card-meta">{{ $card['artist'] }}</span>
                                            <span class="select-card-title">{{ $card['tour'] }}</span>
                                            <span class="select-card-meta">{{ $card['venue'] }}・{{ $card['date'] }}</span>
                                        @endif
                                    </span>
                                    <i class="fa-solid fa-chevron-right select-card-arrow"></i>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @else
                {{-- アーティストから選ぶ一覧（Yuki 本人のアカウントは Yuki's Setlists の公演から選ぶので出さない） --}}
                @if ($officialArtists->isEmpty() && $myArtists->isEmpty())
                    <p data-hide-while-adding @if ($errors->any()) hidden @endif>選択できるアーティストがまだありません。</p>
                @endif

                {{-- 公式のアーティストと自分で追加したアーティストを分けずに、1つの一覧に名前順で並べる --}}
                @php
                    $allArtists = \App\Support\JapaneseNameSorter::sortBy(
                        $officialArtists->map(fn ($artist) => (object) ['name' => $artist->name, 'ref' => 'official-' . $artist->id])
                            ->concat($myArtists->map(fn ($artist) => (object) ['name' => $artist->name, 'ref' => 'user-' . $artist->id]))
                            ->values(),
                        'name'
                    );
                @endphp
                @if (count($allArtists))
                    <div class="pick-card-grid" data-hide-while-adding @if ($errors->any()) hidden @endif>
                        @foreach ($allArtists as $artist)
                            <a href="{{ route('mypage.attendances.tours', $artist->ref) }}" class="pick-card">
                                <div class="pick-card-header">
                                    <span class="select-card-icon"><i class="fa-solid fa-music"></i></span>
                                    <span class="select-card-body">
                                        <span class="select-card-title">{{ $artist->name }}</span>
                                    </span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
                @endif
                @include('mypage.attendances._back')
            </div>
        </div>
    </div>
@endsection
