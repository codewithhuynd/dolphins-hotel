<?php

namespace App\Providers;

use App\Models\HotelSetting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Mail::extend('brevo', function (array $config) {
            $client = app()->bound(HttpClientInterface::class) ? app(HttpClientInterface::class) : null;

            return (new BrevoTransportFactory(null, $client))->create(
                new Dsn('brevo+api', 'default', $config['key'] ?? config('services.brevo.key'))
            );
        });

        View::composer('*', function ($view) {
            $view->with('hotelSetting', HotelSetting::current());
        });
    }
}
