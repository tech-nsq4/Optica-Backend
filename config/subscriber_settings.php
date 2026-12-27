<?php

return [
    'booking_domain' => env('SUBSCRIBER_BOOKING_DOMAIN', 'opticflow.sa'),

    'default_brand_color' => '#0E5E6F',

    'brand_presets' => [
        '#0E5E6F',
        '#1F4E8C',
        '#5B3A8C',
        '#8A3B2E',
    ],

    'defaults' => [
        'sales' => [
            'prices_include_vat' => false,
            'max_cashier_discount_pct' => 10,
            'default_deposit_pct' => 50,
            'frame_return_days' => 7,
            'exam_reminder_days' => 365,
            'auto_print_receipt' => true,
            'auto_print_lab_card' => true,
        ],
        'messages' => [
            'order_ready' => [
                'enabled' => true,
                'template' => 'مرحبًا {الاسم}، نظارتك جاهزة للاستلام في {المحل} – {الفرع}. المتبقي {المبلغ} ر.س. رقم الطلب {رقم_الطلب}.',
            ],
            'appointment_reminder' => [
                'enabled' => true,
                'template' => 'موعدك في {الفرع} يوم {التاريخ} الساعة {الوقت} مع {الأخصائي}. للإلغاء: {رابط}',
            ],
            'annual_exam_reminder' => [
                'enabled' => false,
                'template' => 'مرحبًا {الاسم}، مضى عام على آخر فحص لنظرك. احجز موعدك: {رابط_الحجز}',
            ],
        ],
    ],
];
