# PROJECT_STRUCTURE.md
# Laravel SaaS API – Project Architecture & Development Guidelines

## 1. Project Overview

This project is a SaaS platform built with Laravel.

The backend must be API-based. All business operations must be exposed through RESTful APIs.

The system contains two completely separate administrative areas:

1. **Main Admin (Platform Admin):**
   Responsible for managing the entire platform, subscribers, subscription plans, payments, platform settings, and system-wide operations.

2. **Subscriber Admin:**
   Each subscriber has their own account and dashboard to manage their profile, users, permissions, and business operations.

### Important Architecture Decisions

- Use ONE database for the entire application.
- Do NOT implement Multi-Tenancy.
- Do NOT use the terms Tenant or Tenancy in the codebase.
- Separate Main Admin and Subscriber functionality at the code, API, authentication, and authorization levels.
- Use `subscriber_id` to associate records with their subscriber when required.
- Subscriber data must never be accessible by another subscriber without explicit authorization.
- The backend must provide APIs only.
- HTML files are design references for the frontend interfaces.

---

## 2. Technology Stack

Use the versions already installed in the project.

Expected stack:

- Laravel
- PHP
- MySQL
- RESTful API
- Laravel Sanctum or the existing authentication package
- Laravel Queue for background tasks
- Laravel Events and Listeners when needed
- Laravel Notifications
- Laravel API Resources
- HTML, CSS, and JavaScript for design references

Do not upgrade packages or change framework versions without an explicit requirement.

---

## 3. Project Directory Structure

Follow this architecture:

```text
app/
├── Actions/
│   ├── Admin/
│   ├── Subscriber/
│   └── Shared/
│
├── Enums/
│   ├── Admin/
│   ├── Subscriber/
│   └── Shared/
│
├── Events/
├── Exceptions/
│
├── Http/
│   ├── Controllers/
│   │   └── Api/
│   │       └── V1/
│   │           ├── Admin/
│   │           │   ├── Auth/
│   │           │   ├── Dashboard/
│   │           │   ├── Subscribers/
│   │           │   ├── Plans/
│   │           │   ├── Subscriptions/
│   │           │   ├── Payments/
│   │           │   └── Settings/
│   │           │
│   │           └── Subscriber/
│   │               ├── Auth/
│   │               ├── Dashboard/
│   │               ├── Profile/
│   │               ├── Users/
│   │               ├── Roles/
│   │               └── Modules/
│   │
│   ├── Requests/
│   │   └── Api/
│   │       └── V1/
│   │           ├── Admin/
│   │           └── Subscriber/
│   │
│   ├── Resources/
│   │   └── Api/
│   │       └── V1/
│   │           ├── Admin/
│   │           └── Subscriber/
│   │
│   └── Middleware/
│       ├── EnsureAdmin.php
│       ├── EnsureSubscriber.php
│       └── EnsureSubscriberIsActive.php
│
├── Jobs/
├── Listeners/
├── Mail/
│
├── Models/
│   ├── Admin/
│   ├── Subscriber/
│   └── Shared/
│
├── Notifications/
│
├── Policies/
│   ├── Admin/
│   ├── Subscriber/
│   └── Shared/
│
├── Services/
│   ├── Admin/
│   ├── Subscriber/
│   └── Shared/
│
└── Support/
    ├── Api/
    ├── Helpers/
    └── Utilities/

database/
├── factories/
├── migrations/
└── seeders/
    ├── Admin/
    ├── Subscriber/
    └── Shared/

routes/
├── api.php
└── api/
    └── v1/
        ├── admin.php
        └── subscriber.php

resources/
└── design/
    ├── admin/
    │   ├── index.html
    │   ├── pages/
    │   └── assets/
    │       ├── css/
    │       ├── js/
    │       ├── images/
    │       └── fonts/
    │
    └── subscriber/
        ├── index.html
        ├── pages/
        └── assets/
            ├── css/
            ├── js/
            ├── images/
            └── fonts/

tests/
├── Feature/
│   └── Api/
│       └── V1/
│           ├── Admin/
│           ├── Subscriber/
│           └── Shared/
│
└── Unit/
    ├── Actions/
    └── Services/
```

Create directories only when they are needed. Do not create empty directories unnecessarily.

---

## 4. Code Responsibilities

### Controllers

Controllers must be lightweight.

Their responsibilities:

