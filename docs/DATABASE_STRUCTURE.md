# OpticFlow Database Structure

**Status:** Partially implemented — Admin + Subscriber auth foundations exist (`admins`, evolved `users`, Sanctum tokens, subscriber OTP reset)  
**Architecture rules:** `PROJECT_STRUCTURE.md`  
**UI source:** `designe/` + `docs/API_DESIGN_MAPPING.md`  
**Database:** one MySQL database for the whole platform  
**Isolation:** `subscriber_id` on subscriber-owned tables (no Tenant / Tenancy packages or naming)

Money amounts are stored as **integers in halalas**.  
Timestamps stored in **UTC**. Display timezone: `Asia/Riyadh`.

---

## 1. Current database state (inspected)

| Object | Status |
|---|---|
| Connection | MySQL (`optic_app` in `.env`) |
| Existing migrations | Laravel defaults + Sanctum `personal_access_tokens` + `admins` + `platform_audit_logs` |
| Existing models | `User`, `Admin\Admin`, `Admin\PlatformAuditLog` |
| Existing seeders | `Admin\AdminSeeder` (requires `ADMIN_EMAIL` / `ADMIN_PASSWORD`) |
| Domain tables started | Admin auth only |

The default Laravel `users` table will be evolved/replaced carefully into subscriber employees. Platform admins use the separate `admins` table.

---

## 2. Naming conventions

| Design HTML term | Backend / DB term |
|---|---|
| tenant / tenants | subscriber / subscribers |
| tenant_id | subscriber_id |
| platform_users | admins |
| shop users | users (scoped by subscriber_id) |

Do **not** introduce `tenant`, `tenancy`, or multi-tenancy packages in code.

---

## 3. Entity groups

### A. Platform / Admin (no `subscriber_id` ownership, or references subscribers)

| Table | Purpose | Seed? |
|---|---|---|
| `admins` | Platform staff accounts | Yes (initial admin) |
| `admin_roles` / permissions pivot | Platform RBAC | Yes |
| `plans` | Subscription catalog | Yes |
| `plan_versions` | Price/feature history | Optional with plans |
| `subscriptions` | Subscriber plan state | No transactional; demo optional |
| `subscription_invoices` | Platform billing invoices | No |
| `subscription_payments` | Payment attempts | No |
| `coupons` | Discount codes | Optional demo |
| `platform_credits` | Manual credits on subscriptions | No |
| `support_tickets` / `support_messages` | Support | No |
| `platform_settings` | Key/value platform config | Yes |
| `announcements` | Broadcasts to shops | No |
| `insurers` | Global insurance companies | Yes (reference) |
| `reference_brands` | Optional shared brand list | Optional |
| `reference_labs` | Optional shared lab list | Optional |
| `vat_rates` | Historical VAT rates | Yes |
| `platform_audit_logs` | Admin action audit | No |
| `personal_access_tokens` | Sanctum tokens (package) | No |

### B. Subscriber core

| Table | `subscriber_id` | Purpose | Seed? |
|---|---|---|---|
| `subscribers` | n/a (root) | Shop organization | Demo optional |
| `branches` | yes | Branches + national address | With demo subscriber |
| `users` | yes | Employees | With demo / owner on signup |
| `branch_user` | via user | Branch membership | With users |
| `roles` | yes | Shop roles | Yes (default role templates per subscriber on provision) |
| `permissions` | global keys | Permission catalogue | Yes (system catalogue) |
| `role_has_permissions` | via role | Role ↔ permission | Yes defaults |
| `role_limits` | via role | Discount/return/invoice limits | Yes defaults |
| `user_permission_overrides` | via user | allow/deny overrides | No |
| `subscriber_settings` | yes | Key/value settings | Yes defaults on provision |
| `sequences` | yes (+ branch) | Document counters | Created on provision |

### C. Clinic & CRM

| Table | `subscriber_id` | Purpose | Seed? |
|---|---|---|---|
| `customers` | yes | Customers | Demo optional |
| `customer_insurances` | via customer | Insurance history | No |
| `customer_notes` | via customer | Internal notes | No |
| `appointments` | yes | Exam appointments | No |
| `staff_schedules` | yes | Examiner availability | No |
| `prescriptions` | yes | Eye exams / Rx | No |

### D. Inventory

| Table | `subscriber_id` | Purpose | Seed? |
|---|---|---|---|
| `brands` | yes | Product brands | Demo optional |
| `products` | yes | Catalog items | Demo optional |
| `suppliers` | yes | Suppliers | Demo optional |
| `stock` | yes (via branch/product) | Branch qty + avg cost | No |
| `stock_movements` | yes | Immutable stock ledger | No |
| `stock_receipts` (+ items) | yes | Supplier receipts | No |
| `transfers` (+ items) | yes | Inter-branch transfers | No |
| `labs` | yes | Optical labs | Defaults on provision optional |

