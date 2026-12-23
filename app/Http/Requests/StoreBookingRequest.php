<?php

namespace App\Http\Requests;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'contact_phone' => preg_replace('/[\s.\-]/', '', (string) $this->input('contact_phone')),
            'contact_email' => $this->filled('contact_email') ? mb_strtolower(trim((string) $this->input('contact_email'))) : null,
        ]);
    }

    public function rules(): array
    {
        $capacity = $this->route('roomType')->capacity;

        return [
            'check_in_date' => ['required', 'date', 'after_or_equal:today'],
            'check_out_date' => ['required', 'date', 'after:check_in_date'],
            'guest_count' => ['required', 'integer', 'min:1', 'max:'.$capacity],
            'contact_name' => ['required', 'string', 'max:255'],
            'contact_phone' => ['required', 'string', 'max:20', 'regex:/^(0|\+84)[0-9]{9,10}$/'],
            'contact_email' => ['nullable', 'email'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || $this->input('action') === 'edit') {
                    return;
                }

                $maxNights = (int) config('hotel.max_nights_online', 30);
                $nights = Carbon::parse($this->input('check_in_date'))->diffInDays(Carbon::parse($this->input('check_out_date')));

                if ($nights > $maxNights) {
                    $validator->errors()->add('check_out_date', 'Mỗi lần đặt trực tuyến tối đa '.$maxNights.' đêm. Lưu trú dài hơn vui lòng liên hệ lễ tân.');
                }

                $maxPending = (int) config('hotel.max_pending_bookings_per_guest', 3);
                $pending = Booking::where('user_id', $this->user()?->id)->where('status', BookingStatus::Pending->value)->count();

                if ($pending >= $maxPending) {
                    $validator->errors()->add('room', 'Bạn đang có '.$pending.' yêu cầu đặt phòng chờ khách sạn xác nhận (tối đa '.$maxPending
                        .'). Vui lòng chờ khách sạn xử lý hoặc hủy bớt yêu cầu trước khi đặt thêm.');
                }
            },
        ];
    }

    public function messages(): array
    {
        $capacity = $this->route('roomType')->capacity;

        return [
            'check_in_date.required' => 'Vui lòng chọn ngày nhận phòng.',
            'check_in_date.date' => 'Ngày nhận phòng không đúng định dạng.',
            'check_in_date.after_or_equal' => 'Ngày nhận phòng không được trước ngày hôm nay.',

            'check_out_date.required' => 'Vui lòng chọn ngày trả phòng.',
            'check_out_date.date' => 'Ngày trả phòng không đúng định dạng.',
            'check_out_date.after' => 'Thời gian lưu trú không hợp lệ: ngày trả phòng phải sau ngày nhận phòng.',

            'guest_count.required' => 'Vui lòng nhập số lượng khách.',
            'guest_count.integer' => 'Số lượng khách phải là số nguyên.',
            'guest_count.min' => 'Số lượng khách tối thiểu là 1.',
            'guest_count.max' => 'Số lượng khách vượt quá sức chứa của loại phòng (tối đa '.$capacity.' khách).',

            'contact_name.required' => 'Vui lòng nhập tên người liên hệ.',
            'contact_name.string' => 'Tên người liên hệ không hợp lệ.',
            'contact_name.max' => 'Tên người liên hệ không được vượt quá 255 ký tự.',

            'contact_phone.required' => 'Vui lòng nhập số điện thoại liên hệ.',
            'contact_phone.string' => 'Số điện thoại không hợp lệ.',
            'contact_phone.max' => 'Số điện thoại không được vượt quá 20 ký tự.',
            'contact_phone.regex' => 'Số điện thoại không hợp lệ. Ví dụ: 0901234567 hoặc +84901234567.',

            'contact_email.email' => 'Email liên hệ không đúng định dạng.',

            'note.string' => 'Ghi chú không hợp lệ.',
            'note.max' => 'Ghi chú không được vượt quá 1000 ký tự.',
        ];
    }
}
