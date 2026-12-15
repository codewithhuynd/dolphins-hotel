<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->decimal('refund_amount', 12, 2)->default(0)->after('reason');
            $table->decimal('forfeited_amount', 12, 2)->default(0)->after('refund_amount');
        });

        $pending = DB::table('booking_cancellations')->where('refund_completed', false)->get(['id', 'booking_id']);

        foreach ($pending as $cancellation) {
            $amount = DB::table('payments')
                ->where('booking_id', $cancellation->booking_id)
                ->whereIn('status', ['pending', 'paid'])
                ->sum('deposit_amount');

            DB::table('booking_cancellations')->where('id', $cancellation->id)->update(['refund_amount' => $amount]);
        }
    }

    public function down(): void
    {
        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->dropColumn(['refund_amount', 'forfeited_amount']);
        });
    }
};
