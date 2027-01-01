@extends('layouts.app')
@section('title', 'Yuki Official - ' . $name)
@section('og_title', $name . ' - Yuki Official')
@section('content')
    {{-- 年号だけ違うライブのシリーズ（LiveSeries）。回ごとに1行、古い順。フェスで2組以上出ていればイベント全体のページへ --}}
    <div class="database-hero database-hero--nav">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => array_values(array_filter([
                ['label' => 'Database', 'url' => '/database'],
                $artist ? ['label' => $artist->name, 'url' => route('database.artist', $artist->id)] : null,
                ['label' => $name],
            ]))])
            {{-- 見出しの右に Stats のアイコン（Yuki's Setlists の一覧と同じ形）。押すとシリーズの Stats のページへ --}}
            {{-- スマホ（見出しの段が縦に並ぶ幅）は、Stats のアイコンを見出しブロックの右下に出し（Database の曲のページの虫眼鏡と同じ位置）、右の段のアイコンは隠す --}}
            <div class="setlists-header-row series-header-row">
                <div style="flex-shrink: 0;">
                    <h1 class="database-title">{{ $name }}</h1>
                    <p class="database-subtitle" style="margin: 4px 0 0;">シリーズ — {{ $rows->count() }}回</p>
                </div>
                @if ($hasStats)
                    <div class="header-selects series-header-icons" style="display: flex; align-items: center; gap: 10px;">
                        <a class="year-select year-select-link year-select-icon" href="{{ route('database.series.stats', $seriesId) }}" title="Stats" aria-label="Stats"><i class="fa-solid fa-chart-simple"></i></a>
                    </div>
                @endif
            </div>
            @if ($hasStats)
                <div class="database-hero-icons series-hero-icons">
                    <a href="{{ route('database.series.stats', $seriesId) }}" title="Stats" aria-label="Stats" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; text-decoration: none;">
                        <i class="fa-solid fa-chart-simple" style="font-size: 14px;"></i>
                    </a>
                </div>
            @endif
        </div>
    </div>

    <div class="container database-year-content">
        <table class="table table-striped fixed-cols">
            <thead>
                <tr>
                    <th class="mobile col-no">#</th>
                    <th class="mobile col-date-range">開催日</th>
                    <th class="mobile">タイトル</th>
                    <th class="pc col-venue">会場</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td class="td_date">{{ $row['date1'] ? date('Y.m.d', strtotime($row['date1'])) : '' }}@if ($row['date2']) - {{ date('Y.m.d', strtotime($row['date2'])) }}@endif</td>
                        <td class="td_title"><a href="{{ $row['url'] . (str_contains($row['url'], '?') ? '&' : '?') . 'from=series' }}">{{ $row['title'] }}</a></td>
                        <td class="pc_venue">@if ($row['venue_url'])<a href="{{ $row['venue_url'] }}">{{ $row['venue'] }}</a>@else{{ $row['venue'] }}@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <br>
    </div>
@endsection