- Receive HTTP requests.
- Call the appropriate Form Request.
- Call the required Service or Action.
- Return API Resources or standardized JSON responses.

Controllers must NOT contain:

- Complex business logic.
- Large database queries.
- Multiple business operations.
- Repeated validation logic.

### Form Requests

All request validation must be handled through Laravel Form Requests.

Responsibilities:

- Validate incoming data.
- Validate required fields.
- Validate data types and formats.
- Handle request authorization when appropriate.

Always use:

```php
$request->validated();
```

Never pass all request data directly into business operations.

### Services

Services contain the application's business logic.

Rules:

- Keep services independent from HTTP requests and responses.
- Use dependency injection.
- Keep each service focused on a specific business domain.
- Use database transactions for operations involving multiple related database changes.
- Extract reusable business logic instead of duplicating it.

Example:

```text
Services/
├── Admin/
│   ├── SubscriberService.php
│   ├── SubscriptionService.php
│   └── PlanService.php
│
├── Subscriber/
│   ├── ProfileService.php
│   └── UserService.php
│
└── Shared/
    ├── NotificationService.php
    └── FileService.php
```

### Actions

Use Actions for individual business operations when separating them from a large Service improves clarity.

Example:

```text
Actions/
├── Admin/
│   ├── CreateSubscriberAction.php
│   └── ActivateSubscriptionAction.php
│
└── Subscriber/
    ├── CreateUserAction.php
    └── UpdateProfileAction.php
```

Do not introduce unnecessary abstractions.

### Models

Models represent database entities and relationships.

Rules:

- Define relationships clearly.
- Use appropriate casts.
- Use enums for fixed statuses.
- Protect sensitive fields from mass assignment.
- Keep complex business workflows out of Models.
- Use query scopes when they improve readability and reuse.

### API Resources

All API output should be formatted through API Resources when appropriate.

Do not expose internal database fields unnecessarily.

---

## 5. Admin and Subscriber Separation

This is a mandatory architectural rule.

### Main Admin

Main Admin is responsible for managing the entire platform.

Its API routes must start with:

```text
/api/v1/admin/
```

Its code must be located in:

```text
Controllers/Api/V1/Admin/
Requests/Api/V1/Admin/
Resources/Api/V1/Admin/
Services/Admin/
Actions/Admin/
```

Main Admin capabilities may include:

- Admin authentication.
- Dashboard statistics.
- Subscriber management.
- Subscriber activation and suspension.
- Subscription plans.
- Subscription management.
- Payments and invoices.
- Platform settings.
- Global reports.
- System monitoring.

### Subscriber

Subscriber APIs must start with:

```text
/api/v1/subscriber/
```

Its code must be located in:

```text
Controllers/Api/V1/Subscriber/
Requests/Api/V1/Subscriber/
Resources/Api/V1/Subscriber/
Services/Subscriber/
Actions/Subscriber/
```

Subscriber capabilities may include:

- Subscriber authentication.
- Dashboard.
- Profile management.
- User management.
- Roles and permissions.
- Business modules.
- Reports.
- Subscription information.

Never mix Admin and Subscriber Controllers or Services.

---

## 6. Authentication and Authorization

Admin and Subscriber authentication must be separated.

Before implementing authentication:

1. Inspect the existing authentication setup.
2. Identify the existing user models.
3. Identify installed authentication packages.
4. Choose the appropriate guards and providers.
5. Document the final authentication configuration.

Rules:

- Admin tokens must not authenticate Subscriber endpoints.
- Subscriber tokens must not authenticate Admin endpoints.
- Never trust a role or subscriber ID supplied by the client.
- Use Middleware for authentication and access restrictions.
- Use Policies for resource-level authorization.
- Apply rate limiting to authentication endpoints.
- Never store plain-text passwords, OTP codes, or tokens.

If using Laravel Sanctum, configure the authentication flow carefully for both user types.

Do not create duplicate authentication systems if the project already has a working implementation.

---

## 7. Subscriber Data Isolation

The project uses one database.

There is NO Tenant architecture.

However, subscriber-owned records must be isolated.

Rules:

1. Use `subscriber_id` for records that belong to a subscriber.
2. Determine the authenticated subscriber from the server-side authentication context.
3. Never trust `subscriber_id` received from request parameters as proof of ownership.
4. Automatically associate new subscriber-owned records with the authenticated subscriber.
5. Restrict queries to the authenticated subscriber when accessing private records.
6. Verify record ownership before updating or deleting records.
7. Protect file downloads and exports using the same ownership checks.
8. Apply the same isolation rules inside queued Jobs and Notifications.

