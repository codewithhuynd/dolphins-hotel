<?php

namespace App\Http\Requests;

use App\Enums\RoomStatus;
use App\Models\RoomAssignment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoomTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['reason' => trim((string) $this->input('reason'))]);
    }

    public function rules(): array
    {
        return [
            'room_id' => ['required', 'integer'],
            'cause' => ['required', Rule::in(array_keys(RoomAssignment::causeOptions()))],
            'reason' => ['required', 'string', 'max:255'],
            'old_room_status' => ['required', Rule::in([RoomStatus::Maintenance->value, RoomStatus::Cleaning->value])],
        ];
    }

    public function messages(): array
    {
        return [
            'room_id.required' => 'Vui lòng chọn phòng mới cho khách.',
            'room_id.integer' => 'Phòng được chọn không hợp lệ. Vui lòng chọn lại.',
            'cause.required' => 'Vui lòng chọn nguyên nhân đổi phòng: Lỗi khách sạn hoặc Khách yêu cầu.',
            'cause.in' => 'Nguyên nhân đổi phòng chỉ có thể là Lỗi khách sạn hoặc Khách yêu cầu.',
            'reason.required' => 'Vui lòng nhập lý do đổi phòng.',
            'reason.max' => 'Lý do đổi phòng không được vượt quá 255 ký tự.',
            'old_room_status.required' => 'Vui lòng chọn trạng thái cho phòng cũ sau khi khách chuyển đi (Bảo trì hoặc Đang dọn).',
            'old_room_status.in' => 'Phòng cũ chỉ có thể chuyển sang Bảo trì hoặc Đang dọn.',
        ];
    }
}
