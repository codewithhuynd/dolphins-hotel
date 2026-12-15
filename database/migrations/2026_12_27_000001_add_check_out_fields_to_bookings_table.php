<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->date('original_check_out_date')->nullable()->after('check_out_date');
            $table->timestamp('checked_out_at')->nullable()->after('checked_in_by_user_id');
            $table->foreignId('checked_out_by_user_id')->nullable()->after('checked_out_at')->constrained('users')->nullOnDelete();
            $table->decimal('extra_charges_total', 12, 2)->default(0)->after('total_price');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_out_by_user_id');
            $table->dropColumn(['original_check_out_date', 'checked_out_at', 'extra_charges_total']);
        });
    }
};
