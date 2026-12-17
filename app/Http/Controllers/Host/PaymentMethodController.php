<?php

namespace App\Http\Controllers\Host;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentMethodRequest;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\Storage;

class PaymentMethodController extends Controller
{
    public function index()
    {
        $paymentMethods = PaymentMethod::latest()->get();

        return view('host.payment-methods.index', compact('paymentMethods'));
    }

    public function create()
    {
        return view('host.payment-methods.create');
    }

    public function store(PaymentMethodRequest $request)
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('qr_image')) {
            $data['qr_image'] = $request->file('qr_image')->store('payment-methods', 'public');
        }

        PaymentMethod::create($data);

        return redirect()
            ->route('host.payment-methods.index')
            ->with('success', 'Đã thêm phương thức thanh toán.');
    }

    public function edit(PaymentMethod $paymentMethod)
    {
        return view('host.payment-methods.edit', compact('paymentMethod'));
    }

    public function update(PaymentMethodRequest $request, PaymentMethod $paymentMethod)
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('qr_image')) {
            $this->deleteQrImage($paymentMethod);
            $data['qr_image'] = $request->file('qr_image')->store('payment-methods', 'public');
        }

        $paymentMethod->update($data);

        return redirect()
            ->route('host.payment-methods.index')
            ->with('success', 'Đã cập nhật phương thức thanh toán.');
    }

    public function destroy(PaymentMethod $paymentMethod)
    {
        $this->deleteQrImage($paymentMethod);
        $paymentMethod->delete();

        return back()->with('success', 'Đã xoá phương thức thanh toán.');
    }

    private function deleteQrImage(PaymentMethod $paymentMethod): void
    {
        if ($paymentMethod->qr_image) {
            Storage::disk('public')->delete($paymentMethod->qr_image);
        }
    }
}
