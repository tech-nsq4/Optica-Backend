# OpticFlow Postman Assets

## Files

- `collections/project-api-v1.postman_collection.json` — implemented Admin + Subscriber APIs
- `environments/local.postman_environment.json` — Laragon local + seeder login
- `environments/production.postman_environment.json` — production placeholders only

## Cloud

Workspace: [Optic](https://go.postman.co/workspace/888e2b8b-2cf0-4484-b2e6-7c2dd7bc37e3)  
Collection: [OpticFlow API v1](https://go.postman.co/collection/53954456-f9cb79f9-8488-442a-a7e4-3a2e9d82e64f)

## Import

1. Open Postman
2. Import the collection JSON
3. Import `environments/local.postman_environment.json`
4. Select **OpticFlow Local**
5. Admin: run **Admin → Authentication → Login** then **Verify Two-Factor** (stores `admin_token`)
6. Subscriber login: run **Subscriber → Authentication → Login** (stores `subscriber_token`)
7. Subscriber signup: run **Subscriber → Signup** steps in order (stores `subscriber_token` on First Branch)

## Local seeder data (from `.env` / `AdminSeeder` / `DemoSubscriberSeeder`)

| Variable | Value |
|---|---|
| `base_url` | `http://optic-app.test/` |
| `admin_email` | `test@test.com` |
| `admin_password` | `test1234` |
| `admin_2fa_code` | `000000` |
| `subscriber_phone` | `501112233` (Noor Vision owner) |
| `subscriber_password` | `password` |
| `subscriber_slug` | `noor-vision` |
| `subscriber_otp_code` | `000000` |
| `plan_id` | `2` (Professional after `PlanSeeder`) |
| `city_id` | `1` (Riyadh after `CitySeeder`) |
| `area_id` | `1` (first Riyadh area after `CitySeeder`) |
| `subscriber_id` | `1` (first demo shop after `DemoSubscriberSeeder`) |

Final URL shape: `{{base_url}}{{api_prefix}}/...` → `http://optic-app.test/api/v1/...`

## Finished folders

```text
Admin
├── Authentication
├── Dashboard
├── Subscribers (+ export / plan / impersonate / owner-reset / credits / usage / audit-logs)
├── Locations
├── Plans
├── Billing
├── Settings
├── Support
├── Health
└── Platform Team

Subscriber
├── Authentication / Signup / Dashboard
├── Customers / Branches / Brands / Labs / Insurers
├── Products / Product Import / Inventory / Suppliers / Stock Receipts / Transfers
├── POS / Team / Roles / Settings / Billing / Categories / Reports
└── Staff Schedules

Orders / Appointments / Prescriptions (+ print) / Invoices (+ print / debit)
```

## Seed before testing

```bash
php artisan migrate --seed
```
