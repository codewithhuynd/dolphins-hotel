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
            'companions' => collect((array) $this->input('companions', []))
                ->map(fn ($person) => [
                    'full_name' => preg_replace('/\s+/u', ' ', trim((string) ($person['full_name'] ?? ''))),
                    'date_of_birth' => ($person['date_of_birth'] ?? null) ?: null,
                    'document_type' => ($person['document_type'] ?? null) ?: null,
                    'document_number' => strtoupper(preg_replace('/[\s.\-]/', '', (string) ($person['document_number'] ?? ''))) ?: null,
                    'nationality' => trim((string) ($person['nationality'] ?? '')),
                ])
                ->filter(fn (array $person) => filled($person['full_name']) || filled($person['date_of_birth']) || filled($person['document_number']))
                ->values()
                ->all(),
        ]);
    }

    /** Số người đi cùng phải khai báo = số khách của đơn - 1 (người đứng tên). */
    private function companionCount(): int
    {
        return max((int) $this->booking()->guest_count - 1, 0);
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

            'companions' => $this->companionCount() > 0
                ? ['required', 'array', 'size:'.$this->companionCount()]
                : ['nullable', 'array', 'max:0'],
            'companions.*.full_name' => ['required', 'string', 'max:255', 'regex:/^[\pL\s\.\'-]+$/u'],
            'companions.*.date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'companions.*.document_type' => ['nullable', 'required_with:companions.*.document_number', Rule::in(array_keys(StayGuest::documentTypes()))],
            'companions.*.document_number' => ['nullable', 'string', 'max:20'],
            'companions.*.nationality' => ['required', 'string', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach ((array) $this->input('companions') as $i => $person) {
                    $who = 'người đi cùng #'.($i + 1);
                    $type = $person['document_type'] ?? null;
                    $number = $person['document_number'] ?? null;

                    if ($number && $type === StayGuest::DOCUMENT_CCCD && ! preg_match('/^\d{12}$/', $number)) {
                        $validator->errors()->add("companions.$i.document_number", "Số CCCD của $who phải gồm đúng 12 chữ số.");
                    }

                    if ($number && $type === StayGuest::DOCUMENT_PASSPORT && ! preg_match('/^[A-Z0-9]{6,9}$/', $number)) {
                        $validator->errors()->add("companions.$i.document_number", "Số hộ chiếu của $who gồm 6-9 ký tự chữ và số.");
                    }

                    if ($type === StayGuest::DOCUMENT_CCCD && ! self::isVietnam((string) $person['nationality'])) {
                        $validator->errors()->add("companions.$i.nationality", "CCCD chỉ cấp cho công dân Việt Nam. Vui lòng kiểm tra lại quốc tịch hoặc loại giấy tờ của $who.");
                    }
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
            'companions.required' => $this->companionMessage(),
            'companions.size' => $this->companionMessage(),
            'companions.max' => 'Đặt phòng chỉ có 1 khách, không khai báo thêm người đi cùng.',
            'companions.*.full_name.required' => 'Vui lòng nhập họ tên người đi cùng.',
            'companions.*.full_name.regex' => 'Họ tên người đi cùng chỉ gồm chữ cái, khoảng trắng và dấu chấm, gạch nối.',
            'companions.*.date_of_birth.required' => 'Vui lòng nhập ngày sinh người đi cùng.',
            'companions.*.date_of_birth.date' => 'Ngày sinh người đi cùng không hợp lệ.',
            'companions.*.date_of_birth.before' => 'Ngày sinh người đi cùng phải trước ngày hôm nay.',
            'companions.*.document_type.required_with' => 'Vui lòng chọn loại giấy tờ cho số giấy tờ của người đi cùng.',
            'companions.*.nationality.required' => 'Vui lòng nhập quốc tịch người đi cùng.',
            'document_verified.accepted' => 'Bạn cần kiểm tra giấy tờ tùy thân bản gốc của khách trước khi xác nhận nhận phòng. Khách không xuất trình được giấy tờ hợp lệ thì chưa thể check-in.',
        ];
    }

    private function companionMessage(): string
    {
        $guests = (int) $this->booking()->guest_count;

        return 'Đặt phòng có '.$guests.' khách: vui lòng khai báo lưu trú đủ '.$guests.' người (người đứng tên và '
            .$this->companionCount().' người đi cùng), hiện mới có '.(count((array) $this->input('companions')) + 1).' người.';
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
