# OpticFlow API Design Mapping

**Status:** Analysis complete — awaiting approval before API implementation  
**Last reviewed:** 2026-11-12  
**Source of truth for architecture:** `PROJECT_STRUCTURE.md`  
**Source of truth for UI/features:** `designe/` HTML designs  
**Related docs:** `docs/DATABASE_STRUCTURE.md`, `docs/POSTMAN_GUIDE.md`  
**Postman scaffold:** `postman/collections/project-api-v1.postman_collection.json`

### Mandatory Postman sync (all future API work)

Every API created, modified, or deleted **must** update:

`postman/collections/project-api-v1.postman_collection.json`

Rules:

- Cover all Admin and Subscriber endpoints.
- Organize by module folders already scaffolded in the Collection.
- Authenticate via `{{base_url}}`, `{{admin_token}}`, `{{subscriber_token}}`.
- Include headers, params, bodies, and example responses.
- Never store real credentials or production tokens.
- Remove obsolete requests when endpoints are deleted.
- Keep the Collection valid and Postman-importable.
- An API task is **not complete** until its Postman request is updated and verified.

Task completion report must include:

1. APIs created or modified  
2. Postman requests created or updated  
3. Postman Collection file path  
4. Tests executed and results  

---

## 0. Critical discovery notes

### Actual design folder structure (inspected)

```text
designe/
├── admin/                 # MAIN ADMIN (Platform Super Admin)
│   ├── assets/
│   │   ├── app.css
│   │   ├── app.js
│   │   └── products/*.svg
│   └── *.html             # 11 pages
│
└── Subscriber/            # SUBSCRIBER (optic shop / subscriber admin)
    ├── assets/
    │   ├── app.css
    │   ├── app.js
    │   └── products/*.svg
    └── *.html             # 31 pages
```

### Expected vs actual

| Expected in `PROJECT_STRUCTURE.md` §19 | Actual on disk |
|---|---|
| `designe/admin/admin-panel-1/` | **Does not exist** |
| `designe/admin/admin-panel-2/` | **Does not exist** |
| `designe/subscriber/` | Present as `designe/Subscriber/` |
| Separate admin panels | Only **one** admin folder: `designe/admin/` |

### Classification of “ADMIN PANEL 2”

**There is no second Admin design folder.**

What exists instead:

1. **MAIN ADMIN** — `designe/admin/`  
   Platform Super Admin for OpticFlow operator team (`admin.opticflow.sa`). Manages shops (called “tenants” in HTML), plans, billing, support, health, platform settings, and platform staff.

2. **SUBSCRIBER** — `designe/Subscriber/`  
   Optic shop operations for each subscribed business (`{slug}.opticflow.sa`). POS, clinic, inventory, finance, team, roles, settings.

3. **Gateway / meta pages inside Subscriber** (not a third admin area):
   - `index.html` — entry gate choosing shop login vs platform login
   - `dev-index.html` — developer screen index
   - `tech.html` — technical reference
   - `styleguide.html` — UI component guide
   - `platform.html` — redirect stub pointing to moved platform UI

**Conclusion:** Implement **two** API areas only: `/api/v1/admin/*` and `/api/v1/subscriber/*`. Do not invent a third admin API area unless new designs appear.

### API-only rule (mandatory)

HTML files are **design references only**.

Laravel must expose **RESTful JSON APIs only**.

Do **not** create Blade views, Inertia pages, HTML controller responses, or `view()` routes — even though design `devnotes` mention Inertia/React. Those notes describe an earlier frontend target; this project’s architecture overrides them with API-only.

Design terminology uses `tenant` / `tenant_id` extensively. Per `PROJECT_STRUCTURE.md`, backend code must use **subscriber** / `subscriber_id` and must **not** introduce multi-tenancy packages or “Tenant” naming.

---

## 1. Complete HTML page inventory

**Total HTML pages discovered: 42**

| Area | Count | Paths |
|---|---:|---|
| MAIN ADMIN | 11 | `designe/admin/*.html` |
| SUBSCRIBER (functional) | 26 | shop operation pages |
| SUBSCRIBER (meta / gate / docs) | 5 | `index`, `dev-index`, `tech`, `styleguide`, `platform` |

### 1.1 MAIN ADMIN pages

| # | File | `data-page` | Purpose |
|---|---|---|---|
| 1 | `admin/admin-login.html` | `admin-login` | Platform login + mandatory TOTP 2FA |
| 2 | `admin/admin.html` | `admin` | Platform dashboard (MRR, attention queue, health snapshot) |
| 3 | `admin/admin-tenants.html` | `admin-tenants` | List/filter/export subscribers (shops) |
| 4 | `admin/admin-tenant.html` | `admin-tenant` | Subscriber detail: usage, plan, ZATCA, users, audit, actions |
| 5 | `admin/admin-tenant-new.html` | `admin-tenant-new` | Manual subscriber provisioning |
| 6 | `admin/admin-billing.html` | `admin-billing` | Subscription invoices, failed payments, coupons |
| 7 | `admin/admin-plans.html` | `admin-plans` | Plan catalog, limits, feature flags |
| 8 | `admin/admin-support.html` | `admin-support` | Support tickets + replies |
| 9 | `admin/admin-health.html` | `admin-health` | System health checks |
| 10 | `admin/admin-settings.html` | `admin-settings` | Platform settings, providers, insurers, announcements |
| 11 | `admin/admin-team.html` | `admin-team` | Platform staff + role matrix |

### 1.2 SUBSCRIBER functional pages

