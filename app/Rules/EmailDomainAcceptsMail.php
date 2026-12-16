<?php

namespace App\Rules;

use Closure;
use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\DNSCheckValidation;
use Illuminate\Contracts\Validation\ValidationRule;

class EmailDomainAcceptsMail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! config('hotel.check_email_dns') || ! is_string($value)) {
            return;
        }

        if (! (new EmailValidator)->isValid($value, new DNSCheckValidation)) {
            $fail('Tên miền email không tồn tại hoặc không nhận thư. Vui lòng kiểm tra lại phần sau dấu @.');
        }
    }
}