Example:

```php
$subscriber = $request->user();

$records = Example::query()
    ->where('subscriber_id', $subscriber->subscriber_id)
    ->latest()
    ->paginate();
```

Adjust the relationship according to the actual models in the project.

A subscriber must never access another subscriber's records by changing an ID in the URL or request body.

---

## 8. API Routing

The main `routes/api.php` file should load versioned route files.

Example:

```php
<?php

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    require __DIR__.'/api/v1/admin.php';
    require __DIR__.'/api/v1/subscriber.php';
});
```

Example Admin routes:

```php
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('api.admin.')
    ->group(function () {

        // Admin authentication routes.

        Route::middleware([
            // Approved admin authentication middleware.
        ])->group(function () {

            // Protected Admin API routes.

        });

    });
```

Example Subscriber routes:

```php
use Illuminate\Support\Facades\Route;

Route::prefix('subscriber')
    ->name('api.subscriber.')
    ->group(function () {

        // Subscriber authentication routes.

        Route::middleware([
            // Approved subscriber authentication middleware.
        ])->group(function () {

            // Protected Subscriber API routes.

        });

    });
```

Rules:

- Use API versioning.
- Use RESTful conventions.
- Keep route files organized by application area.
- Never put business logic inside route definitions.
- Protect every private endpoint with authentication and authorization.
- Use consistent route naming.

---

## 9. API Response Standards

Use a consistent JSON response format.

Success example:

```json
{
    "message": "Operation completed successfully.",
    "data": {},
    "meta": {}
}
```

Validation error example:

```json
{
    "message": "The given data was invalid.",
    "errors": {
        "name": [
            "The name field is required."
        ]
    }
}
```

Rules:

- Use appropriate HTTP status codes.
- Use API Resources for output formatting.
- Keep error responses consistent.
- Never expose stack traces in production.
- Support pagination for large datasets.
- Keep filtering and sorting consistent across endpoints.

Do not introduce a new response format for individual endpoints without a clear reason.

---

## 10. Database Guidelines

- Use Laravel migrations for every database structure change.
- Never modify migrations that have already been applied in shared environments.
- Create new migrations for subsequent changes.
- Use foreign keys where appropriate.
- Add indexes for frequently queried columns.
- Add indexes on `subscriber_id` for subscriber-owned data.
- Use transactions for critical multi-step database operations.
- Use database constraints to protect data integrity.
- Use Factories and Seeders for testing.
- Avoid unnecessary database queries and N+1 problems.

All application modules share the same database.

There is no separate database for each subscriber.

---

## 11. Enums and Statuses

Use PHP Enums for fixed values such as:

- SubscriberStatus.
- SubscriptionStatus.
- PaymentStatus.
- InvoiceStatus.
- UserStatus.

Do not scatter hardcoded status strings throughout the application.

Keep enums organized under:

```text
app/Enums/
├── Admin/
├── Subscriber/
└── Shared/
```

---

## 12. HTML Design References

HTML designs must be stored inside:

```text
resources/design/
```

Two independent design areas are required.

### Main Admin Design

```text
resources/design/admin/
```

Contains:

- Main Admin dashboard.
- Subscriber management pages.
- Plans and subscriptions pages.
- Payments and invoices pages.
- Platform settings pages.
- Admin assets.

### Subscriber Dashboard Design

```text
resources/design/subscriber/
```

Contains:

- Subscriber dashboard.
- Profile pages.
- User management.
- Roles and permissions.
- Business module pages.
- Subscriber assets.

Rules:

- Keep Admin and Subscriber designs separate.
- Use reusable CSS and JavaScript where appropriate.
- Keep HTML files organized by page.
- Do not mix HTML templates with API Controllers.
- HTML files are design references, not the source of business logic.
- Do not connect HTML directly to the database.
- Any future frontend implementation must consume the API.

---

## 13. Security Guidelines

Security is mandatory.

- Use HTTPS in production.
- Keep secrets in environment variables.
- Never commit `.env`.
- Hash passwords using Laravel's supported hashing mechanisms.
- Apply authentication and authorization to protected routes.
- Prevent mass assignment of sensitive fields.
- Validate file uploads.
- Verify ownership before returning private files.
- Protect subscriber data from cross-account access.
- Apply rate limiting to sensitive endpoints.
- Never log passwords, OTP codes, access tokens, or sensitive personal information.
- Set `APP_DEBUG=false` in production.

