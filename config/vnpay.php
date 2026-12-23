<?php

/*
 * Cổng thanh toán VNPay (API v2.1.0). Mọi khóa đọc từ .env, không ghi khóa thật vào mã nguồn.
 * Đăng ký tài khoản sandbox tại https://sandbox.vnpayment.vn/devreg/ để nhận TMN code và hash secret.
 */
return [

    'tmn_code' => env('VNPAY_TMN_CODE', ''),

    'hash_secret' => env('VNPAY_HASH_SECRET', ''),

    'url' => env('VNPAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'),

    // Để trống thì dùng route('vnpay.return') của ứng dụng.
    'return_url' => env('VNPAY_RETURN_URL'),

    'version' => '2.1.0',

    'timezone' => 'Asia/Ho_Chi_Minh',

];
