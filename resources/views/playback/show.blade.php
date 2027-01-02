{{-- Playback：このアーティストのライブの全期間の振り返り（ArtistTopics::playback）。全画面で1枚ずつめくる（枠は recap._story）。
     渡すもの：$playback、$artistName、$name（誰の記録か）、$backUrl（× で戻る先） --}}
@php
    $p = $playback;
    $fmt = fn ($date) => $date ? substr($date, 0, 4) . '年' . ltrim(substr($date, 5, 2), '0') . '月' . ltrim(substr($date, 8, 2), '0') . '日' : '';
    $venues = $p['venues'] ?? [];
@endphp
@extends('recap._story')
@section('title', $artistName . ' Playback')
@section('slides')
        {{-- 1. 表紙 --}}
        <section class="slide bg-4" data-hold="1">
            <p class="label in"><i class="fa-solid fa-clock-rotate-left"></i> PLAYBACK</p>
            <p class="big pop" style="font-size: clamp(2.6rem, 11vw, 4.2rem); line-height: 1.2;">{{ $artistName }}</p>
            <p class="title in d2" style="margin-top: 18px;">{{ $name }}'s Live Playback</p>
            <p class="text in d3" style="margin-top: 10px;">これまでのライブを振り返ろう</p>
            <p class="tap-hint">タップして開始</p>
        </section>

        @if ($p['shows'])
        {{-- 2. 公演数 --}}
        <section class="slide bg-2">
            @include('recap._film', ['covers' => $p['covers'] ?? []])
            <div class="front">
            <p class="label in">{{ $artistName }} のライブに</p>
            <p class="big pop"><span data-count="{{ $p['shows'] }}">0</span><small>公演</small></p>
            <p class="text in d2" style="margin-top: 14px;">{{ substr($p['firstShow']['date'], 0, 4) }}年から {{ $p['span'] }}年間 ライブに行きました</p>
            </div>
        </section>

        {{-- 3. 初めてのライブ --}}
        <section class="slide bg-7">
            <p class="label in">始まりは</p>
            <p class="title in d1">{{ $fmt($p['firstShow']['date']) }}</p>
            <p class="sub in d1">{{ $p['firstShow']['title'] }}</p>
            @if ($p['firstSong'])
                <p class="label in d2" style="margin-top: 34px;">最初に聴いた曲</p>
                <p class="title in d3">{{ $p['firstSong']['title'] }}</p>
            @endif
        </section>

        @if ($p['songs'])
        {{-- 4. 聴いた曲（0曲なら出さない。後ろを聴いた曲の曲名が流れる。Recap の FIRST LISTENS と同じ） --}}
        @php $heardTitles = collect($p['heardTitles'] ?? []); @endphp
        <section class="slide bg-6">
            @if ($heardTitles->isNotEmpty())
                <div class="float-titles{{ $heardTitles->count() <= 16 ? ' is-few' : '' }}" aria-hidden="true">
                    @foreach (\App\Support\YearRecap::floatChunks($heardTitles) as $chunk)
                        <div class="float-row">{{ $chunk->implode('　') }}　{{ $chunk->implode('　') }}</div>
                    @endforeach
                </div>
            @endif
            <div class="front">
            <p class="label in">ライブで聴いた曲</p>
            @if ($p['coverage'] !== null && $p['catalog'])
                <p class="text in" style="margin-top: 6px;">全{{ $p['catalog'] }}曲のうち</p>
            @endif
            <p class="big pop"><span data-count="{{ $p['songs'] }}">0</span><small>曲</small></p>
            @if ($p['coverage'] !== null && $p['catalog'])
                <div class="rows">
                    <div class="row-line in d2">
                        <span class="row-bar"><i data-width="{{ min(100, $p['coverage']) }}"></i></span>
                        <span class="row-count" style="width: 3.6em;">{{ $p['coverage'] }}%</span>
                    </div>
                </div>
            @endif
            </div>
        </section>
        @endif

        {{-- 5位まで（ArtistTopics で5位までにしてある）。画面に入る順位まで出す（入りきらない順位は画面で切る：recap._story の fitLists） --}}
        @php $songGroups = collect($p['topSongs'])->groupBy('count')->values(); @endphp
        @if ($songGroups->count() > 1)
        {{-- 5. 一番聴いた曲（1位しかなければ出さない） --}}
        <section class="slide bg-3">
            <p class="label in">ライブで一番聴いた曲</p>
            {{-- ランキング（Recap の「今年一番聴いた曲」と同じ） --}}
            <div class="rank-list">
                {{-- 同じ回数の曲は1つの順位にまとめ、1曲ずつ改行（順位は飛ばさない。Recap と同じ） --}}
                @foreach ($songGroups as $i => $group)
                    <div class="rank-item in {{ $i ? 'd2' : 'd1' }}">
                        <span class="rank-no">{{ $i + 1 }}</span>
                        <div>
                            @foreach ($group as $row)
                                <p class="rank-main">{{ $row['title'] }}</p>
                            @endforeach
                            <p class="sub">{{ $group[0]['count'] }}回</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        @php
            // 日付を並べる（同じ月の2つ目からは日だけ：2025年6月14日・15日）
            $joinDates = function ($dates) use ($fmt) {
                $out = [];
                $prevMonth = null;
                foreach (collect($dates)->unique()->sort()->values() as $date) {
                    $month = substr($date, 0, 7);
                    $out[] = $month === $prevMonth ? ltrim(substr($date, 8, 2), '0') . '日' : $fmt($date);
                    $prevMonth = $month;
                }

                return implode('・', $out);
            };
        @endphp
        @foreach ([
            ['rows' => $p['welcomeBack'] ?? [], 'bg' => 'bg-9', 'label' => '一番久し振りの再会', 'unit' => '年振り',
                'text' => fn ($g) => $g->map(fn ($r) => substr($r['from'], 0, 4))->unique()->sort()->implode('・') . '年以来、' . $joinDates($g->pluck('to')) . 'の ' . $g[0]['show'] . ' にて'],
            ['rows' => $p['revivals'] ?? [], 'bg' => 'bg-5', 'label' => '一番久し振りの演奏', 'unit' => '年振り',
                'text' => fn ($g) => $g->map(fn ($r) => substr($r['previousDate'], 0, 4) . '年の ' . $r['previous'])->unique()->implode('・') . ' 以来、' . $joinDates($g->pluck('date')) . 'の ' . $g[0]['show'] . ' にて'],
        ] as $topic)
            @if ($topic['rows'])
            {{-- Stats のトピックス（Welcome Back・Long-Awaited Returns I Heard）の1位（同じ年数の曲は全部。同じ公演（ライブ名と日付）の曲はまとめて、いつ以来・どこでを1回だけ出す）。見た目は Recap の「一番久し振りの再会」と同じ --}}
            @php
                $topicGroups = collect($topic['rows'])->groupBy(fn ($r) => $r['show'] . '|' . ($r['to'] ?? $r['date'] ?? ''))->values();
                $oneText = $topicGroups->count() === 1;
            @endphp
            <section class="slide {{ $topic['bg'] }}">
                <p class="label in">{{ $topic['label'] }}</p>
                <div class="fit-list">
                    @foreach ($topicGroups as $group)
                        @foreach ($group as $row)
                            <p class="title in d1" @if (!($loop->parent->first && $loop->first)) style="margin-top: 12px;" @endif>{{ $row['title'] }}</p>
                        @endforeach
                        @if (!$oneText)<p class="sub in d1">{{ $topic['text']($group) }}</p>@endif
                    @endforeach
                </div>
                <p class="big pop" style="margin-top: 30px;">{{ number_format($topic['rows'][0]['years'], 1) }}<small>{{ $topic['unit'] }}</small></p>
                @if ($oneText)<p class="sub in d3" style="margin-top: 16px;">{{ $topic['text']($topicGroups[0]) }}</p>@endif
            </section>
            @endif
        @endforeach

        @if (!empty($p['firstsByYear']))
        {{-- 初めて聴いた曲の一覧（新曲を除く。直近5年（今日の5年前の日から）の分を、新しい年から。スクロールできる。自動では進まない。Recap の月ごとの一覧と同じ） --}}
        @php $firstsRecent = array_reverse($p['firstsByYear'], true); @endphp
        <section class="slide bg-1 is-list is-center" data-hold="1">
            <p class="label in">直近5年に初めて聴いた {{ array_sum(array_map('count', $firstsRecent)) }}曲</p>
            <div class="list-wrap in d1">
                @foreach ($firstsRecent as $year => $titles)
                    <p class="month">{{ $year }}年</p>
                    @foreach ($titles as $title)
                        <span class="song-chip">{{ $title }}</span>
                    @endforeach
                @endforeach
            </div>
        </section>
        @endif

        {{-- 10. 最近（後ろを最近初めて聴いた曲の曲名が流れる。Recap の FIRST LISTENS と同じ） --}}
        <section class="slide bg-7">
            @if ($p['recentFirst'])
                <div class="float-titles{{ count($p['recentFirst']) <= 16 ? ' is-few' : '' }}" aria-hidden="true">
                    @foreach (\App\Support\YearRecap::floatChunks($p['recentFirst']) as $chunk)
                        <div class="float-row">{{ $chunk->implode('　') }}　{{ $chunk->implode('　') }}</div>
                    @endforeach
                </div>
            @endif
            @if (!empty($p['lastCover']))
                <div class="half-photo is-bottom" aria-hidden="true" style="background-image: url('{{ $p['lastCover'] }}');"></div>
            @endif
            <div class="front">
                @if ($p['latestFirst'])
                    <p class="label in">最後に初めて聴いた曲</p>
                    <p class="title in d1">{{ $p['latestFirst']['title'] }}</p>
                    <p class="sub in d1">{{ $fmt($p['latestFirst']['date']) }} ・ {{ $p['latestFirst']['show'] }}</p>
                @endif
                <p class="label in d2" style="margin-top: 34px;">最後に行ったライブ</p>
                <p class="title in d3">{{ $p['lastShow']['title'] }}</p>
                <p class="sub in d3">{{ $fmt($p['lastShow']['date']) }}</p>
            </div>
        </section>
        @endif

        @php $notYetHeard = $p['notYetHeard'] ?? []; @endphp
        @if ($notYetHeard)
        {{-- Yet to Hear：ライブで演奏されたことがあるのに、まだ聴いていない曲（後ろを曲名が流れる） --}}
        <section class="slide bg-4">
            @php $notYetTitles = collect(array_slice($notYetHeard, 0, 25))->pluck('title'); @endphp
            <div class="float-titles{{ $notYetTitles->count() <= 16 ? ' is-few' : '' }}" aria-hidden="true">
                @foreach (\App\Support\YearRecap::floatChunks($notYetTitles) as $chunk)
                    <div class="float-row">{{ $chunk->implode('　') }}　{{ $chunk->implode('　') }}</div>
                @endforeach
            </div>
            <div class="front">
                <p class="label in">まだ聴いていない曲</p>
                <p class="big pop"><span data-count="{{ count($notYetHeard) }}">0</span><small>曲</small></p>
                <p class="text in d2" style="margin-top: 14px;">いつか聴ける日が来るかも…</p>
            </div>
        </section>
        @endif

        {{-- 同率があれば3位まで、5か所以上同率の順位は2位から出さない（App\Support\RankTies） --}}
        @php $venueGroups = \App\Support\RankTies::trim(collect($venues)->groupBy('count')); @endphp
        @if ($venueGroups->count() > 1)
        {{-- Top Venues：よく訪れた会場（上位5つ。同じ回数の会場が複数あれば見出しに全部。1位しかなければ出さない） --}}
        @php $venueMax = $venues[0]['count']; @endphp
        <section class="slide bg-2">
            <p class="label in">よく訪れた会場</p>
            <p class="title in d1">{{ implode('・', array_column(array_filter($venues, fn ($v) => $v['count'] === $venueMax), 'venue')) }}</p>
            {{-- ランキング（Recap の「一番ライブに行ったアーティスト」と同じ） --}}
            <div class="rank-list">
                {{-- 同じ回数の会場は1つの順位にまとめ、1つずつ改行（順位は飛ばさない。Recap と同じ） --}}
                @foreach ($venueGroups as $i => $group)
                    <div class="rank-item in d2">
                        <span class="rank-no">{{ $i + 1 }}</span>
                        <div>
                            @foreach ($group as $row)
                                <p class="rank-main">{{ $row['venue'] }}</p>
                            @endforeach
                            <p class="sub">{{ $group[0]['count'] }}回</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        {{-- 11. まとめ --}}
        <section class="slide bg-6" data-hold="1">
            <p class="label in">{{ $name }}'s {{ $artistName }} Playback</p>
            @if ($p['shows'])
                <div class="summary in d1">
                    <div><b>{{ $p['shows'] }}</b><span>公演</span></div>
                    @if ($p['songs'])<div><b>{{ $p['songs'] }}</b><span>聴いた曲</span></div>@endif
                    <div><b>{{ $p['span'] }}</b><span>年間</span></div>
                    @if ($p['songs'] && $p['coverage'] !== null)<div><b>{{ $p['coverage'] }}%</b><span>全曲のうち</span></div>@endif
                    @if ($p['topSongs'])<div class="wide"><span>一番聴いた曲</span><b style="font-size: 1.3rem;">{{ implode('・', array_column(array_filter($p['topSongs'], fn ($row) => $row['count'] === $p['topSongs'][0]['count']), 'title')) }}</b></div>@endif
                </div>
            @else
                <p class="title in d1">まだライブの記録がありません</p>
            @endif
            <div class="actions in d2">
                <button type="button" id="replay"><i class="fa-solid fa-rotate-left"></i> もう一度</button>
                <a class="js-recap-close" href="{{ $backUrl }}">閉じる</a>
            </div>
        </section>
@endsection
