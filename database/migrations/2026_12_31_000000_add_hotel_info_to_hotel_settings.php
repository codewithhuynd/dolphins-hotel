<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tên khách sạn và giờ nhận / trả phòng tiêu chuẩn: hiển thị trên trang loại phòng, email và phiếu thanh toán.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_settings', function (Blueprint $table) {
            $table->string('hotel_name', 150)->default('Dolphins Hotel')->after('id');
            $table->time('check_in_time')->default('14:00:00')->after('deposit_percent');
            $table->time('check_out_time')->default('12:00:00')->after('check_in_time');
        });
    }

    public function down(): void
    {
        Schema::table('hotel_settings', function (Blueprint $table) {
            $table->dropColumn(['hotel_name', 'check_in_time', 'check_out_time']);
        });
    }
};
