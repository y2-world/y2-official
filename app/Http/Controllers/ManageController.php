<?php

namespace App\Http\Controllers;

use App\Models\UserArtist;
use App\Models\UserConcert;
use App\Models\UserSetlist;
use App\Models\UserSong;
use App\Support\JapaneseNameSorter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * 「Manage My Artists & Setlists」画面。
 * ユーザー登録データ（user_artists/user_concerts/user_setlists/user_songs）は
 * 誰でも閲覧・追加できるが、削除と楽曲の並べ替えは作成した本人だけができる
 * （間違って登録した場合の取り消し手段という位置づけ）。
 */
class ManageController extends Controller
{
    // 自分が作成したアーティスト一覧
    public function index()
    {
        $user = Auth::guard('external')->user();

        $artists = JapaneseNameSorter::sortBy(
            UserArtist::where('external_user_id', $user->id)
                ->withCount(['concerts', 'songs'])
                ->get()
        );

        return view('mypage.manage.index', compact('artists'));
    }

    // 新しいアーティストを追加する
    public function storeArtist(Request $request)
    {
        $userId = Auth::guard('external')->id();

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $artist = UserArtist::create([
            'external_user_id' => $userId,
            'name' => $request->input('name'),
        ]);

        return redirect()->route('mypage.manage.artist', $artist->id);
    }

    // アーティスト詳細（入り口）：「曲を管理」「ツアーを管理」への案内のみ
    public function artist($artistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $songsCount = UserSong::where('user_artist_id', $artistId)->count();
        $concertsCount = UserConcert::where('user_artist_id', $artistId)->count();
        $setlistsCount = UserSetlist::whereIn('user_concert_id', UserConcert::where('user_artist_id', $artistId)->pluck('id'))->count();

        $singlesCount = \App\Models\UserSingle::where('user_artist_id', $artistId)->count();
        $albumsCount = \App\Models\UserAlbum::where('user_artist_id', $artistId)->count();

        return view('mypage.manage.artist', compact('artist', 'songsCount', 'concertsCount', 'setlistsCount', 'singlesCount', 'albumsCount'));
    }

    // アーティスト名のインライン編集（曲名編集と同じUI・Ajaxパターン）
    public function updateArtist(Request $request, $artistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            if ($request->wantsJson()) {
                return response()->json(['error' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $artist->update(['name' => $request->input('name')]);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'アーティスト名を変更しました。', 'name' => $artist->name]);
        }

        return redirect()->route('mypage.manage.artist', $artistId)->with('success', 'アーティスト名を変更しました。');
    }

    // 曲一覧画面（並べ替え・削除・追加）
    public function songs($artistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $songs = UserSong::where('user_artist_id', $artistId)->orderBy('sort_order')->get();

        return view('mypage.manage.songs', compact('artist', 'songs'));
    }

    // ツアー一覧画面（削除）
    public function concerts($artistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $concerts = UserConcert::where('user_artist_id', $artistId)
            ->withCount('setlists')
            ->orderByDesc('date1')
            ->orderByDesc('id')
            ->get();

        return view('mypage.manage.concerts', compact('artist', 'concerts'));
    }

    // ツアーの画面の「全セットリスト登録済」。チェックしたアーティストだけ、スタンプ帳に未演奏の背景を出す
    // 公開（公式のアーティストと同じ）。外すと、作った本人にしか見せない
    public function updateVisible(Request $request, $artistId)
    {
        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === Auth::guard('external')->id(), 403);

        $artist->update(['visible' => $request->boolean('visible') ? 1 : 0]);

        if ($request->wantsJson()) {
            return response()->json(['message' => $artist->visible ? '公開しました。' : '非公開にしました。']);
        }