| # | File | `data-page` | Module |
|---|---|---|---|
| 1 | `Subscriber/login.html` | `login` | Auth |
| 2 | `Subscriber/signup.html` | `signup` | Self-serve registration |
| 3 | `Subscriber/dashboard.html` | `dashboard` | Dashboard |
| 4 | `Subscriber/pos.html` | `pos` | Point of sale |
| 5 | `Subscriber/orders.html` | `orders` | Lab order board |
| 6 | `Subscriber/order-detail.html` | `order` | Order detail / delivery |
| 7 | `Subscriber/appointments.html` | `appointments` | Exam scheduling |
| 8 | `Subscriber/customers.html` | `customers` | Customer list |
| 9 | `Subscriber/customer-detail.html` | `customer` | Customer profile |
| 10 | `Subscriber/customer-form.html` | `customer-form` | Create/edit customer |
| 11 | `Subscriber/exams.html` | `exams` | Prescription list |
| 12 | `Subscriber/exam-detail.html` | `exam-detail` | Prescription show |
| 13 | `Subscriber/exam-form.html` | `exam-form` | New exam / Rx |
| 14 | `Subscriber/inventory.html` | `inventory` | Products & stock |
| 15 | `Subscriber/product-form.html` | `product-form` | Product create/edit |
| 16 | `Subscriber/transfers.html` | `transfers` | Inter-branch transfers |
| 17 | `Subscriber/invoices.html` | `invoices` | Sales invoices list |
| 18 | `Subscriber/invoice-detail.html` | `invoice` | Tax invoice show |
| 19 | `Subscriber/return.html` | `return` | Credit note / return |
| 20 | `Subscriber/insurance.html` | `insurance` | Claims & eligibility |
| 21 | `Subscriber/zatca.html` | `zatca` | ZATCA e-invoicing |
| 22 | `Subscriber/reports.html` | `reports` | Sales/VAT/staff/stock reports |
| 23 | `Subscriber/team.html` | `team` | Employees |
| 24 | `Subscriber/team-member.html` | `team-member` | Employee form |
| 25 | `Subscriber/roles.html` | `roles` | Roles & permissions |
| 26 | `Subscriber/settings.html` | `settings` | Shop settings & subscription |

### 1.3 Meta / non-product pages (no business API required)

| File | Purpose | Backend implication |
|---|---|---|
| `Subscriber/index.html` | Dual-door gateway (shop vs platform) | Frontend-only |
| `Subscriber/dev-index.html` | Developer catalogue of screens | Frontend-only |
| `Subscriber/tech.html` | Technical reference (ERD, enums, jobs) | Spec reference |
| `Subscriber/styleguide.html` | UI component demo | Frontend-only |
| `Subscriber/platform.html` | Redirect stub to old admin path | Frontend-only |

---

## 2. Shared frontend behaviour (`assets/app.js`)

Inspected for both `admin` and `Subscriber` (same script).

Demo-only behaviours (must become real APIs later):

- Sidebar nav by area (`ADMIN_NAV` vs shop `NAV`)
- Branch switcher (subscriber topbar)
- Global search UI (Ctrl+K)
- Modal open/close (`data-open` / `data-close`)
- Tabs (`data-tab` / `data-panel`)
- Form submit toast validation (client-only; no persistence)
- OTP input auto-advance
- Fake ZATCA QR renderer
- Row click navigation (`tr[data-href]`)
- Status one-shot buttons (`data-done`)

**Important:** nothing in JS talks to a server. Every save is a visual demo.

---

## 3. Product domain summary (from designs)

OpticFlow is a SaaS for **optical shops** in Saudi Arabia:

Customer journey encoded in designs:

1. Appointment → 2. Eye exam / Rx → 3. POS sale (+ deposit) → 4. Lab order stages → 5. Ready notification → 6. Delivery + invoice → 7. ZATCA reporting

Cross-cutting concerns:

- Multi-branch shops
- Roles/permissions with limits
- Insurance claims
- Inventory + transfers
- VAT / ZATCA Phase 2
- Platform billing for subscriptions

---

## 4. Existing Laravel backend (inspected)

| Component | Status |
|---|---|
| Laravel | 13.42.0 |
| PHP requirement | ^8.3 |
| Models | `User` only (default skeleton) |
| Migrations | users, password_reset_tokens, sessions, cache, jobs |
| Controllers | base `Controller` only |
| Routes | `web.php` welcome + `/up`; **no `api.php`** |
| Auth package | **None** (no Sanctum/Passport) |
| Services / Actions / Policies / Enums | **None** |
| Form Requests / API Resources | **None** |
| Installed relevant packages | framework, tinker, pest, pint, boost |
| Reusable domain logic | **None** — greenfield |

Reusable only as Laravel defaults:

- `User` model pattern (will be split/repurposed)
- Queue/cache/session DB drivers already configured in `.env`
- Pest test harness
- JSON exception rendering for `api/*` already in `bootstrap/app.php`

---

## 5. Authentication & authorization requirements

### 5.1 MAIN ADMIN auth

From `admin-login.html` + `admin-team.html` + `tech` notes:

| Requirement | Detail |
|---|---|
| Identity table | Platform admins (design: `platform_users`) → map to `admins` / `platform_admins` |
| Credentials | Work email + password |
| 2FA | **Mandatory** TOTP (6 digits) |
| Guard | Separate from subscriber users |
| Session/token lifetime | Design: 8 hours |
| Audit | Every login in platform audit log |
| Optional | IP allowlist |
| Roles | `platform_owner`, `support`, `finance`, `developer_readonly` |

Proposed API area: `/api/v1/admin/auth/*`

### 5.2 SUBSCRIBER auth

From `login.html`, `signup.html`, `team-member.html`:

| Requirement | Detail |
|---|---|
| Identity | Shop employees in `users` scoped by `subscriber_id` |
| Login | Phone `05xxxxxxxx` + password |
| Password reset | OTP SMS → verify → set new password |
| Optional MFA | For owner/accountant via shop settings |
| Context | Resolve subscriber from auth context (design used subdomain) |
| Soft blocks | Suspended user / inactive subscriber / branch scope |
| Forced password change | `must_change_password` |

Proposed API area: `/api/v1/subscriber/auth/*`

### 5.3 Isolation rules

- Admin tokens must not access subscriber endpoints.
- Subscriber tokens must not access admin endpoints.
- Never trust client-supplied `subscriber_id`.
- Subscriber-owned records always filtered by authenticated subscriber.
- Platform admin cross-subscriber reads allowed only under admin guard.
- Support impersonation requires reason, mode (`read|full`), short TTL, and audit.

---

## 6. Database entities & relationships (derived)

Rename design `tenants` → **`subscribers`**. All subscriber-owned tables include `subscriber_id`.

### 6.1 Platform / Admin entities

