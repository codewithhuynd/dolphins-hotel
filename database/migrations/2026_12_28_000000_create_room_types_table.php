<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Giai đoạn 1: khách đặt theo LOẠI PHÒNG, lễ tân xếp phòng cụ thể.
 *
 * - Tạo room_types, room_type_images.
 * - rooms: thêm room_type_id, floor, note; price/capacity/room_name chuyển sang nullable
 *   (code lấy giá, sức chứa, tên từ loại phòng).
 * - bookings: thêm room_type_id; room_id cho phép NULL (chưa xếp phòng).
 * - reviews: thêm room_type_id (đánh giá theo loại phòng).
 * - Chuyển dữ liệu: gom các phòng hiện có thành loại phòng (cùng sức chứa + giá),
 *   chép ảnh room_images sang ảnh của loại phòng. Bảng room_images được giữ lại nhưng code không dùng nữa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            $table->unsignedTinyInteger('capacity');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('room_type_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->string('image_path');
            $table->boolean('is_main')->default(false);
            $table->timestamps();
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->foreignId('room_type_id')->nullable()->after('id')->constrained('room_types');
            $table->unsignedTinyInteger('floor')->default(1)->after('room_name');
            $table->string('note', 255)->nullable()->after('floor');
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->string('room_name')->nullable()->change();
            $table->decimal('price', 10, 2)->nullable()->change();
            $table->integer('capacity')->nullable()->change();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('room_type_id')->nullable()->after('created_by_user_id')->constrained('room_types');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('room_id')->nullable()->change();
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('room_type_id')->nullable()->after('room_id')->constrained('room_types')->cascadeOnDelete();
        });

        $this->migrateExistingRooms();

        // Sau khi chuyển dữ liệu, mọi phòng và mọi đơn đều phải thuộc một loại phòng.
        $this->makeRequired('rooms');
        $this->makeRequired('bookings');
    }

    /**
     * MySQL không cho đổi cột đang dùng trong khóa ngoại: bỏ FK, đổi NOT NULL rồi tạo lại FK.
     */
    private function makeRequired(string $table): void
    {
        $mysql = DB::getDriverName() !== 'sqlite';

        Schema::table($table, function (Blueprint $blueprint) use ($mysql) {
            if ($mysql) {
                $blueprint->dropForeign(['room_type_id']);
            }

            $blueprint->unsignedBigInteger('room_type_id')->nullable(false)->change();

            if ($mysql) {
                $blueprint->foreign('room_type_id')->references('id')->on('room_types');
            }
        });
    }

    private function migrateExistingRooms(): void
    {
        $now = now();
        $typeIds = [];
        $usedNames = [];

        foreach (DB::table('rooms')->orderBy('id')->get() as $room) {
            $key = (int) $room->capacity.'|'.(float) $room->price;

            if (! isset($typeIds[$key])) {
                $name = mb_substr(trim((string) $room->room_name) ?: 'Loại phòng '.(int) $room->capacity.' khách', 0, 90);
                $base = $name;
                $suffix = 2;

                while (in_array(mb_strtolower($name), $usedNames, true)) {
                    $name = $base.' ('.$suffix++.')';
                }

                $usedNames[] = mb_strtolower($name);

                $typeIds[$key] = DB::table('room_types')->insertGetId([
                    'name' => $name,
                    'description' => $room->description,
                    'price' => (float) $room->price,
                    'capacity' => max(1, min(10, (int) $room->capacity)),
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            preg_match('/(\d)\d{2}$/', (string) $room->room_code, $match);

            DB::table('rooms')->where('id', $room->id)->update([
                'room_type_id' => $typeIds[$key],
                'floor' => isset($match[1]) ? max(1, (int) $match[1]) : 1,
            ]);
        }

        foreach (DB::table('room_images')->orderByDesc('is_main')->orderBy('id')->get() as $image) {
            $typeId = DB::table('rooms')->where('id', $image->room_id)->value('room_type_id');

            if (! $typeId || DB::table('room_type_images')->where('room_type_id', $typeId)->where('image_path', $image->image_path)->exists()) {
                continue;
            }

            DB::table('room_type_images')->insert([
                'room_type_id' => $typeId,
                'image_path' => $image->image_path,
                'is_main' => ! DB::table('room_type_images')->where('room_type_id', $typeId)->where('is_main', true)->exists(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (DB::table('bookings')->whereNull('room_type_id')->whereNotNull('room_id')->get(['id', 'room_id']) as $booking) {
            DB::table('bookings')->where('id', $booking->id)->update([
                'room_type_id' => DB::table('rooms')->where('id', $booking->room_id)->value('room_type_id'),
            ]);
        }

        foreach (DB::table('reviews')->whereNull('room_type_id')->get(['id', 'room_id']) as $review) {
            DB::table('reviews')->where('id', $review->id)->update([
                'room_type_id' => DB::table('rooms')->where('id', $review->room_id)->value('room_type_id'),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_type_id');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_type_id');
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_type_id');
            $table->dropColumn(['floor', 'note']);
        });

        Schema::dropIfExists('room_type_images');
        Schema::dropIfExists('room_types');
    }
};
