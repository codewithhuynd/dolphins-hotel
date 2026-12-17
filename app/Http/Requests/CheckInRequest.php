<?php

namespace App\Http\Requests;

use App\Models\Booking;
use App\Models\StayGuest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'full_name' => preg_replace('/\s+/u', ' ', trim((string) $this->input('full_name'))),
            'document_number' => strtoupper(preg_replace('/[\s.\-]/', '', (string) $this->input('document_number'))),
            'nationality' => trim((string) $this->input('nationality')),
            'phone' => preg_replace('/[\s.\-]/', '', (string) $this->input('phone')) ?: null,
        ]);
    }

    public function rules(): array
    {
        $documentRule = $this->input('document_type') === StayGuest::DOCUMENT_PASSPORT
            ? 'regex:/^[A-Z0-9]{6,9}$/'
            : 'regex:/^\d{12}$/';

        return [
            'full_name' => ['required', 'string', 'max:255', 'regex:/^[\pL\s\.\'-]+$/u'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'document_type' => ['required', Rule::in(array_keys(StayGuest::documentTypes()))],
            'document_number' => ['required', 'string', $documentRule],
            'nationality' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'regex:/^(\+?84|0)\d{9,10}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'document_verified' => ['accepted'],
            'name_mismatch_confirmed' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->input('document_type') === StayGuest::DOCUMENT_CCCD && ! self::isVietnam((string) $this->input('nationality'))) {
                    $validator->errors()->add('nationality', 'Căn cước công dân chỉ cấp cho công dân Việt Nam. Vui lòng kiểm tra lại quốc tịch hoặc chọn loại giấy tờ "Hộ chiếu".');
                }

                $bookedName = $this->booking()->customerName();

                if (self::normalizeName((string) $this->input('full_name')) !== self::normalizeName((string) $bookedName)
                    && ! $this->boolean('name_mismatch_confirmed')) {
                    $validator->errors()->add('full_name', 'Họ tên trên giấy tờ ("'.$this->input('full_name').'") không khớp với tên người đặt phòng ("'
                        .$bookedName.'"). Vui lòng kiểm tra và điều chỉnh, hoặc đánh dấu "Người nhận phòng khác người đặt" nếu đã xác minh.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.required' => 'Vui lòng nhập họ tên theo giấy tờ tùy thân.',
            'full_name.regex' => 'Họ tên chỉ gồm chữ cái, khoảng trắng và dấu chấm, gạch nối.',
            'date_of_birth.required' => 'Vui lòng nhập ngày sinh của khách.',
            'date_of_birth.date' => 'Ngày sinh không hợp lệ.',
            'date_of_birth.before' => 'Ngày sinh phải trước ngày hôm nay.',
            'date_of_birth.after' => 'Ngày sinh không hợp lệ.',
            'document_type.required' => 'Vui lòng chọn loại giấy tờ tùy thân.',
            'document_type.in' => 'Loại giấy tờ chỉ có thể là CCCD hoặc hộ chiếu.',
            'document_number.required' => 'Vui lòng nhập số CCCD / hộ chiếu.',
            'document_number.regex' => $this->input('document_type') === StayGuest::DOCUMENT_PASSPORT
                ? 'Số hộ chiếu gồm 6-9 ký tự chữ và số. Vui lòng kiểm tra lại.'
                : 'Số CCCD phải gồm đúng 12 chữ số. Vui lòng kiểm tra lại.',
            'nationality.required' => 'Vui lòng nhập quốc tịch.',
            'phone.regex' => 'Số điện thoại không hợp lệ.',
            'email.email' => 'Email không hợp lệ.',
            'document_verified.accepted' => 'Bạn cần kiểm tra giấy tờ tùy thân bản gốc của khách trước khi xác nhận nhận phòng. Khách không xuất trình được giấy tờ hợp lệ thì chưa thể check-in.',
        ];
    }

    public static function normalizeName(string $name): string
    {
        return Str::of($name)->ascii()->lower()->squish()->value();
    }

    private static function isVietnam(string $nationality): bool
    {
        return in_array(self::normalizeName($nationality), ['viet nam', 'vietnam', 'vn'], true);
    }

    private function booking(): Booking
    {
        return $this->route('booking');
    }
}
