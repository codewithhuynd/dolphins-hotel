<?php

namespace Tests;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function checkInData(Booking $booking, array $overrides = []): array
    {
        return array_merge([
            'full_name' => $booking->customerName(),
            'date_of_birth' => '1990-05-20',
            'document_type' => 'cccd',
            'document_number' => '001090012345',
            'nationality' => 'Việt Nam',
            'phone' => '0912345678',
            'document_verified' => '1',
            // Khai báo lưu trú đủ số khách của đơn (QĐ check-in mới): mỗi người đi cùng một dòng.
            'companions' => collect(range(1, max((int) $booking->guest_count - 1, 0)))
                ->filter(fn () => $booking->guest_count > 1)
                ->map(fn (int $i) => [
                    'full_name' => 'Người Đi Cùng '.chr(64 + $i),
                    'date_of_birth' => '1992-03-1'.($i % 10),
                    'document_type' => 'cccd',
                    'document_number' => '00109200'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'nationality' => 'Việt Nam',
                ])->values()->all(),
        ], $overrides);
    }

    protected function confirmDepositData(Payment $payment, array $overrides = []): array
    {
        $booking = $payment->booking()->first();

        return array_merge([
            'amount' => (int) min($booking->depositShortfall(), $booking->remainingToPay()),
            'transaction_code' => 'FT'.strtoupper(Str::random(10)),
            'received_confirmed' => '1',
            'idempotency_key' => (string) Str::uuid(),
        ], $overrides);
    }
}
