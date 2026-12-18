# Roadmap

This is where Smart Billing is heading, from the current release ([0.1.0](https://github.com/SmartGuyCodes/smart-billing/releases/tag/v0.1.0)) to a stable 1.0.

It's a plan, not a promise. Versions have no dates, and items may move as people use the package and report what matters to them. Each milestone builds on the one before it, so the order matters more than the version numbers.

*Last reviewed: 2026-12-18.*

---

## How this roadmap works

- **It changes with the project.** When an item ships, it moves to the [Changelog](docs/changelog.md) and comes off this page, and off [Known Limitations](docs/known-limitations.md) if it was listed there. Review this page at every release.
- **Some items need a decision first.** They're marked **Decision needed**, with the options. The maintainer decides, ideally after discussion in an issue.
- **You can shape it.** To propose something, or to argue for moving an item up, [open an issue](https://github.com/SmartGuyCodes/smart-billing/issues/new/choose). To work on an item, say so in an issue first, so work isn't duplicated.
- **Breaking changes are allowed until 1.0**, in minor releases (0.x). They're always listed first in the changelog, with upgrade steps.

---

## 0.2.0: Safe to take real money

The aim is that nobody can fake or alter a payment, and that the billing rules are decided rather than accidental.

- **Verify webhooks.** Daraja doesn't sign its callbacks, so verification has two layers:
  - an allowlist of Safaricom's IP addresses as middleware, configurable and easy to turn off in the sandbox
  - an optional secret token in the callback URLs, using the existing `billing.webhooks.secret` setting
- **Check callback amounts.** If a successful callback reports a different amount from the transaction, the transaction isn't completed. It's flagged for an admin and logged instead.
- **Charging at signup.** **Decision needed.** Today the first period (or the trial) is free, and cancelling then resubscribing gives another free period. The options:
  1. charge the first period when the customer subscribes (no trial) or when the trial ends (as now)
  2. keep the free first period, but give each billable only one trial per plan
  3. leave it as it is, and document how apps can charge up front themselves
- **Retry counting on immediate failures.** **Decision needed.** When the gateway rejects a renewal immediately, `billing:renewals` adds to `retry_count`. Dunning can then suspend a subscription one retry earlier than `max_retries` suggests. Either stop counting that first failure, or keep counting it and document that behaviour.
- **Refund events.** Add `RefundCompleted` and `RefundFailed`, so apps can notify customers and keep their accounts in step.

## 0.3.0: Every way customers pay

The aim is that every M-Pesa payment a customer makes ends up on the right account, including payments made without an STK prompt.

- **Credit C2B payments.** Paybill and Till payments are matched by the account number the customer types (`BillRefNumber`) against a reference your app gives out, such as an invoice number or customer number. Payments that don't match are recorded for an admin to reconcile, not dropped.
- **Validate C2B payments.** Add an option to reject payments for unknown account numbers at the validation step.
- **Settle stuck payments.** Add a scheduled command that checks transactions left `pending` after a set time with Safaricom, and saves the result. Today `verify` only reports the status.
- **Remember how a customer pays.** Optionally save the number from a customer's first successful payment as their default payment method, so renewals have something to charge.

## 0.4.0: Subscriptions and invoices that need less glue code

The aim is that common billing tasks no longer need custom code in your app.

- **Plan changes.**
  - fire a `SubscriptionPlanChanged` event
  - let the app choose between changing now and changing at the next renewal
  - add proration as an option
  - add an API endpoint for plan changes
- **Invoices.** Optionally create an invoice for each renewal. Generate real PDF files when a PDF library such as dompdf is installed, and keep the printable page otherwise.
- **Notifications.** Make the reminder email's link configurable. Either implement the `notifications` settings (payment receipts, failed payments, trial ending) or remove them.
- **Clean up the config.** Implement or remove every setting nothing reads yet: `plans_source` and `plans`, `billable_model`, `intervals`, and `drivers.mpesa.retry_attempts` and `retry_delay`.

## 1.0.0: Stable

1.0 is a promise: after it, nothing breaks without a major version and an upgrade guide. It ships when:

- [ ] Known Limitations has no open **Security** items.
- [ ] Every config key is read by the code, or has been removed.
- [ ] CI passes on every supported PHP and Laravel version.
- [ ] At least one production app has taken real payments, renewals and a refund through the package.
- [ ] The public API (the `Billable` trait, the facade, events, the REST API and webhook payloads) has been reviewed, and is documented as stable.
- [ ] `UPGRADE.md` covers moving from 0.x.

---

## Later: ideas, not scheduled

These are worth doing, but come after 1.0 unless someone needs them sooner and helps build them.

- **More payment drivers:** Airtel Money, Co-op Bank STK, Pesapal, Stripe and Flutterwave. Config entries exist for all of them, and [Customization](docs/customization.md#payment-drivers) explains how to build one. Contributions are welcome.
- **Multi-currency billing:** plans priced in more than one currency.
- **Reporting:** revenue, churn and dunning recovery in the admin UI, with CSV export.
- **Invoice and receipt templates:** more ways to brand them without publishing the views.
- **A documentation site** with search and a version switcher, built from `docs/`.
- **A demo app** that shows the package working end to end in the Daraja sandbox.

---

Something missing, or in the wrong order? [Open an issue](https://github.com/SmartGuyCodes/smart-billing/issues/new/choose).