### E. Sales / finance / compliance

| Table | `subscriber_id` | Purpose | Seed? |
|---|---|---|---|
| `orders` / `order_items` / `order_events` | yes | Lab workflow | No |
| `invoices` / `invoice_lines` | yes | Sales docs (immutable) | No |
| `payments` | yes | Cash/mada/transfer/insurance | No |
| `claims` | yes | Insurance claims | No |
| `zatca_units` | yes (via branch) | EGS units | No |
| `zatca_documents` | yes (via invoice) | Reported XML/QR | No |
| `notifications_log` | yes | SMS/WhatsApp log | No |
| `audit_logs` | yes | Subscriber audit | No |
| `daily_sales_summary` | yes | Reporting cache | No |
| `imports` | yes | Excel import jobs | No |
| `sale_holds` | yes | POS held carts | No |

---

## 4. Core relationships

```text
Admin ──< platform actions / support / plans

Subscriber 1──1 Subscription ──> Plan
Subscriber 1──n Branch
Subscriber 1──n User
Subscriber 1──n Role
Subscriber 1──n Customer
Subscriber 1──n Product
Subscriber 1──n Invoice
Subscriber 1──n Order

User n──n Branch (branch_user)
User n──1 Role (primary) + permission overrides

Customer 1──n Prescription
Customer 1──n Appointment
Customer 1──n Order
Customer 1──n Invoice
Customer 1──n CustomerInsurance

Branch 1──n Stock
Branch 1──n ZatcaUnit
Product n──n Branch via Stock

Order 1──0..1 Invoice
Invoice 1──n InvoiceLine
Invoice 1──n Payment
Invoice 1──0..1 ZatcaDocument
Invoice 0──n Claim
Prescription 1──0..n Order (via snapshot / prescription_id)
```

---

## 5. Key columns by critical table

### `subscribers`
`id, name, name_en, slug (unique), vat_number, cr_number, moh_license, brand_color, logo_path, status, trial_ends_at, archived_at?, timestamps`

Statuses: `trial | active | past_due | suspended | cancelled`

### `admins`
`id, name, email (unique), password, role, two_factor_secret_enc, two_factor_confirmed_at, is_active, last_login_at, timestamps`

### `users` (subscriber employees)
`id, subscriber_id, name, phone, email, password, role_id, all_branches, default_branch_id, title, employee_no, must_change_password, is_active, login_hours JSON?, last_login_at, timestamps`  
Unique: `(subscriber_id, phone)`

### `branches`
`id, subscriber_id, code, name, phone, building_no, street, district, city, postal_code, additional_no, opening_hours JSON, is_active, timestamps`

### `products`
`id, subscriber_id, sku, barcode, category, brand_id, name, attributes JSON, cost, price, vat_category, track_stock, made_to_order, min_stock, archived_at, timestamps`  
Unique: `(subscriber_id, sku)`

### `prescriptions`
Rx OD/OS fields (`sph,cyl,axis,add,prism,base,va`), PD fields, IOP/CL optional, `status (draft|final)`, `amended_from_id`, `examined_at`

### `orders`
`number, branch_id, customer_id, invoice_id, lab_id, prescription_id, prescription_snapshot JSON, stage, due_at, totals, deposit, insurance_share, notified_at, delivered_at`

Stages: `new → lab → qc → ready → delivered` (+ `cancelled`)

### `invoices`
`number, uuid, branch_id, customer_id, order_id, type (sale|credit|debit), subtype (simplified|standard), original_invoice_id, amounts, insurance_share, paid, payment_status, seller_snapshot JSON, buyer_snapshot JSON, zatca_status, issued_at, cashier_id`  
Immutable after issue.

### `stock`
Composite PK / unique `(branch_id, product_id)`, `qty >= 0`, `avg_cost`

---

## 6. Indexes (required)

- All FK columns
- All `subscriber_id` columns (subscriber-owned tables)
- Unique `(subscriber_id, phone)` on users and customers
- Unique `(subscriber_id, sku)` on products
- Unique `subscribers.slug`
- `(examiner_id, starts_at)` appointments anti-overlap support
- Invoice/order number uniqueness per subscriber/branch/type via `sequences`
- ZATCA document lookup by invoice / status / deadline fields

---

## 7. Enums (PHP)

