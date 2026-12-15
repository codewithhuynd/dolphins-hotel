<?php

return [

    'deposit_deadline_hours' => (int) env('HOTEL_DEPOSIT_DEADLINE_HOURS', 24),

    'walk_in_deposit_deadline_options' => [24, 48, 72, 168],

    'refund_approval_threshold' => (int) env('HOTEL_REFUND_APPROVAL_THRESHOLD', 5000000),

    'final_deadline_hours' => (int) env('HOTEL_FINAL_DEADLINE_HOURS', 24),

    'max_pending_bookings_per_guest' => (int) env('HOTEL_MAX_PENDING_BOOKINGS_PER_GUEST', 3),
    'max_nights_online' => (int) env('HOTEL_MAX_NIGHTS_ONLINE', 30),

    'pending_expire_hours' => (int) env('HOTEL_PENDING_EXPIRE_HOURS', 48),

    'free_cancellation_days' => (int) env('HOTEL_FREE_CANCELLATION_DAYS', 3),

    'check_email_dns' => (bool) env('HOTEL_CHECK_EMAIL_DNS', true),

    'disposable_email_domains' => [
        '10minutemail.com', '10minutemail.net', '1secmail.com', '1secmail.net', '1secmail.org',
        'burnermail.io', 'dispostable.com', 'emailfake.com', 'emailondeck.com', 'fakeinbox.com',
        'getnada.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com',
        'inboxkitten.com', 'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailnesia.com',
        'mintemail.com', 'moakt.com', 'mohmal.com', 'mytemp.email', 'sharklasers.com',
        'spamgourmet.com', 'temp-mail.org', 'temp-mail.io', 'tempail.com', 'tempmail.com',
        'tempmail.net', 'tempmailo.com', 'tempr.email', 'throwawaymail.com', 'trashmail.com',
        'yopmail.com', 'yopmail.net',
    ],

];