| Entity | Purpose |
|---|---|
| `admins` | Platform staff accounts |
| `admin_roles` / permissions | Platform RBAC |
| `plans` / `plan_versions` | Subscription catalog |
| `subscriptions` | Subscriber ↔ plan |
| `subscription_invoices` | Platform billing invoices |
| `subscription_payments` | Payment attempts |
| `coupons` | Discount codes |
| `support_tickets` / `support_messages` | Support |
| `platform_settings` | Key/value settings |
| `announcements` | Broadcast to shops |
| `insurers` (global reference) | Insurance companies |
| `reference_brands` / `reference_labs` | Optional shared catalogues |
| `vat_rates` | Historical VAT |
| `platform_audit_logs` | Admin actions |
| `platform_credits` | Manual credits/discounts on subscriptions |

### 6.2 Subscriber core entities

| Entity | Purpose |
|---|---|
| `subscribers` | Shop organization (was tenants) |
| `branches` | Branches + national address |
| `users` | Employees |
| `branch_user` | Branch access |
| `roles` / permissions / `role_limits` | Shop RBAC |
| `user_permission_overrides` | Per-user allow/deny |
| `subscriber_settings` | Key/value settings |
| `sequences` | Document numbering per branch/type |

### 6.3 Clinic & sales entities

| Entity | Purpose |
|---|---|
| `customers` | Customers |
| `customer_insurances` | Insurance history |
| `customer_notes` | Internal notes |
| `appointments` | Exam appointments |
| `staff_schedules` | Examiner availability |
| `prescriptions` | Eye exams / Rx |
| `products` / `brands` / `suppliers` | Catalogue |
| `stock` / `stock_movements` | Inventory ledger |
| `stock_receipts` (+items) | Supplier receiving |
| `transfers` (+items) | Branch transfers |
| `labs` | Optical labs |
| `orders` / `order_items` / `order_events` | Lab workflow |
| `invoices` / `invoice_lines` | Sales docs (immutable) |
| `payments` | Cash/mada/transfer/insurance |
| `claims` | Insurance claims |
| `zatca_units` / `zatca_documents` | E-invoicing |
| `notifications_log` | SMS/WhatsApp log |
| `audit_logs` | Subscriber audit |
| `daily_sales_summary` | Reporting performance |

### 6.4 Key relationships

```text
Subscriber 1—n Branch
Subscriber 1—n User
Subscriber 1—1 Subscription — Plan
Customer 1—n Prescription / Appointment / Order / Invoice
Order 1—1 Invoice (typical)
Invoice 1—n InvoiceLine / Payment
Invoice 1—0..1 ZatcaDocument
Invoice 0—n Claim
Branch 1—n Stock / ZatcaUnit
Product n—n Branch via Stock
Transfer 1—n TransferItem
```

### 6.5 Design enums to implement as PHP Enums

- `SubscriberStatus`: trial, active, past_due, suspended, cancelled
- `OrderStage`: new, lab, qc, ready, delivered, cancelled
- `AppointmentStatus`: booked, arrived, done, noshow, cancelled
- `InvoiceType`: sale, credit, debit
- `InvoiceSubtype`: simplified, standard
- `PaymentStatus`: paid, partial, credit, refunded
- `ZatcaStatus`: not_linked, queued, reported, reported_with_warnings, cleared, rejected, simulation
- `ClaimStatus`: draft, submitted, approved, partially_approved, rejected, paid
- `StockMovementType`: opening, sale, return, supplier_return, receipt, transfer_out, transfer_in, adjustment, count, write_off
- `TransferStatus`: in_transit, received, discrepancy, cancelled
- `VatCategory`: S, Z, E
- `ProductCategory`: frame, lens, contact, sunglass, accessory, service
- `PaymentMethod`: cash, mada, card, transfer, insurance

---

## 7. Permission catalogue (Subscriber)

From `roles.html` + `tech.html` (≈58 permissions across modules):

| Module | Permissions |
|---|---|
| Dashboard | `dashboard.view`, `dashboard.all_branches` |
| Sales / POS | `sales.create`, `sales.hold`, `sales.discount`, `sales.discount_override`, `sales.price_edit`, `cash.drawer`, `returns.create`, `returns.approve` |
| Orders | `orders.view`, `orders.update_stage`, `orders.send_back`, `orders.deliver`, `orders.cancel` |
| Appointments | `appointments.view`, `appointments.manage`, `appointments.all_staff` |
| Customers | `customers.view`, `customers.manage`, `customers.view_pii`, `customers.merge`, `customers.export` |
| Prescriptions | `prescriptions.view`, `prescriptions.create`, `prescriptions.amend`, `prescriptions.send` |
| Inventory | `inventory.view`, `inventory.view_cost`, `inventory.manage`, `inventory.price`, `inventory.receive`, `inventory.count`, `inventory.import`, `transfers.create`, `transfers.receive` |
| Invoices | `invoices.view`, `invoices.view_all`, `invoices.reprint`, `invoices.debit_note`, `invoices.export` |
| Insurance | `insurance.view`, `insurance.submit`, `insurance.payment`, `insurance.eligibility` |
| ZATCA | `zatca.view`, `zatca.retry`, `zatca.manage` |
| Reports | `reports.sales`, `reports.profit`, `reports.vat`, `reports.staff` / `reports.view` |
| Admin | `team.manage`, `roles.manage`, `branches.manage`, `settings.manage`, `billing.manage` |

Role limits (not permissions): `max_discount_pct`, `max_return_amount`, `invoice_days`.

System role `owner`: all permissions; immutable.

---

## 8. Page → API mapping

Conventions:

- Admin base: `/api/v1/admin`
- Subscriber base: `/api/v1/subscriber`
- Auth: Bearer token (Sanctum recommended)
- Money: **integer halalas** in API/DB
- Success envelope (from architecture): `{ message, data, meta }`
- Validation errors: `{ message, errors }`

Design Inertia paths in HTML notes are translated to REST JSON endpoints below.

---

### 8.1 MAIN ADMIN

#### A1. `admin-login.html` — Platform login

**Data needed:** none preloaded  
**Forms:** email+password; 6-digit TOTP  
**Operations:** login, verify 2FA, logout

| Operation | Method | Endpoint |
|---|---|---|
| Login | POST | `/api/v1/admin/auth/login` |
| Verify 2FA | POST | `/api/v1/admin/auth/two-factor` |
| Logout | POST | `/api/v1/admin/auth/logout` |
| Me | GET | `/api/v1/admin/auth/me` |

**Request examples:**

