<?php

use Illuminate\Database\Eloquent\Model;
use SmartGuyCodes\Billing\Models\BillingInvoice;
use SmartGuyCodes\Billing\Models\BillingPlan;
use SmartGuyCodes\Billing\Models\BillingSubscription;
use SmartGuyCodes\Billing\Models\BillingTransaction;
use SmartGuyCodes\Billing\Tests\Fixtures\User;
use SmartGuyCodes\Billing\Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit');

// -------------------------------------------------------------------------
// Factories
// -------------------------------------------------------------------------

function createUser(array $attributes = []): User
{
    return User::create(array_merge(['name' => 'Wanjiru', 'email' => 'wanjiru@example.test'], $attributes));
}

/** Give a billable a default mobile payment method. */
function withPaymentMethod(Model $billable, string $phone = '0712345678'): Model
{
    $billable->billingPaymentMethods()->create([
        'type'           => 'mobile',
        'account_number' => $phone,
        'driver'         => 'mpesa',
        'is_default'     => true,
    ]);

    return $billable;
}

function createPlan(array $attributes = []): BillingPlan
{
    static $n = 0;
    $n++;

    return BillingPlan::create(array_merge([
        'name'       => "Plan {$n}",
        'slug'       => "plan-{$n}",
        'price'      => 999,
        'interval'   => 'monthly',
        'trial_days' => 0,
        'is_active'  => true,
    ], $attributes));
}

function createSubscription(Model $billable, array $attributes = []): BillingSubscription
{
    $planId = $attributes['plan_id'] ?? createPlan()->id;

    return BillingSubscription::create(array_merge([
        'billable_id'          => $billable->getKey(),
        'billable_type'        => $billable::class,
        'plan_id'              => $planId,
        'status'               => 'active',
        'current_period_start' => now()->subMonth(),
        'current_period_end'   => now()->addDay(),
    ], $attributes));
}

function createTransaction(Model $billable, array $attributes = []): BillingTransaction
{
    static $n = 0;
    $n++;

    return BillingTransaction::create(array_merge([
        'reference_no'   => "TXN-TEST-{$n}",
        'account_number' => '0712345678',
        'account_type'   => 'mobile',
        'amount'         => 999,
        'status'         => 'pending',
        'driver'         => 'mpesa',
        'billable_id'    => $billable->getKey(),
        'billable_type'  => $billable::class,
    ], $attributes));
}

function createInvoice(Model $billable, array $attributes = []): BillingInvoice
{
    static $n = 0;
    $n++;

    return BillingInvoice::create(array_merge([
        'invoice_number' => "INV-TEST-{$n}",
        'billable_id'    => $billable->getKey(),
        'billable_type'  => $billable::class,
        'status'         => 'unpaid',
        'amount'         => 10000,
        'tax'            => 0,
        'total'          => 10000,
    ], $attributes));
}

// -------------------------------------------------------------------------
// M-Pesa STK callback fixtures (the shape Safaricom POSTs)
// -------------------------------------------------------------------------

function stkSuccessCallback(string $checkoutRequestId, string $receipt = 'RCPT000001', int $amount = 999): array
{
    return ['Body' => ['stkCallback' => [
        'MerchantRequestID' => '29115-34620561-1',
        'CheckoutRequestID' => $checkoutRequestId,
        'ResultCode'        => 0,
        'ResultDesc'        => 'The service request is processed successfully.',
        'CallbackMetadata'  => ['Item' => [
            ['Name' => 'Amount',             'Value' => $amount],
            ['Name' => 'MpesaReceiptNumber', 'Value' => $receipt],
            ['Name' => 'TransactionDate',    'Value' => 20261218120000],
            ['Name' => 'PhoneNumber',        'Value' => 254712345678],
        ]],
    ]]];
}

function stkFailedCallback(string $checkoutRequestId, int $resultCode = 1032): array
{
    return ['Body' => ['stkCallback' => [
        'MerchantRequestID' => '29115-34620561-1',
        'CheckoutRequestID' => $checkoutRequestId,
        'ResultCode'        => $resultCode,
        'ResultDesc'        => 'Request cancelled by user',
    ]]];
}
