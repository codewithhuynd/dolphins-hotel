<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Mail\EmailChangeConfirmationMail;
use App\Mail\PasswordChangeConfirmationMail;
use App\Mail\PasswordChangedMail;
use App\Models\PasswordChangeRequest;
use App\Models\User;
use App\Rules\EmailDomainAcceptsMail;
use App\Rules\NotDisposableEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function edit()
    {
        $user = Auth::user();

        return view($user->isStaff() ? 'host.profile.edit' : 'guest.profile.edit', [
            'user' => $user,
        ]);
    }

    private const EMAIL_CHANGE_EXPIRE_MINUTES = 60;

    public function update(Request $request)
    {
        $user = Auth::user();

        $request->merge([
            'full_name' => trim((string) $request->input('full_name')),
            'email' => mb_strtolower(trim((string) $request->input('email'))),
            'phone' => preg_replace('/[\s.\-]/', '', (string) $request->input('phone')),
        ]);

        $rules = [
            'full_name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => [$user->isGuest() ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^(0|\+84)[0-9]{9,10}$/'],
            'birthday' => ['nullable', 'date', 'before_or_equal:today'],
        ];

        if ($user->isGuest()) {
            $rules['email'] = ['bail', 'required', 'email', 'max:255', new NotDisposableEmail, new EmailDomainAcceptsMail,
                Rule::unique('users', 'email')->ignore($user->id)];
        }

        $validated = $request->validate($rules, [
            'full_name.required' => 'Họ và tên không được để trống.',
            'full_name.min' => 'Họ và tên phải có ít nhất 2 ký tự.',
            'full_name.max' => 'Họ và tên không được vượt quá 100 ký tự.',
            'email.required' => 'Email không được để trống.',
            'email.email' => 'Email không hợp lệ.',
            'email.unique' => 'Email này đã được tài khoản khác sử dụng. Vui lòng nhập email khác.',
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'phone.regex' => 'Số điện thoại không hợp lệ. Ví dụ: 0901234567 hoặc +84901234567.',
            'birthday.date' => 'Ngày sinh phải là ngày hợp lệ.',
            'birthday.before_or_equal' => 'Ngày sinh không được lớn hơn ngày hiện tại.',
        ]);

        $newEmail = $validated['email'] ?? $user->email;
        $emailChanged = $newEmail !== $user->email;

        try {
            $user->update([
                'full_name' => $validated['full_name'],
                'phone' => $validated['phone'] ?: null,
                'birthday' => $validated['birthday'] ?? null,
            ]);

            $user->forceFill(['pending_email' => $emailChanged ? $newEmail : null])->save();
        } catch (\Throwable $exception) {
            Log::error('Không cập nhật được hồ sơ.', ['user_id' => $user->id, 'exception' => $exception]);

            return back()->withInput()
                ->with('error', 'Cập nhật thất bại do lỗi hệ thống. Thông tin cũ của bạn được giữ nguyên, vui lòng thử lại sau.');
        }

        if (! $emailChanged) {
            return back()->with('success', 'Cập nhật thông tin cá nhân thành công.');
        }

        return $this->sendEmailChangeLink($user)
            ? back()->with('success', "Đã lưu thông tin. Email mới {$newEmail} sẽ được áp dụng sau khi bạn bấm link xác nhận chúng tôi vừa gửi tới email đó (hiệu lực ".self::EMAIL_CHANGE_EXPIRE_MINUTES.' phút).')
            : back()->with('error', "Đã lưu thông tin nhưng chưa gửi được email xác nhận tới {$newEmail}. Email đăng nhập vẫn là {$user->email}. Vui lòng thử lại sau.");
    }

    private function sendEmailChangeLink(User $user): bool
    {
        $confirmUrl = URL::temporarySignedRoute(
            'profile.email.confirm',
            now()->addMinutes(self::EMAIL_CHANGE_EXPIRE_MINUTES),
            ['user' => $user->id, 'email' => $user->pending_email],
        );

        try {
            Mail::to($user->pending_email)->send(
                new EmailChangeConfirmationMail($user, $confirmUrl, self::EMAIL_CHANGE_EXPIRE_MINUTES)
            );

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Không gửi được email xác nhận đổi email.', ['user_id' => $user->id, 'exception' => $exception]);
            $user->forceFill(['pending_email' => null])->save();

            return false;
        }
    }

    public function confirmEmailChange(Request $request, User $user)
    {
        $email = (string) $request->query('email');
        $redirect = Auth::id() === $user->id ? redirect()->route('profile.edit') : redirect()->route('login');

        if ($user->pending_email === null || $user->pending_email !== $email) {
            return $redirect->with('error', 'Link xác nhận đổi email không còn hiệu lực.');
        }

        if (User::where('email', $email)->whereKeyNot($user->id)->exists()) {
            $user->forceFill(['pending_email' => null])->save();

            return $redirect->with('error', 'Email này vừa được tài khoản khác sử dụng nên không thể đổi. Vui lòng chọn email khác.');
        }

        $user->forceFill([
            'email' => $email,
            'pending_email' => null,
            'email_verified_at' => now(),
        ])->save();

        return $redirect->with(Auth::id() === $user->id ? 'success' : 'status', "Đã đổi email thành {$email}. Từ giờ hãy đăng nhập bằng email mới.");
    }

    public function cancelEmailChange()
    {
        Auth::user()->forceFill(['pending_email' => null])->save();

        return back()->with('success', 'Đã huỷ yêu cầu đổi email.');
    }

    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048',
                'dimensions:min_width=64,min_height=64,max_width=5000,max_height=5000'],
        ], [
            'avatar.required' => 'Vui lòng chọn ảnh đại diện.',
            'avatar.image' => 'File tải lên phải là ảnh.',
            'avatar.mimes' => 'Ảnh đại diện chỉ nhận định dạng JPG, PNG hoặc WEBP.',
            'avatar.max' => 'Ảnh đại diện không được lớn hơn 2MB.',
            'avatar.dimensions' => 'Ảnh đại diện phải có kích thước từ 64x64 đến 5000x5000 pixel.',
        ]);

        $user = Auth::user();
        $oldPath = $user->avatar_path;

        $newPath = $request->file('avatar')->store('avatars', 'public');

        try {
            $user->forceFill(['avatar_path' => $newPath])->save();
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($newPath);
            Log::error('Không cập nhật được ảnh đại diện.', ['user_id' => $user->id, 'exception' => $exception]);

            return back()->with('error', 'Cập nhật ảnh đại diện thất bại. Vui lòng thử lại sau.');
        }

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('success', 'Đã cập nhật ảnh đại diện.');
    }

    public function destroyAvatar()
    {
        $user = Auth::user();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }

        return back()->with('success', 'Đã xoá ảnh đại diện.');
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required'],
            'new_password' => ['required', 'min:8', 'confirmed', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/', 'different:current_password'],
        ], [
            'current_password.required' => 'Vui lòng nhập mật khẩu hiện tại.',
            'new_password.required' => 'Vui lòng nhập mật khẩu mới.',
            'new_password.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
            'new_password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'new_password.regex' => 'Mật khẩu mới phải chứa ít nhất 1 chữ cái và 1 số.',
            'new_password.different' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
        ]);

        $user = Auth::user();

        if (! Hash::check($request->current_password, $user->password)) {
            return back()->withErrors([
                'current_password' => 'Mật khẩu hiện tại không đúng.',
            ])->withInput();
        }

        try {
            $token = Str::random(64);

            $changeRequest = PasswordChangeRequest::create([
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $token),
                'new_password_hash' => Hash::make($request->new_password),
                'expires_at' => now()->addMinutes(15),
            ]);

            Mail::to($user->email)->send(new PasswordChangeConfirmationMail($user, $changeRequest, $token));

            return back()->with('success', 'Vui lòng xác nhận đổi mật khẩu qua email.');
        } catch (\Throwable $e) {
            Log::error('Password change confirmation email failed.', [
                'user_id' => $user->id,
                'email' => $user->email,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $message = config('app.debug')
                ? 'Không thể gửi email xác nhận. Chi tiết: '.$e->getMessage()
                : 'Không thể gửi email xác nhận. Vui lòng thử lại sau.';

            return back()->with('error', $message)->withInput();
        }
    }

    public function confirmPasswordChange(string $token)
    {
        $tokenHash = hash('sha256', $token);

        $changeRequest = PasswordChangeRequest::query()
            ->where('token_hash', $tokenHash)
            ->first();

        if (! $changeRequest) {
            return redirect()->route('login')->with('error', 'Link xác nhận không hợp lệ hoặc đã bị hủy.');
        }

        if (! is_null($changeRequest->used_at) || $changeRequest->expires_at->isPast()) {
            return redirect()->route('login')->with('error', 'Link xác nhận đã hết hạn hoặc đã được sử dụng.');
        }

        $user = $changeRequest->user;

        $user->forceFill([
            'password' => $changeRequest->new_password_hash,
            'remember_token' => Str::random(60),
        ])->save();

        $changeRequest->markAsUsed();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        if (Auth::check() && Auth::id() === $user->id) {
            Auth::logout();
        }

        try {
            Mail::to($user->email)->send(new PasswordChangedMail($user));
        } catch (\Throwable $exception) {
            Log::warning('Unable to send password changed email.', [
                'user_id' => $user->id,
                'exception' => $exception,
            ]);
        }

        return redirect()->route('login')->with('success', 'Mật khẩu của bạn đã được thay đổi thành công.');
    }
}
