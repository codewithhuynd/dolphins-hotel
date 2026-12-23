<?php

namespace App\Http\Requests;

use App\Enums\RoomStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'room_code' => trim((string) $this->input('room_code')),
            'note' => filled($this->input('note')) ? trim((string) $this->input('note')) : null,
        ]);
    }

    public function rules(): array
    {
        $room = $this->route('room');

        return [
            'room_code' => [
                'required',
                'alpha_dash',
                'uppercase',
                'max:20',
                Rule::unique('rooms', 'room_code')->ignore($room?->id),
            ],
            'room_type_id' => ['required', 'integer', Rule::exists('room_types', 'id')],
            'floor' => ['required', 'integer', 'min:1', 'max:50'],
            'note' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(RoomStatus::values())],
        ];
    }

    public function messages(): array
    {
        return [
            'room_code.required' => 'Vui lòng nhập mã phòng.',
            'room_code.alpha_dash' => 'Mã phòng chỉ gồm chữ, số, dấu gạch ngang hoặc gạch dưới.',
            'room_code.uppercase' => 'Mã phòng phải viết IN HOA (ví dụ: A101).',
            'room_code.max' => 'Mã phòng không được vượt quá 20 ký tự.',
            'room_code.unique' => 'Mã phòng này đã tồn tại.',
            'room_type_id.required' => 'Vui lòng chọn loại phòng.',
            'room_type_id.integer' => 'Loại phòng không hợp lệ.',
            'room_type_id.exists' => 'Loại phòng đã chọn không tồn tại.',
            'floor.required' => 'Vui lòng nhập tầng.',
            'floor.integer' => 'Tầng phải là số nguyên.',
            'floor.min' => 'Tầng tối thiểu là 1.',
            'floor.max' => 'Tầng tối đa là 50.',
            'note.max' => 'Ghi chú không được vượt quá 255 ký tự.',
            'status.required' => 'Vui lòng chọn trạng thái phòng.',
            'status.in' => 'Trạng thái phòng không hợp lệ.',
        ];
    }
}
