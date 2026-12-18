<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use SmartGuyCodes\Billing\Drivers\MpesaDriver;
use SmartGuyCodes\Billing\Services\PaymentService;

// Refunds go through the real MpesaDriver with a Guzzle mock handler in
// place of Safaricom. An unexpected HTTP call fails the test: the mock's
// queue is empty unless a test adds a response.

/** A throwaway self-signed certificate standing in for Safaricom's. */
function testCertificate(): string
{
    $key  = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'billing-test'], $key), null, $key, 1);
    openssl_x509_export($cert, $pem);

    $path = tempnam(sys_get_temp_dir(), 'billing-cert-');
    file_put_contents($path, $pem);

    return $path;
}

function reversalResult(string $conversationId, string|int $code = 0, string $desc = 'The service request is processed successfully.'): array
{
    return ['Result' => [
        'ResultType'               => 0,
        'ResultCode'               => $code,
        'ResultDesc'               => $desc,
        'OriginatorConversationID' => 'ORIG-' . $conversationId,
        'ConversationID'           => $conversationId,
        'TransactionID'            => 'RVSL' . strtoupper(substr(md5($conversationId), 0, 6)),
    ]];
}

beforeEach(function () {
    config([
        'billing.drivers.mpesa.initiator_name'     => 'apiop',
        'billing.drivers.mpesa.initiator_password' => 'secret',
        'billing.drivers.mpesa.certificate_path'   => testCertificate(),
        'billing.drivers.mpesa.b2c_result_url'     => 'https://app.test/api/webhooks/mobile/b2c/result',
        'billing.drivers.mpesa.b2c_timeout_url'    => 'https://app.test/api/webhooks/mobile/b2c/timeout',
    ]);

    Cache::put('billing.mpesa.token', 'test-token', 3500);

    $this->mock     = new MockHandler();
    $this->requests = [];
    $stack          = HandlerStack::create($this->mock);
    $stack->push(Middleware::history($this->requests));

    // Resolve the driver lazily, so tests can change the config first.
    $manager = app('billing');
    $manager->forgetDrivers();
    $manager->extend('mpesa', fn () => new MpesaDriver(config('billing.drivers.mpesa'), new Client(['handler' => $stack])));

    $this->payments = app(PaymentService::class);
    $this->paid     = createTransaction(createUser(), [
        'status'      => 'completed',
        'amount'      => 1500.75,
        'gateway_ref' => 'SLI4ABC123',
        'meta'        => ['Body' => ['stkCallback' => []]],
    ]);

    $this->acceptReversal = fn (string $conversationId = 'AG_20261218_REV1') => $this->mock->append(new Response(200, [], json_encode([
        'OriginatorConversationID' => 'ORIG-' . $conversationId,
        'ConversationID'           => $conversationId,
        'ResponseCode'             => '0',
        'ResponseDescription'      => 'Accept the service request successfully.',
    ])));
});

afterEach(fn () => Carbon::setTestNow());

it('sends a reversal for the M-Pesa receipt and waits for the result', function () {
    ($this->acceptReversal)();

    $result = $this->payments->refund($this->paid);

    expect($result->isPending())->toBeTrue()
        ->and($this->requests)->toHaveCount(1);

    $request = $this->requests[0]['request'];
    $body    = json_decode((string) $request->getBody(), true);

    expect((string) $request->getUri())->toEndWith('/mpesa/reversal/v1/request')
        ->and($body['Initiator'])->toBe('apiop')
        ->and($body['SecurityCredential'])->not->toBeEmpty()
        ->and($body['TransactionID'])->toBe('SLI4ABC123')
        ->and($body['Amount'])->toBe(1500)
        ->and($body['ResultURL'])->toBe('https://app.test/api/webhooks/mobile/b2c/result')
        ->and($body['QueueTimeOutURL'])->toBe('https://app.test/api/webhooks/mobile/b2c/timeout');

    $paid = $this->paid->fresh();
    expect($paid->status)->toBe('completed')
        ->and($paid->meta['refund']['status'])->toBe('pending')
        ->and($paid->meta['refund']['conversation_id'])->toBe('AG_20261218_REV1')
        ->and($paid->meta)->toHaveKey('Body');
});