---

## 14. Events, Jobs and Notifications

Use Laravel Jobs for long-running or asynchronous tasks.

Examples:

- Sending emails.
- Generating reports.
- Processing exports.
- Sending notifications.
- Processing uploaded files.

Use Events and Listeners when an operation should trigger separate side effects.

Rules:

- Do not put long-running operations inside HTTP Controllers.
- Handle job failures and retries appropriately.
- Preserve the correct subscriber context inside queued operations.
- Never allow jobs to mix records belonging to different subscribers.

---

## 15. Testing Guidelines

Every important feature must have automated tests.

### Admin Tests

- Admin authentication.
- Admin authorization.
- Subscriber management.
- Plans and subscriptions.
- Platform-level permissions.

### Subscriber Tests

- Subscriber authentication.
- Subscriber authorization.
- Profile management.
- User permissions.
- Record ownership.
- Preventing access to another subscriber's data.

### Shared Tests

- Validation.
- API response structure.
- Database transactions.
- Queue jobs.
- Notifications.
- File ownership and access.

Use Feature Tests for API behavior and Unit Tests for isolated business logic.

---

## 16. Cursor Development Rules

Cursor MUST follow these rules before implementing any task.

### Before starting a task

1. Read this file.
2. Inspect the existing project structure.
3. Inspect relevant Models, Migrations, Routes, Controllers, Services, and Requests.
4. Understand the current implementation before making changes.
5. Classify the task as one of:
   - ADMIN
   - SUBSCRIBER
   - SHARED
6. Identify the files that need to be created or modified.
7. For large or architectural tasks, provide an implementation plan before coding.

### During implementation

1. Follow the established directory structure.
2. Keep Controllers lightweight.
3. Use Form Requests for validation.
4. Use Services for business logic.
5. Use Actions for isolated operations when appropriate.
6. Use API Resources for response formatting.
7. Apply authorization and subscriber data isolation.
8. Reuse existing code where possible.
9. Avoid unnecessary dependencies.
10. Do not refactor unrelated modules.
11. Do not duplicate existing functionality.
12. Do not introduce Tenant or Multi-Tenancy concepts.

### After implementation

1. Review all changed files.
2. Run relevant tests.
3. Check routes and middleware.
4. Check database migrations.
5. Verify Admin and Subscriber separation.
6. Verify subscriber data isolation.
7. Report completed changes.
8. Report tests executed and any failures.
9. Mention any architectural decisions that require approval.

---

## 17. Definition of Done

A task is complete only when:

- It follows the project architecture.
- It is implemented in the correct application area.
- Validation is implemented.
- Authorization is implemented.
- Subscriber data isolation is respected where applicable.
- API responses follow the project standards.
- Database changes are implemented using migrations.
- Relevant tests are added or updated.
- No unrelated code has been modified unnecessarily.
- No sensitive information is exposed.
- The implementation has been reviewed and tested.

---

## 18. Important Rules

These rules override individual implementation preferences:

1. One database for the entire platform.
2. No Tenant or Multi-Tenancy architecture.
3. Complete separation between Main Admin and Subscriber modules.
4. Backend functionality must be exposed through APIs.
5. HTML design references must remain under `resources/design`.
6. Business logic belongs in Services or Actions, not Controllers.
7. Validation belongs in Form Requests.
8. API output belongs in Resources.
9. Subscriber-owned data must be protected using `subscriber_id` and authorization.
10. Always inspect existing code before implementing changes.

**This document is the main architectural reference for all future development tasks.**

## 19. HTML Design Analysis & API-First Development

### Design Directory

The project contains a `designe/` directory in the Laravel project root.

This directory contains the HTML frontend designs for the application.

Expected structure:

```text
designe/
├── admin/
│   ├── admin-panel-1/
│   └── admin-panel-2/
│
└── subscriber/
```

Important:
- The actual folder names may differ.
- Always inspect the real directory structure.
- Do not rename, move, or delete existing design files.
- Do not assume that the folders contain only HTML files. Inspect CSS, JavaScript, images, fonts, and other assets too.

### HTML Design Analysis

Before implementing any API module, inspect ALL HTML pages inside the relevant design folders.

Cursor must:

