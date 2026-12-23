<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Luồng mới: đặt phòng online = thanh toán cọc qua VNPay, thanh toán xong tự xác nhận.
 *  - Bỏ trạng thái pending (Chờ xác nhận) và checked_out (gộp vào completed).
 *  - Mỗi đơn có đúng một khoản cọc (payments.booking_id unique), không còn loại "final",
 *    không còn ảnh minh chứng / phương thức trên bảng payments.
 *  - Giao dịch VNPay lưu ở payment_transactions (method = vnpay, kèm phản hồi cổng).
 */
return new class extends Migration
{
    private const BOOKING_STATUSES = ['awaiting_deposit', 'confirmed', 'checked_in', 'completed', 'cancelled'];

    private const PAYMENT_STATUSES = ['unpaid', 'paid', 'expired', 'refunded'];

    public function up(): void
    {
        $this->migrateData();

        Schema::table('bookings', function (Blueprint $table) {
            $table->enum('status', self::BOOKING_STATUSES)->default('awaiting_deposit')->change();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['type', 'proof_image', 'payment_method']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->renameColumn('deposit_amount', 'amount');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('amount', 12, 2)->change();
            $table->enum('status', self::PAYMENT_STATUSES)->default('unpaid')->change();
            $table->string('gateway_txn_ref', 50)->nullable()->unique()->after('transaction_code');
            $table->unique('booking_id');
        });

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->json('gateway_response')->nullable()->after('note');
        });
    }

    private function migrateData(): void
    {
        $now = now();

        // pending -> awaiting_deposit (tạo khoản cọc nếu đơn chưa có), checked_out -> completed.
        foreach (DB::table('bookings')->where('status', 'pending')->get() as $booking) {
            $hasDeposit = DB::table('payments')->where('booking_id', $booking->id)->where('type', 'deposit')->exists();

            if (! $hasDeposit) {
                DB::table('payments')->insert([
                    'booking_id' => $booking->id,
                    'type' => 'deposit',
                    'transaction_code' => 'DEP-'.strtoupper(Str::random(10)),
                    'deposit_amount' => $booking->deposit_amount,
                    'payment_method' => 'vnpay',
                    'status' => 'unpaid',
                    'deposit_deadline' => $now->copy()->addHours((int) config('hotel.deposit_deadline_hours', 24)),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        DB::table('bookings')->where('status', 'pending')->update(['status' => 'awaiting_deposit']);
        DB::table('bookings')->where('status', 'checked_out')->update(['status' => 'completed']);

        // Khoản "thanh toán cuối" không còn dùng: tiền đã thu vẫn nằm ở payment_transactions.
        $finalIds = DB::table('payments')->where('type', 'final')->pluck('id');
        DB::table('payment_transactions')->whereIn('payment_id', $finalIds)->update(['payment_id' => null]);
        DB::table('payments')->whereIn('id', $finalIds)->delete();

        // Mỗi đơn chỉ giữ một khoản cọc (bản cũ nhất).
        $duplicates = DB::table('payments')
            ->select('booking_id', DB::raw('MIN(id) as keep_id'))
            ->groupBy('booking_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $row) {
            $extra = DB::table('payments')->where('booking_id', $row->booking_id)->where('id', '!=', $row->keep_id)->pluck('id');
            DB::table('payment_transactions')->whereIn('payment_id', $extra)->update(['payment_id' => $row->keep_id]);
            DB::table('payments')->whereIn('id', $extra)->delete();
        }

        // Minh chứng chờ duyệt / chờ tiền mặt không còn tồn tại: về "chưa thanh toán".
        DB::table('payments')->whereIn('status', ['pending', 'pending_cash', 'cash_on_arrival'])->update(['status' => 'unpaid']);
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropColumn('gateway_response');
        });

        Schema::table('payments', function (Blueprint $table) {
            // Khóa ngoại booking_id cần một chỉ mục thường trước khi bỏ chỉ mục unique (MySQL).
            $table->index('booking_id', 'payments_booking_id_index');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['booking_id']);
            $table->dropUnique(['gateway_txn_ref']);
            $table->dropColumn('gateway_txn_ref');
            $table->enum('status', ['unpaid', 'pending', 'pending_cash', 'cash_on_arrival', 'paid', 'expired', 'refunded'])->default('unpaid')->change();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->renameColumn('amount', 'deposit_amount');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->enum('type', ['deposit', 'final'])->default('deposit')->after('booking_id');
            $table->enum('payment_method', ['cash', 'banking', 'momo', 'vnpay'])->default('vnpay')->after('deposit_amount');
            $table->string('proof_image')->nullable()->after('paid_at');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->enum('status', ['pending', 'awaiting_deposit', 'confirmed', 'checked_in', 'checked_out', 'completed', 'cancelled'])->default('pending')->change();
        });
    }
};
