# Configuration

Smart Billing is configured through `config/billing.php`, and most settings can be set from `.env`. This page lists every setting.

## 1. Publish the configuration file

`php artisan billing:install` publishes it for you. To publish it on its own:

```bash
php artisan vendor:publish --tag=billing-config
```

You only need the published file to change settings that have no env variable, such as table names or the dunning schedule.

## 2. Environment variables

Copy what you need into `.env`. Only the M-Pesa credentials are required to take payments.

```bash
# SMART BILLING
## Basics
BILLING_DRIVER=mpesa
BILLING_CURRENCY=KES
BILLING_CURRENCY_SYMBOL=KSh
BILLING_REF_PREFIX=TXN              # transaction reference prefix
BILLING_LOG_LEVEL=debug             # level of the default "billing" log channel
BILLING_MODEL=
BILLING_PLANS_SOURCE=database

## Admin UI
BILLING_DASHBOARD_ENABLED=true
BILLING_DASHBOARD_PATH=billing-admin
BILLING_DASHBOARD_MIDDLEWARE=web,auth,billing.admin   # keep billing.admin
BILLING_DASHBOARD_THEME=system      # system (follow the OS) | dark | light

## Invoices
BILLING_INVOICE_PREFIX=INV
BILLING_COMPANY_NAME=               # defaults to APP_NAME
BILLING_COMPANY_ADDRESS=
BILLING_COMPANY_PHONE=
BILLING_INVOICE_LOGO=               # URL of a logo image
BILLING_INVOICE_FOOTER="Thank you for your business."

## Webhooks
BILLING_WEBHOOK_SECRET=

## M-Pesa (Daraja)
MPESA_ENV=sandbox                   # sandbox | production
MPESA_CONSUMER_KEY=
MPESA_CONSUMER_SECRET=
MPESA_SHORTCODE=
MPESA_PASSKEY=
MPESA_TYPE=paybill                  # paybill | till
MPESA_CALLBACK_URL=https://your-app.test/api/webhooks/mobile/stk-callback
MPESA_C2B_VALIDATION_URL=https://your-app.test/api/webhooks/mobile/c2b/validate
MPESA_C2B_CONFIRMATION_URL=https://your-app.test/api/webhooks/mobile/c2b/confirm
## M-Pesa refunds (reversals)
MPESA_B2C_RESULT_URL=https://your-app.test/api/webhooks/mobile/b2c/result
MPESA_B2C_TIMEOUT_URL=https://your-app.test/api/webhooks/mobile/b2c/timeout
MPESA_INITIATOR_NAME=               # API operator from the M-Pesa business portal
MPESA_INITIATOR_PASSWORD=
MPESA_CERT_PATH=                    # absolute path to Safaricom's .cer (sandbox or production)

## Other gateways: config entries for your own drivers (no built-in driver yet)
COOP_ENV=sandbox
COOP_OPERATOR_CODE=
COOP_AUTH_TOKEN=
COOP_STK_PUSH_URL=
COOP_STK_PUSH_CALLBACK_URL=
COOP_STK_TXN_STATUS_URL=
AIRTEL_ENV=sandbox
AIRTEL_CLIENT_ID=
AIRTEL_CLIENT_SECRET=
AIRTEL_SHORTCODE=
AIRTEL_CALLBACK_URL=
PAYPAL_CLIENT_ID=
PAYPAL_SECRET=
PAYPAL_MODE=sandbox                 # sandbox | live
PESAPAL_ENV=sandbox
PESAPAL_CONSUMER_KEY=
PESAPAL_CONSUMER_SECRET=
PESAPAL_CALLBACK_URL=
STRIPE_KEY=
STRIPE_SECRET=
STRIPE_WEBHOOK_SECRET=
FLW_PUBLIC_KEY=
FLW_SECRET_KEY=
FLW_SECRET_HASH=
```

The callback URLs must be public HTTPS URLs that Safaricom can reach. In local development, use a tunnel such as ngrok.

## 3. Reference

Settings marked *not used yet* exist in the file but nothing reads them, so changing them has no effect. See [Known Limitations](./known-limitations.md).

### Payments

| Key | Env | Default | Meaning |
|---|---|---|---|
| `default_driver` | `BILLING_DRIVER` | `mpesa` | Driver used when a payment doesn't name one |
| `currency` | `BILLING_CURRENCY` | `KES` | Currency stored on transactions |
| `currency_symbol` | `BILLING_CURRENCY_SYMBOL` | `KSh` | Shown before amounts in the admin UI, invoices and reminders |
| `reference` | | | Transaction references |
| `reference.prefix` | `BILLING_REF_PREFIX` | `TXN` | Start of each reference, as in `TXN-261218120000-ABCD` |
| `log_level` | `BILLING_LOG_LEVEL` | `debug` | Level of the default `billing` log channel. Ignored if your app defines `logging.channels.billing` |

### Drivers

`drivers` holds one entry per payment gateway. Only the default driver's credentials need to be set.

