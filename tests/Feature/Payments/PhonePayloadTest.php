<?php

use SmartGuyCodes\Billing\Services\DunningService;

beforeEach(function () {
    $this->driver = $this->fakeDriver();
});

it('sends the phone from the default payment method on renewal', function () {
    $customer = withPaymentMethod(createUser(), '0712345678');
    createSubscription($customer, ['current_period_end' => now()->subMinute()]);

    $this->artisan('billing:renewals')->assertSuccessful();

    expect($this->driver->payloads)->toHaveCount(1)
        ->and($this->driver->payloads[0]['phone'])->toBe('0712345678')
        ->and($this->driver->payloads[0]['account_type'])->toBe('mobile');
});

it('sends the phone from the failed transaction on a dunning retry', function () {
    $customer     = createUser();
    $subscription = createSubscription($customer, ['status' => 'past_due', 'current_period_end' => now()->subDay()]);
    createTransaction($customer, ['account_number' => '0722000111', 'status' => 'failed', 'subscription_id' => $subscription->id]);

    app(DunningService::class)->processAll();

    expect($this->driver->payloads)->toHaveCount(1)
        ->and($this->driver->payloads[0]['phone'])->toBe('0722000111');
});

it('fills in the phone for charge(), keeps an explicit one and skips non-mobile accounts', function () {
    $customer = createUser();

    $customer->charge(['amount' => 10, 'account_number' => '0733000222']);
    $customer->charge(['amount' => 10, 'account_number' => 'ACC-9', 'phone' => '0744000333']);
    $customer->charge(['amount' => 10, 'account_number' => '1234567890', 'account_type' => 'bank']);

    expect($this->driver->payloads[0]['phone'])->toBe('0733000222')
        ->and($this->driver->payloads[1]['phone'])->toBe('0744000333')
        ->and($this->driver->payloads[2])->not->toHaveKey('phone');
});
