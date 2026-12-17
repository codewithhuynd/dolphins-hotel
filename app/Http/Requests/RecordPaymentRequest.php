<?php

namespace App\Http\Requests;

use App\Models\Booking;
use App\Models\PaymentTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RecordPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $amount = preg_replace('/[\s.,]/', '', (string) $this->input('amount'));
        $reference = strtoupper(preg_replace('/\s+/', '', (string) $this->input('reference_code')));

        $this->merge([
            'amount' => $amount,
            'reference_code' => $this->input('method') === PaymentTransaction::METHOD_BANKING && $reference !== '' ? $reference : null,
        ]);
    }

    public function rules(): array
    {
        $remaining = $this->booking()->remainingToPay();

        return [
            'method' => ['required', Rule::in(array_keys(PaymentTransaction::methodOptions()))],
            'amount' => ['required', 'integer', 'min:1', 'max:'.max((int) floor($remaining), 0)],
            'reference_code' => [
                'nullable',
                'required_if:method,'.PaymentTransaction::METHOD_BANKING,
                'string',
                'max:100',
                Rule::unique('payment_transactions', 'reference_code')->where('method', PaymentTransaction::METHOD_BANKING),
            ],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'received_confirmed' => ['accepted_if:action,confirm'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($reason = $this->booking()->paymentBlockReason()) {
                    $validator->errors()->add('booking', $reason);
                }
            },
        ];
    }

    public function messages(): array
    {
        $remaining = number_format($this->booking()->remainingToPay(), 0, ',', '.');

        return [
            'method.required' => 'Vui lòng chọn phương thức thanh toán.',
            'method.in' => 'Phương thức thanh toán chỉ có thể là tiền mặt hoặc chuyển khoản.',

            'amount.required' => 'Vui lòng nhập số tiền khách thanh toán.',
            'amount.integer' => 'Số tiền thanh toán không hợp lệ. Vui lòng nhập lại số tiền (chỉ gồm chữ số).',
            'amount.min' => 'Số tiền thanh toán phải lớn hơn 0. Vui lòng nhập lại.',
            'amount.max' => "Số tiền thanh toán không được vượt quá số tiền còn lại ({$remaining} VND). Vui lòng nhập lại.",

            'reference_code.required_if' => 'Vui lòng nhập mã giao dịch ngân hàng để đối soát khoản chuyển khoản.',
            'reference_code.max' => 'Mã giao dịch ngân hàng không được vượt quá 100 ký tự.',
            'reference_code.unique' => 'Mã giao dịch ngân hàng này đã được ghi nhận trước đó, không thể ghi trùng.',

            'note.max' => 'Ghi chú không được vượt quá 500 ký tự.',

            'idempotency_key.required' => 'Phiên nhập liệu không hợp lệ, vui lòng tải lại trang và thử lại.',

            'received_confirmed.accepted_if' => $this->input('method') === PaymentTransaction::METHOD_CASH
                ? 'Bạn cần xác nhận đã nhận đủ tiền mặt từ khách trước khi ghi nhận.'
                : 'Bạn cần xác nhận đã kiểm tra tiền đã vào tài khoản trước khi ghi nhận.',
        ];
    }

    private function booking(): Booking
    {
        return $this->route('booking');
    }
}
