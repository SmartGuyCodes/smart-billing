# Installation Guide

Follow these steps to install and set up the **Smart Billing** package in a Laravel application.

## Requirements

- PHP 8.3 or higher
- Laravel 11 or 12
- Laravel Sanctum, if you use the REST API (its routes use the `auth:sanctum` middleware; the package does not install Sanctum for you)

## 1. Install via Composer

```bash
composer require smartguycodes/billing
```

The service provider and the `Billing` facade are registered automatically.

## 2. Run the installer

```bash
php artisan billing:install
```

This publishes `config/billing.php` and the migrations, runs `php artisan migrate`, and offers to seed three sample plans (Starter, Pro, Enterprise).

To do the same steps by hand:

```bash
php artisan vendor:publish --tag=billing-config
php artisan vendor:publish --tag=billing-migrations
php artisan migrate
```

## 3. Environment variables

Set your M-Pesa (Daraja) credentials and any billing options in `.env`. See [Configuration](./configuration.md) for the full list. At minimum:

```bash
MPESA_ENV=sandbox
MPESA_CONSUMER_KEY=
MPESA_CONSUMER_SECRET=
MPESA_SHORTCODE=
MPESA_PASSKEY=
MPESA_CALLBACK_URL=https://yourapp.com/api/billing/webhooks/mpesa/callback
```

## 4. Make your model billable

Add the `Billable` trait to your `User` model (or any model that pays):

```php
use SmartGuyCodes\Billing\Concerns\Billable;

class User extends Authenticatable
{
    use Billable;
}
```

## 5. Schedule the billing commands

In `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('billing:renewals')->dailyAt('00:05');
Schedule::command('billing:dunning')->dailyAt('02:00');
Schedule::command('billing:reminders')->dailyAt('08:00');
```

## 6. Open the admin

Visit `/billing-admin` (or your `BILLING_DASHBOARD_PATH`). By default it requires a signed-in user whose model has an `isBillingAdmin()` method returning `true`, or an `is_admin` attribute.

## Optional: customise the admin views

```bash
php artisan vendor:publish --tag=billing-views
```

The views are copied to `resources/views/vendor/billing`. The admin UI has no frontend build step: its CSS is inline in the layout.
