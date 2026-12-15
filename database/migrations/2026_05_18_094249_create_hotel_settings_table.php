<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_settings', function (Blueprint $table) {

            $table->id();

            $table->string('hero_title')->nullable();
            $table->text('hero_description')->nullable();
            $table->string('hero_image')->nullable();

            $table->string('hotline')->nullable();
            $table->string('email')->nullable();

            $table->string('address')->nullable();

            $table->string('hotel_address')->nullable();

            $table->string('working_hours')->nullable();

            $table->string('facebook_link')->nullable();

            $table->string('google_map_link')->nullable();

            $table->text('google_map_embed')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_settings');
    }
};
