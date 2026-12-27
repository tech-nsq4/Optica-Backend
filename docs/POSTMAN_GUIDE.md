# OpticFlow Postman Guide

**Collection path:** `postman/collections/project-api-v1.postman_collection.json`  
**Architecture rule:** `PROJECT_STRUCTURE.md` §20  
**API map:** `docs/API_DESIGN_MAPPING.md`

Postman documentation is **mandatory**. An API task is incomplete until the Collection is updated and verified.

---

## 1. Files

```text
postman/
├── collections/
│   └── project-api-v1.postman_collection.json
├── environments/
│   ├── local.postman_environment.json
│   └── production.postman_environment.json
└── README.md
```

| File | Purpose |
|---|---|
| Collection | All Admin / Subscriber / Shared requests |
| Local environment | Local `base_url` + empty token placeholders |
| Production environment | Production host placeholder only; empty secrets |
| README | Short import instructions |

---

## 2. Variables

| Variable | Scope | Usage |
|---|---|---|
| `base_url` | environment | API host, e.g. `http://optic-app.test/` |
| `admin_token` | environment (secret) | Bearer token for `/api/v1/admin/*` |
| `api_prefix` | collection | `api/v1` (no leading slash when `base_url` ends with `/`) |
| `admin_email` | environment | Local seeder login (`AdminSeeder` / `.env`) |
| `admin_password` | environment (secret) | Local seeder password |
| `plan_id` | environment | Seeded Professional plan id (usually `2`) |
| `subscriber_id` | environment | Seeded demo subscriber id |
| `subscriber_token` | environment (secret) | Bearer token for `/api/v1/subscriber/*` |
| `subscriber_phone` | environment | Demo owner phone (`0501112233`) |
| `subscriber_password` | environment (secret) | Demo owner password (`password`) |
| `subscriber_slug` | environment | Demo shop slug (`noor-vision`) |
| `subscriber_otp_code` | environment | Local fixed OTP (`000000`) |

**Never commit:**

- Production passwords or tokens
- OTP codes
- Payment/SMS/ZATCA provider secrets

Local seeder credentials (`test@test.com` / `test1234`) may live only in `postman/environments/local.postman_environment.json`. Keep production environment values empty.

---

## 3. Collection organization (implemented only)

Empty/unfinished folders are **not** kept in the Collection. Add a module folder only when its endpoints exist.

```text
OpticFlow API v1
├── Admin
│   ├── Authentication   (Login, Me, Logout)
│   ├── Dashboard
│   ├── Subscribers
│   ├── Plans
│   └── Billing          (summary, invoices, failed payments, coupons)
└── Subscriber
    ├── Authentication   (Login, Me, Logout, Password OTP/Verify/Reset)
    ├── Signup           (Account, Verify OTP, Organization, First Branch, Slug Available)
    ├── Dashboard        (Show, Sales Series, Notify Ready Order)
    ├── Branches         (List, Create, Show, Update)
    ├── Brands           (List)
    ├── Categories       (List, Create, Show, Update, Delete)
    ├── Products         (Create, Show, Update)
    └── Inventory        (List)
```

Local environment (`postman/environments/local.postman_environment.json`):

| Variable | Local seeder value |
|---|---|
| `base_url` | `http://optic-app.test/` |
| `admin_email` | `test@test.com` |
| `admin_password` | `test1234` |
| `plan_id` | `2` (Professional) |
| `subscriber_id` | `1` |

Collection `api_prefix` = `api/v1` (no leading slash) so URLs resolve to `http://optic-app.test/api/v1/...`.

Folder auth:

- Admin folder → Bearer `{{admin_token}}`
- Login request → no auth

---

## 4. Required fields for every request

When an endpoint is implemented, its Postman request must include:

1. Correct HTTP method
2. URL using `{{base_url}}{{api_prefix}}/...`
3. Path variables (e.g. `:id`)
4. Query parameters used by the API
5. Headers (`Accept: application/json`, `Content-Type: application/json` when needed)
6. Auth mode appropriate to the endpoint
7. Example JSON request body (no real secrets)
8. Example success response (`message`, `data`, `meta`)
9. Common error examples (`401`, `403`, `422`, `404` as relevant)
10. Short description linking to module purpose

---

## 5. Import steps

1. Open Postman.
2. Import `postman/collections/project-api-v1.postman_collection.json`.
3. Import `postman/environments/local.postman_environment.json`.
4. Select environment **OpticFlow Local**.
5. After auth APIs exist, run login requests and store returned tokens into `admin_token` / `subscriber_token`.

---

## 6. Sync workflow (every API task)

1. Implement/change/delete the Laravel endpoint.
2. Create/update/remove the matching Postman request in the correct module folder.
3. Align method, URL, headers, body, and examples with the real API.
4. Validate JSON:

```bash
php -r "json_decode(file_get_contents('postman/collections/project-api-v1.postman_collection.json')); echo json_last_error() === JSON_ERROR_NONE ? 'VALID' : json_last_error_msg();"
```

5. Confirm the file remains Postman-importable.
6. Report in the task summary:
   - APIs created or modified
   - Postman requests created or updated
   - Collection file path
   - Tests executed and results

---

## 7. Current status

| Item | Status |
|---|---|
| Collection scaffold | Created |
| Module folders | Created (Admin 9, Subscriber 17, Shared 2) |
| Admin Authentication requests | **Implemented** (Login email+password, Me, Logout) |
| Admin Dashboard requests | **Implemented** (Get Dashboard) |
| Other endpoint requests | Pending module implementation |
| JSON validity | Valid (Collection v2.1 schema) |

---

## 8. Implemented Admin Authentication

| Request | Method | Endpoint |
|---|---|---|
| Login | POST | `/api/v1/admin/auth/login` |
| Me | GET | `/api/v1/admin/auth/me` |
| Logout | POST | `/api/v1/admin/auth/logout` |

Login body:

```json
{
  "email": "{{admin_email}}",
  "password": "{{admin_password}}"
}
```

Local seeded credentials (OpticFlow Local environment):

- `admin_email` = `test@test.com`
- `admin_password` = `test1234`

Flow:

1. Run **Login** with `{{admin_email}}` and `{{admin_password}}`.
2. Successful login stores `{{admin_token}}` via the request test script.
3. Use **Me** / **Logout** with Bearer `{{admin_token}}`.
4. Call **Admin → Dashboard → Get Dashboard** with the same token.

Dashboard endpoint:

| Request | Method | Endpoint |
|---|---|---|
| Get Dashboard | GET | `/api/v1/admin/dashboard` |

---

## 9. Maintenance rules

- Remove obsolete requests when endpoints are deleted.
- Do not leave stale URLs or bodies that disagree with Laravel routes.
- Prefer one request per endpoint operation.
- Keep Admin and Subscriber completely separated in folders and tokens.
- Update this guide if Collection structure or variables change.
