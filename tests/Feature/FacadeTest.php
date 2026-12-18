<?php

use SmartGuyCodes\Billing\Contracts\PaymentDriver;
use SmartGuyCodes\Billing\Facades\Billing;
use SmartGuyCodes\Billing\Models\BillingTransaction;

beforeEach(function () {
    $this->driver   = $this->fakeDriver();
    $this->customer = createUser();
});

it('starts a payment and records the transaction', function () {
    $result = Billing::initiate($this->customer, ['amount' => 500, 'account_number' => '0712345678']);

    expect($result->isPending())->toBeTrue()
        ->and($this->driver->payloads[0]['phone'])->toBe('0712345678')
        ->and(BillingTransaction::where('checkout_request_id', 'ws_CO_FAKE_1')->value('status'))->toBe('pending');
});

it('handles a callback through PaymentService, updating the transaction', function () {
    Billing::initiate($this->customer, ['amount' => 500, 'account_number' => '0712345678']);

    Billing::handleCallback(['checkout' => 'ws_CO_FAKE_1'], 'mpesa');

    expect(BillingTransaction::where('checkout_request_id', 'ws_CO_FAKE_1')->value('status'))->toBe('completed');
});

it('verifies a transaction', function () {
    $transaction = createTransaction($this->customer, ['checkout_request_id' => 'ws_CO_X']);

    expect(Billing::verify($transaction)->reference)->toBe('ws_CO_X');
});

it('subscribes, changes plan, cancels and resumes', function () {
    createPlan(['slug' => 'starter']);
    $pro = createPlan(['slug' => 'pro']);

    $subscription = Billing::subscribe($this->customer, 'starter');
    expect($this->customer->subscribedTo('starter'))->toBeTrue();

    Billing::changePlan($subscription, 'pro');
    expect($this->customer->subscribedTo('pro'))->toBeTrue()
        ->and($this->customer->subscribedTo($pro))->toBeTrue()
        ->and($this->customer->subscribedTo($pro->id))->toBeTrue()
        ->and($this->customer->subscribedTo('starter'))->toBeFalse();

    $cancelled = Billing::cancel($subscription);
    expect($cancelled->status)->toBe('cancelled');

    expect(Billing::resume($cancelled)->status)->toBe('active');
});

it('still resolves drivers', function () {
    expect(Billing::driver())->toBeInstanceOf(PaymentDriver::class);
});

it('subscribes by slug from the Billable trait', function () {
    createPlan(['slug' => 'team']);

    expect($this->customer->subscribeTo('team')->plan->slug)->toBe('team')
        ->and($this->customer->subscribedTo('team'))->toBeTrue()
        ->and($this->customer->subscribedTo('missing-plan'))->toBeFalse();
});
