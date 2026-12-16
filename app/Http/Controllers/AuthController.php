<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Rules\EmailDomainAcceptsMail;
use App\Rules\NotDisposableEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    private const MAX_ACCOUNTS_PER_IP = 3;

    private const ACCOUNT_LIMIT_SECONDS = 10 * 60;

    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOGIN_LOCK_SECONDS = 60;

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        if (filled($request->input('website'))) {
            Log::notice('Chặn đăng ký nghi là bot (điền ô bẫy).', ['ip' => $request->ip()]);

            return back()->withErrors(['register' => 'Đăng ký thất bại, vui lòng thử lại sau.']);
        }

        $limiterKey = 'register:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ACCOUNTS_PER_IP)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limiterKey) / 60);

            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['register' => "Bạn đã tạo quá nhiều tài khoản. Vui lòng thử lại sau {$minutes} phút."]);
        }

        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
            'phone' => preg_replace('/[\s.\-]/', '', (string) $request->input('phone')),
        ]);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'email', 'max:255', new NotDisposableEmail, new EmailDomainAcceptsMail, 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^(0|\+84)[0-9]{9,10}$/'],
            'password' => ['required', 'min:8', 'confirmed', 'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/'],
        ], [
            'full_name.required' => 'Vui lòng nhập họ và tên.',
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
            'email.unique' => 'Email này đã được đăng ký.',
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'phone.regex' => 'Số điện thoại không đúng định dạng. Ví dụ: 0901234567 hoặc +84901234567.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'password.regex' => 'Mật khẩu phải chứa ít nhất 1 chữ cái và 1 số.',
        ]);

        try {
            $user = User::create([
                'full_name' => $validated['full_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password']),
                'role' => UserRole::Guest->value,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['email' => 'Email này đã được đăng ký.']);
        } catch (\Throwable $exception) {
            Log::error('Không tạo được tài khoản khi đăng ký.', ['exception' => $exception]);

            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['register' => 'Đăng ký thất bại, vui lòng thử lại sau.']);
        }

        RateLimiter::hit($limiterKey, self::ACCOUNT_LIMIT_SECONDS);

        $verificationEmailSent = true;

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            $verificationEmailSent = false;
            Log::warning('Không gửi được email xác minh sau khi đăng ký.', [
                'user_id' => $user->id,
                'exception' => $exception,
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        $response = redirect()->route('verification.notice');

        return $verificationEmailSent
            ? $response->with('success', 'Đăng ký thành công! Chúng tôi đã gửi email xác minh tới '.$user->email.'. Vui lòng mở email và bấm vào liên kết để kích hoạt tài khoản.')
            : $response->with('error', 'Tài khoản đã được tạo nhưng chưa gửi được email xác minh. Vui lòng kiểm tra SMTP và gửi lại.');
    }

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ]);

        $limiterKey = 'login:'.$credentials['email'].'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_LOGIN_ATTEMPTS)) {
            return back()
                ->withErrors(['email' => 'Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau '.RateLimiter::availableIn($limiterKey).' giây.'])
                ->onlyInput('email');
        }

        if (! Auth::attempt($credentials)) {
            RateLimiter::hit($limiterKey, self::LOGIN_LOCK_SECONDS);

            return back()
                ->withErrors(['email' => 'Email hoặc mật khẩu không đúng. Vui lòng nhập lại.'])
                ->onlyInput('email');
        }

        RateLimiter::clear($limiterKey);

        $user = Auth::user();

        if ($user->isLocked()) {
            Auth::logout();

            return back()
                ->withErrors(['email' => 'Tài khoản của bạn đã bị khoá. Vui lòng liên hệ khách sạn để được hỗ trợ.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('error', 'Tài khoản của bạn chưa xác minh email. Vui lòng xác minh để sử dụng đầy đủ chức năng (đặt phòng, quản lý...).');
        }

        $intendedUrl = $request->session()->pull('url.intended');

        if (is_string($intendedUrl) && $this->roleCanOpen($user, $intendedUrl)) {
            return redirect()->to($intendedUrl);
        }

        return redirect()->route($user->homeRouteName());
    }

    private function roleCanOpen(User $user, string $url): bool
    {
        try {
            $route = app('router')->getRoutes()->match(Request::create($url));
        } catch (\Throwable) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                $allowedRoles = explode(',', substr($middleware, strlen('role:')));

                if (! in_array($user->role, $allowedRoles, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
