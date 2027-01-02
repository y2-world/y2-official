{{-- 1年の Recap（App\Support\YearRecap）。全画面で1枚ずつめくる（枠は recap._story）。中心は、その年に初めて聴いた曲。
     渡すもの：$recap、$backUrl（× で戻る先）、$otherUrl・$otherLabel（任意。最後の1枚に出すもう一方の Recap へのリンク） --}}
@php
    $r = $recap;
    $y = $r['year'];
    $fmt = fn ($date) => $date ? ltrim(substr($date, 5, 2), '0') . '月' . ltrim(substr($date, 8, 2), '0') . '日' : '';
    $firstCount = count($r['firsts']);
    $maxByArtist = max(array_column($r['firstsByArtist'], 'count') ?: [1]);
    // 初めて聴いた曲が一番多かったアーティスト（同じ曲数は全部）
    $topFirstArtists = implode('・', array_column(array_filter($r['firstsByArtist'], fn ($row) => $row['count'] === $maxByArtist), 'name'));
    $maxMonth = max($r['months'] ?: [1]) ?: 1;
    $firstOne = $r['firsts'][0] ?? null;
    $lastOne = $firstCount ? $r['firsts'][$firstCount - 1] : null;
    // ライブタイトルの上に小さく出すアーティスト名（公演のアーティスト。アーティストのない公演は出さない）。
    // 今年最初・最後の出会いと久し振りの再会は、上の行の曲のアーティストと同じなら出さない（名前を重ねない）
    $songShowArtist = fn ($row) => ($row['showArtist'] ?? '') === ($row['artist'] ?? '') ? '' : ($row['showArtist'] ?? '');
    // 一覧の1枚：初めて聴いた曲を月ごとに
    $firstsByMonth = collect($r['firsts'])->groupBy(fn ($row) => (int) substr($row['date'], 5, 2));
