<?php

namespace App\Services;

use App\Exceptions\StayInfoRejectedException;
use App\Models\Booking;
use App\Models\StayGuest;
use App\Models\StayInfoLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StayInfoService
{
    private const FIELD_LABELS = [
        'full_name' => 'họ tên',
        'date_of_birth' => 'ngày sinh',
        'document_type' => 'loại giấy tờ',
        'document_number' => 'số giấy tờ',
        'nationality' => 'quốc tịch',
        'phone' => 'số điện thoại',
        'email' => 'email',
    ];

    public function update(Booking $booking, array $data, User $staff): ?StayInfoLog
    {
        return DB::transaction(function () use ($booking, $data, $staff) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($reason = $booking->stayInfoUpdateBlockReason()) {
                throw new StayInfoRejectedException($reason);
            }

            $changes = [];

            $primary = $booking->primaryStayGuest()->first()
                ?? new StayGuest(['booking_id' => $booking->id, 'is_primary' => true, 'recorded_by_user_id' => $staff->id]);

            $this->fillPerson($primary, $data['primary']);
            $dirty = array_keys(array_intersect_key($primary->getDirty(), self::FIELD_LABELS));
            $primary->save();

            if ($dirty) {
                $changes[] = 'Người đứng tên: '.implode(', ', array_map(fn ($field) => self::FIELD_LABELS[$field], $dirty));
            }

            $existing = $booking->stayGuests()->where('is_primary', false)->get()->keyBy('id');
            $kept = [];
            $added = $edited = 0;

            foreach ($data['companions'] ?? [] as $person) {
                $id = $person['id'] ?? null;
                $guest = $id ? $existing->get((int) $id) : null;

                if ($id && ! $guest) {
                    throw new StayInfoRejectedException('Thông tin người đi cùng không thuộc phiếu lưu trú này. Vui lòng tải lại trang và thử lại.');
                }

                $guest ??= new StayGuest(['booking_id' => $booking->id, 'is_primary' => false, 'recorded_by_user_id' => $staff->id]);
                $this->fillPerson($guest, $person);

                if (! $guest->exists) {
                    $added++;
                } elseif (array_intersect_key($guest->getDirty(), self::FIELD_LABELS)) {
                    $edited++;
                }

                $guest->save();
                $kept[] = $guest->id;
            }

            $removed = $existing->except($kept);
            $removed->each->delete();

            foreach (['thêm' => $added, 'sửa' => $edited, 'xoá' => $removed->count()] as $verb => $count) {
                if ($count > 0) {
                    $changes[] = ucfirst($verb).' '.$count.' người đi cùng';
                }
            }

            if (! $changes) {
                return null;
            }

            return StayInfoLog::create([
                'booking_id' => $booking->id,
                'summary' => implode('; ', $changes).'.',
                'changed_by_user_id' => $staff->id,
                'changed_at' => now(),
            ]);
        });
    }

    private function fillPerson(StayGuest $guest, array $person): void
    {
        $guest->fill([
            'full_name' => $person['full_name'],
            'date_of_birth' => $person['date_of_birth'],
            'document_type' => $person['document_type'] ?? null,
            'nationality' => $person['nationality'],
        ]);

        if (array_key_exists('phone', $person) || array_key_exists('email', $person)) {
            $guest->fill(['phone' => $person['phone'] ?? null, 'email' => $person['email'] ?? null]);
        }

        if (blank($guest->document_type)) {
            $guest->fill(['document_number' => null, 'document_last4' => null]);
        } elseif (filled($person['document_number'] ?? null)) {
            $guest->fill(['document_number' => $person['document_number'], 'document_last4' => substr($person['document_number'], -4)]);
        }
    }
}
