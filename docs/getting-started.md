# Getting Started with Smart Billing

Welcome to **Smart Billing**! This guide will help Laravel developers quickly integrate and use the Smart Billing package in their Laravel applications.

## Requirements

- **PHP**: 8.3 or higher
- **Laravel**: 11.x or 12.x
- **Laravel Sanctum**, if you use the REST API
- **Composer**: Latest version

## Installation

Install the package via Composer:

```bash
composer require smartguycodes/billing
```

> **Tip:** Run `composer update` if you encounter dependency issues.

## Publishing Configuration

Run the installer, which publishes `config/billing.php` and the migrations, migrates, and offers to seed sample plans:

```bash
php artisan billing:install
```

## Environment Setup

Add the required environment variables to your `.env` file:

```bash
    # SMART BILLING CONFIG
    ## 1. Basics
    BILLING_PLANS_SOURCE=database
    BILLING_DASHBOARD_ENABLED=true
    BILLING_DASHBOARD_PATH=/billing
    BILLING_DASHBOARD_MIDDLEWARE=web,auth
    BILLING_MODEL=
    BILLING_DRIVER=mpesa
    BILLING_CURRENCY=KES
    ...
```

## Basic Usage

Add the `Billable` trait to your `User` model, then charge or subscribe:

```php
use SmartGuyCodes\Billing\Concerns\Billable;

class User extends Authenticatable
{
    use Billable;
}

// Send an M-Pesa STK push
$user->charge(['amount' => 999, 'account_number' => '0712345678']);

// Subscribe to a plan by slug
$user->subscribeTo('pro');
```

See the [Usage Guide](./usage.md) for the facade, events and scheduled commands.

## Testing

To run the package's own tests, from the package directory:

```bash
vendor/bin/pest
```

## Troubleshooting

- Ensure your `.env` variables are set correctly.
- Clear config cache if changes are not reflected:
  
  ```bash
    php artisan config:clear
  ```


## Further Documentation

- [API Reference](./api.md)
- [Advanced Configuration](./configuration.md)

---

For more help, check the package's README or open an issue on GitHub.