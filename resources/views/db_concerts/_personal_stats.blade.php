{{-- ライブのページの Analyze の Personal のタブ（ログインしている人だけ）：参戦歴（このライブのその人の参加記録）と Yet to Hear（このライブで演奏された曲のうち、まだ生で聴いていない曲） --}}
@if (count($personalStats['attendances']))
<div class="live-stats">
<div class="stats-section visible">
    <h2 class="section-title"><i class="fas fa-ticket"></i> Attendance History
    <span class="section-title-desc">このライブの参加記録</span></h2>
    <div class="stats-table-container">
        <table class="stats-table">
            <thead><tr><th>Date</th><th>Venue</th></tr></thead>
            <tbody>
                @foreach ($personalStats['attendances'] as $row)
                <tr>
                    <td style="white-space: nowrap;"><a href="{{ $row['url'] }}" class="stats-link">{{ $row['date'] }}</a></td>
                    <td style="font-size: 0.85em;">@if (!empty($row['venueUrl']))<a href="{{ $row['venueUrl'] }}" class="stats-link">{{ $row['venue'] }}</a>@else{{ $row['venue'] }}@endif @if ($row['planned']) <span style="margin-left: 6px; padding: 2px 10px; border-radius: 10px; background: #ede7f6; color: #764ba2; font-size: 0.7rem; white-space: nowrap;">参加予定</span>@endif</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
</div>
@endif
@if (count($personalStats['yetToHear']))
    @include('mypage.attendances._live_stats', ['liveStats' => ['firstHeard' => [], 'welcomeBack' => [], 'returns' => [], 'debuts' => [], 'yetToHear' => $personalStats['yetToHear']], 'liveStatsSongUrl' => $liveStatsSongUrl, 'liveStatsTourUrl' => $liveStatsTourUrl])
@endif
@include('stats._analyze_tabs_assets')
