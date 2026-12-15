<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_code', 20)->unique();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);
            $table->string('reference_code', 100)->nullable();
            $table->string('status', 20)->default('success');
            $table->text('note')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->unique(['method', 'reference_code']);
        });

        $paidPayments = DB::table('payments')->whereIn('status', ['paid', 'refunded'])->get();

        foreach ($paidPayments as $payment) {
            DB::table('payment_transactions')->insert([
                'transaction_code' => 'TT-'.strtoupper(Str::random(8)),
                'booking_id' => $payment->booking_id,
                'payment_id' => $payment->id,
                'amount' => $payment->deposit_amount,
                'method' => $payment->payment_method === 'cash' ? 'cash' : 'banking',
                'status' => $payment->status === 'refunded' ? 'refunded' : 'success',
                'note' => 'Chuyển từ dữ liệu thanh toán cũ.',
                'recorded_at' => $payment->paid_at ?? $payment->updated_at ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
