# Changelog

All notable changes to Smart Billing are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/). Until 1.0, a minor release (0.x) may include breaking changes; they're always listed first, under **Breaking**.

## [Unreleased]

### Added

- `ROADMAP.md`: the plan from 0.1.0 to 1.0, the decisions still open, and ideas for later. `docs/index.md` links to it instead of keeping its own list of future plans.

## [0.1.0] – 2026-12-18

The first tagged release. It covers all development since the project started in April 2026.

### Breaking

Relative to the untagged development code:

- **The M-Pesa webhook URLs moved**, because Safaricom rejects callback URLs that contain "mpesa". Update your `.env` and the URLs registered with Safaricom:

  | Before | Now | Setting |
  |---|---|---|
  | `/api/billing/webhooks/mpesa/callback` | `/api/webhooks/mobile/stk-callback` | `MPESA_CALLBACK_URL` |
  | `/api/billing/webhooks/mpesa/validation` | `/api/webhooks/mobile/c2b/validate` | `MPESA_C2B_VALIDATION_URL` |
  | `/api/billing/webhooks/mpesa/confirmation` | `/api/webhooks/mobile/c2b/confirm` | `MPESA_C2B_CONFIRMATION_URL` |
  | `/api/billing/webhooks/mpesa/timeout` | removed: STK Push reports timeouts through the callback | `MPESA_TIMEOUT_URL` (no longer read) |
  | | `/api/webhooks/mobile/b2c/result` | `MPESA_B2C_RESULT_URL` (new) |
  | | `/api/webhooks/mobile/b2c/timeout` | `MPESA_B2C_TIMEOUT_URL` (new) |

  Route names changed from `billing.webhooks.mpesa.*` to `billing.webhooks.mobile.*`.

### Added

- M-Pesa (Safaricom Daraja) driver: STK Push payments, payment status checks, callbacks, and C2B URL registration.
- Subscriptions with trials, plan changes, cancellation and resuming (`SubscriptionService`).
- Dunning: retries failed renewals on a schedule, then suspends and cancels (`DunningService`).
- Renewal reminders by mail and database notification.
- `Billable` trait for any Eloquent model, and the `Billing` facade.
- A REST API (Laravel Sanctum) and a dark-themed admin UI.
- `billing:install`, `billing:renewals`, `billing:dunning` and `billing:reminders` commands.
- One migration creating the six billing tables, with configurable table names.
- Refunds work: set `MPESA_CERT_PATH` (Safaricom's `.cer`), `MPESA_INITIATOR_NAME`, `MPESA_INITIATOR_PASSWORD` and the two B2C URLs. A refund stays pending until Safaricom's B2C result confirms it, then the transaction becomes `refunded`. The admin transaction page shows the refund's status.
- Admin UI: light theme with a dark/light switch in the top bar. The starting theme comes from `billing.admin.theme` (`BILLING_DASHBOARD_THEME`: `system`, `dark` or `light`; `system` follows the OS) until the admin picks one, which is remembered in the browser (`localStorage` key `billing-admin-theme`).
- The `Billing` facade now provides `initiate`, `handleCallback`, `verify`, `refund`, `subscribe`, `changePlan`, `cancel` and `resume`, which go through the payment and subscription services.
- Plans can be given as a model, an id or a slug to `subscribeTo()`, `subscribedTo()`, `Billing::subscribe()` and `changePlan()` (`BillingPlan::resolve()`).
- `billing.log_level` (`BILLING_LOG_LEVEL`) sets the level of the default `billing` log channel.
- The single-page plan form and the template wizard link to each other.
- A Pest + Testbench test suite.
- Documentation: an HTTP API reference (`docs/api.md`) and a customization guide (`docs/customization.md`).
- Documentation: a Known Limitations page (`docs/known-limitations.md`), and a full settings reference in `docs/configuration.md`.
- A docs coverage test that fails when a route, setting, env variable, event or command is undocumented, or a docs link is broken.
- `composer.json`: `homepage`, `support` links (issues, source, docs), a `suggest` for `laravel/sanctum`, and `composer test`.
- `SECURITY.md`, `CODE_OF_CONDUCT.md`, GitHub issue and pull request templates, and a Going Live with M-Pesa guide (`docs/going-live.md`).
- A GitHub Actions workflow that runs the tests on PHP 8.3 and 8.4 against Laravel 11 and 12, and a tests badge in the README. The dev dependency on Orchestra Testbench now allows `^10.0` (Laravel 12).
- `.gitattributes`: tests, `phpunit.xml`, `AGENTS.md`, `CLAUDE.md` and `CONTRIBUTING.md` are left out of the Composer download.

### Changed

- The README is a short overview with a quickstart; the detail lives in `docs/`.
- `composer.lock` is no longer committed (apps that install the package ignore it).
- A plan's trial is now the subscription's first period (`current_period_end` is the trial end), so the first charge falls on the day the trial ends.
- `docs/configuration.md`: the example `BILLING_DASHBOARD_MIDDLEWARE` now keeps `billing.admin` (the old example let any signed-in user into the admin UI), `MPESA_TYPE` takes `paybill` or `till`, and the PayPal and Flutterwave variable names match the config (`PAYPAL_SECRET`, `FLW_SECRET_HASH`).

### Fixed

- Refunds read the certificate from `MPESA_CERT_PATH` instead of a `certs/` folder the package never shipped, send their result to the new B2C URL instead of the STK callback, use Daraja's `Initiator` field, and are refused for payments that aren't completed, for more than the payment, or while another refund is pending. Missing settings give a clear message instead of an error. A transaction is no longer marked `refunded` before Safaricom confirms it.
- Callbacks are matched to their own transaction only (a failed callback could mark another customer's payment failed) and are processed once: retried callbacks no longer renew a subscription twice, and a late failure can't undo a completed payment.
- Renewals, dunning retries and `charge()` send a phone number to M-Pesa; they used to fail with "Undefined array key".
- Dunning retries run on schedule under Carbon 3, and `last_failed_at` is read as a date.
- Trials turn into paid subscriptions when they end; they were never charged.
- A rejected renewal moves the subscription to `past_due`, so dunning takes over.
- Past-due subscriptions with no payment method are suspended after the last retry, and dunning charges a payment method added after the failure.
- `SubscriptionRenewed` is sent when a renewal payment succeeds.
- `BILLING_REF_PREFIX` now sets the transaction reference prefix (the code read a different variable).
- The admin invoices list no longer crashes on an invoice without a due date.

### Security

- `POST /api/billing/pay` only accepts the user's own invoices and subscriptions, and takes the amount from the invoice total or the plan price instead of the client.
- `POST /api/billing/subscribe` ignores a client-chosen `trial_days`.
- Transaction status and verify are scoped by `billable_type` as well as `billable_id`.
- API payments are always recorded as income, and `driver` must name a driver that is set up.

[Unreleased]: https://github.com/SmartGuyCodes/smart-billing/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/SmartGuyCodes/smart-billing/releases/tag/v0.1.0