1. Recursively scan the complete `designe/` directory.
2. Identify every HTML page.
3. Understand the purpose of each page.
4. Identify forms, inputs, buttons, tables, filters, search fields, dropdowns, modals, and actions.
5. Identify the data displayed on each page.
6. Identify relationships between pages.
7. Identify user interactions and expected workflows.
8. Identify which pages belong to Main Admin and which belong to Subscriber.
9. Inspect JavaScript files to understand existing interactions.
10. Inspect navigation links to identify the application modules and page relationships.

Do not implement APIs based on page names alone. Inspect the actual HTML structure and functionality.

### Mandatory API-First Architecture

**THE ENTIRE PROJECT MUST BE API-ONLY.**

This is a strict and non-negotiable requirement.

The Laravel application is a Backend API only.

All frontend pages are external HTML designs that consume Laravel APIs.

Cursor MUST NOT:

- Create Laravel Blade pages.
- Create Blade layouts or templates.
- Return HTML from Controllers.
- Use `view()` for frontend pages.
- Implement frontend pages using Laravel routes.
- Put frontend business logic inside Laravel Controllers.
- Connect HTML pages directly to the database.
- Mix frontend presentation code with backend API logic.

Cursor MUST:

- Implement all backend functionality through RESTful APIs.
- Use API Controllers exclusively.
- Use Form Requests for validation.
- Use Services and Actions for business logic.
- Use API Resources for JSON responses.
- Use proper authentication and authorization.
- Provide API endpoints for every required frontend operation.
- Keep Main Admin APIs separate from Subscriber APIs.
- Preserve subscriber data isolation using `subscriber_id`.

### Design-to-API Mapping

For every HTML page, identify the backend requirements.

Create a documentation file:

```text
docs/
└── API_DESIGN_MAPPING.md
```

For every page, document:

- Page name.
- Design file path.
- Application area: ADMIN or SUBSCRIBER.
- Page purpose.
- Data displayed.
- Required API endpoints.
- HTTP methods.
- Request parameters.
- Expected response fields.
- Validation rules.
- Authentication requirements.
- Authorization requirements.
- Database entities and relationships involved.
- Actions triggered by buttons and forms.

Example:

| HTML Page | Operation | Method | API Endpoint |
|---|---|---|---|
| subscribers.html | List subscribers | GET | /api/v1/admin/subscribers |
| subscribers.html | Create subscriber | POST | /api/v1/admin/subscribers |
| subscribers.html | Update subscriber | PUT | /api/v1/admin/subscribers/{id} |
| subscribers.html | Delete subscriber | DELETE | /api/v1/admin/subscribers/{id} |
| dashboard.html | Dashboard statistics | GET | /api/v1/admin/dashboard |

These endpoints are examples. Determine the actual endpoints from the HTML designs and existing business requirements.

### Implementation Workflow

Follow this sequence:

**Phase 1: Design Discovery**
- Scan all HTML folders.
- Identify every page.
- Understand page functionality.
- Build a complete page inventory.

**Phase 2: Business Analysis**
- Group pages into modules.
- Identify common entities.
- Identify database requirements.
- Identify relationships and workflows.
- Identify permissions.

**Phase 3: API Planning**
- Map every page to required API endpoints.
- Define request and response structures.
- Define validation rules.
- Define authentication and authorization.

**Phase 4: Backend Implementation**
- Create or update migrations.
- Create Models and relationships.
- Create Enums when necessary.
- Create Form Requests.
- Create Services and Actions.
- Create API Controllers.
- Create API Resources.
- Register API routes.
- Add tests.

**Phase 5: API Verification**
- Verify every endpoint.
- Verify request validation.
- Verify response structures.
- Verify authorization.
- Verify subscriber data isolation.
- Verify that every required HTML page has the backend APIs it needs.

### Important Implementation Rule

Do not start implementing all APIs immediately after scanning the designs.

First create the complete design inventory and API mapping document.

Review the analysis, identify missing requirements, and then implement the backend module by module.

The goal is to build a complete API backend that supports all pages and interactions found in the HTML designs.

**Remember: HTML is the frontend design reference. Laravel is strictly the API backend.**


## 20. Mandatory Postman Documentation

Postman documentation is mandatory for every API implementation.

Every time a new API endpoint is created, modified, or deleted, the corresponding Postman Collection MUST be updated.

### Postman Directory

Store all Postman files inside:

