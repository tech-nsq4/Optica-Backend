<?php

/**
 * Subscriber shop permission catalogue (source of truth for Roles UI).
 *
 * @return array{
 *     groups: list<array{key: string, label: string, permissions: list<array{key: string, label: string, help: string|null, sensitive: bool}>}>,
 *     defaults: array<string, array{name: string, description: string, permissions: list<string>|'*', limits: array{max_discount_pct: int, max_return_amount: int, invoice_days: int}}>
 * }
 */
return [
    /*
     * When true, users with no role_id pass permission checks.
     * Enabled in phpunit so legacy tests keep working; keep false in production.
     */
    'allow_missing_role' => (bool) env('SUBSCRIBER_ALLOW_MISSING_ROLE', false),

    'groups' => [
        [
            'key' => 'dash',
            'label' => 'لوحة التحكم',
            'permissions' => [
                ['key' => 'dashboard.view', 'label' => 'عرض لوحة التحكم', 'help' => 'المؤشرات والتنبيهات لفروعه', 'sensitive' => false],
                ['key' => 'dashboard.all_branches', 'label' => 'مقارنة كل الفروع', 'help' => 'يرى أرقام الفروع الأخرى', 'sensitive' => false],
            ],
        ],
        [
            'key' => 'pos',
            'label' => 'نقطة البيع',
            'permissions' => [
                ['key' => 'sales.create', 'label' => 'البيع وإصدار الفواتير', 'help' => null, 'sensitive' => false],
                ['key' => 'sales.hold', 'label' => 'تعليق الفواتير واستكمالها', 'help' => null, 'sensitive' => false],
                ['key' => 'sales.discount', 'label' => 'منح خصم', 'help' => 'ضمن الحد المحدد', 'sensitive' => false],
                ['key' => 'sales.discount_override', 'label' => 'خصم فوق الحد', 'help' => 'بدون موافقة المدير', 'sensitive' => true],
                ['key' => 'sales.price_edit', 'label' => 'تعديل سعر الصنف عند البيع', 'help' => null, 'sensitive' => true],
                ['key' => 'sales.credit', 'label' => 'البيع الآجل للمنشآت', 'help' => null, 'sensitive' => true],
                ['key' => 'followups.view', 'label' => 'عرض جاهز لاختيار النظارة', 'help' => null, 'sensitive' => false],
                ['key' => 'followups.close', 'label' => 'إغلاق متابعة الفحص', 'help' => null, 'sensitive' => false],
                ['key' => 'cash.drawer', 'label' => 'فتح وإغلاق الدرج', 'help' => 'تقفيل اليومية', 'sensitive' => false],
            ],
        ],
        [
            'key' => 'ret',
            'label' => 'المرتجعات',
            'permissions' => [
                ['key' => 'returns.create', 'label' => 'إنشاء مرتجع (إشعار دائن)', 'help' => null, 'sensitive' => false],
                ['key' => 'returns.approve', 'label' => 'اعتماد المرتجعات فوق الحد', 'help' => null, 'sensitive' => true],
                ['key' => 'returns.cash_refund', 'label' => 'الاسترداد النقدي', 'help' => null, 'sensitive' => true],
            ],
        ],
        [
            'key' => 'orders',
            'label' => 'طلبات النظارات',
            'permissions' => [
                ['key' => 'orders.view', 'label' => 'عرض الطلبات', 'help' => null, 'sensitive' => false],
                ['key' => 'orders.update_stage', 'label' => 'نقل المراحل', 'help' => null, 'sensitive' => false],
                ['key' => 'orders.send_back', 'label' => 'إعادة للمعمل', 'help' => null, 'sensitive' => false],
                ['key' => 'orders.deliver', 'label' => 'التسليم وتحصيل المتبقي', 'help' => null, 'sensitive' => false],
                ['key' => 'orders.cancel', 'label' => 'إلغاء طلب', 'help' => null, 'sensitive' => true],
            ],
        ],
        [
            'key' => 'appts',
            'label' => 'مواعيد الفحص',
            'permissions' => [
                ['key' => 'appointments.view', 'label' => 'عرض الجدول', 'help' => null, 'sensitive' => false],
                ['key' => 'appointments.manage', 'label' => 'الحجز والتعديل والإلغاء', 'help' => null, 'sensitive' => false],
                ['key' => 'appointments.all_staff', 'label' => 'جدول كل الأخصائيين', 'help' => null, 'sensitive' => false],
            ],
        ],
        [
            'key' => 'cust',
            'label' => 'العملاء',
            'permissions' => [
                ['key' => 'customers.view', 'label' => 'عرض العملاء', 'help' => null, 'sensitive' => false],
                ['key' => 'customers.manage', 'label' => 'الإضافة والتعديل', 'help' => null, 'sensitive' => false],
                ['key' => 'customers.view_pii', 'label' => 'رؤية الهوية كاملة', 'help' => 'بيانات شخصية حساسة', 'sensitive' => true],
                ['key' => 'customers.merge', 'label' => 'دمج الملفات المكررة', 'help' => null, 'sensitive' => false],
                ['key' => 'customers.export', 'label' => 'تصدير قائمة العملاء', 'help' => null, 'sensitive' => true],
            ],
        ],
        [
            'key' => 'rx',
            'label' => 'الفحص والوصفات',
            'permissions' => [
                ['key' => 'prescriptions.view', 'label' => 'عرض الوصفات', 'help' => 'بيانات صحية', 'sensitive' => false],
                ['key' => 'prescriptions.create', 'label' => 'تسجيل الفحص', 'help' => null, 'sensitive' => false],
                ['key' => 'prescriptions.amend', 'label' => 'تصحيح وصفة نهائية', 'help' => null, 'sensitive' => true],
                ['key' => 'prescriptions.send', 'label' => 'طباعة وإرسال الوصفة', 'help' => null, 'sensitive' => false],
            ],
        ],
        [
            'key' => 'inv',
            'label' => 'المخزون',
            'permissions' => [
                ['key' => 'inventory.view', 'label' => 'عرض الأصناف والأرصدة', 'help' => null, 'sensitive' => false],
                ['key' => 'inventory.view_cost', 'label' => 'رؤية التكلفة والهامش', 'help' => null, 'sensitive' => true],
                ['key' => 'inventory.manage', 'label' => 'إضافة وتعديل الأصناف', 'help' => null, 'sensitive' => false],
                ['key' => 'inventory.price', 'label' => 'تعديل أسعار البيع', 'help' => null, 'sensitive' => true],
                ['key' => 'inventory.receive', 'label' => 'الاستلام من الموردين', 'help' => null, 'sensitive' => false],
                ['key' => 'inventory.count', 'label' => 'الجرد والتسوية', 'help' => null, 'sensitive' => true],
                ['key' => 'inventory.import', 'label' => 'الاستيراد من Excel', 'help' => null, 'sensitive' => false],
                ['key' => 'purchases.view', 'label' => 'عرض فواتير الشراء', 'help' => null, 'sensitive' => false],
                ['key' => 'purchases.manage', 'label' => 'تسجيل وترحيل فواتير الشراء', 'help' => null, 'sensitive' => false],
                ['key' => 'purchases.pay', 'label' => 'سداد الموردين', 'help' => 'تُظهر أيضًا تبويب الإجراءات المحاسبية (الرواتب، تسوية مدى، الأصول الثابتة) مع صلاحية الأرباح', 'sensitive' => true],
                ['key' => 'transfers.create', 'label' => 'إنشاء تحويل', 'help' => null, 'sensitive' => false],
                ['key' => 'transfers.receive', 'label' => 'استلام تحويل', 'help' => null, 'sensitive' => false],
                ['key' => 'labs.view', 'label' => 'عرض معامل النظارات', 'help' => null, 'sensitive' => false],
                ['key' => 'labs.manage', 'label' => 'إدارة معامل النظارات', 'help' => null, 'sensitive' => false],
            ],
        ],
        [
            'key' => 'fin',
            'label' => 'الفواتير',
            'permissions' => [
                ['key' => 'invoices.view', 'label' => 'عرض فواتير فروعه', 'help' => null, 'sensitive' => false],
                ['key' => 'invoices.reprint', 'label' => 'إعادة الطباعة والإرسال', 'help' => null, 'sensitive' => false],
                ['key' => 'invoices.debit_note', 'label' => 'إشعار مدين', 'help' => null, 'sensitive' => true],
                ['key' => 'invoices.export', 'label' => 'التصدير', 'help' => null, 'sensitive' => false],
                ['key' => 'expenses.view', 'label' => 'عرض المصاريف التشغيلية', 'help' => null, 'sensitive' => false],
                ['key' => 'expenses.manage', 'label' => 'تسجيل وتعديل وحذف المصاريف', 'help' => null, 'sensitive' => true],
                ['key' => 'treasury.view', 'label' => 'عرض الخزينة والبنك', 'help' => null, 'sensitive' => false],
                ['key' => 'treasury.manage', 'label' => 'سندات الخزينة وتسويات المزوّدين', 'help' => null, 'sensitive' => true],
                ['key' => 'journal.view', 'label' => 'عرض قيود اليومية ودليل الحسابات', 'help' => null, 'sensitive' => false],
                ['key' => 'journal.manage', 'label' => 'إنشاء وإلغاء القيود وإدارة الحسابات', 'help' => null, 'sensitive' => true],
            ],
        ],
        [
            'key' => 'ins',
            'label' => 'التأمين',
            'permissions' => [
                ['key' => 'insurance.view', 'label' => 'عرض المطالبات', 'help' => null, 'sensitive' => false],
                ['key' => 'insurance.submit', 'label' => 'إرسال المطالبات', 'help' => null, 'sensitive' => false],
                ['key' => 'insurance.payment', 'label' => 'تسجيل سداد الشركات', 'help' => null, 'sensitive' => false],
                ['key' => 'insurance.eligibility', 'label' => 'التحقق من الأهلية', 'help' => null, 'sensitive' => false],
            ],
        ],
        [
            'key' => 'zatca',
            'label' => 'زاتكا',
            'permissions' => [
                ['key' => 'zatca.view', 'label' => 'عرض حالة الإرسال', 'help' => null, 'sensitive' => false],
                ['key' => 'zatca.retry', 'label' => 'إعادة الإرسال', 'help' => null, 'sensitive' => false],
                ['key' => 'zatca.manage', 'label' => 'ربط الفروع وتجديد الشهادات', 'help' => null, 'sensitive' => true],
            ],
        ],
        [
            'key' => 'rep',
            'label' => 'التقارير',
            'permissions' => [
                ['key' => 'reports.sales', 'label' => 'تقارير المبيعات', 'help' => null, 'sensitive' => false],
                ['key' => 'reports.profit', 'label' => 'الأرباح والتكلفة', 'help' => 'مطلوبة لعرض بيانات الإجراءات المحاسبية', 'sensitive' => true],
                ['key' => 'reports.vat', 'label' => 'الإقرار الضريبي', 'help' => null, 'sensitive' => false],
                ['key' => 'reports.staff', 'label' => 'أداء الموظفين', 'help' => null, 'sensitive' => false],
            ],
        ],
        [
            'key' => 'adm',
            'label' => 'الإدارة',
            'permissions' => [
                ['key' => 'team.manage', 'label' => 'إدارة الموظفين', 'help' => null, 'sensitive' => true],
                ['key' => 'roles.manage', 'label' => 'إدارة الأدوار', 'help' => null, 'sensitive' => true],
                ['key' => 'branches.manage', 'label' => 'إدارة الفروع', 'help' => null, 'sensitive' => true],
                ['key' => 'settings.manage', 'label' => 'إعدادات المحل', 'help' => null, 'sensitive' => true],
                ['key' => 'billing.manage', 'label' => 'الاشتراك والدفع', 'help' => null, 'sensitive' => true],
            ],
        ],
    ],

    'defaults' => [
        'owner' => [
            'name' => 'مالك المحل',
            'description' => 'كل الصلاحيات',
            'permissions' => '*',
            'limits' => ['max_discount_pct' => 100, 'max_return_amount' => 0, 'invoice_days' => 0],
        ],
        'manager' => [
            'name' => 'مدير فرع',
            'description' => 'يدير فرعه بالكامل',
            'permissions' => [
                'dashboard.view', 'sales.create', 'sales.hold', 'sales.discount', 'sales.discount_override', 'sales.credit', 'cash.drawer',
                'followups.view', 'followups.close',
                'returns.create', 'returns.approve', 'returns.cash_refund',
                'orders.view', 'orders.update_stage', 'orders.send_back', 'orders.deliver', 'orders.cancel',
                'appointments.view', 'appointments.manage', 'appointments.all_staff',
                'customers.view', 'customers.manage', 'customers.view_pii', 'customers.merge',
                'prescriptions.view', 'prescriptions.send',
                'inventory.view', 'inventory.manage', 'inventory.price', 'inventory.receive', 'inventory.count', 'inventory.import',
                'purchases.view', 'purchases.manage', 'purchases.pay',
                'transfers.create', 'transfers.receive', 'labs.view', 'labs.manage',
                'invoices.view', 'invoices.reprint',
                'expenses.view', 'expenses.manage',
                'treasury.view', 'treasury.manage',
                'journal.view', 'journal.manage',
                'insurance.view', 'insurance.submit', 'insurance.payment', 'insurance.eligibility',
                'zatca.view', 'zatca.retry',
                'reports.sales', 'reports.staff',
                'team.manage',
            ],
            'limits' => ['max_discount_pct' => 25, 'max_return_amount' => 300000, 'invoice_days' => 0],
        ],
        'optometrist' => [
            'name' => 'أخصائي بصريات',
            'description' => 'الفحص والوصفات ومواعيد الفحص',
            'permissions' => [
                'dashboard.view', 'orders.view', 'orders.update_stage', 'orders.send_back',
                'appointments.view', 'appointments.manage', 'appointments.all_staff',
                'customers.view', 'customers.manage',
                'prescriptions.view', 'prescriptions.create', 'prescriptions.amend', 'prescriptions.send',
            ],
            'limits' => ['max_discount_pct' => 0, 'max_return_amount' => 0, 'invoice_days' => 7],
        ],
        'cashier' => [
            'name' => 'كاشير',
            'description' => 'البيع والتسليم والحجز',
            'permissions' => [
                'sales.create', 'sales.hold', 'sales.discount', 'cash.drawer',
                'followups.view', 'followups.close',
                'orders.view', 'orders.update_stage', 'orders.deliver',
                'appointments.view', 'appointments.manage',
                'customers.view', 'customers.manage',
                'prescriptions.view', 'prescriptions.send',
                'inventory.view', 'transfers.receive', 'labs.view',
                'invoices.view', 'invoices.reprint',
                'insurance.eligibility',
            ],
            'limits' => ['max_discount_pct' => 10, 'max_return_amount' => 0, 'invoice_days' => 7],
        ],
        'inventory' => [
            'name' => 'مسؤول مخزون',
            'description' => 'الأصناف والاستلام والجرد',
            'permissions' => [
                'inventory.view', 'inventory.view_cost', 'inventory.manage', 'inventory.price', 'inventory.receive',
                'inventory.count', 'inventory.import', 'purchases.view', 'purchases.manage', 'purchases.pay',
                'transfers.create', 'transfers.receive', 'labs.view', 'labs.manage',
            ],
            'limits' => ['max_discount_pct' => 0, 'max_return_amount' => 0, 'invoice_days' => 7],
        ],
        'accountant' => [
            'name' => 'محاسب',
            'description' => 'الفواتير والضريبة والتقارير',
            'permissions' => [
                'dashboard.view', 'dashboard.all_branches',
                'invoices.view', 'invoices.reprint', 'invoices.debit_note', 'invoices.export',
                'insurance.view', 'insurance.submit', 'insurance.payment',
                'zatca.view', 'zatca.retry', 'zatca.manage',
                'reports.sales', 'reports.profit', 'reports.vat', 'reports.staff',
                'expenses.view', 'expenses.manage',
                'treasury.view', 'treasury.manage',
                'journal.view', 'journal.manage',
                'inventory.view', 'inventory.view_cost', 'purchases.view', 'purchases.pay', 'returns.approve',
            ],
            'limits' => ['max_discount_pct' => 0, 'max_return_amount' => 0, 'invoice_days' => 0],
        ],
    ],
];