```json
POST /auth/login
{ "email": "hazem@nasaq.sa", "password": "********" }

POST /auth/two-factor
{ "challenge_token": "...", "code": "123456" }
```

**Validation:** email required|email; password required; code digits:6  
**Auth:** public for login/2fa; authenticated after token issued

---

#### A2. `admin.html` — Platform dashboard

**Data:** KPIs (MRR, paid shops, shop invoices this month, overdue), MRR series (6 months), attention items, recent signups, system health snapshot

| Operation | Method | Endpoint |
|---|---|---|
| Dashboard summary | GET | `/api/v1/admin/dashboard` |

**Response fields:** `kpis`, `mrr_series[]`, `attention[]`, `recent_subscribers[]`, `health_summary[]`  
**Auth:** admin + `dashboard` capability

---

#### A3. `admin-tenants.html` — Subscriber list

**Search/filters:** q (name/owner/phone), status segment (all/active/trial/overdue/suspended), plan  
**Table columns:** shop, owner, plan, branches, users, invoices/month, monthly amount, ZATCA linked ratio, status  
**Buttons:** Export Excel, Add shop

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/admin/subscribers?q=&status=&plan=&page=` |
| Export | POST | `/api/v1/admin/subscribers/export` |

---

#### A4. `admin-tenant.html` — Subscriber detail

**Tabs:** overview, subscription/invoices, branches/ZATCA, users, platform log  
**Modals/actions:** impersonate, change plan, suspend/reactivate, owner password reset, add credit, edit org

| Operation | Method | Endpoint |
|---|---|---|
| Show | GET | `/api/v1/admin/subscribers/{id}` |
| Update org | PUT | `/api/v1/admin/subscribers/{id}` |
| Change plan | POST | `/api/v1/admin/subscribers/{id}/plan` |
| Suspend | POST | `/api/v1/admin/subscribers/{id}/suspend` |
| Reactivate | POST | `/api/v1/admin/subscribers/{id}/reactivate` |
| Impersonate | POST | `/api/v1/admin/subscribers/{id}/impersonate` |
| Owner reset | POST | `/api/v1/admin/subscribers/{id}/owner-reset` |
| Add credit | POST | `/api/v1/admin/subscribers/{id}/credits` |
| Usage | GET | `/api/v1/admin/subscribers/{id}/usage` |
| Platform audit | GET | `/api/v1/admin/subscribers/{id}/audit-logs` |

**Impersonate body:** `{ "reason": "...", "mode": "read|full" }`  
**Suspend body:** `{ "reason": "non_payment|owner_request|policy", "notify": true }`

---

#### A5. `admin-tenant-new.html` — Create subscriber

**Form fields:** trade name*, slug, CR, VAT, owner name*, owner phone*, owner email, plan, branch count, start mode (trial/paid), negotiated discount, contract term, seed demo data?, send welcome?, force password change?

| Operation | Method | Endpoint |
|---|---|---|
| Create | POST | `/api/v1/admin/subscribers` |

---

#### A6. `admin-billing.html` — Billing

**Tabs:** subscription invoices, failed payments, coupons  
**Table invoices:** invoice#, shop, period, pretax, total, method, status  
**Failed payments:** shop, amount, reason, attempts, status + retry/payment-link  
**Coupons form:** code*, discount, duration, usage limit

| Operation | Method | Endpoint |
|---|---|---|
| List invoices | GET | `/api/v1/admin/billing/invoices` |
| Retry payment | POST | `/api/v1/admin/billing/invoices/{id}/retry` |
| Payment link | POST | `/api/v1/admin/billing/invoices/{id}/payment-link` |
| Failed payments | GET | `/api/v1/admin/billing/failed-payments` |
| List coupons | GET | `/api/v1/admin/coupons` |
| Create coupon | POST | `/api/v1/admin/coupons` |

---

#### A7. `admin-plans.html` — Plans

**Matrix:** Basic / Professional / Enterprise limits & features  
**Edit modal:** name*, price, pricing (per_branch|flat), branch_limit, user_limit, sms_quota, feature checkboxes, public flag

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/admin/plans` |
| Create | POST | `/api/v1/admin/plans` |
| Update | PUT | `/api/v1/admin/plans/{id}` |

---

#### A8. `admin-support.html` — Support

**Table:** ticket, shop, priority, assignee, age, status  
**Form:** reply textarea; actions assign/close

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/admin/support/tickets` |
| Show | GET | `/api/v1/admin/support/tickets/{id}` |
| Reply | POST | `/api/v1/admin/support/tickets/{id}/replies` |
| Assign | POST | `/api/v1/admin/support/tickets/{id}/assign` |
| Close | POST | `/api/v1/admin/support/tickets/{id}/close` |

---

#### A9. `admin-health.html` — Health

**Table:** service, status, metric, details, action

| Operation | Method | Endpoint |
|---|---|---|
| Health report | GET | `/api/v1/admin/health` |
| Rerun check | POST | `/api/v1/admin/health/{check}/run` |

---

#### A10. `admin-settings.html` — Platform settings

**Tabs:** general, providers, reference lists, announcements  
**Forms:** VAT rate + effective date, seller identity, password policy; SMS/WhatsApp/payment/insurance providers; announcement publish; insurer create

| Operation | Method | Endpoint |
|---|---|---|
| Get settings | GET | `/api/v1/admin/settings` |
| Update general | PUT | `/api/v1/admin/settings/general` |
| Update providers | PUT | `/api/v1/admin/settings/providers` |
| List insurers | GET | `/api/v1/admin/insurers` |
| Create insurer | POST | `/api/v1/admin/insurers` |
| Announcements | GET/POST | `/api/v1/admin/announcements` |

---

#### A11. `admin-team.html` — Platform team

**Table:** member, role, 2FA, last login, status  
**Permission matrix** by platform role  
**Add modal:** name*, work email*, role

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/admin/team` |
| Create | POST | `/api/v1/admin/team` |
| Update | PUT | `/api/v1/admin/team/{id}` |
| Suspend | POST | `/api/v1/admin/team/{id}/suspend` |
| Roles matrix | GET | `/api/v1/admin/team/roles` |

---

### 8.2 SUBSCRIBER

#### S1. `login.html` — Shop login / password reset

**Tabs/forms:** password login; forgot phone; OTP code; new password