it('marks the payment refunded when Safaricom confirms the reversal, once', function () {
    ($this->acceptReversal)();
    $this->payments->refund($this->paid);

    $this->postJson('/api/webhooks/mobile/b2c/result', reversalResult('AG_20261218_REV1'))
        ->assertOk()
        ->assertJson(['ResultCode' => 0]);

    $paid = $this->paid->fresh();
    expect($paid->status)->toBe('refunded')
        ->and($paid->meta['refund']['status'])->toBe('completed')
        ->and($paid->meta['refund']['receipt'])->toStartWith('RVSL');

    // A repeated result is ignored.
    $settledAt = $paid->meta['refund']['settled_at'];
    $this->postJson('/api/webhooks/mobile/b2c/result', reversalResult('AG_20261218_REV1'))->assertOk();
    expect($this->paid->fresh()->meta['refund']['settled_at'])->toBe($settledAt);
});

it('keeps the payment when Safaricom rejects the reversal', function () {
    ($this->acceptReversal)();
    $this->payments->refund($this->paid);

    // "R000002" would read as 0 (success) if compared as an integer.
    $this->postJson('/api/webhooks/mobile/b2c/result', reversalResult('AG_20261218_REV1', 'R000002', 'The OriginalTransactionID is invalid.'))
        ->assertOk();

    $paid = $this->paid->fresh();
    expect($paid->status)->toBe('completed')
        ->and($paid->meta['refund']['status'])->toBe('failed')
        ->and($paid->meta['refund']['message'])->toBe('The OriginalTransactionID is invalid.');
});

it('ignores a result for an unknown or missing conversation id', function () {
    ($this->acceptReversal)();
    $this->payments->refund($this->paid);

    $this->postJson('/api/webhooks/mobile/b2c/result', reversalResult('AG_SOMEONE_ELSE'))->assertOk();
    $this->postJson('/api/webhooks/mobile/b2c/result', reversalResult(''))->assertOk();
    $this->postJson('/api/webhooks/mobile/b2c/result', [])->assertOk();

    expect($this->paid->fresh()->meta['refund']['status'])->toBe('pending');
});

it('refuses a second refund while one is pending, and allows it after an hour', function () {
    ($this->acceptReversal)();
    $this->payments->refund($this->paid);

    $again = $this->payments->refund($this->paid->fresh());
    expect($again->isFailed())->toBeTrue()
        ->and($again->message)->toBe('A refund for this payment is already waiting for confirmation.')
        ->and($this->requests)->toHaveCount(1);

    Carbon::setTestNow(now()->addMinutes(61));
    Cache::put('billing.mpesa.token', 'test-token', 3500); // the old one expired too
    ($this->acceptReversal)('AG_20261218_REV2');

    expect($this->payments->refund($this->paid->fresh())->isPending())->toBeTrue()
        ->and($this->paid->fresh()->meta['refund']['conversation_id'])->toBe('AG_20261218_REV2');
});

it('only refunds completed payments, up to the amount paid', function () {
    $pending = createTransaction(createUser(['email' => 'other@example.test']), ['status' => 'pending', 'gateway_ref' => 'X1']);

    expect($this->payments->refund($pending)->message)->toBe('Only completed payments can be refunded.')
        ->and($this->payments->refund($this->paid, 2000)->message)->toBe('The refund must be more than 0 and no more than the payment.')
        ->and($this->requests)->toBeEmpty();
});

it('explains what is missing instead of crashing', function (string $key, ?string $value, string $message) {
    config(["billing.drivers.mpesa.{$key}" => $value]);

    $result = $this->payments->refund($this->paid);

    expect($result->isFailed())->toBeTrue()
        ->and($result->message)->toBe($message)
        ->and($this->paid->fresh()->status)->toBe('completed')
        ->and($this->requests)->toBeEmpty();
})->with([
    'no certificate'       => ['certificate_path', null, 'Refunds need MPESA_CERT_PATH to be set.'],
    'missing certificate'  => ['certificate_path', '/nonexistent/cert.cer', "M-Pesa: the certificate at MPESA_CERT_PATH can't be read."],
    'invalid certificate'  => ['certificate_path', __FILE__, "M-Pesa: the file at MPESA_CERT_PATH isn't a valid public certificate."],
    'no initiator'         => ['initiator_name', null, 'Refunds need MPESA_INITIATOR_NAME to be set.'],
    'no result URL'        => ['b2c_result_url', null, 'Refunds need MPESA_B2C_RESULT_URL to be set.'],
]);

it('shows the refund status on the admin transaction page', function () {
    ($this->acceptReversal)();
    $this->payments->refund($this->paid);

    $this->actingAs(createUser(['email' => 'admin@example.test', 'is_admin' => true]))
        ->get(route('billing.admin.transactions.show', $this->paid))
        ->assertOk()
        ->assertSee('Refund')
        ->assertSee('Pending · KSh 1,500.75');
});
