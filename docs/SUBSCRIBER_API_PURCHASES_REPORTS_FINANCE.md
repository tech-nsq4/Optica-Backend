# OpticFlow Subscriber API — Purchases · Reports · Finance

دليل مختصر لفريق React (Frontend).  
Base URL: `{base_url}api/v1/subscriber`  
مثال محلي: `http://optic-app.test/api/v1/subscriber`

---

## Auth

- Header: `Authorization: Bearer {token}`
- Header: `Accept: application/json`
- Sanctum scope: `subscriber`

### شكل الرد العام

```json
{
  "message": "...",
  "data": { },
  "meta": { }
}
```

- المبالغ بالـ **هللات** (1 ر.س = 100 هللة) إلا لو مذكور غير كده.
- التواريخ: `YYYY-MM-DD` (توقيت `Asia/Riyadh` للفترات الافتراضية).

### صلاحيات مستخدمة هنا

| Key | استخدام |
|-----|---------|
| `purchases.view` / `purchases.manage` / `purchases.pay` | المشتريات |
| `reports.sales` / `reports.vat` / `reports.staff` / `reports.profit` | التقارير |
| `expenses.view` / `expenses.manage` | المصاريف |
| `treasury.view` / `treasury.manage` | الخزينة |
| `settings.manage` | قفل الفترة المحاسبية |
| `journal.view` / `journal.manage` | قيود اليومية |

### الدخول وفرع اليوم

**الدخول** `POST /auth/login`: ابعت `phone` زي الأول، أو ابعت `login` وفيه جوال أو بريد أو اسم مستخدم.

```json
{ "login": "sara.k", "password": "secret123", "slug": "noor-vision" }
```

- لو البيانات غلط، الخطأ بيرجع على نفس الحقل اللي اتبعت (`phone` أو `login`).
- اسم المستخدم بيتحدد للموظف من `POST/PUT /team` في الحقل `username`. لازم يبدأ بحرف، ومسموح فيه حروف وأرقام و `. _ -`.

**فرع اليوم:** رد الـ login وكمان `GET /auth/me` فيهم `branch_session`:

```json
{
  "all_branches": false,
  "requires_selection": true,
  "date": "2026-12-20",
  "working_branch": null,
  "branches": [{ "id": 1, "code": "B1", "name": "العليا" }, { "id": 2, "code": "B2", "name": "التحلية" }]
}
```

- **`requires_selection = true`:** اعرض شاشة اختيار الفرع، وبعدها `POST /auth/branch` `{ "branch_id": 2 }`.
- **تغيير الفرع من أعلى الصفحة:** نفس الطلب `POST /auth/branch`. ولو عايز الحالة الحالية: `GET /auth/branch`.
- **مدة الاختيار:** صالح لحد آخر اليوم بتوقيت الرياض. بعد كده أي طلب بيرجع `409` و `code: "branch_selection_required"` ومعاه `branch_session`، فارجع لشاشة الاختيار.
- **موظف له فرع واحد:** الفرع بيتحدد تلقائيًا، و `requires_selection` بيرجع `false`.
- **المالك وموظفين "كل الفروع":** `all_branches: true`، ومش محتاجين يختاروا. ممكن يفلتروا بـ `branch_id` زي الأول.
- **مدير النظام (`is_system_admin: true`):**
  - يشوف عمليات كل الفروع المتعيّن عليها مع بعض، فرع واحد أو أكتر، من غير اختيار فرع اليوم.
  - مش لازم يكون له كل فروع المحل.
  - يقدر يفلتر بـ `branch_id` من فروعه بس. فرع برّه فروعه بيرجع `403`.
  - بيتحدد من `POST/PUT /team` بالحقل `is_system_admin`، مع `branch_ids`.
- **صلاحية كل الفروع للموظف:** بتتحدد في `POST/PUT /team` بالحقل `all_branches`.
  - `true`: الموظف يشوف كل الفروع ومن غير اختيار فرع اليوم.
  - `false`: لازم تبعت `branch_ids`.
  - `branch_scope: "all" | "some"` لسه شغال، بس `all_branches` ليه الأولوية لو اتبعتوا الاتنين.
  - المالك أو موظف "كل الفروع" بس هما اللي يقدروا يدّوا الصلاحية دي، غير كده الرد `422`.
