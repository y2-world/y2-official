@php
    // 現在ページでの開始番号を計算（逆順用）
    $startNumber = $totalCount - ($setlists->currentPage() - 1) * $setlists->perPage();
@endphp
@foreach ($setlists as $index => $setlist)
    @include('sl_setlists._card', [
        'setlistId' => $setlist->id, 'date' => $setlist->date, 'number' => $startNumber - $index,
        'title' => $setlist->title, 'url' => route('setlists.show', $setlist->id),
        'artistName' => request('type') != 2 && $setlist->artist_id && $setlist->artist ? $setlist->artist->name : null,
        'artistUrl' => $setlist->artist_id ? url('/setlists/artists', $setlist->artist_id) : null,
        'venue' => $setlist->venue,
    ])
@endforeach
