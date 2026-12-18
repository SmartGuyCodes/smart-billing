<?php

use SmartGuyCodes\Billing\Tests\Fixtures\Team;

beforeEach(function () {
    $this->driver = $this->fakeDriver();
    $this->user   = createUser();
});

function pay(array $body): array
{
    return array_merge(['account_number' => '0712345678', 'account_type' => 'mobile', 'transaction_type' => 'income'], $body);
}

it("hides another billable type's transaction with the same id", function () {
    $team = Team::create(['name' => 'Acme']);
    expect($team->id)->toBe($this->user->id);

    createTransaction($team, ['reference_no' => 'TEAM-TXN']);
    createTransaction($this->user, ['reference_no' => 'USER-TXN']);

    $this->actingAs($this->user, 'sanctum')->getJson(route('billing.api.transaction.status', 'TEAM-TXN'))->assertNotFound();
    $this->actingAs($this->user, 'sanctum')->postJson(route('billing.api.transaction.verify', 'TEAM-TXN'))->assertNotFound();
    $this->actingAs($this->user, 'sanctum')->getJson(route('billing.api.transaction.status', 'USER-TXN'))
        ->assertOk()
        ->assertJsonPath('reference_no', 'USER-TXN');
    $this->actingAs($this->user, 'sanctum')->postJson(route('billing.api.transaction.verify', 'USER-TXN'))->assertOk();
});

it("refuses to pay against someone else's subscription or invoice", function () {
    $other = createUser(['email' => 'other@example.test']);

    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['amount' => 1, 'subscription_id' => createSubscription($other)->id]))
        ->assertNotFound();
    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['amount' => 1, 'invoice_id' => createInvoice($other)->id]))
        ->assertNotFound();

    expect($this->driver->payloads)->toBeEmpty();
});

it('takes the amount from the plan or invoice, not the client', function () {
    $subscription = createSubscription($this->user, ['plan_id' => createPlan(['price' => 2999])->id]);
    $invoice      = createInvoice($this->user, ['total' => 10000]);

    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['amount' => 1, 'subscription_id' => $subscription->id]))
        ->assertOk();
    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['amount' => 1, 'invoice_id' => $invoice->id]))
        ->assertOk();
    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['subscription_id' => $subscription->id]))
        ->assertOk();

    expect((float) $this->driver->payloads[0]['amount'])->toBe(2999.0)
        ->and((float) $this->driver->payloads[1]['amount'])->toBe(10000.0)
        ->and((float) $this->driver->payloads[2]['amount'])->toBe(2999.0);
});

it('refuses to pay an invoice that is already paid', function () {
    $invoice = createInvoice($this->user, ['status' => 'paid']);

    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['invoice_id' => $invoice->id]))
        ->assertUnprocessable();
});

it('still requires an amount for a plain payment', function () {
    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay([]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['amount' => 250]))
        ->assertOk();

    expect((float) $this->driver->payloads[0]['amount'])->toBe(250.0);
});

it('always records API payments as income', function () {
    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['amount' => 100, 'transaction_type' => 'expense']))
        ->assertOk();

    expect($this->user->billingTransactions()->value('transaction_type'))->toBe('income');
});

it('rejects a driver that is not set up', function (string $driver) {
    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['amount' => 100, 'driver' => $driver]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['driver' => 'This payment method is not available.']);

    expect($this->driver->payloads)->toBeEmpty();
})->with(['stripe', 'flutterwave', 'nonsense']);

it('accepts a driver that is set up', function () {
    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.pay'), pay(['amount' => 100, 'driver' => 'mpesa']))
        ->assertOk();

    expect($this->driver->payloads)->toHaveCount(1);
});
