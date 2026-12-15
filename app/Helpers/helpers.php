<?php

use App\Enums\UserRole;
use App\Models\HotelSetting;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

if (! function_exists('getSetting')) {
    function getSetting(string $key, mixed $default = null): mixed
    {
        try {
            return Cache::remember("hotel-setting:{$key}", 3600, function () use ($key, $default) {
                $value = HotelSetting::query()->value($key);

                if (is_numeric($value)) {
                    return (float) $value;
                }

                return $value ?? $default;
            });
        } catch (Throwable $e) {
            return $default;
        }
    }
}

if (! function_exists('notificationUrl')) {
    function notificationUrl(array $data, ?object $user): ?string
    {
        if (! empty($data['url'])) {
            return $data['url'];
        }

        $isStaff = in_array($user?->role, UserRole::staffValues(), true);

        if (! empty($data['booking_id'])) {
            return $isStaff
                ? route('host.bookings.show', $data['booking_id'])
                : route('guest.bookings.show', $data['booking_id']);
        }

        if (! empty($data['payment_id'])) {
            return $isStaff
                ? route('host.payments.show', $data['payment_id'])
                : route('guest.payments.show', $data['payment_id']);
        }

        return null;
    }
}

if (! function_exists('notifyUser')) {
    function notifyUser(mixed $user, string $title, string $message, string $type = 'info', array $data = []): void
    {
        try {
            if (is_numeric($user) || is_string($user)) {
                $user = User::find($user);
            }

            if (! $user) {
                return;
            }

            $data['url'] = notificationUrl($data, $user);

            $user->notify(new SystemNotification($title, $message, $type, $data));
        } catch (Throwable $e) {
            Log::warning('Không gửi được thông báo trong ứng dụng.', [
                'title' => $title,
                'exception' => $e,
            ]);
        }
    }
}

if (! function_exists('notifyRole')) {
    function notifyRole(string|array $role, string $title, string $message, string $type = 'info', array $data = []): void
    {
        try {
            User::query()
                ->whereIn('role', (array) $role)
                ->whereNotNull('email_verified_at')
                ->whereNull('locked_at')
                ->chunkById(100, function ($users) use ($title, $message, $type, $data) {
                    foreach ($users as $user) {
                        notifyUser($user, $title, $message, $type, $data);
                    }
                });
        } catch (Throwable $e) {
            Log::warning('Không gửi được thông báo theo vai trò.', [
                'role' => $role,
                'title' => $title,
                'exception' => $e,
            ]);
        }
    }
}
