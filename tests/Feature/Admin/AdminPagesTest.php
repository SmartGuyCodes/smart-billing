<?php

use SmartGuyCodes\Billing\Tests\Fixtures\User;

beforeEach(function () {
    $this->admin = createUser(['is_admin' => true]);

    $customer           = createUser(['email' => 'customer@example.test']);
    $this->plan         = createPlan();
    $this->subscription = createSubscription($customer, ['plan_id' => $this->plan->id, 'last_failed_at' => now()->subDay()]);
    $this->transaction  = createTransaction($customer, ['subscription_id' => $this->subscription->id]);
    $this->invoice      = createInvoice($customer, ['subscription_id' => $this->subscription->id]);
});

it('renders every admin page', function (string $route, ?string $model) {
    $parameter = $model ? [$this->{$model}] : [];

    $this->actingAs($this->admin)
        ->get(route($route, $parameter))
        ->assertOk()
        ->assertSee('id="billing-theme-toggle"', false);
})->with([
    'dashboard'           => ['billing.admin.dashboard', null],
    'plans'               => ['billing.admin.plans.index', null],
    'plan add'            => ['billing.admin.plans.add', null],
    'plan create'         => ['billing.admin.plans.create', null],
    'plan edit'           => ['billing.admin.plans.edit', 'plan'],
    'subscriptions'       => ['billing.admin.subscriptions.index', null],
    'subscription detail' => ['billing.admin.subscriptions.show', 'subscription'],
    'transactions'        => ['billing.admin.transactions.index', null],
    'transaction detail'  => ['billing.admin.transactions.show', 'transaction'],
    'invoices'            => ['billing.admin.invoices.index', null],
    'invoice detail'      => ['billing.admin.invoices.show', 'invoice'],
    'settings'            => ['billing.admin.settings.index', null],
]);

it('keeps non-admins out', function () {
    $this->actingAs(createUser(['email' => 'nobody@example.test']))
        ->get(route('billing.admin.dashboard'))
        ->assertForbidden();
});

it('starts in the configured theme, with one theme script', function (string $configured) {
    config(['billing.admin.theme' => $configured]);

    $html = $this->actingAs($this->admin)->get(route('billing.admin.dashboard'))->assertOk()->getContent();

    expect(substr_count($html, "localStorage.getItem('billing-admin-theme')"))->toBe(1)
        ->and($html)->toContain('|| "' . $configured . '";')
        ->and(substr_count($html, '[data-theme="light"] {'))->toBe(1);
})->with(['system', 'dark', 'light']);
