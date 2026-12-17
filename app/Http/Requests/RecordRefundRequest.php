<?php

namespace App\Http\Requests;

use App\Models\PaymentTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $banking = $this->input('method') === PaymentTransaction::METHOD_BANKING;
        $reference = strtoupper(preg_replace('/\s+/', '', (string) $this->input('reference_code')));

        $this->merge([
            'amount' => preg_replace('/[\s.,]/', '', (string) $this->input('amount')),
            'reference_code' => $banking && $reference !== '' ? $reference : null,
            'bank_account_number' => preg_replace('/\s+/', '', (string) $this->input('bank_account_number')),
        ]);
    }

    public function rules(): array
    {
        $banking = 'required_if:method,'.PaymentTransaction::METHOD_BANKING;

        return [
            'source' => ['required', 'string', 'max:40'],
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(array_keys(PaymentTransaction::methodOptions()))],
            'bank_name' => ['nullable', $banking, 'string', 'max:255'],
            'bank_account_number' => ['nullable', $banking, 'string', 'max:30', 'regex:/^[0-9A-Za-z\-]+$/'],
            'bank_account_name' => ['nullable', $banking, 'string', 'max:255'],
            'reference_code' => [
                'nullable',
                $banking,
                'string',
                'max:100',
                Rule::unique('refund_transactions', 'reference_code')->where('method', PaymentTransaction::METHOD_BANKING),
            ],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'refund_done' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'source.required' => 'Vui lòng chọn giao dịch thanh toán ban đầu cần hoàn.',

            'amount.required' => 'Vui lòng nhập số tiền hoàn.',
            'amount.integer' => 'Số tiền hoàn không hợp lệ. Vui lòng nhập lại (chỉ gồm chữ số).',
            'amount.min' => 'Số tiền hoàn phải lớn hơn 0. Vui lòng kiểm tra lại.',

            'method.required' => 'Vui lòng chọn phương thức hoàn tiền.',
            'method.in' => 'Phương thức hoàn tiền chỉ có thể là tiền mặt hoặc chuyển khoản.',

            'bank_name.required_if' => 'Hoàn tiền bằng chuyển khoản cần tên ngân hàng nhận tiền. Vui lòng bổ sung trước khi tiếp tục.',
            'bank_account_number.required_if' => 'Hoàn tiền bằng chuyển khoản cần số tài khoản nhận tiền. Vui lòng bổ sung trước khi tiếp tục.',
            'bank_account_number.regex' => 'Số tài khoản chỉ gồm chữ số, chữ cái và dấu gạch ngang.',
            'bank_account_number.max' => 'Số tài khoản không được vượt quá 30 ký tự.',
            'bank_account_name.required_if' => 'Hoàn tiền bằng chuyển khoản cần tên chủ tài khoản. Vui lòng bổ sung trước khi tiếp tục.',

            'reference_code.required_if' => 'Vui lòng nhập mã giao dịch chuyển khoản hoàn tiền để đối soát.',
            'reference_code.max' => 'Mã giao dịch không được vượt quá 100 ký tự.',
            'reference_code.unique' => 'Mã giao dịch chuyển khoản này đã được ghi nhận cho một lần hoàn tiền khác, không thể ghi trùng.',

            'note.max' => 'Ghi chú không được vượt quá 500 ký tự.',
            'idempotency_key.required' => 'Phiên nhập liệu không hợp lệ, vui lòng tải lại trang và thử lại.',

            'refund_done.accepted' => $this->input('method') === PaymentTransaction::METHOD_BANKING
                ? 'Bạn cần chuyển khoản cho khách và kiểm tra giao dịch thành công trước khi xác nhận hoàn tiền.'
                : 'Bạn cần trả tiền mặt cho khách trước khi xác nhận hoàn tiền.',
        ];
    }
}
