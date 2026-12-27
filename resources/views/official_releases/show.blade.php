@extends('layouts.app')
@section('title', 'Yuki Official - ' . $discos->title)

@php
    if (!empty($discos->image)) {
        try {
            $imageUrl = \Illuminate\Support\Facades\Storage::disk('cloudinary')->url($discos->image);
        } catch (\Exception $e) {
            $imagePath = $discos->image;
            if (strpos($imagePath, 'http') === 0) {
                $imageUrl = $imagePath;
            } elseif (strpos($imagePath, 'image/upload') !== false) {
                $imageUrl = 'https://res.cloudinary.com/hqrgbxuiv/' . $imagePath;
            } else {
                $imageUrl = 'https://res.cloudinary.com/hqrgbxuiv/image/upload/' . $imagePath;
            }
        }
    } else {
        $imageUrl = asset('/images/top_image.jpg');
    }
@endphp

@section('og_title', $discos->title)
@section('og_description', ($discos->subtitle ? $discos->subtitle . ' - ' : '') . date('Y.m.d', strtotime($discos->date)))
@section('og_image', $imageUrl)
@section('og_type', 'music.album')

@section('content')
    <div class="mt-4"></div>
    <div class="album-detail">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="element js-fadein">
                        <small class="date">{{ $discos->subtitle }}</small>
                        <h4>{{ $discos->title }}</h4>
                        <small class="date">{{ date('Y.m.d', strtotime($discos->date)) }}</small>
                        <hr>
                        <div class="row">
                            <div class="col-xl-6">
                                <div class="modal-img">
                                    @if (!empty($discos->image))
                                        @php
                                            try {
                                                // Cloudinaryディスクを使用してURLを取得
                                                $imageUrl = \Illuminate\Support\Facades\Storage::disk('cloudinary')->url($discos->image);
                                            } catch (\Exception $e) {
                                                // フォールバック: 直接URLを構築
                                                $imagePath = $discos->image;
                                                if (strpos($imagePath, 'http') === 0) {
                                                    $imageUrl = $imagePath;
                                                } elseif (strpos($imagePath, 'image/upload') !== false) {
                                                    $imageUrl = 'https://res.cloudinary.com/hqrgbxuiv/' . $imagePath;
                                                } else {
                                                    $imageUrl = 'https://res.cloudinary.com/hqrgbxuiv/image/upload/' . $imagePath;
                                                }
                                            }
                                        @endphp
                                        {{-- ジャケット（無いときの NOW PRINTING も）はリンクではないので、押しても長押ししても何も起きないようにする（.album-detail-image） --}}
                                        <img src="{{ $imageUrl }}" class="album-detail-image"
                                            style="width: 100%;"
                                            alt="{{ $discos->title }}"
                                            loading="lazy"
                                            decoding="async">
                                    @else
                                        <div class="album-image--placeholder album-detail-image" style="width: 100%; aspect-ratio: 1 / 1;">NOW PRINTING</div>
                                    @endif
                                </div>
                            </div>
                            @if (!empty($discos->tracklist))
                                <div class="col-xl-6">
                                    <div class=track-list id="music-container">
                                        <ol>
                                            @foreach ($discos->tracklist as $data)
                                                @if (isset($data['id']) && isset($data['exception']))
                                                    @php
                                                        $lyric = $lyrics->firstWhere('id', $data['id']);
                                                    @endphp
                                                    @if ($lyric)
                                                        <li>
                                                            <a href="{{ route('lyric.show', $data['id']) }}" class="music-link"
                                                                data-id="{{ $data['id'] }}">{{ $data['exception'] }}</a>
                                                        </li>
                                                    @else
                                                        <li>{{ $data['exception'] }}</li>
                                                    @endif
                                                @elseif(isset($data['id']))
                                                    @php
                                                        $lyric = $lyrics->firstWhere('id', $data['id']);
                                                    @endphp
                                                    @if($lyric)
                                                        <li>
                                                            <a href="{{ route('lyric.show', $data['id']) }}" class="music-link"
                                                                data-id="{{ $data['id'] }}">{{ $lyric->title }}</a>
                                                        </li>
                                                    @else
                                                        <li>Unknown Song (ID: {{ $data['id'] }})</li>
                                                    @endif
                                                @elseif(isset($data['exception']))
                                                    <li>{{ $data['exception'] }}</li>
                                                @endif
                                            @endforeach
                                        </ol>
                                        @if (!empty($discos->url))
                                            <div class="show_button">
                                                <a class="btn btn-outline-dark" href="{{ $discos->url }}">Streaming</a>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </div>
                        <div class="show_button">
                            <a href="{{ url('/#music') }}"> <i class="fa-solid fa-arrow-left fa-lg"></i> Back to Music</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="overlay" class="overlay"></div>
    <div id="lyrics-popup" class="popup">
        <div class="popup-content">
            <span class="close-btn">&times;</span>
            {{-- ニュースのポップアップと同じ幅（container の中の col-xl-8） --}}
            <div class="container">
                <div class="row justify-content-center">
                    <div class="col-xl-8">
                        <div class="lyrics-item">
                            <h4 id="popup-title" style="padding-right: 10px;"></h4> <!-- タグを修正 -->
                            <hr>
                            <p class="text" id="popup-lyrics"></p> <!-- テキストを表示 -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('page-script')
<script src="{{ asset('/js/music.js?time=' . filemtime(public_path('js/music.js'))) }}"></script>
@endsection