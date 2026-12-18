<?php

namespace SmartGuyCodes\Billing\Tests\Fixtures;

use SmartGuyCodes\Billing\Contracts\PaymentDriver;
use SmartGuyCodes\Billing\Support\PaymentResult;

/**
 * Records the payloads it is asked to charge and answers like M-Pesa:
 * initiate() returns a pending result with checkout id "ws_CO_FAKE_<n>".
 *
 * handleCallback() takes a simplified payload:
 *   ['checkout' => 'ws_CO_FAKE_1', 'status' => 'completed'|'failed']
 */
class FakeDriver implements PaymentDriver
{
    /** @var array<int, array> */
    public array $payloads = [];

    public function initiate(array $payload): PaymentResult
    {
        $this->payloads[] = $payload;
        $n = count($this->payloads);

        return PaymentResult::pending([
            'reference'           => "FAKE-{$n}",
            'gateway_ref'         => "MREQ_FAKE_{$n}",
            'checkout_request_id' => "ws_CO_FAKE_{$n}",
            'amount'              => $payload['amount'] ?? null,
        ]);
    }

    public function verify(string $reference): PaymentResult
    {
        return PaymentResult::pending(['reference' => $reference]);
    }

    public function handleCallback(array $payload): PaymentResult
    {
        $checkout = $payload['checkout'];

        if (($payload['status'] ?? 'completed') === 'failed') {
            return PaymentResult::failed($checkout, 'Request cancelled by user');
        }

        return PaymentResult::success([
            'reference'           => $checkout,
            'checkout_request_id' => $checkout,
            'gateway_ref'         => 'RCPT' . strtoupper(substr(md5($checkout), 0, 6)),
        ]);
    }

    public function refund(string $reference, float $amount): PaymentResult
    {
        return PaymentResult::failed($reference, 'Refunds are not faked.');
    }

    public function driverName(): string
    {
        return 'mpesa';
    }

    public function validateConfig(): void {}
}
