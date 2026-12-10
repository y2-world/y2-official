{{-- Album Progress の1行（順位の列のあと）。$row、$progressTitle（タイトルのHTML。スタンプ帳へのリンク） --}}
<td class="song-title">
    {!! $progressTitle($row) !!}
    @if ($row['date'])<span class="stats-sub">{{ substr($row['date'], 0, 4) }}</span>@endif
</td>
<td class="count-col">{{ $row['heard'] }} / {{ $row['total'] }}</td>
<td class="percentage-col"><span class="count-badge">{{ $row['percent'] }}%</span></td>
