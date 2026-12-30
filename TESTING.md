# اختبارات OpticFlow Backend

المشروع يستخدم Pest 4 مع Laravel. أغلب التغطية اختبارات Feature على مسارات الـ API.

## التشغيل

بعد `composer install`:

```bash
php artisan test --compact
```

أو:

```bash
composer test
vendor/bin/pest
```

تشغيل ملف واحد أو اختبار باسمه:

```bash
php artisan test --compact tests/Feature/Api/V1/Subscriber/SubscriberPosSaleTest.php
php artisan test --compact --filter=SubscriberAuthTest
vendor/bin/pest --filter="requires phone and password"
```

تشغيل مجموعة واحدة:

```bash
php artisan test --compact tests/Feature/Api/V1/Admin
php artisan test --compact tests/Feature/Api/V1/Subscriber
```

## بيئة الاختبار

`phpunit.xml` يضبط الاختبارات لتعمل بدون قاعدة MySQL المحلية:

- `APP_ENV=testing`
- SQLite في الذاكرة: `DB_CONNECTION=sqlite` و `DB_DATABASE=:memory:`
- الطابور فوري: `QUEUE_CONNECTION=sync`
- البريد والكاش والجلسة داخل الذاكرة
- الرسائل والتأمين على وضع تجريبي: `MESSAGING_DRIVER=fake` و `INSURANCE_GATEWAY=fake`

اختبارات الـ Feature تستخدم `RefreshDatabase` داخل كل ملف. `tests/Pest.php` يربط مجلد Feature بـ `Tests\TestCase`.

## أين توجد الاختبارات؟

| المجلد | المحتوى |
| --- | --- |
| `tests/Feature/Api/V1/Admin` | دخول المنصة، المحلات، الباقات، الفوترة، الدعم، الإعدادات، الفريق |
| `tests/Feature/Api/V1/Subscriber` | دخول المحل، نقطة البيع، المخزون، الفواتير، التأمين، الحسابات، الصلاحيات |
| `tests/Unit` | اختبارات وحدة عامة |
| `tests/Feature/ExampleTest.php` | اختبار هيكلي افتراضي |

## ماذا يغطي الاختبار الجيد؟

اكتب اختبار Feature للسلوك الذي يظهر عبر الطلب:

- التحقق من المدخلات ورسائل الخطأ
- المصادقة ورفض الحساب غير النشط
- الصلاحية ورفض العملية غير المسموحة
- عزل بيانات المحل عن محل آخر
- الحسابات: المبالغ، المخزون، القيود، وحالة المستند بعد العملية

استخدم الـ factories الموجودة. لا تعتمد على بيانات MySQL المحلية. إذا غيّرت سلوك API، حدّث الاختبار الذي يثبت هذا السلوك وشغّل أضيق مجموعة تغطي التغيير.

## قبل اعتبار التغيير جاهزاً

```bash
php artisan test --compact
vendor/bin/pint --dirty --format agent
```

الحزمة الحالية: 450 اختباراً ناجحاً عند التشغيل المحلي. فحص Pint على المشروع كله وتفاصيل الدمج المستمر في [CI.md](CI.md).