```text
postman/
├── collections/
│   └── project-api-v1.postman_collection.json
├── environments/
│   ├── local.postman_environment.json
│   └── production.postman_environment.json
└── README.md
```

### Mandatory Rules

1. Every new API endpoint MUST have a corresponding Postman request.
2. Every modified API endpoint MUST have its Postman request updated.
3. Every deleted API endpoint MUST be removed from the Collection.
4. Group requests according to application areas:
   - Admin
   - Subscriber
   - Shared
5. Group requests by module.
6. Document the HTTP method and endpoint URL.
7. Include required headers.
8. Include authentication requirements.
9. Include query parameters and path variables.
10. Include request body examples.
11. Document expected success responses.
12. Document common error responses.
13. Include validation examples when appropriate.

### Authentication

Use Postman variables for:

- `base_url`
- `admin_token`
- `subscriber_token`

Never save real production tokens, passwords, API secrets, or sensitive credentials inside exported Postman files.

Use the appropriate authentication token for each application area.

### Collection Organization

Example:

```text
Project API
│
├── Admin
│   ├── Authentication
│   ├── Dashboard
│   ├── Subscribers
│   ├── Plans
│   ├── Subscriptions
│   └── Payments
│
├── Subscriber
│   ├── Authentication
│   ├── Dashboard
│   ├── Profile
│   ├── Users
│   └── Modules
│
└── Shared
    ├── Notifications
    └── Common Resources
```

### Postman Synchronization

After implementing or modifying APIs:

1. Update the Postman Collection.
2. Verify the request URL and HTTP method.
3. Verify authentication configuration.
4. Verify request headers and body.
5. Verify success and error response examples.
6. Verify that the request matches the actual implemented API.
7. Keep the exported JSON Collection valid and importable into Postman.

### Definition of Done

An API task is NOT considered complete until:

- The API implementation is complete.
- Validation and authorization are implemented.
- Relevant tests are added or updated.
- The Postman Collection is updated.
- The Postman request matches the actual endpoint.
- The Collection JSON is valid and importable.

**IMPORTANT: Never finish an API task without updating the Postman Collection.**
## 21. Mandatory Database Seeders

Database seeders are mandatory for all required initial, default, and reference data.

### General Rules

1. Every database table that requires predefined, default, or reference data must have an appropriate Seeder.
2. Create seeders for all essential system data, including:
   - Admin users and default admin accounts.
   - Roles and permissions.
   - System settings and configurations.
   - Countries, cities, currencies, and other lookup data when required.
   - Statuses and predefined types.
   - Subscription plans and packages.
   - Default categories and other required reference data.
   - Any other data required for the system to operate correctly.
3. Do not create unnecessary seeders for transactional tables that should only contain real user-generated data, such as orders, payments, and bookings.
4. Every new module must include its required seeders.
5. Seeders must follow the project's folder structure and naming conventions.
6. Use Factories when generating realistic test or development data.
7. Keep production default data separate from demo and testing data.

### Idempotency and Data Safety

- Seeders must be safe to run multiple times.
- Use `updateOrCreate`, `firstOrCreate`, or another appropriate approach to prevent duplicate records.
- Never delete existing production data just to insert default data.
- Never overwrite user-modified data unless explicitly required.
- Do not hardcode sensitive credentials or passwords in seeders.
- Use environment variables or secure configuration for initial admin credentials when needed.

### DatabaseSeeder

The main `DatabaseSeeder.php` must call all required seeders in the correct dependency order.

Example:

```php
public function run(): void
{
    $this->call([
        RolesAndPermissionsSeeder::class,
        SystemSettingsSeeder::class,
        ReferenceDataSeeder::class,
        SubscriptionPlansSeeder::class,
        AdminUserSeeder::class,
    ]);
}
```

Adjust the order according to actual foreign-key dependencies.

### Required Deliverables

For every new or modified database module:

- Create or update its required Seeder.
- Register the Seeder in `DatabaseSeeder.php` when appropriate.
- Ensure foreign-key dependencies are respected.
- Test that the Seeder runs successfully.
- Verify that running it multiple times does not create duplicates.
- Document how to execute it.

### Completion Criteria

A database-related task is not complete until all required default and reference data can be populated through Laravel seeders.

The project must support:

```bash
php artisan db:seed
```

And, where appropriate:

```bash
php artisan migrate:fresh --seed
```

**Important:** Never run destructive migration or seeding commands against production without explicit authorization.
