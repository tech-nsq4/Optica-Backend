# CI — OpticFlow Backend

هذا المستودع لا يحتوي حالياً على ملف GitHub Actions. الفحوصات التالية هي الحد الأدنى المطلوب قبل الدمج، ويمكن تشغيلها محلياً أو إضافتها كـ workflow.

## الفحوصات المطلوبة

من جذر `Optic-app`:

```bash
composer install --no-interaction --prefer-dist
php artisan test --compact
```

`php artisan test` هو الفحص الوظيفي المطلوب. الاختبارات لا تحتاج MySQL لأن `phpunit.xml` يستخدم SQLite في الذاكرة.

فحص التنسيق الكامل:

```bash
vendor/bin/pint --test --format agent
```

حالياً هذا الفحص يفشل بسبب ملفين خارج مسار التطبيق اليومي: `bootstrap/providers.php` و `_summarize_designs.php`. أثناء التطوير استخدم:

```bash
vendor/bin/pint --dirty --format agent
```

## تحقق محلي سريع قبل الرفع

```bash
composer install
php artisan test --compact
vendor/bin/pint --dirty --format agent
```

إذا فشل اختبار، أصلح السلوك أو حدّث الاختبار ليطابق العقد الجديد للـ API. لا ترفع تغييراً يكسر اختبارات المنصة أو المحل.

## مثال GitHub Actions

ضع الملف في `.github/workflows/backend-ci.yml` إذا أردت تشغيل نفس الفحوصات على كل push و pull request:

```yaml
name: Backend checks

on:
  push:
  pull_request:

jobs:
  test:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - uses: shivammathur/setup-php@v2
        with:
          php-version: "8.3"
          extensions: mbstring, sqlite3, pdo_sqlite, tokenizer, xml, ctype, json, bcmath
          coverage: none

      - name: Install PHP dependencies
        run: composer install --no-interaction --prefer-dist --optimize-autoloader

      - name: Prepare environment
        run: |
          cp .env.example .env
          php artisan key:generate

      - name: Run tests
        run: php artisan test --compact
```

أضف خطوة Pint بعد إصلاح الملفين المذكورين أعلاه:

```yaml
      - name: Check formatting
        run: vendor/bin/pint --test --format agent
```

## علاقة هذا المشروع بالواجهات

نجاح CI في الـ backend يثبت عقد الـ API. لوحة التاجر ولوحة المنصة لهما فحوصات مستقلة في مستودعيهما. أي تغيير في مسار أو صلاحية أو شكل الاستجابة يحتاج مراجعة المشروعين الأماميين أيضاً.

انظر أيضاً [TESTING.md](TESTING.md) و [README.md](README.md).
