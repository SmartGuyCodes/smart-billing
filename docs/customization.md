# Customization

This page explains how to fit Smart Billing to your app: which model is billed, who can open the admin UI, how it looks, which payment gateways it uses, and how to react to billing events. Most changes are made from your own app, so you can keep updating the package.

For the settings themselves, see [Configuration](./configuration.md).

---

## The billable model

Any Eloquent model can be billed, for example a `User`, a `Team` or an `Organization`. Add the `Billable` trait:

```php
use SmartGuyCodes\Billing\Concerns\Billable;

class Team extends Model
{
    use Billable;
}
```

The trait gives the model its relations (`billingTransactions`, `billingSubscriptions`, `billingInvoices`, `billingPaymentMethods`) and the helpers in the [Usage Guide](./usage.md). Records are stored with both `billable_id` and `billable_type`, so several billable models can share the same tables.

The [billing API](./api.md) always bills `$request->user()`. To bill a team through the API, write your own routes that call the same methods on the team, for example `$team->subscribeTo('pro')`.

To receive renewal reminders, the model must be notifiable (`use Notifiable`). Billables without `notify()` are skipped.

---

## Admin access

Admin routes use the `billing.admin` middleware. It lets a user in when:

1. the user model has an `isBillingAdmin()` method that returns `true`, or
2. there's no such method, and the user's `is_admin` attribute is truthy.

Defining the method is the simplest way to decide who's an admin:

```php
class User extends Authenticatable
{
    use Billable;

    public function isBillingAdmin(): bool
    {
        return $this->hasRole('finance');   // or any rule you like
    }
}
```

Signed-out visitors are redirected to the `login` route, and everyone else gets a `403`.

### URL and middleware

```bash
BILLING_DASHBOARD_PATH=billing-admin          # the admin UI lives at /billing-admin
BILLING_DASHBOARD_MIDDLEWARE=web,auth,billing.admin
BILLING_DASHBOARD_ENABLED=true                # false: no admin routes at all
```

If you change the middleware list, **keep `billing.admin` in it** (or your own equivalent check). Without it, any signed-in user can see every customer's payments and issue refunds.

---

## Admin views and theme

The starting theme comes from `BILLING_DASHBOARD_THEME`:

- `system` follows the OS.
- `dark` or `light` fixes the starting theme.

Each admin can switch it from the top bar, and the choice is remembered in their browser.

To change the markup, publish the views:

```bash
php artisan vendor:publish --tag=billing-views
```

This copies them to `resources/views/vendor/billing`, and Laravel uses your copies from then on. Edit only the files you need and delete the rest, so the others keep getting updates from the package.

| File | What it is |
|---|---|
| `admin/layouts/app.blade.php` | Layout, navigation, the theme switch and all the CSS (variables, `card`, `badge-*`, `btn-*`) |
| `admin/dashboard/index.blade.php` | Dashboard |
| `admin/plans/*.blade.php` | Plan list, single-page form (`create`), template wizard (`add`), `edit` |
| `admin/subscriptions/*.blade.php` | Subscription list and detail |
| `admin/transactions/*.blade.php` | Transaction list and detail (verify and refund buttons) |
| `admin/invoices/*.blade.php` | Invoice list, detail and the PDF template (`pdf`) |
| `admin/settings/index.blade.php` | Settings page |

There's no build step: the styles are inline in the layout. To change colours, edit the CSS variables at the top of `app.blade.php`. Each theme has its own block of variables.

Invoice details (company name, address, phone, logo, footer) come from the `billing.invoice` settings, so you usually don't need to edit the PDF template for them.

---

## Payment drivers

The package ships with an M-Pesa (Daraja) driver. Stripe and Flutterwave have config entries but no driver yet, and selecting them throws an exception.

### Adding a driver

A driver is a class that implements `SmartGuyCodes\Billing\Contracts\PaymentDriver`:

```php
namespace App\Billing;

use Illuminate\Support\Facades\Http;
use SmartGuyCodes\Billing\Contracts\PaymentDriver;
use SmartGuyCodes\Billing\Support\PaymentResult;

class AirtelDriver implements PaymentDriver
{
    public function __construct(protected array $config) {}

    public function driverName(): string
    {
        return 'airtel';   // must match the name you register below
    }

    public function validateConfig(): void
    {
        if (empty($this->config['client_id'])) {
            throw new \InvalidArgumentException('Airtel client_id is not set.');
        }
    }

    public function initiate(array $payload): PaymentResult
    {
        // $payload has amount, phone, account_number, description and
        // reference (the TXN-… reference of the stored transaction).
        $response = Http::post('https://…/payments', [/* … */]);

        if ($response->failed()) {
            return PaymentResult::failed($payload['reference'], 'Airtel refused the request.', $response->json() ?? []);
        }

        return PaymentResult::pending([
            'reference'           => $payload['reference'],
            'checkout_request_id' => $response->json('transaction_id'), // used to match the callback
            'amount'              => $payload['amount'],
            'raw'                 => $response->json(),
        ]);
    }

    public function handleCallback(array $payload): PaymentResult
    {
        $id = $payload['transaction']['id'] ?? '';

        return ($payload['transaction']['status'] ?? '') === 'TS'
            ? PaymentResult::success([
                'reference'           => $id,
                'checkout_request_id' => $id,
                'gateway_ref'         => $payload['transaction']['airtel_money_id'] ?? null,
                'raw'                 => $payload,
            ])
            : PaymentResult::failed($id, $payload['transaction']['message'] ?? 'Payment failed', $payload);
    }

    public function verify(string $reference): PaymentResult { /* query the gateway */ }

    public function refund(string $reference, float $amount): PaymentResult { /* or return PaymentResult::failed(…) */ }
}
```

Register it in a service provider's `boot()` method:

```php
use App\Billing\AirtelDriver;

public function boot(): void
{
    app('billing')->extend('airtel', fn ($app) => new AirtelDriver(config('billing.drivers.airtel', [])));
}
```

Then use it by name (`'driver' => 'airtel'` in a payment, or in the API), or make it the default with `BILLING_DRIVER=airtel`.

Your driver must follow these rules, because the package depends on them:

- **`driverName()` returns the registered name.** It's stored on each transaction, and `verify()` and `refund()` use it to find the driver again.
- **The checkout id must be the same in both places.** Return a gateway id as `checkout_request_id` from `initiate()`, and return the same id from `handleCallback()`. The callback is matched by that id (or by `gateway_ref`), never by amount or phone number.
- **`handleCallback()` only translates the payload.** Return `success` or `failed`. The package then updates the transaction, invoice and subscription, and fires the events. Callbacks that are already settled are ignored, so your driver doesn't need to handle duplicates.
- **Read credentials from `config('billing.drivers.<name>')`**, never from `env()`, so that `config:cache` works.

### A webhook route for your driver

The package only registers M-Pesa webhook routes, so add a route for your gateway and pass the payload to the package:

```php
// routes/api.php
use Illuminate\Http\Request;
use SmartGuyCodes\Billing\Facades\Billing;

Route::post('billing/webhooks/airtel', function (Request $request) {
    // Check the gateway's signature here before trusting the payload.
    Billing::handleCallback($request->all(), 'airtel');

    return response()->json(['status' => 'ok']);
})->name('billing.webhooks.airtel');
```

Exclude the route from CSRF protection if it's in a `web` group.

---

## C2B validation

The `mpesa/validation` webhook accepts every C2B payment. To reject some payments, for example ones with an unknown account number, register your own route at the same path, which takes precedence over the package's route. Alternatively, point `MPESA_C2B_VALIDATION_URL` at your own route (keep words Safaricom rejects, such as *mpesa*, out of its path):

```php
Route::post('api/webhooks/mobile/c2b/validate', function (Request $request) {
    $known = Customer::where('account_no', $request->input('BillRefNumber'))->exists();

    return response()->json($known
        ? ['ResultCode' => 0, 'ResultDesc' => 'Accepted']
        : ['ResultCode' => 'C2B00012', 'ResultDesc' => 'Invalid account number']);
});
```

Safaricom only calls the validation URL if external validation is enabled for your shortcode.

---

## Reacting to billing events

To send receipts, grant features or update your CRM, listen for the package's events instead of editing its services. All events are in `SmartGuyCodes\Billing\Events`:

