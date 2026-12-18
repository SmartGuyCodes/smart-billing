<?php

use Illuminate\Support\Facades\Event;
use SmartGuyCodes\Billing\Events\PaymentCompleted;
use SmartGuyCodes\Billing\Events\PaymentFailed;
use SmartGuyCodes\Billing\Events\SubscriptionRenewed;
use SmartGuyCodes\Billing\Services\PaymentService;

// These go through the real MpesaDriver::handleCallback with Safaricom-shaped payloads.

beforeEach(function () {
    Event::fake([PaymentCompleted::class, PaymentFailed::class, SubscriptionRenewed::class]);
    $this->customer = createUser();
    $this->payments = app(PaymentService::class);
});

it('ignores a failed callback for an unknown checkout id', function () {
    // A transaction with no gateway ref used to match through `OR gateway_ref IS NULL`.
    $bystander = createTransaction($this->customer, ['gateway_ref' => null, 'checkout_request_id' => null]);

    $this->payments->handleCallback(stkFailedCallback('ws_CO_UNKNOWN'), 'mpesa');

    expect($bystander->fresh()->status)->toBe('pending');
    Event::assertNotDispatched(PaymentFailed::class);
});

it('marks only its own transaction failed', function () {
    $bystander = createTransaction($this->customer, ['gateway_ref' => null, 'checkout_request_id' => null]);
    $mine      = createTransaction($this->customer, ['gateway_ref' => 'MREQ-2', 'checkout_request_id' => 'ws_CO_2']);

    $this->payments->handleCallback(stkFailedCallback('ws_CO_2'), 'mpesa');

    expect($bystander->fresh()->status)->toBe('pending')
        ->and($mine->fresh()->status)->toBe('failed')
        ->and($mine->fresh()->failure_reason)->toBe('Request cancelled by user');
    Event::assertDispatchedTimes(PaymentFailed::class, 1);
});

it('completes the transaction, pays its invoice and renews its subscription', function () {
    $end          = now()->addDays(2)->startOfSecond();
    $subscription = createSubscription($this->customer, ['current_period_end' => $end]);
    $invoice      = createInvoice($this->customer, ['subscription_id' => $subscription->id]);
    $transaction  = createTransaction($this->customer, [
        'checkout_request_id' => 'ws_CO_3',
        'gateway_ref'         => 'MREQ-3',
        'subscription_id'     => $subscription->id,
        'invoice_id'          => $invoice->id,
    ]);

    $this->payments->handleCallback(stkSuccessCallback('ws_CO_3', 'RCPT3'), 'mpesa');

    $transaction->refresh();
    expect($transaction->status)->toBe('completed')
        ->and($transaction->gateway_ref)->toBe('RCPT3')
        ->and($transaction->paid_at)->not->toBeNull()
        ->and($invoice->fresh()->status)->toBe('paid')
        ->and($subscription->fresh()->current_period_end->equalTo($end->copy()->addMonth()))->toBeTrue();
    Event::assertDispatchedTimes(PaymentCompleted::class, 1);
    Event::assertDispatched(SubscriptionRenewed::class, fn ($e) => $e->subscription->is($subscription)
        && $e->subscription->current_period_end->equalTo($end->copy()->addMonth()));
});

it('processes a retried success callback only once', function () {
    $end          = now()->addDays(2)->startOfSecond();
    $subscription = createSubscription($this->customer, ['current_period_end' => $end]);
    createTransaction($this->customer, ['checkout_request_id' => 'ws_CO_4', 'subscription_id' => $subscription->id]);

    $this->payments->handleCallback(stkSuccessCallback('ws_CO_4', 'RCPT4'), 'mpesa');
    $this->payments->handleCallback(stkSuccessCallback('ws_CO_4', 'RCPT4'), 'mpesa');

    expect($subscription->fresh()->current_period_end->equalTo($end->copy()->addMonth()))->toBeTrue();
    Event::assertDispatchedTimes(PaymentCompleted::class, 1);
    Event::assertDispatchedTimes(SubscriptionRenewed::class, 1);
});

it('does not let a late failure undo a completed payment', function () {
    $transaction = createTransaction($this->customer, ['checkout_request_id' => 'ws_CO_5']);

    $this->payments->handleCallback(stkSuccessCallback('ws_CO_5', 'RCPT5'), 'mpesa');
    $this->payments->handleCallback(stkFailedCallback('ws_CO_5'), 'mpesa');

    expect($transaction->fresh()->status)->toBe('completed');
    Event::assertNotDispatched(PaymentFailed::class);
});

it('acknowledges Safaricom on the webhook route', function () {
    $transaction = createTransaction($this->customer, ['checkout_request_id' => 'ws_CO_6']);

    $this->postJson(route('billing.webhooks.mobile.stk-callback'), stkSuccessCallback('ws_CO_6', 'RCPT6'))
        ->assertOk()
        ->assertExactJson(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);

    expect($transaction->fresh()->status)->toBe('completed');
});

it('does not announce a renewal for a payment without a subscription', function () {
    createTransaction($this->customer, ['checkout_request_id' => 'ws_CO_7']);

    $this->payments->handleCallback(stkSuccessCallback('ws_CO_7', 'RCPT7'), 'mpesa');

    Event::assertDispatchedTimes(PaymentCompleted::class, 1);
    Event::assertNotDispatched(SubscriptionRenewed::class);
});
