<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use SmartGuyCodes\Billing\Notifications\RenewalReminderNotification;
use SmartGuyCodes\Billing\Services\PaymentService;

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $this->driver   = $this->fakeDriver();
    $this->customer = withPaymentMethod(createUser());
});

it('makes the trial the first period', function () {
    $subscription = $this->customer->subscribeTo(createPlan(['trial_days' => 14]));

    expect($subscription->status)->toBe('trialing')
        ->and($subscription->trial_ends_at->toDateTimeString())->toBe('2026-12-15 09:00:00')
        ->and($subscription->current_period_start->toDateTimeString())->toBe('2026-12-01 09:00:00')
        ->and($subscription->current_period_end->toDateTimeString())->toBe('2026-12-15 09:00:00');
});

it('starts a plan without a trial as an active first period', function () {
    $subscription = $this->customer->subscribeTo(createPlan());

    expect($subscription->status)->toBe('active')
        ->and($subscription->trial_ends_at)->toBeNull()
        ->and($subscription->current_period_end->toDateTimeString())->toBe('2027-01-01 09:00:00');
});

it('does not charge a trial that is still running', function () {
    $this->customer->subscribeTo(createPlan(['trial_days' => 14]));

    Carbon::setTestNow('2026-12-14 09:00:00');
    $this->artisan('billing:renewals')->assertSuccessful();

    expect($this->driver->payloads)->toBeEmpty();
});

it('charges the plan price when the trial ends and activates on payment', function () {
    $subscription = $this->customer->subscribeTo(createPlan(['trial_days' => 14, 'price' => 999]));

    Carbon::setTestNow('2026-12-15 10:00:00');
    $this->artisan('billing:renewals')->assertSuccessful();

    expect($this->driver->payloads)->toHaveCount(1)
        ->and((float) $this->driver->payloads[0]['amount'])->toBe(999.0)
        ->and($this->driver->payloads[0]['subscription_id'])->toBe($subscription->id);

    app(PaymentService::class)->handleCallback(['checkout' => 'ws_CO_FAKE_1'], 'mpesa');

    $subscription->refresh();
    expect($subscription->status)->toBe('active')
        ->and($subscription->current_period_start->toDateTimeString())->toBe('2026-12-15 09:00:00')
        ->and($subscription->current_period_end->toDateTimeString())->toBe('2027-01-15 09:00:00');
});

it('moves a trial with no payment method to past_due', function () {
    $subscription = createUser(['email' => 'nomethod@example.test'])->subscribeTo(createPlan(['trial_days' => 14]));

    Carbon::setTestNow('2026-12-16 09:00:00');
    $this->artisan('billing:renewals')->assertSuccessful();

    expect($subscription->fresh()->status)->toBe('past_due');
});

it('reminds a customer before their trial ends', function () {
    Notification::fake();
    $this->customer->subscribeTo(createPlan(['trial_days' => 14]));

    Carbon::setTestNow('2026-12-12 08:00:00');
    $this->artisan('billing:reminders')->assertSuccessful();

    Notification::assertSentTo($this->customer, RenewalReminderNotification::class, fn ($n) => $n->daysUntilRenewal === 3);
});

it('ends access at the end of the trial when a trial is cancelled', function () {
    $subscription = $this->customer->subscribeTo(createPlan(['trial_days' => 14]));

    $subscription->cancel();

    expect($subscription->fresh()->ends_at->toDateTimeString())->toBe('2026-12-15 09:00:00');
});
