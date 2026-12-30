<?php

namespace App\Http\Controllers;

use App\Models\ExternalUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class ExternalAuthController extends Controller
{
    public function showRegister()
    {
        return view('mypage.auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:external_users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = ExternalUser::create([
            'name' => $data['name'] ?? null,
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        Auth::guard('external')->login($user, true);
        $request->session()->regenerate();
        // 管理画面でログアウトしたあとの「自動で入らない」を解く
        \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget(\App\Http\Middleware\AdminLoginForYuki::OFF_COOKIE));

        return redirect()->route('mypage.index');
    }

    public function showLogin()
    {
        return view('mypage.auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // remember=trueで常にremember_tokenを発行し、セッション有効期限（cookie: SESSION_LIFETIME）が
        // 切れても長期間（Laravel既定で5年）ログイン状態を保つ。頻繁に再ログインを求められる不満への対応。
        if (! Auth::guard('external')->attempt($credentials, true)) {
            return back()->withErrors([
                'email' => 'メールアドレスまたはパスワードが正しくありません。',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();
        // 管理画面でログアウトしたあとの「自動で入らない」を解く
        \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget(\App\Http\Middleware\AdminLoginForYuki::OFF_COOKIE));

        return redirect()->intended(route('mypage.index'));
    }

    public function logout(Request $request)
    {
        Auth::guard('external')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('mypage.login');
    }

    // 設定：$section が無ければ項目の一覧、あればその項目のページ（profile・notifications・password）
    public function showSettings(?string $section = null)
    {
        return view('mypage.settings', ['section' => $section]);
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::guard('external')->user();

        $data = $request->validateWithBag('profile', [
            'name' => ['nullable', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:500'],
            'email' => ['required', 'email', 'max:255', 'unique:external_users,email,' . $user->id],
            'avatar' => ['nullable', 'image', 'max:5120'],
        ]);

        // 管理画面のOfficialProfileResource等と同じ方式（Cloudinary、ULIDでファイル名衝突を避ける）
        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->storeAs(
                'avatars',
                (string) str()->ulid(),
                'cloudinary'
            );
            $data['avatar_url'] = Storage::disk('cloudinary')->url($path);
        }
        unset($data['avatar']);

        $user->update($data);

        return redirect()->route('mypage.settings.section', 'profile')->with('success', 'プロフィールを更新しました。');
    }

    // 通知の設定：チェックした種類だけ受け取る（チェックを外した種類を push_off に入れる）
    public function updateNotifications(Request $request)
    {
        $types = array_keys(\App\Models\ExternalUser::PUSH_TYPES);
        $data = $request->validate([
            'on' => ['nullable', 'array'],
            'on.*' => ['string', 'in:' . implode(',', $types)],
        ]);
        Auth::guard('external')->user()->update(['push_off' => array_values(array_diff($types, $data['on'] ?? []))]);

        return redirect()->route('mypage.settings.section', 'notifications')->with('success', '通知の設定を保存しました。');
    }

    public function updatePassword(Request $request)
    {
        $user = Auth::guard('external')->user();

        $request->validateWithBag('password', [
            'current_password' => ['required'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! Hash::check($request->input('current_password'), $user->password)) {
            return back()->withErrors([
                'current_password' => '現在のパスワードが正しくありません。',
            ], 'password');
        }

        $user->update([
            'password' => Hash::make($request->input('password')),
        ]);

        return redirect()->route('mypage.settings.section', 'password')->with('success', 'パスワードを更新しました。');
    }
}
