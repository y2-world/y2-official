{{-- 同じ会場（別名の組）の書き方を1つの行の中に並べる。1行目が会場名 --}}
<div class="fi-ta-text px-3 py-4 text-sm">
    @foreach (\App\Filament\Resources\VenuePrefectureResource::members($getRecord(), $getLivewire()) as $member)
        <div class="venue-line truncate {{ $loop->first ? 'text-gray-950 dark:text-white' : 'text-gray-500 dark:text-gray-400' }}" title="{{ $member['venue'] }}">{{ $member['venue'] }}</div>
    @endforeach
</div>
