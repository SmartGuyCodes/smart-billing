# Known Limitations

This page lists what Smart Billing doesn't do yet, or doesn't do safely yet, so you can decide whether it fits your app and what to add yourself. Items are removed when they're fixed, and the fix is noted in the [Changelog](./changelog.md).

*Last reviewed: 2026-12-18.*

---

## Security

| Limitation | What it means for you | Until it's fixed |
|---|---|---|
| **Webhooks aren't verified.** There's no IP allowlist or shared secret check. `billing.webhooks.secret` exists but isn't used. | Anyone who knows a pending transaction's checkout id could post a fake "success" callback for it. | Allow only [Safaricom's callback IP addresses](https://developer.safaricom.co.ke/) to reach `/api/billing/webhooks/*`, at your web server or firewall. |
| **Callback amounts aren't checked.** A successful callback completes the transaction whatever amount it reports. | Combined with the point above, a forged or altered callback could settle a payment for less. | Same as above. You can also compare `$event->result->amount` with `$event->transaction->amount` in a `PaymentCompleted` listener and flag mismatches. |

## Payments

| Limitation | What it means for you |
|---|---|
| **C2B payments aren't credited.** Paybill/Till confirmations are matched by using `BillRefNumber` as the checkout id, which almost never matches a transaction. | Customers who pay through the M-Pesa menu instead of an STK prompt aren't credited automatically. Reconcile them from the `billing` log or the admin UI. |
| **C2B validation accepts everything.** | You can add your own validation route ([Customization](./customization.md#c2b-validation)). |
| **STK timeouts aren't recorded.** The timeout webhook is logged, but the transaction stays `pending`. | Use `verify` to check stuck transactions. Its result isn't saved either. |
| **Refunds don't work.** The reversal reads Safaricom's certificate from a `certs/` folder inside the package, which isn't shipped, and its result is sent to the STK callback URL, which can't process it. | Pressing **Refund** in the admin UI fails. Reverse payments from the M-Pesa business portal for now. |
| **Webhook URLs contain `mpesa`.** Safaricom rejects C2B URLs with words such as *mpesa*, *safaricom* or *query*. | Register routes without those words that point to the package's handlers ([Going Live](./going-live.md#safaricoms-url-keyword-rule)). |
| **M-Pesa is the only driver.** Stripe and Flutterwave are placeholders that throw an exception; the other driver config entries have no driver. | Add your own ([Customization](./customization.md#payment-drivers)). |

## Subscriptions

| Limitation | What it means for you |
|---|---|
| **Nothing is charged at signup.** The first period (or the trial) is free, and cancelling then subscribing again gives another free period, trial included. | If that matters to you, charge the first period yourself after `subscribeTo()`, or check a billable's past subscriptions before offering a trial. |
| **No proration.** `changePlan()` switches the plan immediately, and the new price applies from the next renewal. It fires no event. | Charge or credit the difference yourself if you need to. |
| **Invoices and payment methods are never created by the package.** | Your app creates them. Renewals need a default payment method, or a previous completed payment, to charge. |
| **Immediate renewal failures add to the retry count.** A renewal rejected by the gateway right away counts toward dunning's `max_retries`. | Dunning may suspend a subscription one retry sooner than the settings suggest. |

## API and setup

| Limitation | What it means for you |
|---|---|
| **The API needs Laravel Sanctum, which the package doesn't install.** | Run `composer require laravel/sanctum` if you use the REST API. |
| **There's no API endpoint to change plans.** | Call `changePlan()` from your own route. |
| **Some config keys aren't read** (`plans_source`, `plans`, `billable_model`, `notifications`, `webhooks.*`). | Changing them has no effect. See [Customization](./customization.md#settings-that-arent-used-yet). |
| **Invoice "PDF" is a printable HTML page.** No PDF file is generated. | Save it as a PDF from the browser, or generate PDFs with a library such as dompdf in your app. |
| **The reminder email links to `/billing`.** | Send your own reminder if your billing page is elsewhere ([Customization](./customization.md#renewal-reminders)). |

---

Found something that isn't listed? Please [open an issue](https://github.com/SmartGuyCodes/smart-billing/issues). For a security problem, don't open a public issue: email the maintainer instead (see the [FAQ](./faq.md#how-do-i-report-a-security-problem)).
