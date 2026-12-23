<?php

use App\Http\Middleware\EnsureAccountIsNotLocked;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Env;

Env::disablePutenv();

return Application::configure(
    basePath: dirname(__DIR__)
)

    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )

    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->trustProxies(at: '*');

        $middleware->web(append: [AuthenticateSession::class, EnsureAccountIsNotLocked::class]);

        // IPN của VNPay gọi máy chủ-máy chủ, không có CSRF token.
        $middleware->validateCsrfTokens(except: ['payments/vnpay/ipn']);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->render(function (QueryException $exception, Request $request) {
            if (! $request->isMethod('post') || ! $request->is('login', 'register')) {
                return null;
            }

            $message = $request->is('login')
                ? 'Đăng nhập thất bại do hệ thống đang gặp sự cố. Vui lòng thử lại sau.'
                : 'Đăng ký thất bại, vui lòng thử lại sau.';

            return back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['system' => $message]);
        });
    })

    ->create();