- **الموظف المقيّد بفروع:**
  - أي `branch_id` بيتثبت على فرع اليوم.
  - لو بعت `branch_id` تاني بيرجع `403`.
  - لو فتح سجل من فرع تاني بيرجع `404`.
  - العملاء مشتركين بين كل الفروع.
- **سحب صلاحية فرع من موظف:** بيسري من الطلب اللي بعده على طول.

---

## 1) Purchases — فواتير الشراء

### `GET /purchases`

Query: `status` · `branch_id` · `q` · `per_page`

`status`: `draft` | `unpaid` | `partial` | `paid` | `posted` | `void`

```json
{
  "data": {
    "purchases": [ /* PurchaseInvoice */ ],
    "kpis": {
      "month_subtotal": 0,
      "month_vat": 0,
      "due_to_suppliers": 0,
      "unpaid_count": 0,
      "nearest_due": null
    }
  },
  "meta": { "current_page": 1, "per_page": 25, "total": 0, "last_page": 1 }
}
```

### `POST /purchases`

```json
{
  "status": "draft",
  "supplier_id": 1,
  "branch_id": 1,
  "supplier_invoice_no": "LX-55120",
  "invoice_date": "2026-12-16",
  "due_date": "2027-01-15",
  "tax_rate": 15,
  "price_mode": "exclusive",
  "discount": 0,
  "note": null,
  "lines": [
    { "product_id": 1, "qty": 6, "unit_cost": 38000 }
  ],
  "payment": {
    "amount": 10000,
    "method": "transfer",
    "reference": "TRX-1"
  }
}
```

- `status`: `draft` | `posted` (افتراضي draft)
- `price_mode`: `exclusive` | `inclusive`
- `payment` اختياري (مع `posted`)
- `method`: `cash` | `transfer`

### `GET /purchases/{id}`

يرجع فاتورة كاملة مع `lines` و `payments`.

### `POST /purchases/{id}/post`

ترحيل للمخزون وتحديث متوسط التكلفة.

### `POST /purchases/{id}/payments`

```json
{ "amount": 11500, "method": "cash", "reference": null }
```

---

## 2) Reports — التقارير

### `GET /reports/{tab}`

Query:

| Param | قيم |
|-------|-----|
| `preset` | `today` `yesterday` `7d` `week` `month` `lastMonth` `quarter` `lastQuarter` `year` `custom` |
| `from` / `to` | مع `custom` |
| `branch_id` | اختياري |

### التبويبات

| Tab | وصف مختصر |
|-----|-----------|
| `sales` | ملخص مبيعات + يومي + فئات + أعلى منتجات |
| `branches` | مقارنة الفروع |
| `payments` | توزيع طرق الدفع |
| `staff` | أداء الموظفين |
| `products` | مبيعات الأصناف |
| `categories` | مبيعات حسب الفئة |
| `vat` | إقرار ضريبي (مخرجات + مدخلات) |
| `insurance` | التأمين / المطالبات |
| `stock` | أرصدة المخزون |
| `movements` | حركة المخزون |
| `as_of` | جرد تكلفة بتاريخ |
| `orders` | طلبات النظارات |
| `profits` | أرباح وتكلفة (`costs` و `profit` نفس الناتج) |
| `commissions` | عمولات البيع لكل بائع — يحتاج `reports.profit` (انظر قسم العمولات) |

كل رد فيه تقريباً:

```json
{
  "data": {
    "tab": "sales",
    "period": {
      "preset": "month",
      "from": "2026-12-01",
      "to": "2026-12-16",
      "label": "...",
      "previous_from": "...",
      "previous_to": "..."
    },
    "branch_ids": null,
    "currency": "SAR",
    "amounts_unit": "halalas",
    "can_costs": true,
    "can_insurance": true
  }
}
```

### `GET /reports/profits` — أهم الحقول

```json
{
  "data": {
    "tab": "profits",
    "sales": 0,
    "cost": 0,
    "damaged_cost": 0,
    "profit": 0,
    "operating_expenses": 0,
    "expenses_tax": 0,
    "insurer_writeoffs": 0,
    "inventory_adjustments": 0,
    "journal_expenses": 0,
    "journal_income": 0,
    "net_profit": 0,
    "complete_profit": true,
    "unknown_lines": 0,
    "unknown_stock": 0,
    "inventory_value": 0,
    "kpis": {},
    "breakdown": {},
    "by_category": [],
    "top_products": [],
    "lines": []
  }
}
```

