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
            'room_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'capacity' => ['required', 'integer', 'min:1', 'max:10'],
            'status' => ['required', Rule::in(RoomStatus::values())],
        ];
    }

    public function messages(): array
    {
        return [
            'room_code.required' => 'Vui lòng nhập mã phòng.',
            'room_code.alpha_dash' => 'Mã phòng chỉ gồm chữ, số, dấu gạch ngang hoặc gạch dưới.',
            'room_code.uppercase' => 'Mã phòng phải viết IN HOA (ví dụ: P101).',
            'room_code.max' => 'Mã phòng không được vượt quá 20 ký tự.',
            'room_code.unique' => 'Mã phòng này đã tồn tại.',
            'room_name.required' => 'Vui lòng nhập tên phòng.',
            'room_name.max' => 'Tên phòng không được vượt quá 255 ký tự.',
            'price.required' => 'Vui lòng nhập giá phòng.',
            'price.numeric' => 'Giá phòng phải là số.',
            'price.min' => 'Giá phòng không được âm.',
            'price.max' => 'Giá phòng tối đa là 100.000.000đ.',
            'capacity.required' => 'Vui lòng nhập sức chứa.',
            'capacity.integer' => 'Sức chứa phải là số nguyên.',
            'capacity.min' => 'Sức chứa tối thiểu là 1 khách.',
            'capacity.max' => 'Sức chứa tối đa là 10 khách.',
            'status.required' => 'Vui lòng chọn trạng thái phòng.',
            'status.in' => 'Trạng thái phòng không hợp lệ.',
        ];
    }
}
