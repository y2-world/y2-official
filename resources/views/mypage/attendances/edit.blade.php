@extends('layouts.app')
@section('title', 'Yuki Official - セットリストを編集')

@section('content')
    <div class="database-hero database-hero--detail">
        <div class="container">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => $attendance->attendedTour->title ?? '-', 'url' => route('mypage.attendances.show', $attendance)],
                ['label' => 'セットリストを編集'],
            ]])
            @php
                $editSetlist = $attendance->attendedSetlist;
                $editTour = $attendance->attendedTour;
            @endphp
            <h1 class="database-title" style="text-align: center;">セットリストを編集</h1>
            <p class="database-subtitle" style="text-align: center;">
                {{ $editTour->title ?? '-' }}
                {{-- パターンは、最初と最後の公演日（「6.13-12.3」）とタイトルだけ（参加日・会場の入力画面と同じ） --}}
                @if ($editSetlist && \App\Support\PatternTitle::rangeLines($editSetlist))
                    <br>{!! implode('<br>', array_map('e', \App\Support\PatternTitle::rangeLines($editSetlist))) !!}
                @endif
            </p>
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

                <form method="POST" action="{{ route('mypage.attendances.update', $attendance) }}">
                    @csrf
                    @method('PUT')
                    @if (count($scheduleOptions))
                        {{-- 登録のときと同じ、公演日のプルダウン。選んだ公演の日付・会場を送る --}}
                        @php
                            $selectedDate = old('attended_date', $attendance->attended_date?->format('Y-m-d'));
                            $selectedVenue = old('venue', $attendance->venue);
                        @endphp
                        <input type="hidden" id="attended_date" name="attended_date" value="{{ $selectedDate }}">
                        <input type="hidden" id="venue" name="venue" value="{{ $selectedVenue }}">
                        <div class="mb-3">
                            <label for="schedule_select" class="form-label">参加日・会場を選択</label>
                            <select class="form-control" id="schedule_select" required>
                                @foreach ($scheduleOptions as $index => $option)
                                    <option value="{{ $index }}" data-date="{{ $option['date'] }}" data-venue="{{ $option['venue'] }}"
                                        @selected(substr((string) $option['date'], 0, 10) === $selectedDate && trim((string) $option['venue']) === trim((string) $selectedVenue))>
                                        {{ \Carbon\Carbon::parse($option['date'])->format('Y.m.d') }} {{ $option['venue'] }} {{ \App\Support\PatternTitle::partLabel($option['part'] ?? null) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <script>
                        document.getElementById('schedule_select').addEventListener('change', function (e) {
                            const selected = e.target.options[e.target.selectedIndex];
                            document.getElementById('attended_date').value = selected.getAttribute('data-date') || '';
                            document.getElementById('venue').value = selected.getAttribute('data-venue') || '';
                        });
                        </script>
                    @else
                        <div class="mb-3">
                            <label for="attended_date" class="form-label">参加日</label>
                            <input type="date" class="form-control" id="attended_date" name="attended_date" value="{{ old('attended_date', $attendance->attended_date?->format('Y-m-d')) }}" required>
                        </div>
                        <div class="mb-3">
                            <label for="venue" class="form-label">会場</label>
                            <input type="text" class="form-control" id="venue" name="venue" value="{{ old('venue', $attendance->venue) }}" required>
                        </div>
                    @endif
                    <button type="submit" class="btn btn-outline-dark w-100">更新</button>
                </form>

                {{-- 参加記録の削除（コメント・評価も一緒に消える） --}}
                <form method="POST" action="{{ route('mypage.attendances.destroy', $attendance) }}" style="margin-top: 12px;"
                    onsubmit="return confirm('この参加記録を削除しますか？');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger w-100">削除</button>
                </form>
            </div>
        </div>
    </div>
@endsection
