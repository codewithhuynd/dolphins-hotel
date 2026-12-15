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
        Schema::create('refund_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('refund_code', 20)->unique();
            $table->foreignId('booking_cancellation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_transaction_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);
            $table->string('reference_code', 100)->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number', 50)->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('status', 20)->default('completed');
            $table->text('note')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->foreignId('refunded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at');
            $table->timestamps();

            $table->unique(['method', 'reference_code']);
        });

        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->timestamp('refund_approval_requested_at')->nullable();
            $table->foreignId('refund_approval_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refund_approved_at')->nullable();
            $table->foreignId('refund_approved_by')->nullable()->constrained('users')->nullOnDelete();
        });

        $refunded = DB::table('payment_transactions as t')
            ->join('booking_cancellations as c', 'c.booking_id', '=', 't.booking_id')
            ->where('t.status', 'refunded')
            ->select('t.id', 't.booking_id', 't.amount', 'c.id as cancellation_id', 'c.refund_transaction_code',
                'c.bank_name', 'c.bank_account_number', 'c.bank_account_name', 'c.refund_completed_at')
            ->get();

        foreach ($refunded as $row) {
            DB::table('refund_transactions')->insert([
                'refund_code' => 'HT-'.strtoupper(Str::random(8)),
                'booking_cancellation_id' => $row->cancellation_id,
                'booking_id' => $row->booking_id,
                'payment_transaction_id' => $row->id,
                'amount' => $row->amount,
                'method' => 'banking',
                'bank_name' => $row->bank_name,
                'bank_account_number' => $row->bank_account_number,
                'bank_account_name' => $row->bank_account_name,
                'status' => 'completed',
                'note' => 'Chuyển từ dữ liệu hoàn tiền cũ'.($row->refund_transaction_code ? ' (mã: '.$row->refund_transaction_code.')' : '').'.',
                'refunded_at' => $row->refund_completed_at ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_approval_requested_by');
            $table->dropConstrainedForeignId('refund_approved_by');
            $table->dropColumn(['refund_approval_requested_at', 'refund_approved_at']);
        });

        Schema::dropIfExists('refund_transactions');
    }
};
