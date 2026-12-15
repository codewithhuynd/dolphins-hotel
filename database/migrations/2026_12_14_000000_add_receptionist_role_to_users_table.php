<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['host', 'receptionist', 'guest'])->default('guest')->change();
        });
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'receptionist')->update(['role' => 'guest']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['host', 'guest'])->default('guest')->change();
        });
    }
};
