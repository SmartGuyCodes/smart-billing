# API Reference

Smart Billing registers two groups of HTTP routes in your app:

- **The billing API** under `/api/billing`, for your frontend or mobile app. It requires a signed-in user.
- **M-Pesa webhooks** under `/api/billing/webhooks`, which Safaricom calls. They have no authentication.

For the PHP API (the `Billable` trait, the `Billing` facade, events and commands), see the [Usage Guide](./usage.md).

---

## Authentication

The billing API uses the `api` and `auth:sanctum` middleware, so your app needs [Laravel Sanctum](https://laravel.com/docs/sanctum) (`composer require laravel/sanctum`). The package does not install it for you.

Send a Sanctum token with every request:

```http
Authorization: Bearer <token>
Accept: application/json
```

Every request works on the signed-in user's own records. A user can only see and pay their own transactions, subscriptions and invoices. Records are matched on both `billable_id` and `billable_type`, so a `User` #5 never sees a `Team` #5's data.

### Errors

| Status | When |
|---|---|
| `401` | No valid token |
| `404` | The record doesn't exist or belongs to someone else |
| `422` | Validation failed, or the gateway refused the payment (see each endpoint) |

Validation errors use Laravel's standard format:

```json
{
  "message": "The account number field is required.",
  "errors": { "account_number": ["The account number field is required."] }
}
```

---

## Plans

### `GET /api/billing/plans`

Lists active plans, ordered by `sort_order`. Route name: `billing.api.plans.index`.

```json
{
  "plans": [
    {
      "id": 1,
      "name": "Pro",
      "slug": "pro",
      "description": "For growing teams",
      "price": "2499.00",
      "currency": "KES",
      "interval": "monthly",
      "trial_days": 14,
      "features": ["Unlimited users", "Priority support"],
      "is_popular": true,
      "formatted_price": "KSh 2,499.00/monthly"
    }
  ]
}
```

---

## Payments

### `POST /api/billing/pay`

Starts a payment. With M-Pesa this sends an STK Push prompt to the customer's phone. Route name: `billing.api.pay`.

| Field | Type | Rules |
|---|---|---|
| `amount` | number | Required unless `invoice_id` or `subscription_id` is given. At least 1. |
| `account_number` | string | Required. For a `mobile` account, this is the phone number charged. |
| `account_type` | string | Required: `mobile`, `bank` or `card`. |
| `description` | string | Optional, up to 255 characters. |
| `driver` | string | Optional. Must be a payment driver that is set up. Defaults to `billing.default_driver`. |
| `client_no` | string | Optional client identifier. Defaults to the user's id. |
| `invoice_id` | integer | Optional. Pays one of the user's invoices. |
| `subscription_id` | integer | Optional. Pays for one of the user's subscriptions. |

**How the amount is set:**

- With `invoice_id`, the amount is the invoice total and the payment is linked to the invoice's subscription. The invoice must be `unpaid` or `overdue`, otherwise the response is `422 {"message": "This invoice cannot be paid."}`.
- With `subscription_id` (and no invoice), the amount is the plan price.
- Otherwise the `amount` you send is used.

When an amount comes from an invoice or a plan, any `amount` the client sends is ignored. API payments are always recorded as income.

```http
POST /api/billing/pay
Content-Type: application/json

{
  "account_number": "0712345678",
  "account_type": "mobile",
  "subscription_id": 3,
  "description": "Pro plan - December"
}
```

**Response:** `200` when the gateway accepted the request, `422` when it refused it. Both use the same shape:

```json
{
  "success": true,
  "status": "pending",
  "reference": "TXN-261218120000-ABCD",
  "gateway_ref": "29115-34620561-1",
  "amount": 2499,
  "currency": "KES",
  "message": "Payment initiated, awaiting confirmation",
  "checkout_request_id": "ws_CO_181220261200001234"
}
```

`pending` means the customer has a prompt on their phone. The final result arrives later through the [STK callback](#post-apiwebhooksmobilestk-callback). Poll [the transaction](#get-apibillingtransactionsref) with `reference` to show the outcome.

When the payment completes:

- a linked invoice is marked paid
- a linked subscription is renewed for one interval

### `GET /api/billing/transactions/{ref}`

Returns one of the user's transactions, looked up by its `reference_no` (the `reference` returned by `/pay`). Route name: `billing.api.transaction.status`.

```json
{
  "reference_no": "TXN-261218120000-ABCD",
  "invoice_number": "INV-2026-04821",
  "client_no": "42",
  "account_number": "0712345678",
  "account_type": "mobile",
  "transaction_type": "income",
  "amount": "2499.00",
  "currency": "KES",
  "status": "completed",
  "driver": "mpesa",
  "gateway_ref": "SLI4ABC123",
  "description": "Pro plan - December",
  "paid_at": "2026-12-18T12:00:41.000000Z",
  "created_at": "2026-12-18T12:00:00.000000Z"
}
```

`status` is one of `pending`, `completed`, `failed`, `cancelled` or `refunded`.

### `POST /api/billing/transactions/{ref}/verify`

Asks the gateway for the transaction's current status, for example when a callback seems to be missing. Route name: `billing.api.transaction.verify`.

It returns the gateway's answer in the same shape as `/pay`. It **does not update the stored transaction**: only the callback does that.

---

## Subscriptions

### `GET /api/billing/subscription`

Returns the user's active or trialing subscription, or `{"subscription": null}` when there is none. Route name: `billing.api.subscription.current`.

```json
{
  "subscription": {
    "id": 3,
    "status": "trialing",
    "plan": {
      "name": "Pro",
      "slug": "pro",
      "price": "2499.00",
      "interval": "monthly",
      "features": ["Unlimited users", "Priority support"]
    },
    "trial_ends_at": "2027-01-01T00:00:00.000000Z",
    "current_period_start": "2026-12-18T00:00:00.000000Z",
    "current_period_end": "2027-01-01T00:00:00.000000Z",
    "days_until_renewal": 14,
    "on_trial": true
  }
}
```

### `POST /api/billing/subscribe`

Subscribes the user to an active plan. Route name: `billing.api.subscribe`.

| Field | Type | Rules |
|---|---|---|
| `plan` | string | Required. The plan's slug, or its numeric id. |

The trial length always comes from the plan's `trial_days`. Clients can't choose it.

**Response:** `201`. The response has a message and the new subscription with its plan. If no active plan has that slug or id, the response is `404`.

```json
{
  "message": "Subscribed successfully.",
  "subscription": { "id": 3, "status": "trialing", "plan": { "slug": "pro" } }
}
```

> Nothing is charged when the user subscribes. The first period (or the trial) is free, and `billing:renewals` charges the plan price when it ends.

### `DELETE /api/billing/subscription`

Cancels the user's active subscription. Route name: `billing.api.subscription.cancel`.

| Field | Type | Rules |
|---|---|---|
| `immediately` | boolean | Optional, default `false`. |

By default the user keeps access until the end of the current period:

```json
{ "message": "Subscription will end on 01 Jan 2027." }
```

With `immediately: true` the subscription ends now: `{"message": "Subscription cancelled immediately."}`. If the user has no active subscription, the response is `404 {"message": "No active subscription."}`.

### `POST /api/billing/subscription/resume`

Resumes the user's most recently cancelled subscription. This only works while it is still running, that is, it was cancelled at the end of the period and `ends_at` hasn't passed yet. A subscription cancelled immediately can't be resumed. Route name: `billing.api.subscription.resume`.

| Status | Body |
|---|---|
| `200` | `{"message": "Subscription resumed."}` |
| `404` | `{"message": "No cancelled subscription found."}` |
| `422` | `{"message": "Subscription is not within its grace period."}` |

---

## Invoices

### `GET /api/billing/invoices`

Lists the user's invoices, newest first, 15 per page (`?page=2` for the next page). Route name: `billing.api.invoices.index`.

The response is Laravel's standard paginator JSON: `data`, `current_page`, `last_page`, `per_page`, `total`, `links` and so on.

### `GET /api/billing/invoices/{id}`

Returns one of the user's invoices with its `transactions`. Route name: `billing.api.invoices.show`.

---

## M-Pesa webhooks

Safaricom calls these URLs. Point the matching `MPESA_*_URL` settings at them (see [Configuration](./configuration.md)). They must be reachable over public HTTPS. In local development, use a tunnel such as ngrok.

| Route | Setting | Route name |
|---|---|---|
| `POST /api/webhooks/mobile/stk-callback` | `MPESA_CALLBACK_URL` | `billing.webhooks.mobile.stk-callback` |
| `POST /api/webhooks/mobile/c2b/validate` | `MPESA_C2B_VALIDATION_URL` | `billing.webhooks.mobile.c2b.validate` |
| `POST /api/webhooks/mobile/c2b/confirm` | `MPESA_C2B_CONFIRMATION_URL` | `billing.webhooks.mobile.c2b.confirm` |
| `POST /api/webhooks/mobile/b2c/result` | `MPESA_B2C_RESULT_URL` | `billing.webhooks.mobile.b2c.result` |
| `POST /api/webhooks/mobile/b2c/timeout` | `MPESA_B2C_TIMEOUT_URL` | `billing.webhooks.mobile.b2c.timeout` |

The paths avoid words Safaricom rejects in callback URLs (*mpesa*, *safaricom*, *exe*, *exec*, *cmd*, *sql*, *query*), and a test keeps it that way.

Every payload is logged to the `billing` log channel. The logs therefore contain customers' phone numbers.

### `POST /api/webhooks/mobile/stk-callback`

This is the STK Push result. The package finds the transaction by `CheckoutRequestID`:

- `ResultCode` 0 marks the transaction `completed`, marks its invoice paid, renews its subscription, and fires `PaymentCompleted` and `SubscriptionRenewed`.
- Any other `ResultCode` marks the transaction `failed` and fires `PaymentFailed`. This includes a customer who cancels or ignores the prompt. If the transaction was a renewal whose period has ended, the subscription moves to `past_due` and dunning takes over.

Callbacks are idempotent. Only a `pending` transaction is updated, so a callback Safaricom sends twice can't renew a subscription twice. A late failure can't undo a completed payment either. A callback for an unknown checkout id is ignored.

The response is `{"ResultCode": 0, "ResultDesc": "Accepted"}`. If processing throws, it is `500` with `{"ResultCode": 1, "ResultDesc": "Failed"}`.

### `POST /api/webhooks/mobile/c2b/validate`

This is the C2B validation step. It logs the payload and always accepts the payment (`ResultCode` 0). To reject payments, for example for unknown account numbers, see [Customization](./customization.md#c2b-validation).

### `POST /api/webhooks/mobile/c2b/confirm`

This is a C2B (Paybill/Till) payment confirmation. It is always acknowledged with `ResultCode` 0.

> **Known limitation:** the confirmation is matched by using `BillRefNumber` as the checkout id, so it almost never finds a transaction. Customers who pay through Paybill directly are not credited automatically yet.

### `POST /api/webhooks/mobile/b2c/result`

This is Safaricom's result for a refund (transaction reversal). The package finds the refund by the `ConversationID` it stored when the refund was requested:

- `ResultCode` 0 marks the transaction `refunded` and stores the reversal's `TransactionID` as the refund receipt.
- Any other `ResultCode` marks the refund failed, with Safaricom's `ResultDesc` as the reason. The transaction stays `completed`.

Only a pending refund is updated, so a repeated result changes nothing. A result for an unknown conversation id is ignored.

### `POST /api/webhooks/mobile/b2c/timeout`

Safaricom calls this when it couldn't process a refund request in time. It's logged and acknowledged, and the refund stays pending. An admin can request the refund again after an hour.

### Security

The webhook routes are public, and payloads are **not yet verified**: there's no IP allowlist or shared secret (`billing.webhooks.secret` exists but isn't used yet). The callback amount is not compared with the transaction amount either. Until verification is added, restrict these routes to Safaricom's IP addresses at your web server or firewall (see [Going Live](./going-live.md#5-protect-the-webhook-routes)).