| Key | Meaning |
|---|---|
| `drivers` | Gateway settings, by driver name |
| `drivers.mpesa` | The built-in Safaricom Daraja driver: the `MPESA_*` variables above. `type` is `paybill` or `till`. `b2c_result_url`, `b2c_timeout_url`, `initiator_name`, `initiator_password` and `certificate_path` are needed only for refunds. `timeout_seconds` (60) is the HTTP timeout. `retry_attempts` and `retry_delay` are *not used yet* |
| `drivers.coop` | Co-op Bank STK settings, for your own driver |
| `drivers.airtel` | Airtel Money settings, for your own driver |
| `drivers.paypal` | PayPal settings, for your own driver |
| `drivers.pesapal` | Pesapal settings, for your own driver |
| `drivers.stripe` | Stripe settings. The built-in Stripe driver is a placeholder that throws an exception |
| `drivers.flutterwave` | Flutterwave settings. The built-in Flutterwave driver is a placeholder that throws an exception |

To add a gateway, see [Customization](./customization.md#payment-drivers).

### Plans and billables

| Key | Env | Default | Meaning |
|---|---|---|---|
| `plans_source` | `BILLING_PLANS_SOURCE` | `database` | *Not used yet*: plans always come from the database |
| `plans` | | `[]` | *Not used yet* |
| `intervals` | | `daily`, `weekly`, `monthly`, `yearly` | *Not used yet*: these four intervals are built in |
| `billable_model` | `BILLING_MODEL` | `App\Models\User` | *Not used yet*: any model with the `Billable` trait can be billed |

### Dunning

What happens when a renewal fails. See [Customization](./customization.md#dunning) for how the steps fit together.

| Key | Default | Meaning |
|---|---|---|
| `dunning` | | Retrying failed renewals |
| `dunning.enabled` | `true` | `false` turns `billing:dunning` retries off |
| `dunning.max_retries` | `3` | Retries before the subscription is suspended |
| `dunning.retry_intervals` | `[1, 3, 7]` | Days to wait before each retry, counted from the previous attempt |
| `dunning.grace_period_days` | `3` | Days after the period ends before a subscription can be suspended |
| `dunning.cancel_after_days` | `30` | Days a subscription stays suspended before it's cancelled |

### Reminders

| Key | Default | Meaning |
|---|---|---|
| `reminders` | | Renewal reminders sent by `billing:reminders` |
| `reminders.enabled` | `true` | `false` turns reminders off |
| `reminders.days_before` | `[7, 3, 1]` | Days before the next charge to send a reminder |
| `reminders.channels` | `['mail', 'database']` | Laravel notification channels to use |

### Invoices

| Key | Env | Default | Meaning |
|---|---|---|---|
| `invoice` | | | Details printed on invoices and shown in the admin UI |
| `invoice.prefix` | `BILLING_INVOICE_PREFIX` | `INV` | Start of invoice numbers, as in `INV-2026-04821` |
| `invoice.company_name` | `BILLING_COMPANY_NAME` | `APP_NAME` | Your business name |
| `invoice.company_address` | `BILLING_COMPANY_ADDRESS` | | Your address |
| `invoice.company_phone` | `BILLING_COMPANY_PHONE` | | Your phone number |
| `invoice.logo` | `BILLING_INVOICE_LOGO` | | URL of a logo image |
| `invoice.footer_note` | `BILLING_INVOICE_FOOTER` | `Thank you for your business.` | Line at the bottom of each invoice |

### Admin UI

| Key | Env | Default | Meaning |
|---|---|---|---|
| `admin` | | | The admin UI |
| `admin.enabled` | `BILLING_DASHBOARD_ENABLED` | `true` | `false` registers no admin routes |
| `admin.prefix` | `BILLING_DASHBOARD_PATH` | `billing-admin` | URL path of the admin UI |
| `admin.middleware` | `BILLING_DASHBOARD_MIDDLEWARE` | `web,auth,billing.admin` | Middleware on admin routes. **Keep `billing.admin`**, or every signed-in user gets access |
| `admin.per_page` | | `25` | Rows per page in admin lists |
| `admin.theme` | `BILLING_DASHBOARD_THEME` | `system` | Starting theme: `system`, `dark` or `light`. Each admin's own choice is kept in their browser |

### Tables

Change these before running the migration.

| Key | Default |
|---|---|
| `tables` | Table names, read by the migration and the models |
| `tables.plans` | `billing_plans` |
| `tables.subscriptions` | `billing_subscriptions` |
| `tables.transactions` | `billing_transactions` |
| `tables.invoices` | `billing_invoices` |
| `tables.payment_methods` | `billing_payment_methods` |
| `tables.dunning_logs` | `billing_dunning_logs` |

### Webhooks and notifications

| Key | Env | Default | Meaning |
|---|---|---|---|
| `webhooks` | | | *Not used yet*: webhooks aren't verified |
| `webhooks.secret` | `BILLING_WEBHOOK_SECRET` | | *Not used yet* |
| `webhooks.tolerance` | | `300` | *Not used yet* |
| `notifications` | | | *Not used yet*: only renewal reminders are sent, and `reminders` controls them |
| `notifications.payment_success` | | `true` | *Not used yet* |
| `notifications.payment_failed` | | `true` | *Not used yet* |
| `notifications.subscription_renewed` | | `true` | *Not used yet* |
| `notifications.subscription_cancelled` | | `true` | *Not used yet* |
| `notifications.trial_ending` | | `true` | *Not used yet* |

## 4. Caching

In production, cache the configuration after changing `.env` or `config/billing.php`:

```bash
php artisan config:cache
```

After updating the package, compare your published `config/billing.php` with the package's copy: new settings may have been added. The [Changelog](./changelog.md) lists them.
