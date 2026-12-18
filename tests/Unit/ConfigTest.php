<?php

use SmartGuyCodes\Billing\BillingServiceProvider;
use SmartGuyCodes\Billing\Support\PaymentResult;
use SmartGuyCodes\Billing\Support\ReferenceGenerator;

it('prefixes transaction references from billing.reference.prefix', function () {
    config(['billing.reference.prefix' => 'acme']);

    expect(ReferenceGenerator::generate())->toMatch('/^ACME-\d{12}-[A-Z0-9]{4}$/')
        ->and(ReferenceGenerator::generate('mpe'))->toStartWith('MPE-');
});

it('prefixes invoice numbers from billing.invoice.prefix', function () {
    config(['billing.invoice.prefix' => 'bill']);

    expect(ReferenceGenerator::generateInvoice())->toMatch('/^BILL-' . now()->year . '-\d{5}$/');
});

it('defaults a result currency to billing.currency', function () {
    config(['billing.currency' => 'UGX']);

    expect(PaymentResult::pending(['reference' => 'R'])->currency)->toBe('UGX')
        ->and(PaymentResult::success(['reference' => 'R', 'currency' => 'KES'])->currency)->toBe('KES');
});

it('registers the billing log channel at the configured level', function () {
    config(['logging.channels.billing' => null, 'billing.log_level' => 'warning']);

    $this->app->register(BillingServiceProvider::class, force: true);

    expect(config('logging.channels.billing.level'))->toBe('warning');
});
