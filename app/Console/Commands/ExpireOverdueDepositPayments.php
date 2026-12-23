<?php

namespace App\Console\Commands;

use App\Services\DepositPaymentService;
use Illuminate\Console\Command;

class ExpireOverdueDepositPayments extends Command
{
    protected $signature = 'payments:expire-deposits';

    protected $description = 'Tự hủy đơn quá hạn thanh toán cọc (online 15 phút, tại quầy theo hạn đã chọn)';

    public function handle(DepositPaymentService $service): int
    {
        $count = $service->expireOverduePayments();

        $this->info("Processed {$count} overdue deposit payment(s).");

        return self::SUCCESS;
    }
}
