# Frequently Asked Questions (FAQ)

## What is Smart Billing?

A Laravel package that adds M-Pesa billing to SaaS apps in Kenya. It covers:

- STK Push payments
- subscriptions with trials
- automatic renewals
- dunning (retrying failed payments)
- renewal reminders
- a REST API
- an admin UI

See [How It Works](./how-it-works.md) for the big picture.

## What do I need to run it?

- PHP 8.3 or higher
- Laravel 11 or 12
- Any database Laravel supports (the test suite runs on SQLite)
- Laravel Sanctum, if you use the REST API
- Safaricom Daraja credentials: sandbox ones for development, production ones to take real payments

There's no frontend build step: the admin UI has no Node.js or asset pipeline.

## How do I install it?

```bash
composer require smartguycodes/billing
php artisan billing:install
```

The installer publishes the config and migrations, migrates, and can seed sample plans. See the [Installation Guide](./installation.md).

## Can I test payments without real money?

Yes. Set `MPESA_ENV=sandbox` and use Safaricom's sandbox credentials and test numbers. Safaricom has to reach your callback URL, so in local development expose your app with a tunnel such as ngrok and set `MPESA_CALLBACK_URL` to the public URL.

## Why does a payment stay "pending"?

A payment stays pending until Safaricom calls the callback URL. The usual causes:

- The callback URL isn't publicly reachable over HTTPS.
- `MPESA_CALLBACK_URL` points somewhere else.
- Safaricom's callback never arrived, for example because of a network problem. (A customer who cancels or ignores the prompt gets a *failed* callback, not a pending one.)

Check `storage/logs/billing.log` to see which callbacks arrived. `POST /api/billing/transactions/{ref}/verify`, or **Verify** in the admin UI, asks Safaricom for the current status.

## When is the customer charged?

Not when they subscribe: the first period (or the trial) is free. `billing:renewals` charges the plan price when each period ends, so it must run daily from your scheduler. See [How It Works](./how-it-works.md#the-subscription-lifecycle).

## How are renewals charged without the customer starting them?

Each renewal sends a new STK prompt to the customer's phone, which they confirm with their PIN. It goes to their default `BillingPaymentMethod`, or else the number they last paid with. M-Pesa STK Push can't take money without the customer's confirmation.

## What happens when a renewal fails?

The subscription becomes `past_due` and `billing:dunning` retries it on the schedule in `billing.dunning`. When retries run out, it's suspended, and later cancelled. See [Customization](./customization.md#dunning).

## Does it create invoices for me?

No. `BillingInvoice` is there for your app to create invoices. When a payment for an invoice succeeds, the package marks it paid, and admins can view invoices and open a printable version (**Print / PDF**, which you save as a PDF from the browser). Creating them is up to your app.

## Can I customize the admin UI or the invoice PDF?

Yes: publish the views with `php artisan vendor:publish --tag=billing-views`. Company details on invoices come from the `billing.invoice` settings. See [Customization](./customization.md#admin-views-and-theme).

## Can I use a gateway other than M-Pesa?

Yes, by writing a driver. M-Pesa is the only built-in one. See [Customization](./customization.md#payment-drivers).

## Can teams or organizations be billed instead of users?

Yes. Add the `Billable` trait to any model. See [Customization](./customization.md#the-billable-model).

## Is it production-ready?

The payment, renewal, trial and dunning flows are covered by the test suite. Before going live, read [Known Limitations](./known-limitations.md). The most important item there: webhooks aren't verified yet, so restrict the webhook routes to Safaricom's IP addresses.

## How do I update it?

Run `composer update smartguycodes/billing`, then read the [Changelog](./changelog.md) for anything that needs action. Publish and run any new migrations.

## How do I get help?

Open an issue on [GitHub](https://github.com/SmartGuyCodes/smart-billing/issues). Include your PHP, Laravel and package versions, whether you're on sandbox or production, and the relevant lines from `billing.log`. Remove phone numbers and credentials first.

## How do I report a security problem?

Don't open a public issue. Report it privately, through GitHub's **Security → Report a vulnerability** or by email, as described in [SECURITY.md](../SECURITY.md).
