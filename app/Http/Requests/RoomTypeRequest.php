<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoomTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => preg_replace('/\s+/u', ' ', trim((string) $this->input('name'))),
            'price' => preg_replace('/[\s.,]/', '', (string) $this->input('price')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function rules(): array
    {
        $type = $this->route('room_type');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('room_types', 'name')->ignore($type?->id)],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'capacity' => ['required', 'integer', 'min:1', 'max:10'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['boolean'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên loại phòng.',
            'name.max' => 'Tên loại phòng không được vượt quá 100 ký tự.',
            'name.unique' => 'Tên loại phòng này đã tồn tại.',
            'price.required' => 'Vui lòng nhập giá mỗi đêm.',
            'price.integer' => 'Giá phòng phải là số nguyên (VND).',
            'price.min' => 'Giá phòng không được âm.',
            'price.max' => 'Giá phòng tối đa là 100.000.000đ.',
            'capacity.required' => 'Vui lòng nhập sức chứa.',
            'capacity.integer' => 'Sức chứa phải là số nguyên.',
            'capacity.min' => 'Sức chứa tối thiểu là 1 khách.',
            'capacity.max' => 'Sức chứa tối đa là 10 khách.',
            'description.max' => 'Mô tả không được vượt quá 5000 ký tự.',
            'images.max' => 'Mỗi lần chỉ tải tối đa 10 ảnh.',
            'images.*.image' => 'File tải lên phải là ảnh.',
            'images.*.max' => 'Mỗi ảnh không được vượt quá 5MB.',
        ];
    }
}