### `POST /reports/export`

Body:

```json
{
  "type": "accountant",
  "preset": "month",
  "from": null,
  "to": null,
  "branch_id": null
}
```

- `type`: `accountant` | `profits` | `costs`
- الرد: ملف CSV (`text/csv`)

---

## 3) Expenses — المصاريف التشغيلية

### Categories

`rent` إيجار · `salaries` رواتب · `utilities` كهرباء ومياه · `maintenance` صيانة · `marketing` تسويق · `supplies` مستلزمات · `other` أخرى

(يقبل المفتاح الإنجليزي أو الاسم العربي)

### Methods

`cash` | `card` | `transfer`

### `GET /expenses/categories`

```json
{ "data": { "categories": [{ "key": "rent", "label": "إيجار" }] } }
```

### `GET /expenses`

Query: `branch_id` · `category` · `from` · `to` · `per_page`  
(افتراضي الفترة: من أول الشهر لليوم)

```json
{
  "data": {
    "expenses": [ /* Expense */ ],
    "locked_until": "",
    "total_net": 0,
    "total_tax": 0,
    "total_gross": 0,
    "by_category": [
      {
        "category": "إيجار",
        "category_key": "rent",
        "count": 1,
        "net": 100000,
        "tax": 15000,
        "total": 115000
      }
    ]
  },
  "meta": { "current_page": 1, "per_page": 50, "total": 1, "last_page": 1 }
}
```

### Expense object

```json
{
  "id": 1,
  "branch_id": 1,
  "expense_date": "2026-12-16",
  "category": "rent",
  "category_label": "إيجار",
  "description": "إيجار شهر ديسمبر",
  "amount": 100000,
  "tax": 15000,
  "total": 115000,
  "method": "transfer",
  "method_label": "تحويل بنكي",
  "reference": "RENT-12",
  "branch": { "id": 1, "code": "B1", "name": "العليا" }
}
```

### `POST /expenses`

```json
{
  "branch_id": 1,
  "expense_date": "2026-12-16",
  "category": "إيجار",
  "description": "إيجار شهر ديسمبر",
  "amount": 100000,
  "tax": 15000,
  "method": "transfer",
  "reference": "RENT-12"
}
```

### `PUT /expenses/{id}` · `DELETE /expenses/{id}` · `GET /expenses/{id}`

---

## 4) Treasury — الخزينة والبنك

### `GET /treasury`

Query: `branch_id` · `from` · `to`

```json
{
  "data": {
    "cash": { "in": 0, "out": 0, "net": 0, "opening": 0, "closing": 0 },
    "bank": { "in": 0, "out": 0, "net": 0, "opening": 0, "closing": 0 },
    "cards": { "in": 0, "out": 0, "net": 0, "opening": 0, "closing": 0 },
    "providers": { "in": 0, "out": 0, "net": 0, "opening": 0, "closing": 0 },
    "insurer_receipts": 0,
    "total_net": 0,
    "opening_total": 0,
    "closing_total": 0,
    "locked_until": "",
    "entries": [],
    "provider_settlements": [],
    "card_settlements": []
  }
}
```

ملاحظات للـ UI:

- `opening_total` / `closing_total` / `total_net` = **صندوق + بنك فقط** (التحويل بينهم لا يغيّر الإجمالي).
- `cards` = مدى/بطاقات تحت التسوية. `out` = إجمالي التسويات، وصافيها بيظهر في `bank.in` (راجع `pdf-changes/CARD_SETTLEMENTS_FOR_REACT.md`).
- `providers` = تمارا/تابي.

### سند يدوي — `POST /treasury/entries`

```json
{
  "branch_id": 1,
  "entry_date": "2026-12-16",
  "kind": "in",
  "account": "cash",
  "target_account": null,
  "amount": 50000,
  "description": "عهدة افتتاح",
  "reference": null
}
```

| Field | قيم |
|-------|-----|
| `kind` | `in` قبض · `out` صرف · `transfer` تحويل |
| `account` | `cash` · `bank` |
| `target_account` | مطلوب مع `transfer` فقط (`cash` أو `bank` ومختلف عن `account`) |

- `PUT /treasury/entries/{id}`
- `DELETE /treasury/entries/{id}`

### تسوية تمارا/تابي — `POST /treasury/provider-settlements`

