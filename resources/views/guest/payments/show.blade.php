<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Thanh toán </title>

    @include('partials.tailwind-brand')

</head>

<body class="bg-ivory font-sans text-slate-700 min-h-screen">

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <div class="flex items-center justify-between border-b pb-4 mb-8">

            <a href="{{ route('guest.bookings.index') }}"
                class="flex items-center gap-2 text-sm font-semibold text-slate-700 hover:text-navy transition">

                <svg class="w-4 h-4"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24">

                    <path stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>

                Quay lại Đơn đặt phòng của tôi
            </a>

        </div>

        @php
        $defaultMethod = $paymentMethods->first();
        @endphp

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">

            <div class="lg:col-span-7 space-y-6">

                <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">

                    <div class="h-1.5 bg-navy"></div>

                    <div class="p-6 sm:p-8">

                        <div class="flex flex-wrap items-center justify-between gap-3 mb-6">

                            <span class="bg-navy-soft text-navy text-xs font-bold px-3 py-1 rounded-full uppercase tracking-widest">
                                {{ $payment->displayTypeLabel() }}
                            </span>

                            @if($payment->deposit_deadline)

                            <div class="bg-wait-soft text-wait text-xs px-3 py-1 rounded-lg">
                                Hạn:
                                {{ $payment->deposit_deadline->format('d/m/Y H:i') }}
                            </div>

                            @endif
                        </div>

                        <h1 class="font-serif text-3xl text-charcoal mb-2">

                            {{ $payment->type === 'deposit'
                                ? 'Thanh toán tiền cọc'
                                : 'Thanh toán phần còn lại' }}

                        </h1>

                        <p class="text-sm text-muted mb-6">
                            Vui lòng chuyển khoản đúng số tiền bên dưới.
                        </p>

                        <div class="bg-ivory rounded-xl border p-5">

                            <div class="text-xs uppercase tracking-widest text-muted mb-2">
                                Số tiền cần thanh toán
                            </div>

                            <div class="text-3xl font-extrabold text-ok">
                                {{ number_format($payment->deposit_amount) }} VND
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4 mt-6 border-t pt-5 text-sm">

                            <div>

                                <div class="text-muted text-xs mb-1">
                                    Mã giao dịch
                                </div>

                                <div class="font-bold">
                                    {{ $payment->transaction_code }}
                                </div>
                            </div>

                            <div>

                                <div class="text-muted text-xs mb-1">
                                    Trạng thái
                                </div>

                                <div class="font-bold capitalize">
                                    {{ $payment->displayStatusLabel() }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border shadow-sm p-6 sm:p-8">

                    <h2 class="font-serif text-xl text-charcoal mb-6">
                        Thông tin thanh toán
                    </h2>

                    <div class="space-y-4">

                        <div class="flex justify-between border-b border-dashed pb-3">

                            <span class="text-muted">
                                Phương thức
                            </span>

                            <span id="method-name" class="font-bold">
                                {{ $defaultMethod?->name }}
                            </span>
                        </div>

                        <div class="flex justify-between border-b border-dashed pb-3">

                            <span class="text-muted">
                                Số tài khoản
                            </span>

                            <span id="account-number"
                                class="font-bold font-mono">

                                {{ $defaultMethod?->account_number ?? '---' }}

                            </span>
                        </div>

                        <div class="flex justify-between border-b border-dashed pb-3">

                            <span class="text-muted">
                                Chủ tài khoản
                            </span>

                            <span id="account-name"
                                class="font-bold uppercase">

                                {{ $defaultMethod?->account_name ?? '---' }}

                            </span>
                        </div>

                        <div id="qr-container"
                            class="{{ $defaultMethod?->type === 'vnpay' && $defaultMethod?->qr_image ? '' : 'hidden' }} pt-4">

                            <div class="text-sm text-muted mb-3">
                                Quét mã QR
                            </div>

                            <img id="qr-image"
                                src="{{ $defaultMethod?->qr_image
            ? asset('storage/' . $defaultMethod->qr_image)
            : '' }}"
                                class="w-72 rounded-xl border">
                        </div>

                        <div class="bg-navy-soft border rounded-xl p-4 flex justify-between items-center">

                            <span class="text-sm text-muted">
                                Nội dung CK
                            </span>

                            <span class="font-bold text-navy font-mono">
                                {{ $payment->transaction_code }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-5">

                <div class="bg-white rounded-2xl border shadow-sm p-6 sm:p-8 sticky top-8">

                    <h2 class="font-serif text-xl text-charcoal mb-6">
                        Xác nhận thanh toán
                    </h2>

                    @if ($errors->any())

                    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-4 mb-6 text-sm">

                        <ul class="list-disc pl-5 space-y-1">

                            @foreach ($errors->all() as $error)

                            <li>{{ $error }}</li>

                            @endforeach

                        </ul>
                    </div>

                    @endif

                    @if(session('success'))

                    <div class="bg-ok-soft border border-ok-line text-ok rounded-xl p-4 mb-6 text-sm">
                        {{ session('success') }}
                    </div>

                    @endif

                    <form
                        method="POST"
                        enctype="multipart/form-data"
                        action="{{ route('guest.payments.upload-proof', $payment) }}"
                        class="space-y-5">

                        @csrf

                        <div id="proof-image-section">

                            <label class="block text-sm font-semibold mb-2" id="proof-image-label">
                                Ảnh bill chuyển khoản
                            </label>

                            <p class="text-xs text-muted mb-2" id="proof-image-hint">
                                Bắt buộc khi chọn phương thức online. Không cần thiết với thanh toán tiền mặt.
                            </p>

                            <input
                                id="proof-image-input"
                                type="file"
                                name="proof_image"
                                class="w-full border rounded-xl p-3 bg-ivory">
                        </div>

                        <div>

                            <label class="block text-sm font-semibold mb-2">
                                Phương thức thanh toán
                            </label>

                            <select
                                id="payment-method-select"
                                name="payment_method_id"
                                required
                                class="w-full border rounded-xl p-3 bg-ivory">

                                @foreach($paymentMethods as $method)

                                <option value="{{ $method->id }}">
                                    {{ $method->name }}
                                </option>

                                @endforeach

                            </select>
                        </div>

                        <button
                            type="submit"
                            class="w-full bg-navy hover:bg-navy-dark text-white font-bold py-4 rounded-xl transition">

                            Tôi đã thanh toán
                        </button>
                    </form>
                </div>
            </div>
        </div>

    </div>

    <script>
        const paymentMethods = @json($paymentMethods);

        const select = document.getElementById('payment-method-select');

        const proofImageSection = document.getElementById('proof-image-section');

        const proofImageInput = document.getElementById('proof-image-input');

        const proofImageLabel = document.getElementById('proof-image-label');

        const proofImageHint = document.getElementById('proof-image-hint');

        const methodName = document.getElementById('method-name');

        const accountNumber = document.getElementById('account-number');

        const accountName = document.getElementById('account-name');

        const qrImage = document.getElementById('qr-image');

        const qrContainer = document.getElementById('qr-container');

        select.addEventListener('change', function() {

            const selectedId = this.value;

            const method = paymentMethods.find(
                item => item.id == selectedId
            );

            if (!method) return;

            const isCashMethod = method.type === 'cash';

            proofImageSection.classList.toggle('hidden', isCashMethod);

            proofImageInput.required = !isCashMethod;

            proofImageLabel.innerText = isCashMethod
                ? 'Ảnh minh chứng (tùy chọn)'
                : 'Ảnh bill chuyển khoản';

            proofImageHint.innerText = isCashMethod
                ? 'Bạn có thể bỏ qua ảnh minh chứng khi chọn thanh toán tiền mặt.'
                : 'Bắt buộc khi chọn phương thức online.';

            methodName.innerText = method.name ?? '---';

            accountNumber.innerText = method.account_number ?? '---';

            accountName.innerText = method.account_name ?? '---';

            if (method.type === 'vnpay' && method.qr_image) {

                qrImage.src = '/storage/' + method.qr_image;

                qrContainer.classList.remove('hidden');

            } else {

                qrContainer.classList.add('hidden');
            }
        });

        select.dispatchEvent(new Event('change'));
    </script>

    @include('partials.notification-modal')
</body>

</html>