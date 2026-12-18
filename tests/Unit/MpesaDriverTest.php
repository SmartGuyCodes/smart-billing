<?php

use SmartGuyCodes\Billing\Drivers\MpesaDriver;

beforeEach(function () {
    $this->driver = new MpesaDriver(config('billing.drivers.mpesa'));
});

it('fails cleanly instead of throwing when there is no phone', function () {
    $result = $this->driver->initiate(['amount' => 10, 'account_number' => 'ACC']);

    expect($result->isFailed())->toBeTrue()
        ->and($result->message)->toBe('A phone number is required for M-Pesa payments.');
});

it('reads a successful STK callback', function () {
    $result = $this->driver->handleCallback(stkSuccessCallback('ws_CO_1', 'RCPT1', 1500));

    expect($result->isCompleted())->toBeTrue()
        ->and($result->reference)->toBe('ws_CO_1')
        ->and($result->checkoutRequestId)->toBe('ws_CO_1')
        ->and($result->gatewayRef)->toBe('RCPT1')
        ->and($result->amount)->toBe(1500.0);
});

it('reads a failed STK callback', function () {
    $result = $this->driver->handleCallback(stkFailedCallback('ws_CO_2', 1032));

    expect($result->isFailed())->toBeTrue()
        ->and($result->reference)->toBe('ws_CO_2')
        ->and($result->message)->toBe('Request cancelled by user');
});
