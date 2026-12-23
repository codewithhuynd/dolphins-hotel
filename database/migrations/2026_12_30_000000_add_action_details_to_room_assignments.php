<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ghi rõ từng lần xếp / xếp lại / đổi phòng (UC09, UC12):
 * - action: assign (xếp lần đầu), reassign (xếp lại trước khi nhận phòng), transfer (đổi phòng khi đang ở).
 * - cause: chỉ dùng cho transfer — hotel_fault (lỗi khách sạn) hoặc guest_request (khách yêu cầu).
 * - reason: lý do bắt buộc khi xếp lại / đổi phòng.
 * - price_difference: chênh lệch tiền phòng phát sinh khi đổi phòng (có thể âm).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_assignments', function (Blueprint $table) {
            $table->enum('action', ['assign', 'reassign', 'transfer'])->default('assign')->after('room_id');
            $table->enum('cause', ['hotel_fault', 'guest_request'])->nullable()->after('action');
            $table->string('reason', 255)->nullable()->after('cause');
            $table->decimal('price_difference', 12, 2)->default(0)->after('reason');
        });

        // Dữ liệu cũ: dòng có phòng trước đó khác phòng mới là một lần xếp lại.
        DB::table('room_assignments')
            ->whereNotNull('from_room_id')
            ->whereColumn('from_room_id', '!=', 'room_id')
            ->update(['action' => 'reassign']);
    }

    public function down(): void
    {
        Schema::table('room_assignments', function (Blueprint $table) {
            $table->dropColumn(['action', 'cause', 'reason', 'price_difference']);
        });
    }
};
