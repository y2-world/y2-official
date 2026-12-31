@extends('layouts.app')
@section('title', $name . ' Statistics')
@section('og_title', $name . ' Statistics - Yuki Official')
@section('content')
{{-- シリーズの Stats のページ（シリーズのページの見出しの Stats のアイコンから）。Database の Stats のページと同じレイアウト。
     項目は Database の Stats と同じもののうち、シリーズで意味のあるものだけ（LiveSeries::dbStats）。タブの振り分けも同じ --}}
<div class="stats-wrapper">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                {{-- アーティストのタブを押したら、この中だけを入れ替える（ページは読み込み直さない） --}}
                <div class="element js-fadein" id="seriesStatsBody">
                    @include('db_concerts._series_stats_body', ['stats' => $stats, 'artistTabs' => $artistTabs])
                </div>
                {{-- ほかのアーティストの中身（押したらこれで入れ替える） --}}
                @foreach ($artistPanels as $artistKey => $panel)
                    <template data-series-artist="{{ $artistKey }}">@include('db_concerts._series_stats_body', $panel)</template>
                @endforeach
            </div>
        </div>
    </div>
</div>

@include('stats._tabs_script')
<script>
// 「公演数統計に切替」「DOUBLE ENCOREを除く」（福山雅治のシリーズのみ）で、ページを読み込み直さずにパネルと表を描き直す（Database の Stats と同じ動き）
// 数え方ごとのデータは表と一緒に入れ替わるので、そのつど読む（アーティストのタブ）
function seriesCountModes() {
    return JSON.parse(document.getElementById('seriesCountModesData').textContent);
}

// もう一方の数え方での順位（stats/_other_rank と同じ形）。上がった ↑・下がった ↓・同じなら矢印なし、もう一方で演奏されていなければ（-）
function seriesOtherRankHtml(song) {
    if (!song.rank) return '';
    if (!song.other_rank) return '<div class="rank-other">(-)</div>';
    const arrow = song.other_rank > song.rank ? '<span class="rank-other-up">↑</span>' : song.other_rank < song.rank ? '<span class="rank-other-down">↓</span>' : '';
    return '<div class="rank-other">(' + arrow + song.other_rank + ')</div>';
}

// 表を描き直す。11曲目からは Show More で開く行（開いていれば出したまま）
function seriesRenderRanking(tableId, data) {
    const table = document.getElementById(tableId);
    if (!table) return;
    const tbody = table.querySelector('tbody');
    const expanded = table.closest('.stats-section')?.querySelector('.show-more-btn')?.classList.contains('expanded');
    tbody.innerHTML = '';
    if (!data.length) {
        tbody.innerHTML = '<tr class="table-empty-row"><td colspan="3">データがありません。</td></tr>';
        return;
    }
    data.forEach((song, index) => {
        const tr = document.createElement('tr');
        if (index >= 10) {
            tr.setAttribute('data-more', '1');
            if (!expanded) tr.style.display = 'none';
        }
        const showRank = index === 0 || data[index - 1].count !== song.count;
        let rankBadge = '';
        if (showRank) {
            rankBadge = index === 0 ? '<span class="rank-badge gold">🏆</span>'
                : index === 1 ? '<span class="rank-badge silver">🥈</span>'
                : index === 2 ? '<span class="rank-badge bronze">🥉</span>'
                : '<span class="rank-number">' + (index + 1) + '</span>';
        }
        const link = document.createElement('a');
        link.href = '/database/songs/' + song.song_id;
        link.className = 'stats-link';
        link.textContent = song.title;
        tr.innerHTML = `<td class="rank-col">${rankBadge}${seriesOtherRankHtml(song)}</td><td class="song-title"></td><td class="count-col"><span class="count-badge">${song.count}</span></td>`;
        tr.querySelector('.song-title').appendChild(link);
        tbody.appendChild(tr);
    });
}

