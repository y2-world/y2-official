@php
    // 番号は古いものから 1, 2, 3 …。新しい順のときは大きい番号から数え下げ、古い順（?order=old）のときは 1 から数え上げる
    $ascending = ($order ?? 'new') === 'old';
    $startNumber = $ascending
        ? ($setlists->currentPage() - 1) * $setlists->perPage() + 1
        : $totalCount - ($setlists->currentPage() - 1) * $setlists->perPage();
@endphp
@foreach ($setlists as $index => $setlist)
    @include('sl_setlists._card', [
        'setlistId' => $setlist->id, 'date' => $setlist->date, 'number' => $ascending ? $startNumber + $index : $startNumber - $index,
        'title' => $setlist->title, 'url' => route('setlists.show', $setlist->id),
        'artistName' => request('type') != 2 && !$setlist->fes && $setlist->artist_id && $setlist->artist ? $setlist->artist->name : null,
        'artistUrl' => $setlist->artist_id ? url('/setlists/artists', $setlist->artist_id) : null,
        'venue' => $setlist->venue,
    ])
@endforeach