```php
use Illuminate\Support\Facades\Event;
use SmartGuyCodes\Billing\Events\PaymentCompleted;
use SmartGuyCodes\Billing\Events\SubscriptionSuspended;

Event::listen(function (PaymentCompleted $event) {
    $event->transaction->billable->notify(new ReceiptNotification($event->transaction));
});

Event::listen(function (SubscriptionSuspended $event) {
    $event->subscription->billable->disablePremiumFeatures();
});
```

| Event | Properties |
|---|---|
| `PaymentInitiated`, `PaymentCompleted`, `PaymentFailed` | `transaction` (`BillingTransaction`), `result` (`PaymentResult`) |
| `SubscriptionCreated`, `SubscriptionRenewed`, `SubscriptionCancelled`, `SubscriptionSuspended` | `subscription` (`BillingSubscription`) |
| `DunningAttempted` | `subscription`, `result`, `attemptNumber` |

The [Usage Guide](./usage.md#events) explains when each event fires. Listeners run during the webhook request, so queue slow work (`ShouldQueue`) to keep Safaricom from timing out.

---

## Renewal reminders

`billing:reminders` sends `RenewalReminderNotification` on the days and channels set in `billing.reminders`:

```php
'reminders' => [
    'enabled'     => true,
    'days_before' => [7, 3, 1],
    'channels'    => ['mail', 'database'],
],
```

The mail's **Manage Subscription** button links to `/billing`. To change the wording or the link, set `reminders.enabled` to `false` and schedule your own command that sends your own notification to `BillingSubscription::renewable()` subscriptions.

---

## Dunning

Dunning is set in `billing.dunning`:

```php
'dunning' => [
    'enabled'           => true,
    'max_retries'       => 3,
    'retry_intervals'   => [1, 3, 7],   // days to wait before each retry
    'grace_period_days' => 3,           // days after the period ends before suspending
    'cancel_after_days' => 30,          // days after suspension before cancelling
],
```

`billing:dunning` works like this with these settings:

1. When a renewal fails, the subscription becomes `past_due`.
2. It retries 1 day after the failure, then 3 days after the first retry, then 7 days after the second. Each wait counts from the previous attempt. `retry_intervals` should have at least `max_retries` entries; missing entries default to 7 days.
3. After `max_retries` failed retries, the subscription is suspended, but only once `grace_period_days` have passed since its period ended.
4. A subscription that stays suspended for `cancel_after_days` is cancelled.

A successful retry renews the subscription and ends dunning.

---

## Database tables

Table names come from `billing.tables`. To use other names, publish the config and change them **before running the migration**:

```php
'tables' => [
    'transactions'    => 'billing_transactions',
    'subscriptions'   => 'billing_subscriptions',
    'plans'           => 'billing_plans',
    'invoices'        => 'billing_invoices',
    'payment_methods' => 'billing_payment_methods',
    'dunning_logs'    => 'billing_dunning_logs',
],
```

The migration and the models both read these names. To add columns, publish the migration (`php artisan vendor:publish --tag=billing-migrations`) and add a separate migration of your own. Don't edit the published one after it has run.

---

## Logging

Webhook payloads and errors go to the `billing` log channel. By default this is a daily file, `storage/logs/billing.log`, kept for 14 days, at the level set by `BILLING_LOG_LEVEL`. To send it somewhere else, define your own `billing` channel in `config/logging.php`, and the package will use it:

```php
'channels' => [
    'billing' => [
        'driver' => 'stack',
        'channels' => ['daily', 'slack'],
    ],
],
```

The payloads contain customers' phone numbers, so treat these logs as personal data.

---

## Settings that aren't used yet

These keys are in `config/billing.php`, but nothing reads them yet, so changing them has no effect:

- `plans_source` and `plans`: plans always come from the database.
- `billable_model`: any model with the `Billable` trait can be billed.
- `notifications`
- `webhooks.secret` and `webhooks.tolerance`: webhooks aren't verified yet.
- The `coop`, `airtel`, `paypal`, `pesapal`, `stripe` and `flutterwave` driver entries. Only `mpesa` has a driver. You can use the others for your own drivers, as the example above does.
