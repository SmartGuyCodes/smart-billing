<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use SmartGuyCodes\Billing\Events\DunningAttempted;
use SmartGuyCodes\Billing\Events\SubscriptionSuspended;
use SmartGuyCodes\Billing\Models\BillingSubscription;
use SmartGuyCodes\Billing\Services\DunningService;

// Retry intervals are [1, 3, 7] days, 3 retries, 3 grace days (see TestCase).

beforeEach(function () {
    Carbon::setTestNow('2026-12-18 12:00:00');
    $this->driver  = $this->fakeDriver();
    $this->dunning = app(DunningService::class);
});

function pastDue(int $retryCount, ?string $lastFailedAt): BillingSubscription
{
    $customer     = createUser();
    $subscription = createSubscription($customer, [
        'status'             => 'past_due',
        'retry_count'        => $retryCount,
        'last_failed_at'     => $lastFailedAt,
        'current_period_end' => now()->subDay(),
    ]);
    createTransaction($customer, ['status' => 'failed', 'subscription_id' => $subscription->id]);

    return $subscription;
}

it('retries once the interval has passed', function () {
    $subscription = pastDue(0, '2026-12-16 12:00:00');    // 2 days ago, needs 1

    $this->dunning->processAll();

    expect($this->driver->payloads)->toHaveCount(1)
        ->and($subscription->fresh()->retry_count)->toBe(1);
});

it('waits until the interval has passed', function () {
    pastDue(0, '2026-12-18 00:00:00');                    // 12 hours ago, needs 1 day
    pastDue(1, '2026-12-16 12:00:00');                    // 2 days ago, needs 3

    $this->dunning->processAll();

    expect($this->driver->payloads)->toBeEmpty();
});

it('runs the second retry after three days', function () {
    pastDue(1, '2026-12-15 11:00:00');

    $this->dunning->processAll();

    expect($this->driver->payloads)->toHaveCount(1);
});

it('reads last_failed_at as a date', function () {
    $subscription = pastDue(0, '2026-12-16 12:00:00')->fresh();

    expect($subscription->last_failed_at)->toBeInstanceOf(\Carbon\CarbonInterface::class)
        ->and($subscription->last_failed_at->format('d M Y H:i'))->toBe('16 Dec 2026 12:00');
});

it('charges a payment method added after the failure', function () {
    $customer     = createUser();
    $subscription = createSubscription($customer, ['status' => 'past_due', 'current_period_end' => now()->subDay()]);
    createTransaction($customer, ['account_number' => '0700000000', 'status' => 'failed', 'subscription_id' => $subscription->id]);
    withPaymentMethod($customer, '0799999999');

    $this->dunning->processAll();

    expect($this->driver->payloads)->toHaveCount(1)
        ->and($this->driver->payloads[0]['phone'])->toBe('0799999999');
});

it('eventually suspends a subscription with no payment method', function () {
    Event::fake([DunningAttempted::class, SubscriptionSuspended::class]);
    Carbon::setTestNow('2026-12-01 00:05:00');

    $subscription = createSubscription(createUser(), ['status' => 'trialing', 'current_period_end' => now()->subMinute()]);
    $this->artisan('billing:renewals')->assertSuccessful();
    expect($subscription->fresh()->status)->toBe('past_due');

    // Three counted attempts, then suspension on the run after the last one.
    foreach (['2026-12-01 02:00', '2026-12-02 02:00', '2026-12-05 02:00', '2026-12-12 02:00', '2026-12-13 02:00'] as $night) {
        Carbon::setTestNow($night);
        $this->dunning->processAll();
    }

    $subscription->refresh();
    expect($subscription->status)->toBe('suspended')
        ->and($subscription->retry_count)->toBe(3)
        ->and($this->driver->payloads)->toBeEmpty();
    Event::assertDispatchedTimes(DunningAttempted::class, 3);
    Event::assertDispatched(DunningAttempted::class, fn ($e) => $e->result->message === 'No payment method on file.');
    Event::assertDispatched(SubscriptionSuspended::class);
});
