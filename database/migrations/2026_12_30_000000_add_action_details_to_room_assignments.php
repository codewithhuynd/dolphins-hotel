<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
