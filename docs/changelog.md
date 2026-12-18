\
# Changelog

## Overview

This changelog documents the features developed for the Smart Billing package, providing context and details for each release. The package was created to streamline and automate billing processes for modern SaaS and subscription-based applications, focusing on flexibility, extensibility, and developer experience.

---

## [1.0.0] – 2026-04-06

### Added – Initial Release

- Project initiation
- Billing configuration files
- Core billing service
- Payment driver implementation
- Billing Manager for handling multiple drivers
- Payment Service (orchestrates payments, creates transactions, invokes drivers)
- SubscriptionService for managing plan subscriptions
- DunningService for handling failed payment retries
- Events for the billing package
- Subscription events
- Billing Facade & `Billable` trait for the User model
- Database migrations for all billing tables
- Routes, Controllers & Middleware

### Changed

- SubscriptionService modified and improved
- `README.md` refactored

---

[1.0.0]: https://github.com/SmartGuyCodes/smart-billing/commits/main/

#### Context

The Smart Billing package was developed to address the need for a robust, developer-friendly billing solution that integrates seamlessly with modern web applications. The focus was on providing a comprehensive set of features out-of-the-box, while allowing for customization to fit unique business requirements. The package is designed to be framework-agnostic, with adapters for popular PHP frameworks and clear documentation for integration.

---

## [Unreleased]

### Added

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
- Known Limitations now lists that refunds don't work (the reversal certificate isn't shipped) and that Safaricom rejects C2B URLs containing `mpesa`.
- `.gitattributes`: tests, `phpunit.xml`, `AGENTS.md`, `CLAUDE.md` and `CONTRIBUTING.md` are left out of the Composer download.

### Fixed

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

### Changed

- The README is a short overview with a quickstart; the detail lives in `docs/`.
- `composer.lock` is no longer committed (apps that install the package ignore it).
- A plan's trial is now the subscription's first period (`current_period_end` is the trial end), so the first charge falls on the day the trial ends.
- `docs/configuration.md`: the example `BILLING_DASHBOARD_MIDDLEWARE` now keeps `billing.admin` (the old example let any signed-in user into the admin UI), `MPESA_TYPE` takes `paybill` or `till`, and the PayPal and Flutterwave variable names match the config (`PAYPAL_SECRET`, `FLW_SECRET_HASH`).

### Planned

- Support for additional payment gateways, advanced analytics, and multi-currency billing.

---

*For upgrade instructions and migration guides, refer to the official documentation.*