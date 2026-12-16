<?php

namespace App\Http\Requests;

use App\Models\Booking;
use App\Models\StayGuest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateStayInfoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn (array $person) => array_merge($person, [
            'full_name' => preg_replace('/\s+/u', ' ', trim((string) ($person['full_name'] ?? ''))),
            'document_number' => strtoupper(preg_replace('/[\s.\-]/', '', (string) ($person['document_number'] ?? ''))) ?: null,
            'document_type' => ($person['document_type'] ?? null) ?: null,
            'nationality' => trim((string) ($person['nationality'] ?? '')),
            'phone' => preg_replace('/[\s.\-]/', '', (string) ($person['phone'] ?? '')) ?: null,
        ]);

        $this->merge([
            'primary' => $clean((array) $this->input('primary', [])),
            'companions' => collect((array) $this->input('companions', []))
                ->map(fn ($person) => $clean((array) $person))
                ->filter(fn ($person) => filled($person['full_name']) || filled($person['date_of_birth'] ?? null) || filled($person['document_number']))
                ->values()
                ->all(),
        ]);
    }

    public function rules(): array
    {
        $types = Rule::in(array_keys(StayGuest::documentTypes()));
        $maxCompanions = max((int) $this->booking()->room?->capacity - 1, 0);

        return [
            'primary' => ['required', 'array'],
            'primary.full_name' => ['required', 'string', 'max:255', 'regex:/^[\pL\s\.\'-]+$/u'],
            'primary.date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'primary.document_type' => ['required', $types],
            'primary.document_number' => ['nullable', 'string', 'max:20'],
            'primary.nationality' => ['required', 'string', 'max:100'],
            'primary.phone' => ['nullable', 'regex:/^(\+?84|0)\d{9,10}$/'],
            'primary.email' => ['nullable', 'email', 'max:255'],

            'companions' => ['array', 'max:'.$maxCompanions],
            'companions.*.id' => ['nullable', 'integer'],
            'companions.*.full_name' => ['required', 'string', 'max:255', 'regex:/^[\pL\s\.\'-]+$/u'],
            'companions.*.date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'companions.*.document_type' => ['nullable', 'required_with:companions.*.document_number', $types],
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

                $primary = $this->input('primary');
                $current = $this->booking()->primaryStayGuest;

                if (blank($primary['document_number']) && (! $current?->document_number || $current->document_type !== $primary['document_type'])) {
                    $validator->errors()->add('primary.document_number', 'Vui lòng nhập số giấy tờ tùy thân của người đứng tên (bắt buộc khi đổi loại giấy tờ).');
                }

                $this->checkPerson($validator, 'primary', $primary, 'người đứng tên');

                foreach ((array) $this->input('companions') as $i => $person) {
                    $this->checkPerson($validator, "companions.$i", $person, 'người đi cùng #'.($i + 1));
                }
            },
        ];
    }

    private function checkPerson(Validator $validator, string $key, array $person, string $who): void
    {
        $type = $person['document_type'] ?? null;
        $number = $person['document_number'] ?? null;

        if ($number && $type === StayGuest::DOCUMENT_CCCD && ! preg_match('/^\d{12}$/', $number)) {
            $validator->errors()->add("$key.document_number", "Số CCCD của $who phải gồm đúng 12 chữ số.");
        }

        if ($number && $type === StayGuest::DOCUMENT_PASSPORT && ! preg_match('/^[A-Z0-9]{6,9}$/', $number)) {
            $validator->errors()->add("$key.document_number", "Số hộ chiếu của $who gồm 6-9 ký tự chữ và số.");
        }

        if ($type === StayGuest::DOCUMENT_CCCD && ! in_array(CheckInRequest::normalizeName($person['nationality']), ['viet nam', 'vietnam', 'vn'], true)) {
            $validator->errors()->add("$key.nationality", "CCCD chỉ cấp cho công dân Việt Nam. Vui lòng kiểm tra lại quốc tịch hoặc loại giấy tờ của $who.");
        }
    }

    public function messages(): array
    {
        $capacity = (int) $this->booking()->room?->capacity;

        return [
            'primary.full_name.required' => 'Vui lòng nhập họ tên người đứng tên nhận phòng.',
            'primary.full_name.regex' => 'Họ tên người đứng tên chỉ gồm chữ cái, khoảng trắng và dấu chấm, gạch nối.',
            'primary.date_of_birth.required' => 'Vui lòng nhập ngày sinh người đứng tên.',
            'primary.date_of_birth.date' => 'Ngày sinh người đứng tên không hợp lệ.',
            'primary.date_of_birth.before' => 'Ngày sinh người đứng tên phải trước ngày hôm nay.',
            'primary.document_type.required' => 'Vui lòng chọn loại giấy tờ của người đứng tên.',
            'primary.document_type.in' => 'Loại giấy tờ chỉ có thể là CCCD hoặc hộ chiếu.',
            'primary.nationality.required' => 'Vui lòng nhập quốc tịch người đứng tên.',
            'primary.phone.regex' => 'Số điện thoại không hợp lệ.',
            'primary.email.email' => 'Email không hợp lệ.',

            'companions.max' => "Phòng chỉ chứa tối đa {$capacity} khách, không thể thêm quá ".max($capacity - 1, 0).' người đi cùng.',
            'companions.*.full_name.required' => 'Vui lòng nhập họ tên người đi cùng.',
            'companions.*.full_name.regex' => 'Họ tên người đi cùng chỉ gồm chữ cái, khoảng trắng và dấu chấm, gạch nối.',
            'companions.*.date_of_birth.required' => 'Vui lòng nhập ngày sinh người đi cùng.',
            'companions.*.date_of_birth.date' => 'Ngày sinh người đi cùng không hợp lệ.',
            'companions.*.date_of_birth.before' => 'Ngày sinh người đi cùng phải trước ngày hôm nay.',
            'companions.*.document_type.required_with' => 'Vui lòng chọn loại giấy tờ cho số giấy tờ của người đi cùng.',
            'companions.*.nationality.required' => 'Vui lòng nhập quốc tịch người đi cùng.',
        ];
    }

    private function booking(): Booking
    {
        return $this->route('booking');
    }
}
