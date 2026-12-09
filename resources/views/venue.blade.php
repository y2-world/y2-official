@extends('layouts.app')
@section('title', 'Yuki Official - Venue : ' . $keyword)
@section('content')
    <div class="database-hero database-hero--nav">
        <div class="container live-list-page" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => "Yuki's Setlists", 'url' => '/setlists'],
                ['label' => $keyword],
            ]])
            <div class="setlists-header-row">
                <div style="flex-shrink: 0;">
                    <h1 class="database-title venue-title">{{ $keyword }}</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">
                        @if ($data->isEmpty())
                            この会場のセットリストはありません
                        @else
                            すべてのセットリスト・全{{ count($data) }}件
                        @endif
                    </p>
                </div>
                @include('sl_setlists._posted_filter')
                <div class="setlists-search-pc" style="min-width: 320px; position: relative; overflow: visible; flex-shrink: 0; display: none;">
                    @livewire('venue-search')
                </div>
            </div>

            {{-- 虫眼鏡アイコン（SP表示のみ、見出しブロックの右下）：押すとフォームが開き、ボタン自体は隠れる（曲のページと同じ） --}}
            <button type="button" id="spSearchButtonVenue" class="sp" onclick="document.getElementById('spSearchButtonVenue').style.display='none'; document.getElementById('spSearchFormVenue').style.display='block';" style="position: absolute; bottom: -14px; right: 8px; background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
            </button>


            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormVenue" style="margin-top: 10px; display: none;">
                <div>
                    @livewire('venue-search')
                    {{-- 閉じるボタン --}}
                    <div style="text-align: center; margin-top: 15px;">
                        <button type="button" onclick="document.getElementById('spSearchFormVenue').style.display='none'; document.getElementById('spSearchButtonVenue').style.display='flex';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center;">
                            <i class="fa-solid fa-xmark" style="font-size: 16px;"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container-lg database-year-content live-list-page">
        @if (!$data->isEmpty())
            <div class="live-list-cards">
                @foreach ($data as $result)
                    @include('sl_setlists._card', [
                        'setlistId' => $result->setlist_id ?? null, 'date' => $result->date, 'number' => $loop->iteration,
                        'title' => $result->title, 'url' => $result->url,
                        'artistName' => $result->artist_name, 'artistUrl' => $result->artist_url,
                    ])
                @endforeach
            </div>
            </div>
            <br>
        @endif
        {{-- <div class=”pagination”>
            {!! $data->links() !!}
        </div> --}}
    </div>
@endsection

@section('page-script')
@endsection
