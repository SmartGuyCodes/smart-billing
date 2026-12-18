<?php

use Illuminate\Support\Carbon;
use SmartGuyCodes\Billing\Services\DunningService;
use SmartGuyCodes\Billing\Services\PaymentService;

beforeEach(function () {
    Carbon::setTestNow('2026-12-18 00:05:00');
    $this->driver   = $this->fakeDriver();
    $this->customer = withPaymentMethod(createUser());
    $this->payments = app(PaymentService::class);
});

it('moves a rejected renewal to past_due and hands it to dunning', function () {
    $subscription = createSubscription($this->customer, ['current_period_end' => '2026-12-17 23:00:00']);

    $this->artisan('billing:renewals')->assertSuccessful();
    $this->payments->handleCallback(['checkout' => 'ws_CO_FAKE_1', 'status' => 'failed'], 'mpesa');

    $subscription->refresh();
    expect($subscription->status)->toBe('past_due')
        ->and($subscription->last_failed_at->toDateTimeString())->toBe('2026-12-18 00:05:00')
        ->and($subscription->retry_count)->toBe(0);

    // The next night, renewals leave it alone and dunning retries after its 1-day interval.
    Carbon::setTestNow('2026-12-19 02:00:00');
    $this->artisan('billing:renewals')->assertSuccessful();
    expect($this->driver->payloads)->toHaveCount(1);

    app(DunningService::class)->processAll();
    expect($this->driver->payloads)->toHaveCount(2)
        ->and($subscription->fresh()->retry_count)->toBe(1);
});

it('moves a rejected trial conversion to past_due', function () {
    $subscription = createSubscription($this->customer, ['status' => 'trialing', 'current_period_end' => '2026-12-17 23:00:00']);

    $this->artisan('billing:renewals')->assertSuccessful();
    $this->payments->handleCallback(['checkout' => 'ws_CO_FAKE_1', 'status' => 'failed'], 'mpesa');

    expect($subscription->fresh()->status)->toBe('past_due');
});

it('keeps access when a mid-period payment fails', function () {
    $subscription = createSubscription($this->customer, ['current_period_end' => '2027-01-10 00:00:00']);

    $this->customer->charge(['amount' => 999, 'account_number' => '0712345678', 'subscription_id' => $subscription->id]);
    $this->payments->handleCallback(['checkout' => 'ws_CO_FAKE_1', 'status' => 'failed'], 'mpesa');

    $subscription->refresh();
    expect($subscription->status)->toBe('active')
        ->and($subscription->last_failed_at)->toBeNull();
});

it('leaves dunning state alone when a dunning retry fails', function () {
    $subscription = createSubscription($this->customer, [
        'status'             => 'past_due',
        'current_period_end' => '2026-12-10 00:00:00',
        'retry_count'        => 1,
        'last_failed_at'     => '2026-12-14 00:00:00',
    ]);

    app(DunningService::class)->processAll();   // retry #2: its 3-day interval has passed
    $this->payments->handleCallback(['checkout' => 'ws_CO_FAKE_1', 'status' => 'failed'], 'mpesa');

    $subscription->refresh();
    expect($subscription->status)->toBe('past_due')
        ->and($subscription->retry_count)->toBe(2);
});
