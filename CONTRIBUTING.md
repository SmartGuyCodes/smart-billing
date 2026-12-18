# Contributing to Smart Billing

Thanks for helping improve Smart Billing. This guide covers how to set up the package, run the tests, and get a change merged.

## Reporting a security issue

**Don't open a public issue for a vulnerability.** Smart Billing moves money: report it privately as described in [SECURITY.md](SECURITY.md).

Everyone taking part in the project is expected to follow the [Code of Conduct](CODE_OF_CONDUCT.md).

## Reporting a bug or asking for a feature

Check the [Roadmap](ROADMAP.md) first: your idea may already be planned, and items there are good places to start contributing.


Open an issue with:

- what you did (code, request payload, or command)
- what you expected, and what happened instead (error message, log lines from `storage/logs/billing.log`)
- your PHP, Laravel and package versions, and whether you are on the Daraja sandbox or production

Remove phone numbers, M-Pesa receipts and credentials from anything you paste.

## Setting up

You need **PHP 8.3+** and Composer. No database server, Node or M-Pesa account is needed to run the tests.

```bash
git clone https://github.com/SmartGuyCodes/smart-billing.git
cd smart-billing
composer install
vendor/bin/pest
```

To try your change in a real app, add the package as a Composer `path` repository in a Laravel 11 or 12 app:

```json
"repositories": [{ "type": "path", "url": "../smart-billing" }]
```

```bash
composer require smartguycodes/billing:@dev
php artisan billing:install
```

Use Daraja **sandbox** credentials, and a tunnel such as ngrok so Safaricom can reach your callback URL.

## Project layout

```
src/
├── BillingServiceProvider.php   # config, routes, views, migrations, commands
├── Concerns/Billable.php        # trait for the app's billable models
├── Contracts/PaymentDriver.php  # interface every payment driver implements
├── Drivers/MpesaDriver.php      # Safaricom Daraja: STK Push, status, callbacks, reversal
├── Facades/Billing.php
├── Services/                    # BillingManager, PaymentService, SubscriptionService, DunningService
├── Models/                      # plans, subscriptions, transactions, invoices, payment methods
├── Http/Controllers/            # Admin UI, REST API and webhook handlers
├── Events/                      # one class per event
├── Notifications/               # renewal reminder
├── Console/Commands/            # billing:install, renewals, dunning, reminders
└── Support/                     # PaymentResult, ReferenceGenerator
config/billing.php
database/migrations/             # one migration, six tables
resources/views/admin/           # admin UI (Blade, inline CSS)
routes/api.php, routes/web.php
docs/                            # user documentation, checked by tests/Feature/DocsCoverageTest.php
tests/                           # Pest + Orchestra Testbench
```

Business logic belongs in `src/Services`; controllers validate, delegate and respond.

## Making a change

1. Branch from `main`: `git checkout -b fix/short-description`.
2. Make the change, with a test (see below).
3. Run `vendor/bin/pest` and make sure everything passes. GitHub Actions runs the same suite on PHP 8.3 and 8.4 against Laravel 11 and 12 for every pull request.
4. Update the docs when behaviour changes: `README.md`, the relevant page in `docs/`, and an entry under **Unreleased** in `docs/changelog.md`. `tests/Feature/DocsCoverageTest.php` fails if a new route, config key, env variable, event or command isn't documented, a docs page isn't linked from `docs/index.md`, or a docs link is broken. If you fix something listed in `docs/known-limitations.md`, remove it from that page.
5. Open a pull request against `main` that explains what changed and why, and how you tested it.

Keep pull requests focused: one fix or feature per PR is easier to review.

### Commit messages

Write the subject in the imperative, under about 72 characters (`Fix callback matching for failed payments`), then a blank line and a body that explains *why* when it isn't obvious.

## Tests

The suite uses **Pest** on **Orchestra Testbench** with an in-memory SQLite database.

- `tests/Feature` holds behaviour tests (payments, subscriptions, dunning, the API, the admin pages); `tests/Unit` holds small, isolated ones.
- Build records with the helpers in `tests/Pest.php`: `createUser()`, `withPaymentMethod()`, `createPlan()`, `createSubscription()`, `createTransaction()`, `createInvoice()`, and the STK payloads `stkSuccessCallback()` / `stkFailedCallback()`.
- **Never call Safaricom from a test.** Call `$this->fakeDriver()` to swap in a driver that records each payment it is asked to make (`$driver->payloads`). To test `MpesaDriver`'s parsing, post the STK fixture payloads to the real driver instead.
- Freeze time with `Carbon::setTestNow()` for renewals, trials and dunning intervals, and use `Event::fake()` / `Notification::fake()` for events and reminders.
- A bug fix needs a test that fails without the fix. If you add an admin page, add it to the dataset in `tests/Feature/Admin/AdminPagesTest.php`.
- Never skip or delete a failing test to make the suite pass.

```bash
vendor/bin/pest                          # everything
vendor/bin/pest tests/Feature/Dunning    # one folder
vendor/bin/pest --filter="trial"         # tests whose name matches
```

## Code style

- PSR-12, 4-space indentation, typed properties and return types, constructor property promotion.
- One class per file, with the path matching the namespace (`SmartGuyCodes\Billing\…` under `src/`).
- Read settings with `config('billing.…')`. Only `config/billing.php` may read the environment, so that `config:cache` works.
- Business logic belongs in `src/Services`; controllers validate, delegate and respond.
- Models use `$guarded = []`, so validate request data before `create()` or `update()`.
- Look up table names with `config('billing.tables.*')`, never hardcode them.
- Route names use the `billing.admin.*`, `billing.api.*` and `billing.webhooks.*` prefixes; views are referenced as `billing::admin.<section>.<page>`.
- In the admin views, use the CSS variables and classes from `resources/views/admin/layouts/app.blade.php` (`card`, `btn-*`, `badge-*`) so both the dark and light themes work. Don't hardcode colours.

## Rules for money and security

- Never trust an amount from the client for a plan, subscription or invoice payment: take it from `BillingPlan` or `BillingInvoice`.
- Scope every API query to the signed-in billable on both `billable_id` and `billable_type`; prefer the `Billable` relations, such as `$request->user()->billingTransactions()`.
- Callback handlers must be idempotent: a callback that Safaricom sends twice must not renew a subscription twice.
- Never match a transaction on a value that might be null (`where('gateway_ref', null)` matches every row without one).
- Never commit `.env`, credentials, certificates or tokens, and never put a token in a git remote URL.

## Adding a payment driver

Implement `SmartGuyCodes\Billing\Contracts\PaymentDriver` (`initiate`, `verify`, `handleCallback`, `refund`, `driverName`, `validateConfig`) and register it with `app('billing')->extend('name', …)` or a `create<Name>Driver()` method on `BillingManager`. Return `PaymentResult::pending()` / `success()` / `failed()` rather than throwing on gateway errors, and add tests with recorded gateway payloads.

## License

By contributing, you agree that your contributions are licensed under the [MIT License](LICENSE), the same as the package.