@endphp
@extends('recap._story')
@section('title', $r['name'] . "'s " . $y . ' Recap')
@section('slides')

        {{-- 1. 表紙 --}}
        <section class="slide bg-1" data-hold="1">
            <p class="label in">RECAP</p>
            <p class="big pop">{{ $y }}</p>
            <p class="title in d2" style="margin-top: 18px;">{{ $r['name'] }}'s Live Recap</p>
            <p class="text in d3" style="margin-top: 10px;">今年、ライブで出会った曲を振り返ろう</p>
            <p class="tap-hint">タップして開始</p>
        </section>

        @if ($r['shows'])
        {{-- 2. 公演数 --}}
        <section class="slide bg-2">
            @include('recap._film', ['covers' => $r['covers'] ?? []])
            <div class="front">
            <p class="label in">{{ $y }}年に参加したライブ</p>
            <p class="big pop"><span data-count="{{ $r['shows'] }}">0</span><small>公演</small></p>
            @if ($r['firstShow'])
                <p class="text in d2" style="margin-top: 26px;">始まりは {{ $fmt($r['firstShow']['date']) }}</p>
                @if (!empty($r['firstShow']['artistName']))<p class="live-artist in d2">{{ $r['firstShow']['artistName'] }}</p>@endif
                <p class="sub in d2">{{ $r['firstShow']['title'] }}</p>
            @endif
            @if ($r['lastShow'] && $r['shows'] > 1)
                <p class="text in d3" style="margin-top: 14px;">締めくくりは {{ $fmt($r['lastShow']['date']) }}</p>
                @if (!empty($r['lastShow']['artistName']))<p class="live-artist in d3">{{ $r['lastShow']['artistName'] }}</p>@endif
                <p class="sub in d3">{{ $r['lastShow']['title'] }}</p>
            @endif
            </div>
        </section>

        {{-- 3. アーティスト・会場 --}}
        <section class="slide bg-7">
            <p class="label in">出会ったアーティスト</p>
            <p class="big pop"><span data-count="{{ $r['artists'] }}">0</span><small>組</small></p>
            <p class="label in d2" style="margin-top: 34px;">訪れた会場</p>
            <p class="big in d2"><span data-count="{{ $r['venues'] }}">0</span><small>か所</small></p>
            @if ($r['topVenue'] && $r['topVenue']['count'] > 1)
                <p class="sub in d3" style="margin-top: 14px;">一番訪れたのは {{ $r['topVenue']['venue'] }}（{{ $r['topVenue']['count'] }}回）</p>
            @endif
        </section>
        @endif

        {{-- 4. 聴いた曲 → 初めて聴いた曲へ --}}
        <section class="slide bg-6">
            <p class="label in">{{ $y }}年にライブで聴いた曲</p>
            <p class="big pop"><span data-count="{{ $r['songs'] }}">0</span><small>曲</small></p>
            <p class="title in d3" style="margin-top: 34px;">そのうち、<br>初めて生で聴いた曲は…</p>
        </section>

        {{-- 5. 初めて聴いた曲の数（後ろを曲名が流れる） --}}
        <section class="slide bg-4">
            @if ($firstCount)
                <div class="float-titles{{ count($r['firsts']) <= 16 ? ' is-few' : '' }}" aria-hidden="true">
                    @foreach (\App\Support\YearRecap::floatChunks(collect($r['firsts'])->pluck('title')) as $chunk)
                        <div class="float-row">{{ $chunk->implode('　') }}　{{ $chunk->implode('　') }}</div>
                    @endforeach
                </div>
            @endif
            <div class="front">
                <p class="label in">FIRST LISTENS</p>
                <p class="big pop" style="font-size: 6.5rem;"><span data-count="{{ $firstCount }}">0</span><small>曲</small></p>
                <p class="text in d2" style="margin-top: 20px;">
                    @if ($firstCount)
                        {{ $y }}年、{{ $firstCount }}曲と初めて出会いました
                    @else
                        {{ $y }}年は、初めて聴いた曲はありませんでした
                    @endif
                </p>
            </div>
        </section>

        @if ($firstCount)
        {{-- 6. 最初の出会い・最後の出会い --}}
        {{-- 上半分に最初の出会いの公演の写真、下半分に最後の出会いの公演の写真（写真のない公演は出さない）。写真があるときは背景を暗い色に（写真と文字を見やすく） --}}
        <section class="slide {{ !empty($r['firstCover']) || ($firstCount > 1 && !empty($r['lastCover'])) ? 'bg-7' : 'bg-5' }}">
            {{-- 1公演の年は、写真を1枚だけ真ん中に（公演数の1枚と同じ） --}}
            @if ($r['shows'] === 1)
                @if (!empty($r['firstCover']))<div class="half-photo is-middle" aria-hidden="true" style="background-image: url('{{ $r['firstCover'] }}');"></div>@endif
            @else
                @if (!empty($r['firstCover']))<div class="half-photo is-top" aria-hidden="true" style="background-image: url('{{ $r['firstCover'] }}');"></div>@endif
                @if ($firstCount > 1 && !empty($r['lastCover']))<div class="half-photo is-bottom" aria-hidden="true" style="background-image: url('{{ $r['lastCover'] }}');"></div>@endif
            @endif
            <div class="front">
            <p class="label in">今年最初の出会い</p>
            <p class="title in d1">{{ $firstOne['title'] }}</p>
            <p class="sub in d1">{{ $firstOne['artist'] }} ・ {{ $fmt($firstOne['date']) }}</p>
            @if ($songShowArtist($firstOne) !== '')<p class="live-artist in d1">{{ $songShowArtist($firstOne) }}</p>@endif
            <p class="sub in d1">{{ $firstOne['show'] }}</p>
            @if ($firstCount > 1)
                <p class="label in d3" style="margin-top: 40px;">今年最後の出会い</p>
                <p class="title in d3">{{ $lastOne['title'] }}</p>
                <p class="sub in d3">{{ $lastOne['artist'] }} ・ {{ $fmt($lastOne['date']) }}</p>
                @if ($songShowArtist($lastOne) !== '')<p class="live-artist in d3">{{ $songShowArtist($lastOne) }}</p>@endif
                <p class="sub in d3">{{ $lastOne['show'] }}</p>
            @endif
            </div>
        </section>

        @if (count($r['firstsByArtist']) > 1)
        {{-- 7. アーティストごとの初めて（1組だけなら出さない） --}}
        <section class="slide bg-3">
            <p class="label in">初めて聴いた曲が多かったアーティスト</p>
            <p class="title in d1">{{ $topFirstArtists }}</p>
            <div class="rows">
                @foreach (array_slice($r['firstsByArtist'], 0, 8) as $row)
                    <div class="row-line in d2">
                        <span class="row-name">{{ $row['name'] }}</span>
                        <span class="row-bar"><i data-width="{{ round($row['count'] / $maxByArtist * 100) }}"></i></span>
                        <span class="row-count">{{ $row['count'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        @if ($r['firstsTopShow'] && $r['firstsTopShow']['count'] > 1)
        {{-- 8. 初めてが一番多かった公演 --}}
        <section class="slide bg-9">
            <p class="label in">一番出会いが多かったライブ</p>
            @if (!empty($r['firstsTopShow']['showArtist']))<p class="live-artist in d1">{{ $r['firstsTopShow']['showArtist'] }}</p>@endif
            <p class="title in d1">{{ $r['firstsTopShow']['show'] }}</p>
            <p class="sub in d1">{{ $fmt($r['firstsTopShow']['date']) }}</p>
            <p class="big pop" style="margin-top: 30px;"><span data-count="{{ $r['firstsTopShow']['count'] }}">0</span><small>曲</small></p>
            <p class="text in d3">を、この日初めて聴きました</p>
        </section>
        @endif

        {{-- 9. 初めて聴いた曲の一覧（月ごと。スクロールできる。自動では進まない） --}}
        <section class="slide bg-1 is-list is-center" data-hold="1">
            <p class="label in">{{ $y }}年に初めて聴いた {{ $firstCount }}曲</p>
            <div class="list-wrap in d1">
                @foreach ($firstsByMonth as $month => $rows)
                    <p class="month">{{ $month }}月</p>
                    @foreach ($rows as $row)
                        <span class="song-chip">{{ $row['title'] }}<span>{{ $row['artist'] }}</span></span>
                    @endforeach
                @endforeach
            </div>
        </section>
        @endif

        {{-- 1公演の順位は出さない。同率があれば3位まで（5組以上同率の順位も出す。入りきらない順位は画面で切る） --}}
        @php
            $artistGroups = collect($r['topArtists'])->where('shows', '>=', 2)->groupBy('shows')->values();
            if ($artistGroups->contains(fn ($group) => count($group) > 1)) {
                $artistGroups = $artistGroups->take(3);
            }
        @endphp
        @if ($artistGroups->count() > 1)
        {{-- 10. よく行ったアーティスト（1位しかなければ出さない） --}}
        <section class="slide bg-2">
            <p class="label in">一番ライブに行ったアーティスト</p>
            {{-- 同じ公演数のアーティストは1つの順位にまとめ、1組ずつ改行（順位は飛ばさない。今年一番聴いた曲と同じ）。見出しは1位のアーティスト全部 --}}
            <p class="title in d1" style="font-size: 2.1rem;">{{ $artistGroups[0]->pluck('name')->implode('・') }}</p>
            <div class="rank-list">
                @foreach ($artistGroups as $i => $group)
                    <div class="rank-item in d2">
                        <span class="rank-no">{{ $i + 1 }}</span>
                        <div>
                            @foreach ($group as $row)
                                <p class="rank-main">{{ $row['name'] }}@if ($row['firsts'])<small class="rank-artist">初めて聴いた曲 {{ $row['firsts'] }}曲</small>@endif</p>
                            @endforeach
                            <p class="sub">{{ $group[0]['shows'] }}公演</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        {{-- 今年の回数と通算の回数が同じ曲を1つの順位にまとめる。3位まで（5曲以上同率の順位も出す。YearRecap で3位までにしてある）。入りきらないときは切らずにスクロール --}}
        @php $songGroups = collect($r['topSongs'])->groupBy(fn ($row) => $row['count'] . '-' . ($row['total'] ?? $row['count']))->values(); @endphp
        @if ($songGroups->count() > 1)
        {{-- 11. よく聴いた曲（1位しかなければ出さない） --}}
        {{-- 今年の回数が多い順、同じなら通算の回数が多い順。どちらも同じ曲は1つの順位にまとめ、アーティストごとに分けて曲は1曲ずつ改行（順位は飛ばさない：1, 2, 3 …） --}}
        <section class="slide bg-8">
            <p class="label in">今年一番聴いた曲</p>
            <div class="rank-list" data-scroll="1">
                @foreach ($songGroups as $i => $group)
                    <div class="rank-item has-group-label in {{ $i ? 'd2' : 'd1' }}">
                        <span class="rank-no">{{ $i + 1 }}</span>
                        <div>
                            {{-- 同じ順位の中はアーティストごとに分け、アーティスト名の下にその曲を並べる --}}
                            @foreach ($group->groupBy('artist') as $artistName => $artistRows)
                                <p class="rank-group-artist">{{ $artistName }}</p>
                                @foreach ($artistRows as $row)
                                    <p class="rank-main">{{ $row['title'] }}</p>
                                @endforeach
                            @endforeach
                            <p class="sub" style="margin-top: 4px;">{{ $group[0]['count'] }}回・通算 {{ $group[0]['total'] ?? $group[0]['count'] }}回</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        @php $welcomes = $r['welcomeBacks'] ?? ($r['welcomeBack'] ? [$r['welcomeBack']] : []); @endphp
        @if ($welcomes)
        {{-- 12. 久し振りの再会（同じ年数の曲は全部。同じ公演（ライブ名と日付）の曲はまとめて、いつ以来・どこでを1回だけ出す） --}}
        @php
            $welcomeGroups = collect($welcomes)->groupBy(fn ($w) => ($w['showArtist'] ?? '') . '|' . $w['show'] . '|' . $w['date'])->values();
            // 日付を並べる（同じ月の2つ目からは日だけ：6月14日・15日）
            $welcomeDates = function ($group) use ($fmt) {
                $out = [];
                $prevMonth = null;
                foreach ($group->pluck('date')->unique()->sort()->values() as $date) {
                    $month = substr($date, 0, 7);
                    $out[] = $month === $prevMonth ? ltrim(substr($date, 8, 2), '0') . '日' : $fmt($date);
                    $prevMonth = $month;
                }

                return implode('・', $out);
            };
            $welcomeText = fn ($group) => $group->map(fn ($w) => substr($w['from'], 0, 4))->unique()->sort()->implode('・') . '年以来、' . $welcomeDates($group) . 'の ' . $group[0]['show'] . ' にて';
            // ライブタイトルの上のアーティスト名は、曲のアーティストと違う曲があるときだけ
            $groupShowArtist = fn ($group) => $group->contains(fn ($w) => $songShowArtist($w) !== '') ? ($group[0]['showArtist'] ?? '') : '';
            $welcomeOneText = $welcomeGroups->count() === 1;
        @endphp
        <section class="slide bg-9">
            <p class="label in">一番久し振りの再会</p>
            <div class="fit-list">
                @foreach ($welcomeGroups as $group)
                    @foreach ($group as $w)
                        <p class="title in d1" @if (!($loop->parent->first && $loop->first)) style="margin-top: 12px;" @endif>{{ $w['title'] }}</p>
                        <p class="sub in d1">{{ $w['artist'] }}</p>
                    @endforeach
                    @if (!$welcomeOneText)
                        @if ($groupShowArtist($group) !== '')<p class="live-artist in d1">{{ $groupShowArtist($group) }}</p>@endif
                        <p class="sub in d1">{{ $welcomeText($group) }}</p>
                    @endif
                @endforeach
            </div>
            <p class="big pop" style="margin-top: 30px;">{{ number_format($welcomes[0]['years'], 1) }}<small>年振り</small></p>
            @if ($welcomeOneText)
                @if ($groupShowArtist($welcomeGroups[0]) !== '')<p class="live-artist in d3" style="margin-top: 16px;">{{ $groupShowArtist($welcomeGroups[0]) }}</p>@endif
                <p class="sub in d3" @if ($groupShowArtist($welcomeGroups[0]) === '') style="margin-top: 16px;" @endif>{{ $welcomeText($welcomeGroups[0]) }}</p>
            @endif
        </section>
        @endif

        @if (count($r['newVenues']))
        {{-- 13. 初めての会場 --}}
        <section class="slide bg-7">
            <p class="label in">初めて訪れた会場</p>
            <p class="big pop"><span data-count="{{ count($r['newVenues']) }}">0</span><small>か所</small></p>
            <div style="margin-top: 20px;" class="in d2">
                @foreach (array_slice($r['newVenues'], 0, 12) as $venue)
                    <span class="song-chip">{{ $venue['venue'] }}</span>
                @endforeach
                @if (count($r['newVenues']) > 12)<span class="song-chip">他{{ count($r['newVenues']) - 12 }}か所</span>@endif
            </div>
        </section>
        @endif

        @if ($r['shows'])
        {{-- 14. 月ごとの公演数 --}}
        <section class="slide bg-3">
            <p class="label in">月ごとのライブ</p>
            {{-- 同じ公演数の月は全部 --}}
            @php $topMonths = array_map(fn ($i) => ($i + 1) . '月', array_keys($r['months'], max($r['months']))); @endphp
            <p class="title in d1">一番多かったのは {{ implode('・', $topMonths) }}</p>
            <div class="months">
                @foreach ($r['months'] as $i => $count)
                    <div class="month-col"><b>{{ $count ?: '' }}</b><i data-height="{{ round($count / $maxMonth * 100) }}"></i><span>{{ $i + 1 }}</span></div>
                @endforeach
            </div>
        </section>
        @endif

        {{-- 15. まとめ --}}
        <section class="slide bg-6" data-hold="1">
            <p class="label in">{{ $r['name'] }}'s {{ $y }} Recap</p>
            <div class="summary in d1">
                <div class="wide"><b>{{ $firstCount }}<small style="font-size: 1rem;">曲</small></b><span>初めて聴いた曲</span></div>
                <div><b>{{ $r['shows'] }}</b><span>公演</span></div>
                <div><b>{{ $r['songs'] }}</b><span>聴いた曲</span></div>
                <div><b>{{ $r['artists'] }}</b><span>アーティスト</span></div>
                <div><b>{{ $r['venues'] }}</b><span>会場</span></div>
                @if ($r['firstsByArtist'])<div class="wide"><span>一番新しい出会いが多かったアーティスト</span><b style="font-size: 1.3rem;">{{ $topFirstArtists }}</b></div>@endif
            </div>
            <div class="actions in d2">
                <button type="button" id="replay"><i class="fa-solid fa-rotate-left"></i> もう一度</button>
                <a class="js-recap-close" href="{{ $backUrl }}">閉じる</a>
                @if ($otherUrl)<a href="{{ $otherUrl }}">{{ $otherLabel }}</a>@endif
            </div>
        </section>
@endsection
