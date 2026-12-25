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
@once
<style>
    /* 形・色・下の間は Setlists の段のタブ（.setlist-row-tab-btn）と同じ */
    .live-analyze-tabs { margin: -16px 0 14px !important; } /* 上のタブとの間も段のタブと同じになるよう、Analyze の中身の上の余白の差（4px）を引く */
    .live-analyze-tab-btn { padding: 5px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 500; font-family: inherit; cursor: pointer; border: 1px solid #c3cbf3; background: white; color: #667eea; }
    .live-analyze-tab-btn.is-active { border-color: #667eea; background: #eef0fd; }
    [data-analyze-panel][hidden] { display: none !important; }
</style>
<script>
(function () {
    // 選んだタブ（General / Personal）はブラウザに覚えておき、ほかのライブのページでも同じタブで開く
    function openAnalyze(key) {
        var btn = document.querySelector('.live-analyze-tab-btn[data-analyze-tab="' + key + '"]');
        if (!btn) return;
        document.querySelectorAll('.live-analyze-tab-btn').forEach(function (other) { other.classList.toggle('is-active', other === btn); });
        document.querySelectorAll('[data-analyze-panel]').forEach(function (panel) { panel.hidden = panel.getAttribute('data-analyze-panel') !== key; });
    }
    try { var saved = localStorage.getItem('liveAnalyzeTab'); if (saved) openAnalyze(saved); } catch (e) {}
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.live-analyze-tab-btn');
        if (!btn) return;
        var key = btn.getAttribute('data-analyze-tab');
        openAnalyze(key);
        try { localStorage.setItem('liveAnalyzeTab', key); } catch (err) {}
    });
})();
</script>
@endonce