```json
{
  "branch_id": 1,
  "provider": "تمارا",
  "settle_date": "2026-12-16",
  "gross": 100000,
  "fee": 5000,
  "fee_tax": 750,
  "reference": "TAM-1"
}
```

- `provider`: `tamara` | `tabby` أو `تمارا` | `تابي`
- صافي للبنك = `gross - fee - fee_tax`

### إلغاء تسوية — `POST /treasury/provider-settlements/{id}/void`

```json
{ "reason": "خطأ في المبلغ" }
```

### قفل الفترة — `POST /treasury/period-lock`

صلاحية: `settings.manage`

```json
{ "date": "2026-12-16" }
```

بعد القفل: أي سند/مصروف/قيد بتاريخ ≤ `locked_until` يترفض بـ 422.

---

## 5) Journal — قيود اليومية

### `GET /journal`

Query: `branch_id` · `from` · `to`

```json
{
  "data": {
    "entries": [ /* JournalEntry */ ],
    "accounts": [ /* LedgerAccount with balances */ ],
    "locked_until": ""
  }
}
```

### دليل الحسابات — `GET /journal/accounts`

يُزرع تلقائياً (~30 حساب) أول استخدام: أصول، خصوم، ملكية، إيرادات، مصروفات + صندوق/مدى/بنك/عهد/ضريبة…

```json
{
  "id": 1,
  "code": "1110",
  "name": "الصندوق النقدي",
  "type": "asset",
  "parent_code": "11",
  "treasury": "cash",
  "role": null,
  "active": true,
  "group": false,
  "journal_balance": 0,
  "operational": 0,
  "balance": 0
}
```

- `type`: `asset` | `liability` | `equity` | `revenue` | `expense`
- `treasury`: `cash` | `bank` | null
- `role`: `card_mada` | `card_visa` | `custody` | `vat_input` | `vat_output` | `salaries_payable` | null
- `group: true` = حساب تجميعي (مش للقيود مباشرة)

### `POST /journal/accounts`

```json
{
  "code": "5160",
  "name": "مصروف تسويق",
  "type": "expense",
  "parent_code": "5",
  "treasury": null,
  "role": null,
  "active": "1"
}
```

### `PUT /journal/accounts/{id}`

### كشف حساب — `GET /journal/ledger`

Query مطلوب: `account_id`  
اختياري: `from` · `to` · `branch_id`

```json
{
  "data": {
    "account": { },
    "opening": 0,
    "closing": 15000,
    "lines": [
      {
        "entry_id": 1,
        "number": "JE-0001",
        "entry_date": "2026-12-16",
        "notes": "مصروف نثري",
        "description": "قرطاسية",
        "debit": 15000,
        "credit": 0,
        "balance": 15000
      }
    ],
    "accounts": []
  }
}
```

### قيد جديد — `POST /journal/entries`

لازم مجموع المدين = مجموع الدائن، وحدّ أدنى سطرين، على حسابات leaf نشطة.

```json
{
  "branch_id": 1,
  "entry_date": "2026-12-16",
  "notes": "مصروف نثري",
  "lines": [
    {
      "account_id": 25,
      "debit": 15000,
      "credit": 0,
      "description": "قرطاسية",
      "employee": null,
      "branch_id": null
    },
    {
      "account_id": 3,
      "debit": 0,
      "credit": 15000
    }
  ]
}
```

الرد: رقم مثل `JE-0001`، حالة مرحّل (`voided: false`).

### `GET /journal/entries/{id}`

### إلغاء قيد — `POST /journal/entries/{id}/void`

```json
{ "reason": "قيد خاطئ" }
```

---

## 6) Sales Commissions — عمولات البيع

العمولة = نسبة الموظف × صافي الفاتورة **بعد الخصم وقبل الضريبة** (`taxable`)، بالهللة ومقرّبة لأقرب هللة.

### نسبة الموظف — المستخدمين والصلاحيات

`POST /team` و `PUT /team/{id}` يقبلوا:

```json
{ "commission_rate": 2.5 }
```

- من 0 لـ 100، لحد رقمين عشريين. الافتراضي `0` (بدون عمولة).
- بيرجع في `member.commission_rate`.
- تغيير النسبة بيأثر على الفواتير الجاية بس.

### اختيار البائع في نقطة البيع

`GET /pos/sellers?branch_id={id}` (`branch_id` اختياري، الافتراضي فرع اليوم):

