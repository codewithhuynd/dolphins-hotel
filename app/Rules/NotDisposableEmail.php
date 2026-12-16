<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class NotDisposableEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! str_contains($value, '@')) {
            return;
        }

        $domain = Str::lower(Str::afterLast($value, '@'));

        foreach (config('hotel.disposable_email_domains', []) as $blocked) {
            if ($domain === $blocked || Str::endsWith($domain, '.'.$blocked)) {
                $fail('Hệ thống không nhận email dùng một lần (email tạm). Vui lòng dùng email bạn dùng thường xuyên.');

                return;
            }
        }
    }
}
