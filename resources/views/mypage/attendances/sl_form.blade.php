@extends('layouts.app')
@section('title', 'Yuki Official - 参加記録を追加')

{{-- Database にライブが無い公演（Yuki 本人）：Yuki's Setlists の公演のまま投稿する。参加日・会場は Yuki's Setlists の公演のもの --}}
@section('content')
    <div class="database-hero database-hero--detail manage-page">
        <div class="container">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => '参加記録を追加', 'url' => route('mypage.attendances.create', ['date' => $date])],
                ['label' => $setlist->title],
            ]])
            <p class="database-subtitle" style="text-align: center; margin-bottom: 0;">参加記録を追加</p>
            <p class="database-subtitle" style="text-align: center; margin-bottom: 0;">{{ $label ?? $artist->name }}</p>
            <h1 class="database-title" style="text-align: center;">{{ $setlist->title }}</h1>
            {{-- これからの公演は参加予定（公演日からは Yuki's Setlists のセトリがそのまま出る） --}}
            @if ($date > now()->toDateString())
                <p class="database-subtitle" style="text-align: center;">参加予定</p>
            @endif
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

                <form method="POST" action="{{ route('mypage.attendances.sl_store') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="sl_setlist_id" value="{{ $setlist->id }}">
                    <input type="hidden" name="sl_artist_id" value="{{ $artist->id }}">
                    @if (!empty($label))
                        <input type="hidden" name="sl_label" value="{{ $label }}">
                    @endif
                    <div class="mb-3">
                        <label class="form-label">参加日</label>
                        <div class="form-control" style="background-color: #f8f9fa;">{{ \Carbon\Carbon::parse($date)->format('Y.m.d') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">会場</label>
                        <div class="form-control" style="background-color: #f8f9fa;">{{ $setlist->venue }}</div>
                    </div>
                    {{-- カバー写真（あとから編集でも付けられる） --}}
                    @include('mypage.attendances._cover_field')
                    <button type="submit" class="btn btn-outline-dark w-100">登録</button>
                </form>
                @include('mypage.attendances._back')
            </div>
        </div>
    </div>
@endsection
