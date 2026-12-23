<?php

namespace App\Console\Commands;

use App\Services\BookingExpiryService;
use Illuminate\Console\Command;

class ExpireStaleBookings extends Command
{
    protected $signature = 'bookings:expire';

    protected $description = 'Tự hủy booking no-show (quá ngày trả phòng mà khách chưa nhận phòng)';

    public function handle(BookingExpiryService $service): int
    {
        $result = $service->run();

        $this->info("Đã hủy {$result['no_show']} booking no-show.");

        return self::SUCCESS;
    }
}
