# AGENTS.md

Guidance for AI coding agents and contributors working on this repository.

## Project overview

`smartguycodes/billing` (Smart Billing) is a **Laravel package**, not an application. It adds M-Pesa billing to Laravel 11/12 SaaS apps in Kenya: STK Push payments, subscriptions, dunning (retrying failed payments), renewal reminders, a REST API and a dark-themed admin UI.

- **Namespace:** `SmartGuyCodes\Billing\` → `src/` (PSR-4)
- **Entry point:** `src/BillingServiceProvider.php`, auto-discovered via `extra.laravel` in `composer.json`. It merges `config/billing.php`, loads routes, views (namespace `billing::`) and migrations, registers the `billing.admin` middleware alias and the `billing:*` commands, and defines the publish tags `billing-config`, `billing-migrations` and `billing-views`.
- **Facade:** `Billing` → `BillingManager` (container key `billing`), which resolves payment drivers.

### Layout

| Path | Purpose |
|---|---|
| `src/Contracts/PaymentDriver.php` | Interface every payment driver implements |
| `src/Drivers/MpesaDriver.php` | Safaricom Daraja: STK Push, payment status check, callbacks, reversal, C2B registration |
| `src/Services/BillingManager.php` | Driver manager (`extend()` to add drivers); Stripe/Flutterwave are placeholders |
| `src/Services/PaymentService.php` | Creates the transaction → calls the driver → handles the callback → marks the invoice paid and renews the subscription |
| `src/Services/SubscriptionService.php` | subscribe / changePlan / cancel / resume |
| `src/Services/DunningService.php` | Retries failed renewals; suspends, then cancels |
| `src/Models/` | `BillingPlan`, `BillingSubscription`, `BillingTransaction`, `BillingInvoice`, `BillingPaymentMethod` (table names come from `config('billing.tables.*')`) |
| `src/Concerns/Billable.php` | Trait for the host app's billable model (relations, `subscribeTo`, `charge`, …) |
| `src/Events/` | One event class per file (payment and subscription lifecycle, dunning) |
| `src/Http/Controllers/Admin` | Admin UI controllers (Blade views under `resources/views/admin`) |
| `src/Http/Controllers/Api` | JSON API + M-Pesa webhook handlers |
| `src/Console/Commands/` | `billing:install`, `billing:renewals`, `billing:dunning`, `billing:reminders` |
| `routes/api.php` | `/api/billing/webhooks/*` (unauthenticated) and `/api/billing/*` (`auth:sanctum`) |
| `routes/web.php` | Admin UI under `config('billing.admin.prefix')` (default `billing-admin`) |
| `database/migrations/` | A single migration that creates all 6 billing tables |
| `docs/` | User-facing documentation |

### Key flows

- **Payment:** `PaymentService::initiate()` saves a `pending` transaction with a `TXN-…` reference, then calls the driver. M-Pesa sends its result to `/api/billing/webhooks/mpesa/callback`. `handleCallback()` finds the transaction by `checkout_request_id` and marks it completed or failed. A completed payment also marks the linked invoice paid and renews the linked subscription.
- **Scheduler (host app):** run `billing:renewals`, `billing:dunning` and `billing:reminders` daily.

### Known state

The package boots and every admin page renders (as of 2026-12-18). Known gaps still open: logic bugs in callback matching, the renewal/dunning payloads (missing `phone`), Carbon 3 `diffInDays` sign handling in dunning, and trial-to-paid conversion. There is no test suite yet. The API requires Laravel Sanctum, which the package does not declare as a dependency. Check `git log` before assuming any of these is still open.

## Build and test commands

```bash
composer install                 # install dependencies (PHP ^8.3)
composer dump-autoload           # after adding, moving or renaming classes
vendor/bin/pest                  # run the test suite (Pest 3 + Orchestra Testbench 9)
vendor/bin/pest --filter=Name    # run a single test or file
find src config routes database -name '*.php' -exec php -l {} \; | grep -v "No syntax"   # syntax check
```

There is no build step and no frontend toolchain: the admin UI uses inline CSS in `resources/views/admin/layouts/app.blade.php`.

To try the package in a real app, add it as a Composer `path` repository in a Laravel 11/12 app, then:

```bash
composer require smartguycodes/billing:@dev
php artisan billing:install      # publishes config + migrations, migrates, optionally seeds plans
```

## Code style guidelines

- **PHP 8.3+**, PSR-12 formatting, 4-space indentation. Put no extra indentation inside `<?php` (some older files have it; fix them when you touch them).
- **One class per file**, with the file path matching the namespace (PSR-4). Never bundle multiple classes in one file.
- Use typed properties, return types and constructor property promotion. Mark nullable parameters explicitly (`?string $x = null`).
- **Read configuration with `config('billing.…')`**, never `getenv()`/`env()` outside `config/billing.php`, so that `config:cache` works. Some existing code still calls `getenv()` (`ReferenceGenerator`, `PaymentResult`); migrate it when you touch it.
- Look up table names via `config('billing.tables.*')` (models override `getTable()`); never hardcode them.
- Models use `$guarded = []`, so **always validate input** before calling `create()`/`update()` with request data.
- Keep business logic in `src/Services`. Controllers should validate, delegate and respond.
- Prefix route names `billing.admin.*`, `billing.api.*` and `billing.webhooks.*`. Reference views as `billing::admin.<section>.<page>`.
- Keep the existing visual conventions: `// ----` section dividers in classes, aligned `=>` in array literals, and the CSS variables and classes from the admin layout (`card`, `detail-row`, `badge-*`, `btn-*`).
- New payment gateways implement `Contracts\PaymentDriver` and are registered via `BillingManager::extend()` or a `create<Name>Driver()` method.
- When behaviour changes, update `README.md`, `docs/` and `docs/changelog.md`.

## Testing instructions

- Tests live in `tests/Unit` and `tests/Feature` (namespace `SmartGuyCodes\Billing\Tests\`). Write them with **Pest** on **Orchestra Testbench**: create a base `TestCase` that extends `Orchestra\Testbench\TestCase` and returns `BillingServiceProvider` from `getPackageProviders()`.
- Use the Testbench `testing` connection (SQLite in memory) and run the package migration. Define a small test `User` model with the `Billable` trait and a `users` table in the test setup.
- **Never call Safaricom from tests.** Fake HTTP: either inject a mocked Guzzle client into `MpesaDriver`, or bind a fake `PaymentDriver` via `app('billing')->extend('fake', …)`. Use fixture payloads for STK callbacks (`Body.stkCallback` with `ResultCode` 0 and non-zero) and C2B confirmations.
- Use `Event::fake()`, `Notification::fake()` and `Carbon::setTestNow()` for events, reminders and date-based logic (renewals, dunning intervals, grace periods).
- Priority coverage: callback → transaction matching, invoice payment and subscription renewal on success, dunning retry/suspend/cancel timing, trial handling, API authorization (users must only see their own transactions and invoices), and an admin smoke test that every admin route returns 200.
- Run `vendor/bin/pest` before every commit. Report failures honestly; never skip or delete a failing test to make the suite pass.

## Security considerations

- **Secrets:** never commit `.env`, M-Pesa credentials, initiator passwords, certificates or API tokens. Never embed tokens in git remote URLs. `.env.example` holds placeholders only.
- **Webhooks** (`/api/billing/webhooks/*`) are public by necessity. Treat every payload as untrusted. Until verification exists (a Safaricom IP allowlist and/or a shared secret; `billing.webhooks.secret` is defined but unused), don't add logic that trusts callback amounts or phone numbers without matching them against a stored transaction. Handlers must be idempotent: repeated callbacks must not renew a subscription twice.
- **Transaction matching:** look transactions up by a non-null identifier only. Never use `where`/`orWhere` on a value that may be null; it turns into `IS NULL` and matches unrelated rows.
- **Authorization:** API queries must be scoped to the authenticated billable on *both* `billable_id` and `billable_type` (prefer the `Billable` relations, e.g. `$request->user()->billingTransactions()`). Admin routes must keep the `billing.admin` middleware; `EnsureBillingAdmin` checks `isBillingAdmin()` or `is_admin`.
- **Money:** amounts are `decimal(12,2)`; M-Pesa takes whole numbers (`ceil`). Never let the client choose the price of a plan purchase or renewal; take it from `BillingPlan`. Validate `amount` server-side.
- **Logging:** the `billing` log channel records webhook payloads, which contain phone numbers. Don't log credentials, access tokens or full request headers, and mask account numbers in UI output where possible (`BillingPaymentMethod::masked_account`).
- **Refunds/reversals** move money. Keep them admin-only, behind CSRF-protected POST routes, and require the M-Pesa certificate from configuration rather than a hardcoded path.
- Escape all output in Blade with `{{ }}`. Use `{!! !!}` only for trusted, package-generated HTML.
