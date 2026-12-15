<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_cancellations', function (Blueprint $table) {
            $table->unsignedBigInteger('cancelled_by_user_id')->nullable()->change();
            $table->string('cancelled_by_type', 20)->nullable()->change();
        });
    }

    public function down(): void {}
};
