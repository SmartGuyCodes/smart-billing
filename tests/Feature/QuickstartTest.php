<?php

use SmartGuyCodes\Billing\Models\BillingPlan;

// Keep in step with the Quickstart in README.md: steps 4 and 5, as written there.

it('runs the README quickstart', function () {
    $driver = $this->fakeDriver();
    $user   = createUser();

    BillingPlan::create(['name' => 'Pro', 'slug' => 'pro', 'price' => 2999, 'interval' => 'monthly']);

    $result = $user->charge(['amount' => 2999, 'account_number' => '0712345678']);
    expect($result->isPending())->toBeTrue()
        ->and($driver->payloads[0]['phone'])->toBe('0712345678');

    $subscription = $user->subscribeTo('pro');
    expect($subscription->status)->toBe('active')
        ->and($user->subscribedTo('pro'))->toBeTrue();
});

it('installs with billing:install', function () {
    // The installer publishes into Testbench's skeleton app under vendor/.
    // Remove the copies afterwards: a leftover config/billing.php would
    // override the package's own config in every later test run.
    $published = [config_path('billing.php'), database_path('migrations/2026_04_06_000001_create_billing_tables.php')];

    try {
        $this->artisan('billing:install')
            ->expectsConfirmation('Seed sample plans (Starter / Pro / Enterprise)?', 'yes')
            ->assertSuccessful();

        expect(BillingPlan::pluck('slug')->all())->toContain('starter', 'pro', 'enterprise');
    } finally {
        array_map(fn (string $file) => @unlink($file), $published);
    }
});