        return back();
    }

    public function updateSetlistsComplete(Request $request, $artistId)
    {
        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === Auth::guard('external')->id(), 403);

        $artist->update(['setlists_complete' => $request->boolean('setlists_complete')]);

        return back();
    }

    // ツアー・ライブ情報だけを登録する（参加記録やセットリストは無しでもよい）。
    // 「行ってはいないが情報としては知っているツアー」をデータベースに残したいケース向け。
    public function storeConcert(Request $request, $artistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'date1' => ['required', 'date'],
            'date2' => ['nullable', 'date', 'after:date1'],
            'schedule' => ['nullable', 'string', 'max:10000'],
        ], ['date2.after' => '終了日は開始日より後の日にしてください。1日だけのときは空にしてください。']);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $data = $validator->validated();

        UserConcert::create([
            'external_user_id' => $userId,
            'user_artist_id' => $artist->id,
            'title' => $data['title'],
            'type' => UserConcert::typeFromRequest($request),
            'date1' => $data['date1'],
            'date2' => $data['date2'] ?? null,
            'schedule' => filled($data['schedule'] ?? null) ? trim($data['schedule']) : null,
        ]);

        return redirect()->route('mypage.manage.concerts', $artistId)->with('success', 'ツアーを追加しました。');
    }

    // ツアー配下のセットリストパターン一覧画面（削除）
    public function setlists($artistId, $concertId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $concert = UserConcert::where('user_artist_id', $artistId)->findOrFail($concertId);

        $setlists = UserSetlist::where('user_concert_id', $concertId)
            ->orderBy('order_no')
            ->get();

        return view('mypage.manage.setlists', compact('artist', 'concert', 'setlists'));
    }

    // セットリストパターンの追加・編集のページ（パターンごとの個別ページ）
    public function createSetlist($artistId, $concertId)
    {
        return $this->setlistForm($artistId, $concertId, null);
    }

    public function editSetlist($artistId, $concertId, $setlistId)
    {
        return $this->setlistForm($artistId, $concertId, $setlistId);
    }

    private function setlistForm($artistId, $concertId, $setlistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $concert = UserConcert::where('user_artist_id', $artistId)->findOrFail($concertId);
        $setlist = $setlistId ? UserSetlist::where('user_concert_id', $concertId)->findOrFail($setlistId) : null;
        abort_if($setlist && $setlist->external_user_id !== $userId, 403);

        $songTitles = UserSong::where('user_artist_id', $artistId)->orderBy('sort_order')->pluck('title', 'id');
        // 追加のときは、本編・アンコールに1行ずつ空の行を出す
        $setlistRows = $setlist ? UserSetlist::inputRowsFromItems($setlist->setlist ?? [], $songTitles) : [['title' => '', 'alternative_title' => '']];
        $encoreRows = $setlist ? UserSetlist::inputRowsFromItems($setlist->encore ?? [], $songTitles) : [['title' => '', 'alternative_title' => '']];

        return view('mypage.manage.setlist_form', compact('artist', 'concert', 'setlist', 'songTitles', 'setlistRows', 'encoreRows'));
    }

    // 新しいセットリストパターンを、曲目データと一緒に作成する（「＋」ボタン自体は保存せず、
    // その場で開いた曲目編集フォームの「保存」を押した時点で初めてDBに書き込む）。
    public function storeSetlist(Request $request, $artistId, $concertId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $concert = UserConcert::where('user_artist_id', $artistId)->findOrFail($concertId);

        $validator = Validator::make($request->all(), [
            'subtitle' => ['nullable', 'string', 'max:255'],
            'setlist' => ['array'],
            'setlist.*' => ['nullable', 'string', 'max:255'],
            'encore' => ['array'],
            'encore.*' => ['nullable', 'string', 'max:255'],
            // 曲ごとの別表記（setlist / encore と同じ並び）。曲名が空で別表記だけならカバーなど
            'setlist_alt' => ['array'],
            'setlist_alt.*' => ['nullable', 'string', 'max:255'],
            'encore_alt' => ['array'],
            'encore_alt.*' => ['nullable', 'string', 'max:255'],
        ]);

        // 0曲のパターンは作らせない（曲名か別表記を1つ以上）
        $validator->after(function ($validator) use ($request) {
            if (!UserSetlist::inputHasSong($request->all())) {
                $validator->errors()->add('setlist', '曲を1曲以上入力してください。');
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $nextOrderNo = (UserSetlist::where('user_concert_id', $concert->id)->max('order_no') ?? 0) + 1;
        UserSetlist::create([
            'user_concert_id' => $concert->id,
            'external_user_id' => $userId,
            'order_no' => $nextOrderNo,
            'row' => 1,
            'subtitle' => $request->input('subtitle') ?: null,
            'setlist' => UserSetlist::itemsFromInput((int) $artistId, $request->input('setlist', []), $request->input('setlist_alt', [])),
            'encore' => UserSetlist::itemsFromInput((int) $artistId, $request->input('encore', []), $request->input('encore_alt', [])),
        ]);

        return redirect()->route('mypage.manage.setlists', [$artistId, $concertId])->with('success', 'セットリストパターンを追加しました。');
    }

    // セットリストパターンの曲目を編集（setlist_create画面と同じ形式のtitle配列を受け取る）
    public function updateSetlist(Request $request, $artistId, $concertId, $setlistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $concert = UserConcert::where('user_artist_id', $artistId)->findOrFail($concertId);
        $setlist = UserSetlist::where('user_concert_id', $concertId)->findOrFail($setlistId);
        abort_unless($setlist->external_user_id === $userId, 403);

        $validator = Validator::make($request->all(), [
            'subtitle' => ['nullable', 'string', 'max:255'],
            'setlist' => ['array'],
            'setlist.*' => ['nullable', 'string', 'max:255'],
            'encore' => ['array'],
            'encore.*' => ['nullable', 'string', 'max:255'],
            // 曲ごとの別表記（setlist / encore と同じ並び）。曲名が空で別表記だけならカバーなど
            'setlist_alt' => ['array'],
            'setlist_alt.*' => ['nullable', 'string', 'max:255'],
            'encore_alt' => ['array'],
            'encore_alt.*' => ['nullable', 'string', 'max:255'],
        ]);

        // 0曲のパターンは作らせない（曲名か別表記を1つ以上）
        $validator->after(function ($validator) use ($request) {
            if (!UserSetlist::inputHasSong($request->all())) {
                $validator->errors()->add('setlist', '曲を1曲以上入力してください。');
            }
        });

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $setlist->update([
            'subtitle' => $request->input('subtitle') ?: null,
            'setlist' => UserSetlist::itemsFromInput((int) $artistId, $request->input('setlist', []), $request->input('setlist_alt', [])),
            'encore' => UserSetlist::itemsFromInput((int) $artistId, $request->input('encore', []), $request->input('encore_alt', [])),
        ]);

        return redirect()->route('mypage.manage.setlists', [$artistId, $concertId])->with('success', 'セットリストを更新しました。');
    }

    // ツアー情報（タイトル・開催期間）の編集
    public function updateConcert(Request $request, $artistId, $concertId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $concert = UserConcert::where('user_artist_id', $artistId)->findOrFail($concertId);
        abort_unless($concert->external_user_id === $userId, 403);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'date1' => ['nullable', 'date'],
            'date2' => ['nullable', 'date', 'after:date1'],
            'schedule' => ['nullable', 'string', 'max:10000'],
        ], ['date2.after' => '終了日は開始日より後の日にしてください。1日だけのときは空にしてください。']);

        if ($validator->fails()) {
            if ($request->wantsJson()) {
                return response()->json(['error' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $concert->update([
            'title' => $request->input('title'),
            'date1' => $request->input('date1') ?: null,
            'date2' => $request->input('date2') ?: null,
            'schedule' => filled($request->input('schedule')) ? trim($request->input('schedule')) : null,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'ツアー情報を更新しました。']);
        }

        return redirect()->route('mypage.manage.setlists', [$artistId, $concertId])->with('success', 'ツアー情報を更新しました。');
    }

    // 楽曲を追加（並べ替えとは独立して、セトリを介さずに直接曲だけ登録したい場合用）
    public function storeSong(Request $request, $artistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $title = $request->input('title');
        $duplicate = UserSong::where('user_artist_id', $artistId)
            ->whereRaw('LOWER(title) = LOWER(?)', [$title])
            ->exists();

        if ($duplicate) {
            return back()->withErrors(['title' => 'この曲名は既に登録されています。'])->withInput();
        }

        $song = UserSong::create([
            'user_artist_id' => $artistId,
            'title' => $title,
            'sort_order' => (UserSong::where('user_artist_id', $artistId)->max('sort_order') ?? -1) + 1,
        ]);

        return redirect()->route('mypage.manage.songs', $artistId)->with('success', '曲を追加しました。');
    }

    // 楽曲名の編集（インライン編集からのAjaxで呼ばれる想定。JSONで結果を返す）
    public function updateSong(Request $request, $artistId, $songId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $song = UserSong::where('user_artist_id', $artistId)->findOrFail($songId);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            if ($request->wantsJson()) {
                return response()->json(['error' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $song->update(['title' => $request->input('title')]);

        if ($request->wantsJson()) {
            return response()->json(['message' => '曲名を変更しました。', 'title' => $song->title]);
        }

        return redirect()->route('mypage.manage.songs', $artistId)->with('success', '曲名を変更しました。');
    }

    // 楽曲の並べ替え（Ajax）。songIdsは新しい表示順に並んだUserSong.idの配列。
    public function reorderSongs(Request $request, $artistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $validator = Validator::make($request->all(), [
            'song_ids' => ['required', 'array'],
            'song_ids.*' => ['integer'],
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'invalid request'], 422);
        }

        $songIds = $request->input('song_ids');
        // このアーティストに属さないidが紛れ込んでいないか確認してから並べ替える
        $ownedIds = UserSong::where('user_artist_id', $artistId)->pluck('id')->all();
        abort_unless(count(array_diff($songIds, $ownedIds)) === 0, 403);

        foreach ($songIds as $index => $songId) {
            UserSong::where('id', $songId)->update(['sort_order' => $index]);
        }

        return response()->json(['status' => 'ok']);
    }

    // 楽曲の削除（作成者本人のみ。曲自体には作成者の記録が無いので、
    // アーティストの所有者で判定する＝アーティストを作った人だけが曲も削除できる）
    public function destroySong(Request $request, $artistId, $songId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $song = UserSong::where('user_artist_id', $artistId)->findOrFail($songId);
        $song->delete();

        if ($request->wantsJson()) {
            return response()->json(['message' => '曲を削除しました。']);
        }

        return redirect()->route('mypage.manage.songs', $artistId)->with('success', '曲を削除しました。');
    }

    // アーティストの削除（配下のツアー・セットリストパターンも連鎖削除される）
    public function destroyArtist(Request $request, $artistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $artist->delete();

        if ($request->wantsJson()) {
            return response()->json(['message' => 'アーティストを削除しました。']);
        }

        return redirect()->route('mypage.manage.index')->with('success', 'アーティストを削除しました。');
    }

    // ツアーの削除（配下のセットリストパターンも連鎖削除される）
    public function destroyConcert(Request $request, $artistId, $concertId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $concert = UserConcert::where('user_artist_id', $artistId)->findOrFail($concertId);
        abort_unless($concert->external_user_id === $userId, 403);
        $concert->delete();

        if ($request->wantsJson()) {
            return response()->json(['message' => 'ツアーを削除しました。']);
        }

        return redirect()->route('mypage.manage.concerts', $artistId)->with('success', 'ツアーを削除しました。');
    }

    // セットリストパターン単体の削除（そのパターンに紐づく出席記録も一緒に消える）
    public function destroySetlist(Request $request, $artistId, $concertId, $setlistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $setlist = UserSetlist::where('user_concert_id', $concertId)->findOrFail($setlistId);
        abort_unless($setlist->external_user_id === $userId, 403);
        $setlist->delete();

        if ($request->wantsJson()) {
            return response()->json(['message' => 'セットリストを削除しました。']);
        }

        // パターンの編集ページから削除したときは、パターンの一覧へ戻る
        return redirect()->route('mypage.manage.setlists', [$artistId, $concertId])->with('success', 'セットリストパターンを削除しました。');
    }

    // セットリストパターンの並べ替え（曲の並べ替えと同じ、上下ボタン→order_no一括更新のAjax）
    public function reorderSetlists(Request $request, $artistId, $concertId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $validator = Validator::make($request->all(), [
            'setlist_ids' => ['required', 'array'],
            'setlist_ids.*' => ['integer'],
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'invalid request'], 422);
        }

        $setlistIds = $request->input('setlist_ids');
        $ownedIds = UserSetlist::where('user_concert_id', $concertId)->pluck('id')->all();
        abort_unless(count(array_diff($setlistIds, $ownedIds)) === 0, 403);

        foreach ($setlistIds as $index => $setlistId) {
            UserSetlist::where('id', $setlistId)->update(['order_no' => $index]);
        }

        return response()->json(['status' => 'ok']);
    }

    // セットリストパターンの複製（曲目・パターン名をそのままコピーした新しいパターンを末尾に追加する）
    public function duplicateSetlist(Request $request, $artistId, $concertId, $setlistId)
    {
        $userId = Auth::guard('external')->id();

        $artist = UserArtist::findOrFail($artistId);
        abort_unless($artist->external_user_id === $userId, 403);

        $concert = UserConcert::where('user_artist_id', $artistId)->findOrFail($concertId);
        $original = UserSetlist::where('user_concert_id', $concertId)->findOrFail($setlistId);

        $nextOrderNo = (UserSetlist::where('user_concert_id', $concert->id)->max('order_no') ?? 0) + 1;
        $copy = UserSetlist::create([
            'user_concert_id' => $concert->id,
            'external_user_id' => $userId,
            'order_no' => $nextOrderNo,
            'row' => $original->row,
            // パターン名は複製元と同じままだと区別がつきにくいため、複製時は空にする（曲目のみコピー）。
            'subtitle' => null,
            'setlist' => $original->setlist,
            'encore' => $original->encore,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'セットリストパターンを複製しました。', 'redirect' => route('mypage.manage.setlists.edit', [$artistId, $concertId, $copy->id])]);
        }

        // 複製したパターンの編集ページを開く
        return redirect()->route('mypage.manage.setlists.edit', [$artistId, $concertId, $copy->id])->with('success', 'セットリストパターンを複製しました。');
    }
}
