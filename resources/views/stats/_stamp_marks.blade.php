{{-- スタンプ帳のマスに押すスタンプ（Yuki's のスタンプ帳とマイページのスタンプ帳で共通）。
     LIVE・FES・弾き語りのうち2つ以上で聴いた曲は、聴いた順に重ねて押す（stamp_layers。あとで聴いた方が上。先に押した方は少し色あせさせる）。
     重ねるスタンプのずれ方は4通り（曲の id で決める。並べ替えても変わらない） --}}
@php
    $stampLayers = $stamp['stamp_layers'] ?? [];
    $layerLabels = ['live' => 'LIVE でも聴いた', 'fes' => 'フェスでも聴いた', 'hikigatari' => '弾き語り（DOUBLE ENCORE）でも聴いた'];
@endphp
@foreach ($stampLayers ?: [['kind' => null, 'main' => true]] as $order => $layer)
    @if ($layer['main'])
        <div class="stamp-mark {{ $stampLayers ? 'is-stacked' : '' }} {{ $order < count($stampLayers) - 1 ? 'is-older' : '' }}" @if ($stampLayers) style="--stamp-order: {{ $order }};" @endif>
            @if (!empty($stamp['hikigatari_only']))
                {{-- 福山雅治のDOUBLE ENCORE（弾き語り）でしか聴いていない曲 --}}
                <span class="stamp-mark-text" title="弾き語り（DOUBLE ENCORE）でのみ"><i class="fa-solid fa-guitar"></i></span>
            @else
                <span class="stamp-mark-text">{{ $stamp['fes_only'] ? 'FES' : 'LIVE' }}</span>
            @endif
        </div>
    @else
        <div class="stamp-mark is-stacked {{ $order < count($stampLayers) - 1 ? 'is-older' : '' }} stamp-mark-layer stamp-mark-layer-{{ $layer['kind'] }} stamp-mark-layer-p{{ abs((int) ($stamp['song_id'] ?? 0)) % 4 }}" style="--stamp-order: {{ $order }};" title="{{ $layerLabels[$layer['kind']] }}">
            @if ($layer['kind'] === 'hikigatari')
                <span class="stamp-mark-text"><i class="fa-solid fa-guitar"></i></span>
            @else
                <span class="stamp-mark-text">{{ $layer['kind'] === 'fes' ? 'FES' : 'LIVE' }}</span>
            @endif
        </div>
    @endif
@endforeach
