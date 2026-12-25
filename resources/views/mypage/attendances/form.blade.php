@extends('layouts.app')
@section('title', 'Yuki Official - 参加日・会場を入力')

@section('content')
    <div class="database-hero database-hero--detail manage-page">
        <div class="container">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => '参加記録を追加', 'url' => route('mypage.attendances.create')],
                ['label' => $tour->artist->name, 'url' => route('mypage.attendances.tours', $kind . '-' . $tour->artist->id)],
                ['label' => $tour->title, 'url' => route('mypage.attendances.setlists', $kind . '-' . $tour->id)],
                ['label' => '参加日・会場を入力'],
            ]])
            <p class="database-subtitle" style="text-align: center; margin-bottom: 0;">参加記録を追加</p>
            <p class="database-subtitle" style="text-align: center; margin-bottom: 0;">{{ $tour->artist->name }}</p>
            <h1 class="database-title" style="text-align: center;">{{ $tour->title }}</h1>
            {{-- パターンの最初と最後の公演日（「6.13-12.3」）とタイトル。公演日はすぐ下で選ぶので、全部は並べない --}}
            @if ($setlist && \App\Support\PatternTitle::rangeLines($setlist))
                <p class="database-subtitle" style="text-align: center; margin-bottom: 0;">{!! implode('<br>', array_map('e', \App\Support\PatternTitle::rangeLines($setlist))) !!}</p>
            @endif
            <p class="database-subtitle" style="text-align: center;">{{ !empty($planned) ? '参加予定：参加日・会場を入力' : ($attachTarget ? '参加予定にセットリストを追加' : '参加日・会場を入力') }}</p>
        </div>
    </div>

    <div class="container database-content">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                @if ($errors->any())
                    <div class="alert alert-danger">
                        <ul style="margin-bottom: 0; padding-left: 20px;">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($attachTarget)
                    {{-- 参加予定にセットリストを付ける：参加日・会場は参加予定で決めたものをそのまま使う --}}
                    <form method="POST" action="{{ route('mypage.attendances.store') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="setlist_id" value="{{ $setlistId }}">
                        <input type="hidden" name="attended_date" value="{{ $attachTarget->attended_date?->format('Y-m-d') }}">
                        <input type="hidden" name="venue" value="{{ $attachTarget->venue }}">
                        @foreach ($selectedDailySongs ?? [] as $songUuid)
                            <input type="hidden" name="selected_daily_songs[]" value="{{ $songUuid }}">
                        @endforeach
                        <div class="mb-3">
                            <label class="form-label">参加日</label>
                            <div class="form-control" style="background-color: #f8f9fa;">{{ $attachTarget->attended_date?->format('Y.m.d') }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">会場</label>
                            <div class="form-control" style="background-color: #f8f9fa;">{{ $attachTarget->venue }}</div>
                        </div>
                        <button type="submit" class="btn btn-outline-dark w-100">セットリストを追加</button>
                    </form>
                @elseif (count($scheduleOptions) === 1)
                    <form method="POST" action="{{ route('mypage.attendances.store') }}" enctype="multipart/form-data">
                        @csrf
                        @if (!empty($planned))
                            <input type="hidden" name="planned_tour_id" value="{{ $tourId }}">
                        @else
                            <input type="hidden" name="setlist_id" value="{{ $setlistId }}">
                        @endif
                        <input type="hidden" name="attended_date" value="{{ $scheduleOptions[0]['date'] }}">
                        <input type="hidden" name="venue" value="{{ $scheduleOptions[0]['venue'] }}">
                        @if (!empty($planned))
                            {{-- 参加予定は回（1部・2部など）も残す。公演日になったら、この回のセットリストを付ける --}}
                            <input type="hidden" name="attended_part" value="{{ $scheduleOptions[0]['part'] ?? '' }}">
                        @endif
                        @foreach ($selectedDailySongs ?? [] as $songUuid)
                            <input type="hidden" name="selected_daily_songs[]" value="{{ $songUuid }}">
                        @endforeach
                        <div class="mb-3">
                            <label class="form-label">参加日</label>
                            <div class="form-control" style="background-color: #f8f9fa;">{{ \Carbon\Carbon::parse($scheduleOptions[0]['date'])->format('Y.m.d') }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">会場</label>
                            <div class="form-control" style="background-color: #f8f9fa;">{{ $scheduleOptions[0]['venue'] }}</div>
                        </div>
                        {{-- カバー写真（あとから編集でも付けられる） --}}
                        @include('mypage.attendances._cover_field')
                        <button type="submit" class="btn btn-outline-dark w-100">登録</button>
                    </form>
                @elseif (count($scheduleOptions) > 1)
                    <form method="POST" action="{{ route('mypage.attendances.store') }}" enctype="multipart/form-data">
                        @csrf
                        @if (!empty($planned))
                            <input type="hidden" name="planned_tour_id" value="{{ $tourId }}">
                        @else
                            <input type="hidden" name="setlist_id" value="{{ $setlistId }}">
                        @endif
                        <input type="hidden" id="attended_date" name="attended_date" value="{{ old('attended_date') }}">
                        <input type="hidden" id="venue" name="venue" value="{{ old('venue') }}">
                        @if (!empty($planned))
                            {{-- 参加予定は回（1部・2部など）も残す。公演日になったら、この回のセットリストを付ける --}}
                            <input type="hidden" id="attended_part" name="attended_part" value="{{ old('attended_part') }}">
                        @endif
                        @foreach ($selectedDailySongs ?? [] as $songUuid)
                            <input type="hidden" name="selected_daily_songs[]" value="{{ $songUuid }}">
                        @endforeach
                        <div class="mb-3">
                            <label for="schedule_select" class="form-label">参加日・会場を選択</label>
                            <select class="form-control" id="schedule_select" required>
                                <option value="" selected disabled>-- 選択してください --</option>
                                @foreach ($scheduleOptions as $index => $option)
                                    <option value="{{ $index }}" data-date="{{ $option['date'] }}" data-venue="{{ $option['venue'] }}" data-part="{{ $option['part'] ?? '' }}">
                                        {{ \Carbon\Carbon::parse($option['date'])->format('Y.m.d') }} {{ $option['venue'] }} {{ \App\Support\PatternTitle::partLabel($option['part'] ?? null) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        {{-- カバー写真（あとから編集でも付けられる） --}}
                        @include('mypage.attendances._cover_field')
                        <button type="submit" class="btn btn-outline-dark w-100">登録</button>
                    </form>
                    <script>
                    document.getElementById('schedule_select').addEventListener('change', function (e) {
                        const selected = e.target.options[e.target.selectedIndex];
                        document.getElementById('attended_date').value = selected.getAttribute('data-date') || '';
                        document.getElementById('venue').value = selected.getAttribute('data-venue') || '';
                        var part = document.getElementById('attended_part');
                        if (part) part.value = selected.getAttribute('data-part') || '';
                    });
                    </script>
                @else
                    <form method="POST" action="{{ route('mypage.attendances.store') }}" enctype="multipart/form-data">
                        @csrf
                        @if (!empty($planned))
                            <input type="hidden" name="planned_tour_id" value="{{ $tourId }}">
                        @else
                            <input type="hidden" name="setlist_id" value="{{ $setlistId }}">
                        @endif
                        @foreach ($selectedDailySongs ?? [] as $songUuid)
                            <input type="hidden" name="selected_daily_songs[]" value="{{ $songUuid }}">
                        @endforeach
                        <div class="mb-3">
                            <label for="attended_date" class="form-label">参加日</label>
                            <input type="date" class="form-control" id="attended_date" name="attended_date" value="{{ old('attended_date', $defaultAttendedDate) }}" required>
                        </div>
                        <div class="mb-3">
                            <label for="venue" class="form-label">会場</label>
                            <input type="text" class="form-control" id="venue" name="venue" value="{{ old('venue', $tour->venue ?? '') }}" required>
                        </div>
                        {{-- カバー写真（あとから編集でも付けられる） --}}
                        @include('mypage.attendances._cover_field')
                        <button type="submit" class="btn btn-outline-dark w-100">登録</button>
                    </form>
                @endif
                @include('mypage.attendances._back')
            </div>
        </div>
    </div>
@endsection
