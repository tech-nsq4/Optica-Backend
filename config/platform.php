<?php

return [

    'admin_email_domains' => array_values(array_filter(array_map(
        static fn (string $domain): string => trim($domain),
        explode(',', (string) env('ADMIN_EMAIL_DOMAINS', 'nasaq.sa')),
    ))),

    'admin_2fa' => [
        'fixed_code' => env('ADMIN_2FA_FIXED_CODE', '000000'),
        'challenge_ttl_minutes' => (int) env('ADMIN_2FA_CHALLENGE_TTL', 10),
    ],

    'subscriber_auth' => [
        'otp_fixed_code' => env('SUBSCRIBER_OTP_FIXED_CODE', '000000'),
        'otp_ttl_minutes' => (int) env('SUBSCRIBER_OTP_TTL', 10),
        'reset_ttl_minutes' => (int) env('SUBSCRIBER_RESET_TTL', 10),
        'signup_ttl_minutes' => (int) env('SUBSCRIBER_SIGNUP_TTL', 30),
        'remember_token_ttl_minutes' => (int) env('SUBSCRIBER_REMEMBER_TTL', 60 * 24 * 30),
        'default_owner_password' => env('SUBSCRIBER_DEFAULT_OWNER_PASSWORD', 'password'),
    ],

    'health' => [
        'server_label' => env('PLATFORM_SERVER_LABEL', 'Local'),
        'sms_balance_warn_below' => (int) env('PLATFORM_SMS_BALANCE_WARN_BELOW', 5000),
        'sms_balance' => env('PLATFORM_SMS_BALANCE') !== null
            ? (int) env('PLATFORM_SMS_BALANCE')
            : null,
        'last_backup_at' => env('PLATFORM_LAST_BACKUP_AT'),
        'last_restore_test_at' => env('PLATFORM_LAST_RESTORE_TEST_AT'),
    ],

];
