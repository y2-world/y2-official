@extends('layouts.app')
@section('title', 'Yuki Official - 参加記録を編集')

@section('content')
    {{-- カバー写真があれば、投稿ページと同じく見出しの背景に出す（選び直すと、その場でこの見出しにも出す） --}}
    <div class="database-hero database-hero--detail cover-zoomable{{ $attendance->cover_image_url ? ' has-cover-image' : '' }}" id="editHero"
        @if ($attendance->cover_image_url) style="--cover-image: url('{{ $attendance->cover_image_url }}');" @endif>
        <div class="container">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => $attendance->attendedTour->title ?? '-', 'url' => route('mypage.attendances.show', $attendance)],
                ['label' => '参加記録を編集'],
            ]])
            @php
                $editSetlist = $attendance->attendedSetlist;
                $editTour = $attendance->attendedTour;
            @endphp
            <h1 class="database-title" style="text-align: center;">参加記録を編集</h1>
            <p class="database-subtitle" style="text-align: center;">
                @if ($editTour?->artist){{ $editTour->artist->name }}<br>@endif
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

                <form method="POST" action="{{ route('mypage.attendances.update', $attendance) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    @if (count($scheduleOptions))
                        {{-- 登録のときと同じ、公演日のプルダウン。選んだ公演の日付・会場を送る --}}
                        @php
                            $selectedDate = old('attended_date', $attendance->attended_date?->format('Y-m-d'));
                            $selectedVenue = old('venue', $attendance->venue);
                            // 今の参加日・会場と同じ公演（無ければ選び直してもらう）
                            $selectedIndex = collect($scheduleOptions)->search(fn ($option) => substr((string) $option['date'], 0, 10) === $selectedDate && trim((string) $option['venue']) === trim((string) $selectedVenue));
                        @endphp
                        <input type="hidden" id="attended_date" name="attended_date" value="{{ $selectedDate }}">
                        <input type="hidden" id="venue" name="venue" value="{{ $selectedVenue }}">
                        <div class="mb-3">
                            <label for="schedule_select" class="form-label">参加日・会場を選択</label>
                            <select class="form-control" id="schedule_select" required>
                                <option value="" disabled @selected($selectedIndex === false)>-- 選択してください --</option>
                                @foreach ($scheduleOptions as $index => $option)
                                    <option value="{{ $index }}" data-date="{{ $option['date'] }}" data-venue="{{ $option['venue'] }}" @selected($selectedIndex === $index)>
                                        {{ \Carbon\Carbon::parse($option['date'])->format('Y.m.d') }} {{ $option['venue'] }} {{ \App\Support\PatternTitle::partLabel($option['part'] ?? null) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <script>
                        // 送る参加日・会場は、いつもプルダウンで選ばれている公演のもの（ページを開いたときも）
                        (function () {
                            const select = document.getElementById('schedule_select');
                            const sync = function () {
                                const selected = select.options[select.selectedIndex];
                                if (!selected || selected.value === '') return;
                                document.getElementById('attended_date').value = selected.getAttribute('data-date') || '';
                                document.getElementById('venue').value = selected.getAttribute('data-venue') || '';
                            };
                            select.addEventListener('change', sync);
                            sync();
                        })();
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
                    @include('mypage.attendances._cover_field', ['coverUrl' => $attendance->cover_image_url])
                    <button type="submit" class="btn btn-outline-dark w-100">更新</button>
                </form>

                {{-- 参加記録の削除（コメント・評価も一緒に消える） --}}
                <form method="POST" action="{{ route('mypage.attendances.destroy', $attendance) }}" style="margin-top: 12px;"
                    onsubmit="return confirm('この参加記録を削除しますか？');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger w-100">削除</button>
                </form>

                {{-- 参加記録のページへ戻る（参加記録のページの Back と同じ見た目） --}}
                <div style="text-align: center; margin-top: 1.5rem;">
                    <a href="{{ route('mypage.attendances.show', $attendance) }}" style="color: #888; font-size: 0.9rem;">
                        <i class="fa-solid fa-arrow-left"></i> Back
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection
