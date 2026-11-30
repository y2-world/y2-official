{{-- Not Played Since・Not Listened Since：年数はどの曲も同じ（この公演・ライブから今日まで）なので、Timeline と同じく曲を1つの段にまとめ、年数は1つだけ。
     必要な変数：$rows（song_id・title・version・years）、$icon、$title、$desc、$topicSongLink（_live_stats の）。曲が無ければ出さない --}}
@if (!empty($rows))
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas {{ $icon }}"></i> {{ $title }}
    <span class="section-title-desc">{{ $desc }}</span></h2>
    <div class="stats-table-container">
        <table class="stats-table">
            <thead><tr><th>Songs</th><th class="count-col">Years</th></tr></thead>
            <tbody>
                <tr>
                    <td class="song-title" style="line-height: 1.8;">@foreach ($rows as $row)<div>{!! $topicSongLink($row) !!}</div>@endforeach</td>
                    <td class="count-col"><span class="count-badge">{{ number_format($rows[0]['years'], 1) }}年</span></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
@endif
