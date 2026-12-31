{{-- $setlistModel（DbSetlistまたはUserSetlist 1件）と $songs（該当する曲のコレクション）、
     $kind（'official' または 'user'）を受け取り、曲ごとにカード化して表示する。
     My Pageのセットリスト詳細（1パターンのみ表示）専用。
     $isFromTimeline: Timeline経由（曲詳細ページへリンク。My Live Attendancesタブがデフォルト）か、
     それ以外（My Stats等、自分の参加記録一覧へリンク）かで曲名の遷移先を出し分ける。 --}}
@php
    $setlist = is_array($setlistModel->setlist) ? $setlistModel->setlist : [];
    $encore = is_array($setlistModel->encore) ? $setlistModel->encore : [];
    $isFromTimeline = $isFromTimeline ?? false;
    // ほかの人の参加記録のときは、曲のリンクをその人（投稿者）の記録で開く（['user' => id]。本人なら空）
    $posterParam = $posterParam ?? [];
    $selectedDailySongs = $selectedDailySongs ?? [];

    // 日替わり候補グループ（直前の通常曲1つ + is_dailyが連続する曲群）に属するitemの
    // _uuidを集めておき、selected_daily_songsで選ばれなかった候補を後で除外する。
    $dailyClusterUuids = [];
    if (!empty($selectedDailySongs)) {
        foreach ([$setlist, $encore] as $sectionItems) {
            foreach (groupDailySongClusters($sectionItems) as $cluster) {
                foreach ($cluster['items'] as $clusterItem) {
                    if (isset($clusterItem['_uuid'])) {
                        $dailyClusterUuids[] = $clusterItem['_uuid'];
                    }
                }
            }
        }
    }
@endphp

{{-- アンコールの見出しは、公式データ（DbSetlist）ならツアーのアーティスト、Yuki's Setlists（SlSetlist）ならそのアーティストで決める（福山雅治は ENCORE / DOUBLE ENCORE）。
     曲の番号は、アンコールも本編から続けて数える --}}
@php $number = 0; @endphp
@foreach (\App\Support\EncoreBlocks::sections($setlist, $encore, $setlistModel instanceof \App\Models\DbSetlist ? $setlistModel->tour?->artist_id : ($setlistModel instanceof \App\Models\SlSetlist ? $setlistModel->artist_id : null)) as $section)
    @continue(empty($section['items']))
    @if ($section['label'])
        <div class="setlist-card-section-label">{{ $section['label'] }}</div>
    @endif
    <div class="setlist-card-grid">
        @foreach ($section['items'] as $data)
            @php
                $itemUuid = $data['_uuid'] ?? null;
                $isInDailyCluster = in_array($itemUuid, $dailyClusterUuids, true);

                // 日替わり候補グループに属するitemは、選ばれた1曲だけ通常曲として表示し、
                // 選ばれなかった候補（1曲目の通常曲を含む）はカード自体を出さない。
                if ($isInDailyCluster) {
                    if (!in_array($itemUuid, $selectedDailySongs, true)) {
                        continue;
                    }
                }

                // selected_daily_songsが空（未選択のまま保存された既存データ等）の場合は
                // 選択肢を絞り込めないため、従来通りis_dailyの曲を「番号なし」で表示する。
                $isDaily = empty($selectedDailySongs) && !empty($data['is_daily']);
                $isMedley = !empty($data['medley']);
                $isSkipped = $isDaily || $isMedley;
                if (!$isSkipped) {
                    $number++;
                }

                $featuringType = $data['featuring_type'] ?? 'guest';
                $featuring = $data['featuring'] ?? '';
                $featuringDisplay = $featuring !== '' && $featuringType === 'artist' ? '/ ' . $featuring : $featuring;
                $alternativeTitle = $data['alternative_title'] ?? '';
                $isNumericSong = is_numeric($data['song'] ?? '');

                if ($isNumericSong) {
                    $songModel = $songs->find($data['song']);
                    $title = $alternativeTitle ?: ($songModel->title ?? 'Unknown Song');
                    if ($songModel && $isFromTimeline) {
                        $link = $kind === 'official'
                            ? route('songs.show', array_filter(['id' => $songModel->id, 'tab' => 'mine', 'title' => $alternativeTitle && $alternativeTitle !== $songModel->title ? $alternativeTitle : null]) + $posterParam)
                            : route('mypage.user_songs.show', array_filter(['id' => $songModel->id, 'tab' => 'mine', 'title' => $alternativeTitle && $alternativeTitle !== $songModel->title ? $alternativeTitle : null]) + $posterParam);
                    } elseif ($songModel) {
                        // 別表記で載っている曲は、曲のページもその表記で開く
                        $link = route('mypage.attendances.index', array_filter(['song_id' => $kind . '-' . $songModel->id, 'title' => $alternativeTitle && $alternativeTitle !== $songModel->title ? $alternativeTitle : null, 'user_id' => $posterParam['user'] ?? null]));
                    } else {
                        $link = null;
                    }
                } else {
                    $title = $alternativeTitle ?: $data['song'];
                    // Yuki's Setlists の公演の投稿で、Database の曲につながっていない曲は、Yuki's Setlists のその曲のページへ
                    $link = $data['_link'] ?? null;
                }
            @endphp
            @if ($link)
                <a href="{{ $link }}" class="setlist-card">
            @else
                <div class="setlist-card">
            @endif
                <span class="setlist-card-number" @if ($isSkipped) style="visibility: hidden;" @endif>{{ $isSkipped ? '' : sprintf('%02d', $number) }}</span>
                <span class="setlist-card-title">{{ $title }}</span>
                @if (!empty($featuring))
                    <span class="setlist-card-meta">{{ $featuringDisplay }}</span>
                @endif
            @if ($link)
                </a>
            @else
                </div>
            @endif
        @endforeach
    </div>
@endforeach

{{-- セトリのカードを、スタンプ帳の一覧（Stamp / Hanko の切り替え）と同じく上から順に浮き出させる。ページを開いたときと、Setlists のタブに戻ったとき --}}
@once
<script>
(function () {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    function riseIn() {
        var panel = document.querySelector('[data-live-tab-panel="setlist"]') || document;
        var order = 0;
        panel.querySelectorAll('.setlist-card').forEach(function (card) {
            card.classList.remove('is-rise-in');
            // 曲が多いときに最後の方が出るまで待たされないよう、遅延は頭打ちにする（スタンプ帳と同じ）
            card.style.animationDelay = Math.min(order++, 24) * 40 + 'ms';
            void card.offsetWidth;
            card.classList.add('is-rise-in');
        });
    }
    document.addEventListener('DOMContentLoaded', function () {
        var panel = document.querySelector('[data-live-tab-panel="setlist"]');
        if (!panel || !panel.hidden) riseIn();
    });
    document.addEventListener('live-tab-opened', function (e) {
        if (e.detail === 'setlist') riseIn();
    });
})();
</script>
@endonce
