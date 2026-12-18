# Smart Billing

[![Tests](https://github.com/SmartGuyCodes/smart-billing/actions/workflows/tests.yml/badge.svg)](https://github.com/SmartGuyCodes/smart-billing/actions/workflows/tests.yml)
[![Latest version](https://img.shields.io/packagist/v/smartguycodes/billing)](https://packagist.org/packages/smartguycodes/billing)
[![Downloads](https://img.shields.io/packagist/dt/smartguycodes/billing)](https://packagist.org/packages/smartguycodes/billing)
![PHP](https://img.shields.io/badge/PHP-%5E8.3-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-11%20%7C%2012-FF2D20?logo=laravel&logoColor=white)
[![License](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

**M-Pesa billing for Laravel SaaS apps in Kenya.** Define your plans, add your Daraja keys, and Smart Billing runs the billing loop for you:

- M-Pesa STK Push payments
- subscriptions with trials
- automatic renewals
- retries for failed payments (dunning)
- renewal reminders
- a REST API
- an admin UI with dark and light themes

![The Smart Billing admin dashboard in the light theme: revenue, subscription and invoice totals, revenue for the last six months, and active subscriptions by plan](screenshots/dashboard.png)

## Requirements

- PHP 8.3+
- Laravel 11 or 12
- [Safaricom Daraja](https://developer.safaricom.co.ke/) credentials (sandbox ones are enough to start)
- [Laravel Sanctum](https://laravel.com/docs/sanctum), only if you use the REST API

## Quickstart

1. **Install:** `composer require smartguycodes/billing && php artisan billing:install`
2. **Add your Daraja keys** to `.env`: `MPESA_CONSUMER_KEY`, `MPESA_CONSUMER_SECRET`, `MPESA_SHORTCODE`, `MPESA_PASSKEY`, and a public HTTPS `MPESA_CALLBACK_URL` ending in `/api/webhooks/mobile/stk-callback`
3. **Make users billable:** add `use SmartGuyCodes\Billing\Concerns\Billable;` and `use Billable;` to your `User` model
4. **Create a plan:** `\SmartGuyCodes\Billing\Models\BillingPlan::create(['name' => 'Pro', 'slug' => 'pro', 'price' => 2999, 'interval' => 'monthly']);` (or in the admin at `/billing-admin/plans`)
5. **Charge a customer:** `$user->charge(['amount' => 2999, 'account_number' => '0712345678']);` sends an STK push; `$user->subscribeTo('pro')` starts a subscription

Then schedule the daily commands so renewals, retries and reminders run:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('billing:renewals')->dailyAt('00:05');
Schedule::command('billing:dunning')->dailyAt('02:00');
Schedule::command('billing:reminders')->dailyAt('08:00');
```

Safaricom must be able to reach your callback URL. For local development, use a tunnel such as ngrok.

## A taste of the API

```php
use SmartGuyCodes\Billing\Facades\Billing;

$result = $user->charge(['amount' => 999, 'account_number' => '0712345678']);
$result->isPending();                  // the customer has a PIN prompt on their phone

$user->subscribeTo('pro');             // by slug, id or BillingPlan
$user->isSubscribed();
$user->onTrial();
$user->cancelSubscription();           // at the end of the paid period

Billing::changePlan($user->activeSubscription(), 'enterprise');
```

Listen for `PaymentCompleted`, `SubscriptionRenewed`, `SubscriptionSuspended` and the other [events](docs/usage.md#events) to unlock features, send receipts or sync your CRM.

## Documentation

| | |
|---|---|
| [Getting Started](docs/getting-started.md) | Install and take a first payment |
| [How It Works](docs/how-it-works.md) | Payments, the subscription lifecycle and the daily commands |
| [Configuration](docs/configuration.md) | Every setting and env variable |
| [Usage Guide](docs/usage.md) | The `Billable` trait, the facade, events and commands |
| [API Reference](docs/api.md) | REST endpoints and M-Pesa webhooks |
| [Customization](docs/customization.md) | Admin access, views, custom payment drivers, events |
| [Going Live with M-Pesa](docs/going-live.md) | Production credentials, callback URLs and a checklist |
| [Known Limitations](docs/known-limitations.md) | **Read before going live** |
| [FAQ](docs/faq.md) · [Changelog](docs/changelog.md) | |

## Status

Payments, renewals, trials and dunning are covered by the test suite. Some things aren't done yet, most importantly verifying M-Pesa webhooks: until that's added, restrict the webhook routes to Safaricom's IP addresses. [Known Limitations](docs/known-limitations.md) lists everything that's still open, and the [Roadmap](ROADMAP.md) shows what's planned for each release up to 1.0.

## Contributing

Contributions are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md) for setup, tests and code style.

**Found a security problem?** Please don't open a public issue. Report it privately as described in [SECURITY.md](SECURITY.md).

## License

Smart Billing is open-source software licensed under the [MIT License](LICENSE).
