<?php

use SmartGuyCodes\Billing\Tests\Fixtures\Team;

it("lists only the user's own invoices, not a team's with the same id", function () {
    $user = createUser();
    $team = Team::create(['name' => 'Acme']);

    $mine   = createInvoice($user);
    $theirs = createInvoice($team);

    $this->actingAs($user, 'sanctum')
        ->getJson(route('billing.api.invoices.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->id);

    $this->actingAs($user, 'sanctum')->getJson(route('billing.api.invoices.show', $mine->id))->assertOk();
    $this->actingAs($user, 'sanctum')->getJson(route('billing.api.invoices.show', $theirs->id))->assertNotFound();
});