function seriesUpdateCountMode() {
    const mode = document.getElementById('countByShows')?.checked ? 'shows' : 'tours';
    const stats = seriesCountModes()[mode];
    const noDoubleEncoreSongs = document.getElementById('excludeDoubleEncoreSongs')?.checked;
    const noDoubleEncoreEncore = document.getElementById('excludeDoubleEncoreEncore')?.checked;
    seriesRenderRanking('seriesSongTable', noDoubleEncoreSongs ? stats.songsNoDoubleEncore : stats.songs);
    const songCount = document.getElementById('seriesSongTableCount');
    if (songCount) songCount.textContent = noDoubleEncoreSongs ? stats.songCountNoDoubleEncore : stats.songCount;
    seriesRenderRanking('seriesEncoreTable', noDoubleEncoreEncore ? stats.encoreNoDoubleEncore : stats.encore);
    seriesRenderRanking('seriesDoubleEncoreTable', stats.doubleEncore);
    seriesRenderRanking('seriesOpeningTable', stats.opening);
    seriesRenderRanking('seriesClosingTable', stats.closing);
    document.getElementById('statTotalValue').textContent = stats.overall.total;
    document.getElementById('statTotalLabel').innerHTML = mode === 'shows' ? 'Total Shows' : '<span class="topic-pc">Total Tours/Shows</span><span class="topic-sp">Total Tours</span>';
    document.getElementById('statAvgValue').textContent = stats.overall.avg;
    document.querySelectorAll('[data-count-desc-tours]').forEach(el => {
        el.textContent = el.getAttribute(mode === 'shows' ? 'data-count-desc-shows' : 'data-count-desc-tours');
    });
    // 読み込み直したり共有したりしても同じ数え方になるよう、URL の ?count=shows も変える（ページは読み込み直さない）
    const url = new URL(window.location.href);
    if (mode === 'shows') url.searchParams.set('count', 'shows'); else url.searchParams.delete('count');
    history.replaceState(history.state, '', url.toString());
}
// チェックは入れ替わっても効くように、ページ全体で受ける
document.addEventListener('change', function (event) {
    if (['countByShows', 'excludeDoubleEncoreSongs', 'excludeDoubleEncoreEncore'].includes(event.target.id)) seriesUpdateCountMode();
});

// フェスのシリーズのアーティストのタブ：曲のページのタブと同じく、読み込まずに切り替える。
// ほかのアーティストの中身はページに入れてある（<template data-series-artist>）ので、押したらそれと入れ替えるだけ。
// 開いているタブ（?stats_tab=）と公演数統計（?count=shows）はそのまま。中身が無いアーティスト（Stats を出せない）は普通に開く
const seriesArtistPanels = {};
document.querySelectorAll('template[data-series-artist]').forEach(function (template) {
    seriesArtistPanels[template.dataset.seriesArtist] = template.innerHTML;
});
(function () {
    const active = document.querySelector('.series-artist-tabs a.is-active');
    if (active) seriesArtistPanels[active.dataset.seriesArtist] = document.getElementById('seriesStatsBody').innerHTML;
})();
function seriesShowArtist(key, href, push) {
    const html = seriesArtistPanels[key];
    const current = new URL(window.location.href);
    const next = new URL(href, window.location.origin);
    ['stats_tab', 'count'].forEach(function (name) {
        const value = current.searchParams.get(name);
        if (value) next.searchParams.set(name, value); else next.searchParams.delete(name);
    });
    if (html === undefined) { window.location.href = next.toString(); return; }
    const body = document.getElementById('seriesStatsBody');
    body.innerHTML = html;
    // 中のスクリプト（休眠曲の切り替えなど）を動かし直す
    body.querySelectorAll('script:not([type="application/json"])').forEach(function (old) {
        const script = document.createElement('script');
        script.textContent = old.textContent;
        old.replaceWith(script);
    });
    body.querySelectorAll('button.stats-tab-btn').forEach(function (btn) {
        btn.addEventListener('click', function () { showStatsTab(btn.dataset.statsTab); });
    });
    if (push) history.pushState(null, '', next.toString());
    // 公演数統計は、いまの選択に合わせて描き直す
    const byShows = document.getElementById('countByShows');
    const wantShows = next.searchParams.get('count') === 'shows';
    if (byShows && byShows.checked !== wantShows) {
        byShows.checked = wantShows;
        seriesUpdateCountMode();
    }
    const tab = next.searchParams.get('stats_tab');
    if (tab && body.querySelector('button.stats-tab-btn[data-stats-tab="' + tab + '"]')) showStatsTab(tab);
}
document.addEventListener('click', function (event) {
    const link = event.target.closest('.series-artist-tabs a[data-series-artist]');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
    event.preventDefault();
    if (!link.classList.contains('is-active')) seriesShowArtist(link.dataset.seriesArtist, link.href, true);
});
// 戻る・進むでも、そのアーティストに切り替える
window.addEventListener('popstate', function () {
    const tabs = Array.from(document.querySelectorAll('.series-artist-tabs a[data-series-artist]'));
    if (!tabs.length) return;
    const artist = new URL(window.location.href).searchParams.get('artist');
    const link = tabs.find(function (a) { return a.dataset.seriesArtist === artist; }) || tabs[0];
    seriesShowArtist(link.dataset.seriesArtist, window.location.href, false);
});
</script>
@endsection
