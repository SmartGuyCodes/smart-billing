# Usage Guide

This guide covers the day-to-day API: charging customers, subscriptions, the facade, events and the scheduled commands. Install the package first ([Installation](./installation.md)).

## Charging a customer (M-Pesa STK Push)

```php
$result = $user->charge([
    'amount'         => 999,
    'account_number' => '0712345678',   // for a mobile account, this is the phone charged
    'description'    => 'Pro plan - December',
]);

if ($result->isPending()) {
    // The customer has an STK prompt on their phone. The result arrives
    // later on the callback URL, which updates the transaction.
    $checkoutId = $result->checkoutRequestId;
}
```

- `account_type` defaults to `mobile`. For mobile accounts the phone defaults to `account_number`; pass `phone` to charge a different number.
- Pass `subscription_id` or `invoice_id` to link the payment: when it succeeds, the invoice is marked paid and the subscription is renewed.
- Every attempt is stored as a `BillingTransaction` with a reference such as `TXN-261218120000-ABCD`.

## Subscriptions

A plan can be given as a `BillingPlan`, its id or its slug.

```php
$subscription = $user->subscribeTo('pro');

$user->isSubscribed();        // any active or trialing subscription
$user->subscribedTo('pro');   // to this plan
$user->onTrial();

$user->cancelSubscription();                   // keeps access until the period ends
$user->cancelSubscription(immediately: true);

$subscription = $user->activeSubscription();   // or null
$subscription->daysUntilRenewal();
$subscription->isActive();
$subscription->onGracePeriod();                // cancelled, but the paid period hasn't ended
$subscription->resume();                       // only while onGracePeriod()
```

From your own code you can override a plan's trial: `$user->subscribeTo('pro', ['trial_days' => 30])`. The API always uses the plan's trial.

How the billing cycle runs:

- A plan's `trial_days` makes the trial the first period. When it ends, `billing:renewals` charges the plan price; a successful payment makes the subscription `active` for one interval.
- Each renewal is charged when the current period ends, to the customer's default payment method (`$user->billingPaymentMethods()`), else to the account of their last completed payment.
- If a renewal is rejected or fails, the subscription becomes `past_due` and dunning takes over: it retries on the `billing.dunning.retry_intervals` schedule, then suspends the subscription, then cancels it after `cancel_after_days`.

## The Billing facade

```php
use SmartGuyCodes\Billing\Facades\Billing;

Billing::initiate($user, ['amount' => 999, 'account_number' => '0712345678']);
Billing::verify($transaction);            // poll the gateway for a transaction's status
Billing::refund($transaction);           // completed payments only; M-Pesa confirms later

Billing::subscribe($user, 'pro');
Billing::changePlan($subscription, 'enterprise');
Billing::cancel($subscription);
Billing::resume($subscription);           // within the grace period

Billing::driver('mpesa');                 // the raw payment driver
```

## Events

Listen for these in your app (all in `SmartGuyCodes\Billing\Events`):

| Event | When |
|---|---|
| `PaymentInitiated` | A payment request was sent to the gateway |
| `PaymentCompleted` | The gateway confirmed a payment |
| `PaymentFailed` | The gateway reported a failed or rejected payment |
| `SubscriptionCreated` | A billable subscribed to a plan |
| `SubscriptionRenewed` | A renewal payment succeeded and the period was extended |
| `SubscriptionCancelled` | A subscription was cancelled (by the customer or after dunning) |
| `SubscriptionSuspended` | Dunning ran out of retries |
| `DunningAttempted` | Dunning retried a payment, or counted an attempt with no payment method on file |

## Scheduled commands

| Command | Does |
|---|---|
| `billing:renewals` | Charges active and trialing subscriptions whose period has ended. `--dry-run` lists them without charging. |
| `billing:dunning` | Retries past-due subscriptions, suspends them after the last retry, and cancels long-suspended ones. |
| `billing:reminders` | Notifies customers `billing.reminders.days_before` days before their next charge, on the `billing.reminders.channels` channels (mail and database by default). |

## Testing the package

From the package's own directory:

```bash
composer install
vendor/bin/pest
```

The suite runs on Orchestra Testbench with an in-memory SQLite database and never calls Safaricom.
