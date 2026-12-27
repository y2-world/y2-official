@extends('layouts.app')

@section('og_title', 'Yuki Official')
@section('og_description', 'Yuki Yoshida Official Website - News, Tours, Discography, and Setlists')
@section('og_type', 'website')

@section('content')
    <?php
    $today = strtotime(date('Y-m-d'));
    ?>
    <div class="cover">
        <div class="element js-fadein">
            {{-- 画面の幅に合った大きさの画像を読む（元の 2048px は 943KB あり、表示が終わるまでの時間がのびていた。2026-12-27） --}}
            <img src="{{ asset('images/top_image.jpg') }}"
                srcset="{{ asset('images/top_image_960.jpg') }} 960w, {{ asset('images/top_image_1440.jpg') }} 1440w, {{ asset('images/top_image.jpg') }} 2048w"
                sizes="100vw" fetchpriority="high" alt="">
            <p><span>Yuki Yoshida</span> <span>Official Website</span></p>
        </div>
    </div>

    <div class="index-wrapper" id="news" style="padding-top:100px">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-xl-9">
                    <div class="element js-fadein">
                        <h2 class="news-title">News</h2>

                        <div id="news-container">
                            @foreach ($news as $new)
                                @if ($new->visible == 1)
                                    <div class="news-item">
                                        <a href="{{ route('news.show', $new->id) }}" class="news-link" data-id="{{ $new->id }}">
                                            <div class="news-item__title">
                                                <div class="date">{{ $new->published_at ? $new->published_at->format('Y.m.d') : date('Y.m.d', strtotime($new->date)) }}</div>
                                                {{ $new->title }}
                                            </div>
                                        </a>
                                    </div>
                                @endif
                            @endforeach
                        </div>

                        <div class="more">
                            <a href="javascript:void(0);" id="view-all-news-btn">View All</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="overlay" class="overlay"></div>
    <div id="news-popup" class="popup">
        <div class="popup-content">
            <span class="close-btn">&times;</span>
            {{-- 中身は /news/{id} の JSON の html（URL直打ちのページと同じ本文）を入れる --}}
            <div class="container">
                <div class="row justify-content-center">
                    <div class="col-xl-8" id="popup-body"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="index-wrapper" id="music" style="padding-top:100px">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-xl-9">
                    <div class="element js-fadein">
                        <h2 class="music-header">Music</h2>
                        <div class="music-wrapper">
                            {{-- ジャケットは Cloudinary で表示の大きさ（250px の2倍）に縮め、形式・画質は自動（元の画像は1枚数百KB〜1MB） --}}
                            <div class="album-wrapper album-wrapper-scroll" id="music-container">
                                <div class="album-wrapper-inner">
                                    @foreach ($discos as $disc)
                                        <div class="album-container">
                                            <a href="{{ route('music.show', $disc->id) }}">
                                                @if (!empty($disc->image))
                                                    <img src="https://res.cloudinary.com/hqrgbxuiv/image/upload/w_500,c_limit,f_auto,q_auto/{{ $disc->image }}"
                                                        class="album-image">
                                                @else
                                                    <div class="album-image album-image--placeholder">NOW PRINTING</div>
                                                @endif
                                            </a>
                                            <div class="music-item__gray">
                                                <a style="color: black;" href="{{ route('music.show', $disc->id) }}">{{ $disc->title }}</a>
                                                <p>
                                                    @if ($disc->subtitle){{ $disc->subtitle }}<br>@endif{{ date('Y.m.d', strtotime($disc->date)) }}
                                                </p>
                                            </div>
                                        </div>
                                    @endforeach
                                    @foreach ($discos as $disc)
                                        <div class="album-container">
                                            <a href="{{ route('music.show', $disc->id) }}">
                                                @if (!empty($disc->image))
                                                    <img src="https://res.cloudinary.com/hqrgbxuiv/image/upload/w_500,c_limit,f_auto,q_auto/{{ $disc->image }}"
                                                        class="album-image" loading="lazy">
                                                @else
                                                    <div class="album-image album-image--placeholder">NOW PRINTING</div>
                                                @endif
                                            </a>
                                            <div class="music-item__gray">
                                                <a style="color: black;" href="{{ route('music.show', $disc->id) }}">{{ $disc->title }}</a>
                                                <p>
                                                    @if ($disc->subtitle){{ $disc->subtitle }}<br>@endif{{ date('Y.m.d', strtotime($disc->date)) }}
                                                </p>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="more">
                            <a href="javascript:void(0);" id="view-all-music-btn">View All</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="index-wrapper" id="profile" style="padding-top:100px">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-xl-9">
                    <div class="element js-fadein">
                        <h2>Profile</h2>
                        <div class="row">
                            @if ($profiles)
                                @foreach ($profiles as $profile)
                                    <div class="col-lg-6 my-auto">
                                        <div class="prof_img">
                                            <img src="https://res.cloudinary.com/hqrgbxuiv/image/upload/w_1000,c_limit,f_auto,q_auto/{{ $profile->image }}"
                                                class="image" width="80%" loading="lazy">
                                        </div>
                                    </div>
                                    <div class="col-lg-5 my-auto">
                                        <br>
                                        <h2>{{ $profile->name }}</h2>
                                        <p class="profile-info">{{ $profile->info }}</p>
                                        <hr>
                                        <p class="profile-text">{!! nl2br(e($profile->text)) !!}</p>
                                        <hr>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            <br>
        </div>
    </div>

    <div class="index-wrapper" id="radio" style="padding-top:100px">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-xl-9">
                    <div class="element js-fadein">
                        <h2>Radio</h2>
                        <div class="radio-wrapper">
                            <iframe style="border-radius:12px"
                                src="https://open.spotify.com/embed/show/5uQQnvpk9DSuY4rBwptQkZ?utm_source=generator&theme=0"
                                width="100%" height="352" frameBorder="0" allowfullscreen=""
                                allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture"
                                loading="lazy"></iframe>
                        </div>
                    </div>
                </div>
                <br>
            </div>
        </div>
    </div>

    <div class="footer-wrapper">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-xl-9">
                    <div class="footer">
                        <div class="footer-title">
                            Yuki Yoshida Official Website
                        </div>
                        <a href="{{ url('/#news') }}">News</a>・
                        <a href="{{ url('/#music') }}">Music</a>・
                        <a href="{{ url('/#profile') }}">Profile</a>・
                        <a href="{{ url('/#radio') }}">Radio</a>・
                        <a href="https://ameblo.jp/y2-world" target="_blank">Blog</a>・
                        <a href="{{ url('/admin') }}" target="_blank">Admin</a>
                        <br>
                        <div class="footer-copyright">©2024 y2 records inc.</div>
                    </div>
                </div>
                <br>
            </div>
        </div>
    </div>
@endsection

@section('page-script')
    <script src="{{ asset('/js/top.js?time=' . filemtime(public_path('js/top.js'))) }}"></script>
@endsection
