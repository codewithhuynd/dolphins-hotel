<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Hủy booking</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;600;700&family=Lora:wght@600&display=swap">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: 'Be Vietnam Pro', system-ui, sans-serif;
            background: #F9F7F2;
            color: #23272E;
            padding: 40px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        .box {
            width: 100%;
            max-width: 600px;
            background: #ffffff;
            padding: 35px;
            border-radius: 12px;
            border: 1px solid #E3E2DC;
            box-shadow: 0 12px 32px rgba(28, 53, 87, 0.08);
        }
        h1 {
            font-family: inherit;
            color: #1C3557;
            font-size: 26px;
            margin-bottom: 25px;
            text-align: center;
            border-bottom: 1px solid #E3E2DC;
            padding-bottom: 12px;
        }
        .info-group {
            margin-bottom: 25px;
            background: #FBFAF6;
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid #D4BC8A;
        }
        .info-group p {
            margin-bottom: 8px;
            font-size: 15px;
        }
        .info-group p:last-child {
            margin-bottom: 0;
        }
        label {
            display: block;
            font-weight: bold;
            margin-bottom: 6px;
            font-size: 14px;
            color: #3F4651;
        }
        input,
        textarea {
            width: 100%;
            padding: 12px;
            margin-bottom: 6px;
            border: 1px solid #CFCDC4;
            border-radius: 6px;
            font-family: inherit;
            font-size: 15px;
            background: #ffffff;
            outline: none;
        }
        input:focus,
        textarea:focus {
            border-color: #1C3557;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1);
        }
        .error-box {
            background: #FBF0EE;
            border: 1px solid #F0C9C5;
            color: #A3302A;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .field-error {
            color: #A3302A;
            font-size: 13px;
            margin-bottom: 14px;
            line-height: 1.4;
        }
        .muted {
            background: #FBF0D9;
            border: 1px dashed #D4BC8A;
            color: #7A5A12;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.5;
        }
        button {
            width: 100%;
            padding: 14px;
            border: none;
            background: #A3302A;
            color: white;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            font-size: 16px;
            transition: background 0.2s;
        }
        button:hover {
            background: #8A2722;
        }
    </style>
</head>
<body>

<div class="box">

    <h1>Hủy đặt phòng</h1>

    <div class="info-group">
        <p><strong>Loại phòng:</strong> {{ $booking->roomTypeLabel() }}{{ $booking->room ? ' · Phòng '.$booking->room->room_code : '' }}</p>
        <p><strong>Mã đặt phòng:</strong> {{ $booking->booking_code }}</p>
    </div>

    @if($errors->any())
        <div class="error-box">
            @foreach($errors->all() as $error)
                <p>• {{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form action="{{ route('guest.bookings.cancel', $booking) }}" method="POST">
        @csrf

        <label for="reason">Lý do hủy</label>
        <textarea id="reason" name="reason" rows="4" required placeholder="Ví dụ: Tôi cần hủy vì lịch trình thay đổi, phòng không phù hợp...">{{ old('reason') }}</textarea>
        @error('reason')
            <p class="field-error">{{ $message }}</p>
        @enderror

        @php
            $settlement = $booking->cancellationSettlement(false);
            $needsRefund = $settlement['refund'] > 0;
        @endphp

        @include('partials.cancellation-settlement', ['booking' => $booking, 'settlement' => $settlement, 'byHotel' => false])

        @if($needsRefund)
            <div class="muted">
                Vui lòng nhập thông tin tài khoản để nhận lại {{ number_format($settlement['refund'], 0, ',', '.') }} VND.
            </div>

            <label for="bank_name">Ngân hàng nhận hoàn tiền</label>
            <input id="bank_name" type="text" name="bank_name" value="{{ old('bank_name') }}" placeholder="Ví dụ: Vietcombank, Techcombank..." required>
            @error('bank_name')
                <p class="field-error">{{ $message }}</p>
            @enderror

            <label for="bank_account_number">Số tài khoản</label>
            <input id="bank_account_number" type="text" name="bank_account_number" value="{{ old('bank_account_number') }}" placeholder="Nhập số tài khoản ngân hàng" required>
            @error('bank_account_number')
                <p class="field-error">{{ $message }}</p>
            @enderror

            <label for="bank_account_name">Tên chủ tài khoản</label>
            <input id="bank_account_name" type="text" name="bank_account_name" value="{{ old('bank_account_name') }}" placeholder="Ví dụ: NGUYEN VAN A" required>
            @error('bank_account_name')
                <p class="field-error">{{ $message }}</p>
            @enderror
        @endif

        <button type="submit" onclick="return confirm('Bạn có chắc chắn muốn hủy đặt phòng này không?')">
            Xác nhận hủy đặt phòng
        </button>
    </form>

</div>

    @include('partials.notification-modal')
</body>
</html>