| Operation | Method | Endpoint |
|---|---|---|
| Login | POST | `/api/v1/subscriber/auth/login` |
| Logout | POST | `/api/v1/subscriber/auth/logout` |
| Me | GET | `/api/v1/subscriber/auth/me` |
| Request OTP | POST | `/api/v1/subscriber/auth/password/otp` |
| Verify OTP | POST | `/api/v1/subscriber/auth/password/verify` |
| Reset password | POST | `/api/v1/subscriber/auth/password/reset` |

**Login body:** `{ "phone": "05xxxxxxxx", "password": "...", "remember": true }`  
**Validation:** phone regex `/^05\d{8}$/`; password required  
**Rate limit:** 5 failures → 15 min lock

---

#### S2. `signup.html` — Self registration (4-step wizard)

**Fields observed:** trade name*, slug, VAT, CR*, branch count, city, accept terms*  
**Dev notes also require owner phone OTP + first branch address**

| Operation | Method | Endpoint |
|---|---|---|
| Start account | POST | `/api/v1/subscriber/auth/signup/account` |
| Organization | POST | `/api/v1/subscriber/auth/signup/organization` |
| First branch | POST | `/api/v1/subscriber/auth/signup/branch` |
| Slug available | GET | `/api/v1/subscriber/auth/signup/slug-available?slug=` |

Creates subscriber in `trial` with `trial_ends_at = now+14d`, owner user, default roles, first branch, sequences, defaults.

---

#### S3. `dashboard.html` — Shop dashboard

**Needs:** KPIs, sales series, ready orders, today’s appointments, alerts, branch comparison  
**Actions:** notify ready order (WhatsApp)

| Operation | Method | Endpoint |
|---|---|---|
| Dashboard | GET | `/api/v1/subscriber/dashboard` |
| Sales series | GET | `/api/v1/subscriber/dashboard/sales?days=14|30|90&branch=` |
| Notify order | POST | `/api/v1/subscriber/orders/{id}/notify` |

---

#### S4. `pos.html` — Point of sale (largest page)

**UI pieces inspected:** product search/scan, cart, customer picker, Rx binding, lab order modal, discount modal, insurance share modal, split payments, hold invoices modal, done modal  
**Business rules:** medical lenses require lab order + Rx; walk-in cash customer cannot create lab order; B2B ⇒ standard tax invoice, no insurance; cashier discount ≤ role limit; insurance ≤ remaining optical cap; idempotency key required

| Operation | Method | Endpoint |
|---|---|---|
| Product search | GET | `/api/v1/subscriber/pos/products?q=` |
| Customer search | GET | `/api/v1/subscriber/pos/customers?q=` |
| Customer latest Rx | GET | `/api/v1/subscriber/customers/{id}/prescriptions/latest` |
| Create sale | POST | `/api/v1/subscriber/sales` |
| Hold sale | POST | `/api/v1/subscriber/sales/holds` |
| List holds | GET | `/api/v1/subscriber/sales/holds` |
| Resume/delete hold | POST/DELETE | `/api/v1/subscriber/sales/holds/{id}` |
| Manager override PIN | POST | `/api/v1/subscriber/sales/discount-override` |

**Sale request shape (from design):**

```json
{
  "idempotency_key": "uuid",
  "branch_id": 1,
  "customer_id": 12,
  "prescription_id": 88,
  "lines": [{ "product_id": 4, "qty": 1 }],
  "discount": 18500,
  "insurance_share": 80000,
  "order": {
    "lab_id": 1,
    "due_at": "2026-11-06",
    "deposit_pct": 50,
    "lab_note": ""
  },
  "payments": [
    { "method": "mada", "amount": 87100, "reference": "418273" }
  ]
}
```

---

#### S5. `orders.html` — Kanban board

**Filters:** search order#/customer, lab, late flag, stage view  
**Actions:** move stage, notify ready

| Operation | Method | Endpoint |
|---|---|---|
| Board/list | GET | `/api/v1/subscriber/orders?view=board&lab=&late=1&q=` |
| Update stage | PATCH | `/api/v1/subscriber/orders/{id}/stage` |
| Notify | POST | `/api/v1/subscriber/orders/{id}/notify` |

Stage forward only; backward only `qc → lab` with required reason.

---

#### S6. `order-detail.html` — Order detail

**Shows:** Rx snapshot, specs, timeline events, financials  
**Modals:** send back to lab; message customer; deliver + collect balance

| Operation | Method | Endpoint |
|---|---|---|
| Show | GET | `/api/v1/subscriber/orders/{id}` |
| Stage/update | PATCH | `/api/v1/subscriber/orders/{id}/stage` |
| Deliver | POST | `/api/v1/subscriber/orders/{id}/deliver` |
| Message | POST | `/api/v1/subscriber/orders/{id}/messages` |

Deliver creates payment on existing invoice (no new invoice) and sets `delivered_at`. Requires `balance_due = 0` after payment.

---

#### S7. `appointments.html` — Appointments

**UI:** day board by examiner; book modal  
**Form:** customer*, type, examiner, date, time, notes checkbox/reminder

| Operation | Method | Endpoint |
|---|---|---|
| Day view | GET | `/api/v1/subscriber/appointments?date=&view=day&branch=` |
| Slots | GET | `/api/v1/subscriber/appointments/slots?examiner=&date=&type=` |
| Create | POST | `/api/v1/subscriber/appointments` |
| Update status/time | PATCH | `/api/v1/subscriber/appointments/{id}` |

Types: `exam|contact_trial|follow_up|pickup`  
Statuses: `booked|arrived|done|noshow|cancelled`

---

#### S8. `customers.html` — Customers list

