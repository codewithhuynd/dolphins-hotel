<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\StaffInvitationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class StaffInvitationController extends Controller
{
    private const INVALID_LINK = 'Link mời không hợp lệ hoặc đã hết hạn. Vui lòng liên hệ chủ khách sạn để được gửi lại.';

    public function show(Request $request, string $token)
    {
        return view('auth.staff-invitation', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function accept(Request $request)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'min:8', 'confirmed', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
        ], [
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'password.regex' => 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 số.',
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! $user->isPendingInvitation() || $user->isLocked()) {
            return back()->withErrors(['email' => self::INVALID_LINK]);
        }

        $status = Password::broker(StaffInvitationService::BROKER)->reset(
            $validated,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => now(),
                ])->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => self::INVALID_LINK]);
        }

        return redirect()->route('login')->with(
            'status',
            'Kích hoạt tài khoản thành công! Vui lòng đăng nhập bằng email và mật khẩu bạn vừa tạo.'
        );
    }
}