Organize under `app/Enums/{Admin,Subscriber,Shared}`:

- `SubscriberStatus`
- `SubscriptionStatus`
- `OrderStage`
- `AppointmentStatus`
- `InvoiceType`, `InvoiceSubtype`
- `PaymentStatus`, `PaymentMethod`
- `ZatcaStatus`
- `ClaimStatus`
- `StockMovementType`
- `TransferStatus`
- `VatCategory`
- `ProductCategory`
- `UserStatus` / `AdminStatus`

---

## 8. Required seeders (planned)

Seeders must be **idempotent** (`updateOrCreate` / `firstOrCreate`), ordered by FK dependencies, and registered in `DatabaseSeeder`.

### 8.1 System / always required

| Seeder | Creates |
|---|---|
| `Shared/PermissionsSeeder` | Permission catalogue (~58 keys from designs) |
| `Admin/AdminRolesSeeder` | Platform roles: owner, support, finance, developer_readonly |
| `Admin/AdminUserSeeder` | Initial platform admin from env (`ADMIN_EMAIL`, `ADMIN_PASSWORD`) |
| `Admin/PlansSeeder` | Basic / Professional / Enterprise plans + features/limits |
| `Admin/PlatformSettingsSeeder` | Default platform settings |
| `Shared/VatRatesSeeder` | Current VAT 15% effective date |
| `Shared/InsurersSeeder` | Reference insurers (e.g. Bupa, Tawuniya, Medgulf) |

### 8.2 Provision-time defaults (not global seed; Action/Service on signup)

When a subscriber is created (signup or admin create):

- Default shop roles (owner, branch manager, optometrist, cashier, inventory, accountant)
- Role permissions + limits
- First branch (if provided)
- Owner user
- `subscriber_settings` defaults
- `sequences` for invoice/order types
- Optional starter labs

### 8.3 Development / demo only (separate, optional)

| Seeder | Purpose |
|---|---|
| `Subscriber/DemoSubscriberSeeder` | “نظارات النخبة” style demo shop |
| Demo customers/products | Only behind `APP_ENV=local` or explicit flag |

### 8.4 Do NOT seed (transactional)

Orders, payments, invoices, claims, stock movements, ZATCA documents, support tickets with real traffic, subscription payment attempts.

### 8.5 Planned `DatabaseSeeder` order

```text
1. PermissionsSeeder
2. VatRatesSeeder
3. InsurersSeeder
4. PlatformSettingsSeeder
5. PlansSeeder
6. AdminRolesSeeder
7. AdminUserSeeder
8. (optional) DemoSubscriberSeeder  // local/demo only
```

Command expected after implementation:

```bash
php artisan db:seed
```

Also support (local only, with approval):

```bash
php artisan migrate:fresh --seed
```

---

## 9. Factories (planned)

Create factories for entities needed in tests:

- Admin, Subscriber, Branch, User, Role
- Customer, Product, Prescription
- Order, Invoice (with lines/payments helpers)
- Appointment, Transfer, Claim (as modules arrive)

Prefer factories in Pest Feature tests over one-off tinker inserts.

---

## 10. Isolation & integrity rules

1. Every subscriber-owned query filters by authenticated `subscriber_id`.
2. Never trust client-supplied `subscriber_id`.
3. Platform admin cross-subscriber access only under Admin guard.
4. Suspended subscriber: block writes; allow read/export where designed.
5. Financial and Rx records are soft-archived / immutable — no hard deletes.
6. Stock qty changes only through `stock_movements` inside DB transactions.
7. Invoice amounts calculated server-side only.

---

## 11. Migration strategy (when implementation starts)

1. Auth foundations: Sanctum, `admins`, evolve `users`, `subscribers`, `branches`
2. RBAC tables + seed permissions/roles
3. Plans/subscriptions/settings
4. Customers / prescriptions / appointments
5. Products / stock
6. Sales / invoices / payments / orders
7. Returns, insurance, ZATCA, reports summaries

Never edit already-applied migrations in shared environments; add new migrations instead.

---

## 12. Open schema decisions (need approval)

1. Keep Laravel table name `users` for subscriber employees, or rename?
2. Permissions package (Spatie teams mode adapted to `subscriber_id`) vs custom tables?
3. Store money as unsigned bigInteger halalas everywhere — confirmed?
4. Encrypt `national_id` and ZATCA secrets at rest — confirmed approach?
5. Soft deletes vs `archived_at` only for customers/products?

---

## 13. Documentation sync

Update this file whenever:

- A migration is added/changed
- A model/relationship changes
- A seeder is added/reordered
- An enum/status set changes
