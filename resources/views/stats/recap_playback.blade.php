{{-- Recap & Playback：上に Recap（年ごと）、下に Playback（アーティストごと）のカード（Playback の通知から）。Yuki は StatsController、ほかの人は MyPageController。
     渡すもの：$title、$recapYears・$recapUrl（stats._recap_cards）、$playbackCards（stats._playback_cards） --}}
@extends('layouts.app')

@section('title', $title)
@section('og_title', $title . ' - Yuki Official')

@section('content')
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <div class="element js-fadein">
                    <h1 class="stats-title">{{ $title }}</h1>
                    <p class="stats-subtitle">これまでのライブを振り返る</p>
                    @include('stats._recap_cards', ['recapYears' => $recapYears, 'recapUrl' => $recapUrl])
                    @include('stats._playback_cards', ['playbackCards' => $playbackCards])
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
