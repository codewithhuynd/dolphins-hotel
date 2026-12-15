<?php

namespace App\Exceptions;

use RuntimeException;

class RefundRejectedException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'refund')
    {
        parent::__construct($message);
    }
}
