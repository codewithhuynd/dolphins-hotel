<?php

namespace App\Http\Requests;

use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWalkInBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'contact_name' => trim((string) $this->input('contact_name')),
            'contact_phone' => preg_replace('/[\s.\-]/', '', (string) $this->input('contact_phone')),
            'contact_email' => $this->filled('contact_email') ? mb_strtolower(trim((string) $this->input('contact_email'))) : null,
            'deposit_paid' => $this->boolean('deposit_paid'),
            'deposit_deadline_hours' => $this->filled('deposit_deadline_hours')
                ? $this->input('deposit_deadline_hours')
                : (int) config('hotel.deposit_deadline_hours', 24),
        ]);
    }

    public function rules(): array
    {
        return [
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'check_in_date' => ['required', 'date', 'after_or_equal:today'],
            'check_out_date' => ['required', 'date', 'after:check_in_date'],
            'guest_count' => ['required', 'integer', 'min:1'],
            'contact_name' => ['required', 'string', 'max:255'],
            'contact_phone' => ['required', 'string', 'max:20', 'regex:/^(0|\+84)[0-9]{9,10}$/'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'deposit_paid' => ['boolean'],
            'deposit_deadline_hours' => ['nullable', 'integer', Rule::in(config('hotel.walk_in_deposit_deadline_options'))],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['room_id', 'guest_count'])) {
                    return;
                }

                $room = Room::find($this->input('room_id'));

                if ($room && (int) $this->input('guest_count') > $room->capacity) {
                    $validator->errors()->add(
                        'guest_count',
                        "Phòng {$room->room_code} ({$room->room_name}) không đáp ứng số lượng khách: sức chứa tối đa {$room->capacity} khách."
                    );
                }
            },
            function (Validator $validator) {
                $hours = (int) $this->input('deposit_deadline_hours');
                $default = (int) config('hotel.deposit_deadline_hours', 24);

                if ($this->boolean('deposit_paid') || $hours <= $default || $validator->errors()->has('check_in_date')) {
                    return;
                }

                $checkInEnd = Carbon::parse($this->input('check_in_date'))->endOfDay();

                if (now()->addHours($hours)->greaterThan($checkInEnd)) {
                    $validator->errors()->add(
                        'deposit_deadline_hours',
                        'Hạn đặt cọc '.self::deadlineLabel($hours).' vượt quá ngày nhận phòng ('.$checkInEnd->format('d/m/Y').'). Vui lòng chọn hạn ngắn hơn.'
                    );
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'room_id.required' => 'Vui lòng chọn phòng cho khách.',
            'room_id.integer' => 'Phòng đã chọn không hợp lệ.',
            'room_id.exists' => 'Phòng đã chọn không tồn tại.',

            'check_in_date.required' => 'Vui lòng nhập ngày nhận phòng.',
            'check_in_date.date' => 'Ngày nhận phòng không đúng định dạng.',
            'check_in_date.after_or_equal' => 'Ngày nhận phòng không được trước ngày hôm nay.',

            'check_out_date.required' => 'Vui lòng nhập ngày trả phòng.',
            'check_out_date.date' => 'Ngày trả phòng không đúng định dạng.',
            'check_out_date.after' => 'Thời gian lưu trú không hợp lệ: ngày trả phòng phải sau ngày nhận phòng.',

            'guest_count.required' => 'Vui lòng nhập số lượng khách.',
            'guest_count.integer' => 'Số lượng khách phải là số nguyên.',
            'guest_count.min' => 'Số lượng khách tối thiểu là 1.',

            'contact_name.required' => 'Vui lòng nhập họ tên khách hàng.',
            'contact_name.max' => 'Họ tên khách hàng không được vượt quá 255 ký tự.',

            'contact_phone.required' => 'Vui lòng nhập số điện thoại khách hàng.',
            'contact_phone.max' => 'Số điện thoại không được vượt quá 20 ký tự.',
            'contact_phone.regex' => 'Số điện thoại không hợp lệ. Ví dụ: 0901234567 hoặc +84901234567.',

            'contact_email.email' => 'Email khách hàng không đúng định dạng.',
            'contact_email.max' => 'Email khách hàng không được vượt quá 255 ký tự.',

            'note.max' => 'Ghi chú không được vượt quá 1000 ký tự.',

            'deposit_deadline_hours.integer' => 'Hạn đặt cọc không hợp lệ.',
            'deposit_deadline_hours.in' => 'Hạn đặt cọc không hợp lệ, vui lòng chọn trong danh sách.',
        ];
    }

    public static function deadlineLabel(int $hours): string
    {
        return $hours % 24 === 0 && $hours > 48 ? ($hours / 24).' ngày' : $hours.' giờ';
    }
}
