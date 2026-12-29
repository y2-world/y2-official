@extends('layouts.app')
@section('title', 'Yuki Official - ' . $disc->title)

@section('content')
    <div class="database-hero database-hero--detail has-hero-edit">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => $artist->name, 'url' => route('mypage.user_artists.show', $artist->id)],
                ['label' => $kind === 'albums' ? 'Albums' : 'Singles', 'url' => route($kind === 'albums' ? 'mypage.user_artists.albums' : 'mypage.user_artists.singles', $artist->id)],
                ['label' => $disc->title],
            ]])
            <p class="database-subtitle">
                <a href="{{ route('mypage.user_artists.show', $artist->id) }}">{{ $artist->name }}</a>
            </p>
            <p class="database-subtitle">
                {{-- 公式と同じ「1st Single」「2nd Album」「1st Mini Album」「EP」「Digital Exclusive Single」。
                     番号は管理画面で入れた番号、無ければ発売日の順で自動 --}}
                @php $discNumber = $number; @endphp
                @if ($kind === 'singles')
                    @if ($disc->ep)
                        EP
                    @elseif ($disc->download)
                        Digital Exclusive Single
                    @else
                        {{ trim(($discNumber ? ordinal($discNumber) : '') . ' Single') }}
                    @endif
                @elseif ($disc->best)
                    Best Album
                @elseif ($disc->special)
                    {{-- 企画盤は種類を出さない --}}
                @else
                    {{ trim(($discNumber ? ordinal($discNumber) : '') . ($disc->mini ? ' Mini Album' : ' Album')) }}
                @endif
            </p>
            <h1 class="database-title">{{ $disc->title }}</h1>
            @if ($disc->date)
                <p class="database-subtitle">Release: {{ $disc->date->format('Y.m.d') }}</p>
            @endif
        </div>
    </div>

    <div class="container database-year-content">
        @if ($tracksByDisc->isEmpty())
            <p style="text-align: center; color: #999;">収録曲が登録されていません。</p>
        @else
            {{-- 曲目は、公式のシングル・アルバムと同じカード（ディスクが2枚以上なら「Disc 2」等の見出し） --}}
            <div class="row justify-content-center">
                <div class="col-xl-9">
                    @include('database._track_cards', ['sections' => $tracksByDisc->map(fn ($tracks, $discNumber) => [
                        // シングルはディスク名を出さない
                        'label' => $kind === 'albums' && $tracksByDisc->count() > 1 ? 'Disc ' . $discNumber : null,
                        'tracks' => collect($tracks)->map(fn ($track) => isset($songs[$track['id'] ?? null])
                            ? ['title' => $track['exception'] ?? $songs[$track['id']]->title, 'url' => route('mypage.user_songs.show', $track['id'])]
                            : ['title' => $track['exception'] ?? '', 'url' => null])->all(),
                    ])->values()->all()])
                </div>
            </div>
        @endif

        {{-- 前後リンク（公式と同じ。曲目のカードと同じ幅） --}}
        @php $showRoute = $kind === 'albums' ? 'mypage.user_albums.show' : 'mypage.user_singles.show'; @endphp
        <div class="row justify-content-center">
        <div class="col-xl-9" style="display: flex; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
            @if ($previous)
                <a href="{{ route($showRoute, $previous->id) }}" rel="prev"
                    style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                    Previous
                </a>
            @else
                <div></div>
            @endif
            @if ($next)
                <a href="{{ route($showRoute, $next->id) }}" rel="next"
                    style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    Next
                    <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                </a>
            @endif
        </div>
        </div>
    </div>
@endsection
