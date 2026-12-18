<?php

beforeEach(function () {
    $this->user    = createUser();
    $this->live    = createPlan(['slug' => 'live', 'trial_days' => 14]);
    $this->retired = createPlan(['slug' => 'retired', 'is_active' => false]);
});

it('subscribes to an active plan by slug or by id', function (string $key) {
    $plan = $key === 'id' ? (string) $this->live->id : 'live';

    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.subscribe'), ['plan' => $plan])
        ->assertCreated()
        ->assertJsonPath('subscription.plan_id', $this->live->id);
})->with(['slug', 'id']);

it('refuses an inactive plan by slug or by id', function (string $key) {
    $plan = $key === 'id' ? (string) $this->retired->id : 'retired';

    $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.subscribe'), ['plan' => $plan])
        ->assertNotFound();
})->with(['slug', 'id']);

it('ignores a client-chosen trial length', function () {
    $response = $this->actingAs($this->user, 'sanctum')
        ->postJson(route('billing.api.subscribe'), ['plan' => 'live', 'trial_days' => 36500])
        ->assertCreated();

    expect(substr($response->json('subscription.trial_ends_at'), 0, 10))->toBe(now()->addDays(14)->toDateString());
});

it('requires authentication', function () {
    $this->postJson(route('billing.api.subscribe'), ['plan' => 'live'])->assertUnauthorized();
});