```json
{
  "data": {
    "branch_id": 1,
    "default_salesperson_id": 2,
    "sellers": [
      { "id": 2, "name": "خالد الكاشير", "title": "كاشير", "role": "cashier", "is_current_user": true },
      { "id": 5, "name": "منى البائعة", "title": null, "role": "optometrist", "is_current_user": false }
    ]
  }
}
```

- القائمة فيها موظفين الفرع النشطين بس: المعيّنين على الفرع، وأصحاب "كل الفروع"، والمالك.
- النسب مش بتظهر هنا.

`POST /sales` بيقبل `salesperson_id` (اختياري):

- لو مش مبعوت، البائع هو المستخدم الحالي.
- لو الموظف مش نشط أو مش في فرع الفاتورة: `422` على `salesperson_id`.
- الفاتورة بتحفظ `commission_rate` (نسبة البائع وقت البيع) و `commission_amount`، فتغيير النسبة بعد كده مش بيأثر عليها.

ردود الفواتير (`/sales`، `/invoices/{id}`، المرتجع، الإشعار المدين) فيها:

```json
{
  "salesperson_id": 5,
  "salesperson": { "id": 5, "name": "منى البائعة" },
  "commission_rate": 2.5,
  "commission_amount": 1200
}
```

### المرتجع

- إشعار الدائن (`POST /invoices/{id}/credit-notes`) بياخد نفس بائع الفاتورة الأصلية ونفس النسبة المحفوظة، وعمولته بتتخصم من البائع.
- الإشعار المدين بيتحسب بنفس الطريقة لكن بيتضاف.
- الفواتير القديمة (قبل الميزة) مالهاش بائع، وبالتالي مالهاش عمولة.

### تبويب العمولات — `GET /reports/commissions`

- الصلاحية `reports.profit`، ومفيش بديل بـ `reports.sales` (يعني المدير الافتراضي بياخد `403`).
- الفلاتر هي نفس فلاتر التقارير (`preset` / `from` / `to` / `branch_id`) وبتحترم فروع المستخدم.

```json
{
  "data": {
    "tab": "commissions",
    "commissions": [
      {
        "salesperson_id": 5,
        "name": "منى البائعة",
        "branch": "العليا",
        "current_rate": 2.5,
        "invoice_count": 2,
        "return_count": 1,
        "sales_net": 96000,
        "returns_net": 48000,
        "net_sales": 48000,
        "sales_commission": 2400,
        "returns_commission": 1200,
        "commission": 1200
      }
    ],
    "totals": { "invoice_count": 2, "net_sales": 48000, "sales_commission": 2400, "returns_commission": 1200, "commission": 1200 },
    "uncommissioned_sales": { "invoice_count": 1, "sales_net": 30000 }
  }
}
```

- `commission` = صافي العمولة المستحقة في الفترة (هتتربط بمسير الرواتب لما يتعمل).
- `current_rate` = نسبة الموظف الحالية للعرض بس؛ الحساب بيستخدم النسب المحفوظة على الفواتير.
- `uncommissioned_sales` = مبيعات من غير بائع (فواتير قديمة).

---

## ربط الشاشات ↔ الـ API (React)

| شاشة Live / Route | API |
|-------------------|-----|
| `/purchases` | Purchases |
| `/reports` (+ tabs) | `GET /reports/{tab}` |
| `/profits` | `GET /reports/profits` |
| `/reports` تبويب العمولات | `GET /reports/commissions` |
| نقطة البيع — البائع | `GET /pos/sellers` + `salesperson_id` في `POST /sales` |
| المستخدمين — نسبة العمولة | `commission_rate` في `/team` |
| `/expenses` | Expenses |
| `/treasury` | Treasury |
| `/journal` (قيود / كشف / دليل) | Journal |

---

## أخطاء شائعة

| Status | معنى |
|--------|------|
| `401` | توكن ناقص/منتهي |
| `403` | مفيش صلاحية |
| `404` | مورد مش تبع المشترك |
| `422` | validation (فرع غلط، قيد غير متوازن، فترة مقفولة، …) |

حقل الأخطاء غالباً:

```json
{
  "message": "...",
  "errors": {
    "lines": ["Journal entry debits and credits must balance."]
  }
}
```

---

## Postman

مجموعة جاهزة: `postman/collections/project-api-v1.postman_collection.json`  
Environment محلي: `postman/environments/local.postman_environment.json`