**Search:** name/phone/national id  
**Filter:** insurance valid/expired/none; recall due; B2B  
**Table:** customer, phone, insurance, last exam, next exam, last branch, total purchases

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/subscriber/customers?q=&insurance=&recall_due=&b2b=&page=` |
| Export | POST | `/api/v1/subscriber/customers/export` |

---

#### S9. `customer-form.html` — Customer create/edit

**Fields:** name*, phone*, national id, birth date, preferred channel, insurer + policy + member + class + optical cap + expiry, business VAT/CR/national address, marketing consent, health consent*

| Operation | Method | Endpoint |
|---|---|---|
| Create | POST | `/api/v1/subscriber/customers` |
| Update | PUT | `/api/v1/subscriber/customers/{id}` |
| Phone lookup | GET | `/api/v1/subscriber/customers/lookup?phone=` |

**Key validation (from design):**

- `name` required|min:3|max:120
- `phone` required|regex:/^05\d{8}$/|unique per subscriber
- `national_id` nullable|regex:/^[12]\d{9}$/
- `vat_number` required_if business|regex:/^3\d{13}3$/
- `health_data_consent` accepted

---

#### S10. `customer-detail.html` — Customer show

**Tabs:** prescriptions, orders, invoices, notes  
**Actions:** edit, book appointment, new exam, sell, add note, eligibility check, print Rx PDF

| Operation | Method | Endpoint |
|---|---|---|
| Show | GET | `/api/v1/subscriber/customers/{id}` |
| Add note | POST | `/api/v1/subscriber/customers/{id}/notes` |
| Eligibility | POST | `/api/v1/subscriber/customers/{id}/eligibility` |
| Rx PDF | GET | `/api/v1/subscriber/prescriptions/{id}/pdf` |

No hard delete if invoices exist; use `archived_at`. Opening Rx tab writes audit log.

---

#### S11. `exams.html` — Prescriptions list

**Filters:** q, period, examiner, type, status  
**Table:** customer, date, examiner, type, OD, OS, PD, status, after-exam (order link / sell)

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/subscriber/prescriptions?q=&period=&examiner=&type=&status=&page=` |

---

#### S12. `exam-form.html` — New exam

**Rx grid OD/OS:** SPH, CYL, AXIS, ADD, PRISM, BASE, VA  
**Also:** PD far*, PD near, mono PD, IOP, K-readings, CL BC/DIA/brand, notes  
**Meta:** customer*, examiner, exam date, type

| Operation | Method | Endpoint |
|---|---|---|
| Create form context | GET | `/api/v1/subscriber/prescriptions/create?customer=&appointment=` |
| Store | POST | `/api/v1/subscriber/prescriptions` |

Validation highlights: SPH ±30 step 0.25; CYL ±10; AXIS 0–180 with CYL; ADD 0.5–4; PD far 40–80; at least one eye SPH required.

---

#### S13. `exam-detail.html` — Exam show

**Actions:** print, WhatsApp send, amend (new immutable version), create sale

| Operation | Method | Endpoint |
|---|---|---|
| Show | GET | `/api/v1/subscriber/prescriptions/{id}` |
| PDF | GET | `/api/v1/subscriber/prescriptions/{id}/pdf?size=a5|lab|a4` |
| Send | POST | `/api/v1/subscriber/prescriptions/{id}/send` |
| Amend | POST | `/api/v1/subscriber/prescriptions/{id}/amend` |

Amend creates new record with `amended_from_id` + reason; finals are immutable.

---

#### S14. `inventory.html` — Inventory

**Table:** product, specs, cost, sell price, per-branch qty, total  
**Modals:** receive from supplier; Excel import  
**Search/filters:** q, brand, category, low stock

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/subscriber/inventory?q=&category=&brand=&low=` |
| Receive stock | POST | `/api/v1/subscriber/stock/receipts` |
| Import products | POST | `/api/v1/subscriber/products/import` |
| Import status | GET | `/api/v1/subscriber/imports/{id}` |

Stock qty never updated directly — always via `stock_movements` + transaction.

---

#### S15. `product-form.html` — Product form

**Category tabs change fields:** frame / lens / contact / sunglass / accessory / service  
**Common:** name*, brand*, SKU*, barcode, image, cost, price*, VAT category, opening stock per branch, reorder min

| Operation | Method | Endpoint |
|---|---|---|
| Create | POST | `/api/v1/subscriber/products` |
| Update | PUT | `/api/v1/subscriber/products/{id}` |
| Show | GET | `/api/v1/subscriber/products/{id}` |

Category locked after first stock movement. Prices snapshotted into invoice lines.

---

#### S16. `transfers.html` — Transfers

**List:** number, from, to, items, creator, date, status  
**Create modal:** from, to*, barcode lines, note  
**Receive:** actual received qty; discrepancy handling

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/subscriber/transfers?box=incoming|outgoing` |
| Create | POST | `/api/v1/subscriber/transfers` |
| Receive | POST | `/api/v1/subscriber/transfers/{id}/receive` |
| Cancel | POST | `/api/v1/subscriber/transfers/{id}/cancel` |

---

#### S17. `invoices.html` — Invoices list

