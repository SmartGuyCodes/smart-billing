# How It Works

This page explains what Smart Billing does inside your app: what it stores, how a payment moves from an STK prompt to a renewed subscription, and what the scheduled commands do each day. For the exact methods and endpoints, see the [Usage Guide](./usage.md) and the [API Reference](./api.md).

---

## What it stores

The package adds six tables. Their names come from `billing.tables`.

| Model | What it is |
|---|---|
| `BillingPlan` | What you sell: a name, slug, price, interval (`daily`, `weekly`, `monthly`, `yearly`), trial days and features. Admins manage plans in the admin UI. |
| `BillingSubscription` | A billable on a plan, with a status and the current period's start and end. |
| `BillingTransaction` | Every payment attempt, with a `TXN-…` reference, its amount, status and the gateway's ids. |
| `BillingInvoice` | A bill that a payment can settle. |
| `BillingPaymentMethod` | A stored way to pay (for example an M-Pesa number) that renewals charge. |
| Dunning log | One row per dunning attempt. |

A **billable** is any model that uses the `Billable` trait, usually `User` or `Team`. Every record stores both `billable_id` and `billable_type`, so users and teams can share the tables without seeing each other's data.

The package doesn't create invoices or payment methods. Your app creates them when it needs them, for example by saving the customer's number as a default `BillingPaymentMethod` after their first payment. Transactions, subscriptions and dunning records are created by the package.

---

## A payment, step by step

```
Your app / API            Smart Billing                    Safaricom
──────────────            ─────────────                    ─────────
charge() or POST /pay ──▶ save transaction (pending)
                          send STK Push ─────────────────▶ prompt on the phone
                ◀──────── return reference + checkout id
                                                           customer enters PIN
                          callback ◀───────────── POST /api/webhooks/mobile/stk-callback
                          find transaction by checkout id
                          mark completed or failed
                          invoice → paid, subscription → renewed
                          fire events
```

1. **Initiate.** `charge()`, `Billing::initiate()` or `POST /api/billing/pay` saves a `pending` transaction, then asks the driver to charge the customer. For M-Pesa that's an STK Push: the customer gets a PIN prompt on their phone. The transaction stores the gateway's checkout id.
2. **Wait.** The customer has about a minute to respond. Your app can poll `GET /api/billing/transactions/{ref}` to show progress.
3. **Callback.** Safaricom posts the result to the callback URL. The package finds the transaction **by its checkout id only**. It never matches by amount or phone number.
4. **Settle.** On success, the transaction becomes `completed`, a linked invoice is marked paid, a linked subscription is renewed for one interval, and `PaymentCompleted` and `SubscriptionRenewed` fire. On failure, the transaction becomes `failed` and `PaymentFailed` fires.

Only a `pending` transaction can be settled. A callback that arrives twice, or a late failure after a success, changes nothing.

---

## The subscription lifecycle

```
             subscribe
                 │
     ┌───────────┴───────────┐
 trial_days > 0          no trial
     │                       │
 trialing ──────────────▶ active ◀──────────────┐
     │   renewal paid        │                  │
     │                       │ renewal fails    │ a retry is paid
     └───────────────────────┤                  │
                             ▼                  │
                          past_due ─────────────┘
                             │ retries run out (after the grace period)
                             ▼
                         suspended
                             │ cancel_after_days
                             ▼
                         cancelled
```

- **Subscribing** starts the first period right away. With `trial_days`, the trial is the first period; without, the first period is one interval. **Nothing is charged at signup**: the first charge happens when the first period ends. Subscribing to a new plan cancels the billable's current subscription.
- **Renewing.** When a period ends, `billing:renewals` charges the plan price. It uses the billable's default payment method, or else the account of their last completed payment. A successful payment starts the next period.
- **Failing.** If the renewal is rejected, the subscription becomes `past_due` and dunning takes over (see [Customization](./customization.md#dunning) for the timing).
- **Cancelling.** By default a subscription is cancelled at the end of its period. The customer keeps access until then and can resume until that date. Cancelling `immediately` ends it now, and it can't be resumed.
- **Changing plans.** `changePlan()` switches the plan straight away. There's no proration: the new price applies from the next renewal.

---

## The daily commands

Schedule these in your app, once a day each:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('billing:renewals')->daily();
Schedule::command('billing:dunning')->daily();
Schedule::command('billing:reminders')->daily();
```

| Command | What it does |
|---|---|
| `billing:renewals` | Charges every active or trialing subscription whose period has ended. |
| `billing:dunning` | Retries `past_due` subscriptions on the dunning schedule, suspends them when retries run out, and cancels long-suspended ones. |
| `billing:reminders` | Notifies customers a set number of days before their next charge. |

Charges are asynchronous: a command only *starts* each payment, and the callback settles it later.

---

## Where you hook in

- **Events**: listen for payment and subscription events to send receipts, unlock features or sync your CRM ([Customization](./customization.md#reacting-to-billing-events)).
- **Drivers**: add another payment gateway by implementing `PaymentDriver` ([Customization](./customization.md#payment-drivers)).
- **Views**: publish and edit the admin UI ([Customization](./customization.md#admin-views-and-theme)).

For what doesn't work yet, see [Known Limitations](./known-limitations.md).
