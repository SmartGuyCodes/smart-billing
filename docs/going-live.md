# Going Live with M-Pesa

This page takes you from the Daraja sandbox to real payments. Work through it in order: most production problems come from a step skipped here.

---

## 1. Get production credentials

1. Make sure your business has an M-Pesa **Paybill** or **Till** number, and that you can sign in to the [Safaricom Developer Portal](https://developer.safaricom.co.ke/) as its administrator.
2. Use the portal's **Go Live** process to link your app to the shortcode. Safaricom emails the production **consumer key**, **consumer secret** and **passkey** (the passkey is needed for STK Push).
3. Refunds (reversals) would also need an **initiator** (API operator) username and password, created on the M-Pesa business portal. Refunds [don't work yet](./known-limitations.md#payments), so you can leave this for later.

Keep these in `.env` or your secrets manager. Never commit them.

## 2. Switch the configuration

```bash
MPESA_ENV=production
MPESA_CONSUMER_KEY=…
MPESA_CONSUMER_SECRET=…
MPESA_SHORTCODE=…                  # your Paybill or Till number
MPESA_PASSKEY=…
MPESA_TYPE=paybill                 # or till
MPESA_INITIATOR_NAME=…
MPESA_INITIATOR_PASSWORD=…
```

Then rebuild the config cache (`php artisan config:cache`). The driver caches its access token for about an hour, so clear the cache too (`php artisan cache:clear`) when you change credentials.

## 3. Set public HTTPS callback URLs

Safaricom only calls **public HTTPS** URLs in production: no `localhost`, no plain HTTP, no self-signed certificates.

```bash
MPESA_CALLBACK_URL=https://your-app.co.ke/api/billing/webhooks/mpesa/callback
MPESA_TIMEOUT_URL=https://your-app.co.ke/api/billing/webhooks/mpesa/timeout
```

Test that the callback URL is reachable from outside your network. A `POST` with an empty JSON body should get a JSON response, not a redirect, a login page or a CSRF error.

### Safaricom's URL keyword rule

Safaricom rejects URLs that contain certain words, in any letter case: **mpesa, m-pesa, safaricom, exe, exec, cmd, sql, query**. The package's routes contain `mpesa`. This is documented for **C2B** URL registration, and some developers report it for other callbacks too. See [Known Limitations](./known-limitations.md#payments).

If Safaricom rejects your URLs, or callbacks never arrive, add routes without those words that point to the package's handlers:

```php
// routes/api.php
use SmartGuyCodes\Billing\Http\Controllers\Api\WebhookController;

Route::prefix('api/payments/hooks')->group(function () {
    Route::post('stk',     [WebhookController::class, 'mpesaCallback']);
    Route::post('timeout', [WebhookController::class, 'mpesaTimeout']);
    Route::post('c2b/validate', [WebhookController::class, 'mpesaValidation']);
    Route::post('c2b/confirm',  [WebhookController::class, 'mpesaConfirmation']);
});
```

Then set `MPESA_CALLBACK_URL=https://your-app.co.ke/api/payments/hooks/stk`, and so on.

## 4. Protect the webhook routes

Webhook payloads [aren't verified yet](./known-limitations.md#security), so restrict the webhook routes to Safaricom's servers:

- Ask Safaricom (through the developer portal or your account manager) for the current list of IP addresses its callbacks come from. Lists published by the community aren't official and can go out of date.
- Allow only those addresses to reach your webhook paths, in your web server, load balancer or firewall. If your app is behind a proxy or CDN, filter on the real client IP, not the proxy's.
- Keep sandbox testing on a separate environment: sandbox callbacks come from other addresses.

## 5. Run the scheduler and a queue

Renewals, dunning and reminders only happen if the scheduler runs:

```bash
# crontab on the server
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

```php
// routes/console.php
Schedule::command('billing:renewals')->dailyAt('00:05');
Schedule::command('billing:dunning')->dailyAt('02:00');
Schedule::command('billing:reminders')->dailyAt('08:00');
```

Run `php artisan billing:renewals --dry-run` once to see what would be charged.

Event listeners run while Safaricom waits for the callback response. Make slow listeners (emails, CRM calls) queued (`ShouldQueue`) and run a queue worker, so the callback answers quickly.

## 6. Lock down the admin UI

- `BILLING_DASHBOARD_MIDDLEWARE` must include `billing.admin`.
- Define `isBillingAdmin()` on your user model so only the right people get in ([Customization](./customization.md#admin-access)).
- Admins can see every customer's payments, and refunds will move real money once they work: give admin access to as few people as possible.

## 7. Logs and personal data

`storage/logs/billing.log` records every webhook payload, including phone numbers. Kenya's Data Protection Act applies to that data:

- Limit who can read the logs.
- Keep them only as long as you need. The default channel keeps 14 days.
- Don't paste them into public issues.

## 8. Do a real test payment

1. Create a cheap plan, or charge `1` shilling to your own phone: `$user->charge(['amount' => 1, 'account_number' => '07…'])`.
2. Confirm the STK prompt arrives and pay it.
3. Check that the transaction turns `completed` in the admin UI, with an M-Pesa receipt number as `gateway_ref`.
4. Check `billing.log` for the callback.
5. Refunds don't work from the package yet, so reverse the test payment from the M-Pesa business portal if you need to.

If the transaction stays `pending`, see [the FAQ](./faq.md#why-does-a-payment-stay-pending).

---

## Checklist

- [ ] Production consumer key, secret, shortcode and passkey in `.env`
- [ ] `MPESA_ENV=production`, config and cache cleared
- [ ] Callback and timeout URLs are public HTTPS and reachable
- [ ] No blocked keywords in URLs you register (aliases set up if needed)
- [ ] Webhook routes restricted to Safaricom's IP addresses
- [ ] Scheduler running the three `billing:*` commands
- [ ] Queue worker running for slow listeners
- [ ] `billing.admin` in the admin middleware, `isBillingAdmin()` defined
- [ ] Log access limited
- [ ] A real payment completed and checked end to end
- [ ] [Known Limitations](./known-limitations.md) read