**Filters:** q, type, ZATCA status, date range  
**Columns:** number, date, branch, customer, type, net, VAT, total, payment, ZATCA

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/subscriber/invoices?q=&type=&zatca=&from=&to=&page=` |

---

#### S18. `invoice-detail.html` — Invoice show

**Immutable tax invoice** with lines, seller/buyer snapshots, QR, ZATCA meta  
**Buttons:** print/PDF, send WhatsApp, return, XML download

| Operation | Method | Endpoint |
|---|---|---|
| Show | GET | `/api/v1/subscriber/invoices/{id}` |
| PDF | GET | `/api/v1/subscriber/invoices/{id}/pdf?size=a4|80mm` |
| XML | GET | `/api/v1/subscriber/invoices/{id}/xml` |
| Send | POST | `/api/v1/subscriber/invoices/{id}/send` |

---

#### S19. `return.html` — Credit note

**Table:** item, sold qty, previously returned, return now, refund value, condition  
**Form:** restock flags, reason*, note, refund method, optional manager PIN

| Operation | Method | Endpoint |
|---|---|---|
| Return context | GET | `/api/v1/subscriber/invoices/{id}/return` |
| Create credit note | POST | `/api/v1/subscriber/invoices/{id}/credit-notes` |
| Create debit note | POST | `/api/v1/subscriber/invoices/{id}/debit-notes` |

Insurance portion and deposit/refund math must follow design formulas (server-side calculator).

---

#### S20. `insurance.html` — Insurance claims

**Filters:** status chips, insurer  
**Table:** claim#, customer, company, invoice, type, amount, status, updated  
**Modal:** eligibility check by customer  
**Actions:** submit, submit drafts, record payment, write-off to customer

| Operation | Method | Endpoint |
|---|---|---|
| List claims | GET | `/api/v1/subscriber/insurance/claims?status=&insurer=` |
| Submit | POST | `/api/v1/subscriber/insurance/claims/{id}/submit` |
| Submit drafts | POST | `/api/v1/subscriber/insurance/claims/submit-drafts` |
| Record payment | POST | `/api/v1/subscriber/insurance/claims/{id}/payment` |
| Write-off | POST | `/api/v1/subscriber/insurance/claims/{id}/write-off` |
| Eligibility | POST | `/api/v1/subscriber/insurance/eligibility` |
| Gateway webhook | POST | `/api/v1/webhooks/insurance` |

---

#### S21. `zatca.html` — ZATCA

**Queue table:** document, branch, type, issued, deadline, attempts, status, response, retry  
**Onboard modal:** environment, invoice types, OTP boxes

| Operation | Method | Endpoint |
|---|---|---|
| Overview | GET | `/api/v1/subscriber/zatca` |
| Onboard unit | POST | `/api/v1/subscriber/zatca/units/{branch}/onboard` |
| Renew cert | POST | `/api/v1/subscriber/zatca/units/{id}/renew` |
| Retry document | POST | `/api/v1/subscriber/zatca/documents/{id}/retry` |
| Retry all | POST | `/api/v1/subscriber/zatca/documents/retry-all` |

Heavy background jobs required (`ReportInvoiceToZatca`, `OnboardEgsUnit`).

---

#### S22. `reports.html` — Reports

**Tabs:** sales, VAT declaration, staff, stock  
**Exports:** accountant Excel

| Operation | Method | Endpoint |
|---|---|---|
| Report | GET | `/api/v1/subscriber/reports/{tab}?from=&to=&branch=` |
| Export | POST | `/api/v1/subscriber/reports/export` |

---

#### S23. `team.html` — Employees

**Filters:** q, branch, role, status  
**Table:** employee, phone, role, branches, last login, status  
**Actions:** add, edit, suspend, reset password

| Operation | Method | Endpoint |
|---|---|---|
| List | GET | `/api/v1/subscriber/team?q=&branch=&role=&status=` |

Plan `user_limit` blocks creation when reached.

---

#### S24. `team-member.html` — Employee form

**Fields:** name*, phone*, title, employee no, email, national id, password*, confirm*, must change, send SMS, role, branch scope (all/some), branch checkboxes, permission overrides, login hours  
**Modal:** reset password

| Operation | Method | Endpoint |
|---|---|---|
| Create | POST | `/api/v1/subscriber/team` |
| Update | PUT | `/api/v1/subscriber/team/{id}` |
| Reset password | POST | `/api/v1/subscriber/team/{id}/password` |
| Logout all | POST | `/api/v1/subscriber/team/{id}/logout-all` |
| Suspend | POST | `/api/v1/subscriber/team/{id}/suspend` |

Owner protected: role/status immutable.

---

#### S25. `roles.html` — Roles & permissions

**UI:** role list, permission matrix by module, limits, copy role, new role modal

| Operation | Method | Endpoint |
|---|---|---|
| List + catalogue | GET | `/api/v1/subscriber/roles` |
| Create | POST | `/api/v1/subscriber/roles` |
| Update | PUT | `/api/v1/subscriber/roles/{id}` |
| Delete | DELETE | `/api/v1/subscriber/roles/{id}` |

Delete forbidden if users assigned. Owner role immutable.

---

#### S26. `settings.html` — Shop settings

**Tabs:** organization, branches, branding, sales/tax, message templates, plan/billing  
**Modals:** branch editor, cancel subscription

| Operation | Method | Endpoint |
|---|---|---|
| Get tab | GET | `/api/v1/subscriber/settings/{tab}` |
| Org | PUT | `/api/v1/subscriber/settings/organization` |
| Branding | PUT | `/api/v1/subscriber/settings/branding` |
| Logo upload | POST | `/api/v1/subscriber/settings/logo` |
| Sales settings | PUT | `/api/v1/subscriber/settings/sales` |
| Messages | PUT | `/api/v1/subscriber/settings/messages` |
| Branches CRUD | GET/POST/PUT | `/api/v1/subscriber/branches` |
| Current plan | GET | `/api/v1/subscriber/billing/subscription` |
| Cancel request | POST | `/api/v1/subscriber/billing/cancel` |

National address validation: building_no 4 digits, postal_code 5 digits, street/district/city required.

---

## 9. Cross-cutting API requirements

| Concern | Requirement |
|---|---|
| Idempotency | Sales, ZATCA submit, insurance submit use idempotency keys |
| Money | Integer halalas everywhere |
| Timezone | Store UTC; display Asia/Riyadh |
| Phone normalize | +9665… / 9665… → 05… |
| Soft archive | customers/products via `archived_at`; no hard delete financials/Rx |
| PDF generation | invoices, prescriptions |
| Messaging | WhatsApp/SMS provider abstraction |
| Queues | ZATCA dedicated queue; reminders; exports; recalls |
| Feature gating | Plan features lock modules (design mentions Pennant) |
| Audit | Sensitive actions + health-data access |
| Exports | Excel queued when large |

---

## 10. Module dependency graph

```text
Auth (Admin) ─────────────────────────────► Admin Dashboard / Subscribers / Plans / Billing / Support / Health / Settings / Team
Auth (Subscriber) + Subscriber active ─────► all subscriber modules
Signup ───────────────────────────────────► Subscriber + Branch + Owner User + Roles + Subscription(trial)
Settings/Branches ────────────────────────► almost every operational module
Team/Roles ───────────────────────────────► authorization for all modules
Customers ────────────────────────────────► Appointments, Exams, POS, Orders, Invoices, Insurance
Exams/Prescriptions ──────────────────────► POS (Rx bind), Orders (snapshot)
Products/Inventory ───────────────────────► POS, Transfers, Reports
POS/Sales ────────────────────────────────► Invoices, Payments, Orders, Stock movements, Claims(draft), ZATCA queue
Orders ───────────────────────────────────► Delivery payments, Notifications
Invoices ─────────────────────────────────► Returns/Credit notes, ZATCA, Insurance, Reports
ZATCA units ──────────────────────────────► Invoice reporting/clearance
Plans/Subscription ───────────────────────► Limits (branches/users/sms/features)
```

---

## 11. Proposed implementation phases (API backend)

Aligned with design `tech.html` MVP, adapted to API-only:

1. **Foundation:** Sanctum, Admin auth+2FA, Subscriber auth, subscribers/branches/users/roles, isolation middleware, settings basics  
2. **Catalog & customers:** products, stock, customers, insurers  
3. **Sales core:** POS sale API, invoices, payments, PDF  
4. **Clinic & lab:** appointments, prescriptions, orders pipeline, notifications  
5. **Compliance:** returns/credit notes, ZATCA onboard/report  
6. **Finance & platform:** insurance, reports, transfers, admin billing/plans/support/health  

Do not implement all endpoints at once. Implement module-by-module after approval.

---

## 12. Missing / unclear business requirements

These appear in designs but need product decisions before coding:

1. **Payment gateway choice** for platform subscriptions (Moyasar vs Tap) and card tokenization.
2. **Insurance gateway** provider (design says pluggable + simulator; NPHIES direct not assumed).
3. **WhatsApp / SMS providers** and template approval process.
4. **Subdomain vs header-based subscriber resolution** for API clients (mobile/SPA may not use subdomain).
5. **Impersonation UX contract** for API consumers (how frontend receives temporary subscriber token).
6. **Exact permission package**: Spatie teams mode vs custom permissions tables.
7. **ZATCA environment credentials** and whether simulation is mandatory before production.
8. **Support ticket creation from subscriber app** (admin page exists; subscriber “Help” composer page not present as HTML).
9. **Hold invoices persistence rules** and expiry.
10. **Multi-currency?** Designs are SAR-only; confirm.
11. **Design Inertia target vs API-only architecture** — confirmed override: API-only, but frontend stack for consuming APIs is unspecified.
12. **HTML still says “tenant”** — confirm mapping `tenant → subscriber` in all APIs/DB.

---

## 13. Architectural conflicts & questions

| # | Conflict / Question | Recommendation |
|---|---|---|
| 1 | `PROJECT_STRUCTURE` expected `admin-panel-1` + `admin-panel-2`; disk has one admin folder | Treat as **Main Admin + Subscriber only** |
| 2 | Designs use tenant multi-tenancy language; architecture forbids Tenant naming/packages | Use `subscriber_id` + query scoping; no tenancy package |
| 3 | Designs target Inertia+React pages; architecture requires API-only | Map every screen to JSON APIs; no Blade/Inertia backend |
| 4 | Design path `resources/design/` vs actual `designe/` | Keep `designe/` untouched; do not rename |
| 5 | Design stack lists Laravel 12; project is Laravel 13 | Use installed Laravel 13 APIs |
| 6 | Admin HTML links from Subscriber `dev-index` point to `admin-*.html` without `../admin/` | Design packaging quirk only; ignore for API |
| 7 | Sanctum not installed | Install only after approval |
| 8 | Single default `User` model insufficient | Split Admin model vs Subscriber users |
| 9 | Who authenticates subscriber APIs: owner vs employee? | Employee `users` with roles (owner is a user) |
| 10 | Should global insurers live in Admin Shared or Subscriber Shared? | Admin-managed reference; subscriber reads |

---

## 14. Existing components to reuse

| Existing | Reuse plan |
|---|---|
| Laravel 13 app skeleton | Keep |
| DB queue/cache/session config | Keep for jobs/sessions |
| Pest | Use for Feature API tests |
| `bootstrap/app.php` JSON for `api/*` | Keep and extend with API routes |
| Default `User` | Evolve into subscriber employee model or replace carefully |
| Design assets/JS notes | Spec only; not served by Laravel |

Nothing else domain-specific exists to reuse.

---

## 15. Endpoint count estimate (initial)

| Area | Approx endpoints |
|---|---:|
| Admin auth + modules | ~45 |
| Subscriber auth/signup | ~12 |
| Subscriber operations | ~110+ |
| Webhooks | ~2–4 |
| **Total (v1 planning)** | **~170** |

Exact set should be finalized per module during implementation planning.

---

## 16. Page coverage checklist

Every HTML file was opened/parsed for title, forms, tables, modals, tabs, filters, links, and developer notes:

- [x] All 11 admin pages
- [x] All 31 Subscriber pages (including meta pages)
- [x] Shared `app.js` / `app.css` behaviour
- [x] `tech.html` ERD, enums, permissions, jobs
- [x] `roles.html` permission catalogue

---

## 17. Required default seeders (summary)

Full detail: `docs/DATABASE_STRUCTURE.md` §8.

| Seeder | Area | Purpose |
|---|---|---|
| PermissionsSeeder | Shared | Permission catalogue |
| VatRatesSeeder | Shared | VAT 15% history |
| InsurersSeeder | Shared | Reference insurers |
| PlatformSettingsSeeder | Admin | Platform defaults |
| PlansSeeder | Admin | Basic / Professional / Enterprise |
| AdminRolesSeeder | Admin | Platform staff roles |
| AdminUserSeeder | Admin | Initial admin from env credentials |
| DemoSubscriberSeeder | Subscriber (optional/local) | Demo shop only |

Do **not** seed transactional orders, payments, invoices, claims, or ZATCA documents.

`DatabaseSeeder` must call required seeders in FK-safe order and remain idempotent.

---

## 18. Documentation set

| File | Role |
|---|---|
| `PROJECT_STRUCTURE.md` | Master architecture rules |
| `docs/API_DESIGN_MAPPING.md` | Page → API mapping |
| `docs/DATABASE_STRUCTURE.md` | Entities, relationships, seeders |
| `docs/POSTMAN_GUIDE.md` | Postman sync rules and usage |
| `postman/collections/project-api-v1.postman_collection.json` | Importable Collection scaffold |

---

## 19. Next step (awaiting approval)

After approval, recommended first backend slice:

1. Install Sanctum + register `routes/api.php` v1 admin/subscriber.
2. Create migrations/models for `admins`, `subscribers`, `branches`, subscriber `users`.
3. Create required foundation seeders + factories.
4. Implement Admin/Subscriber auth APIs + middleware.
5. Add Pest feature tests for auth isolation.
6. Add matching Postman requests and verify Collection JSON.
7. Update docs as implemented.
8. Continue module-by-module using the workflow in `PROJECT_STRUCTURE.md`.

**No application business APIs, migrations, or models were implemented in this analysis task.**
