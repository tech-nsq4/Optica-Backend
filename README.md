# OpticFlow — Backend API

واجهة برمجية لمنصة OpticFlow لإدارة محلات البصريات. المشروع Laravel ويعمل على PHP 8.3، ويقدّم REST API فقط. واجهات الاستخدام موجودة في مشروعين منفصلين:

- لوحة التاجر: `Optica-Front-merchant`
- لوحة المنصة: `Optica-Front-super-admin`

## ماذا يفعل المشروع؟

النظام يخدم جهتين منفصلتين على نفس قاعدة البيانات:

1. **المنصة (Admin):** إدارة المحلات المشتركة، الباقات، الاشتراكات والمدفوعات، الدعم، المدن والمناطق، إعدادات المنصة، وفريق المنصة.
2. **المحل (Subscriber):** تشغيل محل البصريات: العملاء، فحص النظر، نقطة البيع، طلبات المعمل، المخزون، المشتريات، الفواتير، التأمين، الحسابات، الموظفون، والإعدادات.

كل سجل يخص محلاً يرتبط بـ `subscriber_id`. بيانات محل لا تظهر لمحل آخر. المصادقة عبر Laravel Sanctum، والصلاحيات تُفحص على مستوى المسار.

## المتطلبات

- PHP 8.3 مع امتدادات Laravel المعتادة
- Composer
- MySQL
- Node.js و npm إذا احتجت بناء أصول Laravel/Vite

## التشغيل المحلي

```bash
composer install
copy .env.example .env
php artisan key:generate
```

عدّل اتصال قاعدة البيانات في `.env`. القيم المحلية الافتراضية في المثال:

- `DB_DATABASE=optic_app`
- `DB_USERNAME=root`
- `APP_URL=http://localhost:8000`

ثم:

```bash
php artisan migrate --seed
php artisan serve
```

على Laragon يكون العنوان المحلي غالباً `http://optic-app.test`.

الواجهات الأمامية تتوقع أن تصل إلى:

- المنصة: `/api/v1/admin`
- المحل: `/api/v1/subscriber`
- Webhook التأمين: `POST /api/v1/webhooks/insurance`

فحص صحة التطبيق: `GET /up`

## هيكل الكود

```text
app/
  Http/Controllers/Api/V1/Admin
  Http/Controllers/Api/V1/Subscriber
  Http/Requests
  Http/Resources
  Models
  Services
routes/api/v1/admin.php
routes/api/v1/subscriber.php
tests/Feature/Api/V1
```

تفاصيل المعمارية في `PROJECT_STRUCTURE.md`. خريطة قاعدة البيانات في `docs/DATABASE_STRUCTURE.md`. مجموعة Postman المحلية في `postman/README.md`.

## الأوامر اليومية

```bash
php artisan test
vendor/bin/pint --dirty --format agent
php artisan route:list --path=api
php artisan subscriber:send-reminders
```

الأمر `subscriber:send-reminders` مجدول كل ساعة لإرسال تذكيرات العملاء.

## ملفات مرتبطة

- [TESTING.md](TESTING.md): تشغيل الاختبارات وكتابتها
- [CI.md](CI.md): فحوصات الدمج والتحقق قبل الرفع
