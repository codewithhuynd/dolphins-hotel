<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stay_guests', function (Blueprint $table) {
            $table->string('document_type', 20)->nullable()->change();
            $table->text('document_number')->nullable()->change();
            $table->string('document_last4', 4)->nullable()->change();
        });

        Schema::create('stay_info_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('summary', 500);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_info_logs');
    }
};
