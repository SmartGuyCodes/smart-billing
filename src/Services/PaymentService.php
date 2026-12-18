<?php

namespace SmartGuyCodes\Billing\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use SmartGuyCodes\Billing\Events\PaymentCompleted;
use SmartGuyCodes\Billing\Events\PaymentFailed;
use SmartGuyCodes\Billing\Events\PaymentInitiated;
use SmartGuyCodes\Billing\Events\SubscriptionRenewed;
use SmartGuyCodes\Billing\Models\BillingInvoice;
use SmartGuyCodes\Billing\Models\BillingTransaction;
use SmartGuyCodes\Billing\Support\PaymentResult;
use SmartGuyCodes\Billing\Support\ReferenceGenerator;

class PaymentService
{
    public function __construct(protected BillingManager $manager) {}

    /**
     * Initiate a payment for a billable model.
     *
     * $payload = [
     *   'phone'          => '0712345678',       // for M-Pesa
     *   'amount'         => 999.00,
     *   'account_number' => '0712345678',       // mobile/bank/card
     *   'account_type'   => 'mobile',           // mobile|bank|card
     *   'transaction_type' => 'income',         // income|expense
     *   'description'    => 'Starter plan - Jan 2025',
     *   'driver'         => 'mpesa',            // optional override
     *   'subscription_id'=> 3,                  // optional
     *   'invoice_id'     => 7,                  // optional
     *   'client_no'      => 'CLT-001',          // optional client identifier
     * ]
     */
    public function initiate(Model $billable, array $payload): PaymentResult
    {
        // Mobile-money drivers charge a phone number, and for a mobile account
        // the account number is that phone. Renewals, dunning retries and
        // charge() only pass account_number, so fill phone in for them.
        if (empty($payload['phone']) && ($payload['account_type'] ?? 'mobile') === 'mobile') {
            $payload['phone'] = $payload['account_number'] ?? null;
        }

        $driver  = $this->manager->driver($payload['driver'] ?? null);
        $reference = ReferenceGenerator::generate();

        // Create the transaction record before calling the gateway
        $transaction = BillingTransaction::create([
            'reference_no'      => $reference,
            'invoice_number'    => $payload['invoice_number'] ?? ReferenceGenerator::generateInvoice(),
            'client_no'         => $payload['client_no'] ?? (string) $billable->getKey(),
            'account_number'    => $payload['account_number'],
            'account_type'      => $payload['account_type'] ?? 'mobile',
            'transaction_type'  => $payload['transaction_type'] ?? 'income',
            'amount'            => $payload['amount'],
            'currency'          => $payload['currency'] ?? config('billing.currency'),
            'status'            => 'pending',
            'driver'            => $driver->driverName(),
            'description'       => $payload['description'] ?? null,
            'billable_id'       => $billable->getKey(),
            'billable_type'     => get_class($billable),
            'subscription_id'   => $payload['subscription_id'] ?? null,
            'invoice_id'        => $payload['invoice_id'] ?? null,
            'meta'              => [],
        ]);

        $result = $driver->initiate(array_merge($payload, ['reference' => $reference]));

        // Update transaction with gateway response
        $transaction->update([
            'checkout_request_id' => $result->checkoutRequestId,
            'gateway_ref'         => $result->gatewayRef,
            'status'              => $result->status,
            'meta'                => $result->raw,
        ]);

        event(new PaymentInitiated($transaction, $result));

        return $result;
    }

    /**
     * Handle inbound callback from gateway.
     */
    public function handleCallback(array $payload, ?string $driver = null): PaymentResult
    {
        $driverInstance = $this->manager->driver($driver);
        $result = $driverInstance->handleCallback($payload);

        if (! $result->isCompleted() && ! $result->isFailed()) {
            return $result;
        }

        // Lock the row so a retried callback arriving at the same time waits,
        // then sees the transaction is no longer pending and does nothing.
        $transaction = DB::transaction(function () use ($result) {
            $transaction = $this->findCallbackTransaction($result);

            // Unknown, or already settled by an earlier delivery of this callback.
            if (! $transaction || ! $transaction->isPending()) {
                return null;
            }

            if ($result->isCompleted()) {
                $transaction->markCompleted($result->gatewayRef ?? '', $result->raw);

                if ($transaction->invoice_id) {
                    BillingInvoice::find($transaction->invoice_id)?->markPaid($transaction);
                }

                if ($transaction->subscription_id) {
                    $transaction->subscription?->renew();
                }
            } else {
                $transaction->markFailed($result->message ?? 'Payment failed', $result->raw);
                $this->markSubscriptionPastDue($transaction);
            }

            return $transaction;
        });

        if ($transaction) {
            event($result->isCompleted()
                ? new PaymentCompleted($transaction, $result)
                : new PaymentFailed($transaction, $result));

            if ($result->isCompleted() && $transaction->subscription) {
                event(new SubscriptionRenewed($transaction->subscription));
            }
        }

        return $result;
    }

    /**
     * Hand a subscription whose renewal payment failed over to dunning.
     *
     * Only when its period has ended: a failed payment made mid-period (an
     * early or optional one) must not cut off time the customer already has.
     * A subscription already past_due is in dunning, which tracks its own
     * attempts, so it is left alone.
     */
    protected function markSubscriptionPastDue(BillingTransaction $transaction): void
    {
        $subscription = $transaction->subscription;

        if (! $subscription
            || ! in_array($subscription->status, ['active', 'trialing'], true)
            || $subscription->current_period_end?->isFuture()) {
            return;
        }

        $subscription->update([
            'status'         => 'past_due',
            'last_failed_at' => now(),
        ]);
    }

    /**
     * Find the transaction a callback belongs to, locked for update.
     *
     * Each identifier is matched only when the callback actually carries it:
     * comparing against null would match any row with that column empty.
     */
    protected function findCallbackTransaction(PaymentResult $result): ?BillingTransaction
    {
        $checkoutRequestId = $result->checkoutRequestId ?? $result->reference;

        if (filled($checkoutRequestId)) {
            $transaction = BillingTransaction::where('checkout_request_id', $checkoutRequestId)
                ->lockForUpdate()
                ->first();

            if ($transaction) {
                return $transaction;
            }
        }

        if (filled($result->gatewayRef)) {
            return BillingTransaction::where('gateway_ref', $result->gatewayRef)
                ->lockForUpdate()
                ->first();
        }

        return null;
    }

    /**
     * Verify / poll a transaction's current status.
     */
    public function verify(BillingTransaction $transaction): PaymentResult
    {
        $driver = $this->manager->driver($transaction->driver);
        $identifier = $transaction->checkout_request_id ?? $transaction->gateway_ref ?? $transaction->reference_no;

        return $driver->verify($identifier);
    }

    /**
     * Refund a completed transaction.
     *
     * A driver that refunds at once returns a completed result, and the
     * transaction becomes refunded. One that answers later (M-Pesa) returns a
     * pending result: the request is stored in meta.refund, and
     * handleRefundResult() settles it when the gateway's result arrives.
     */
    public function refund(BillingTransaction $transaction, ?float $amount = null): PaymentResult
    {
        $refundAmount = (float) ($amount ?? $transaction->amount);
        $pending      = data_get($transaction->meta, 'refund');

        $refusal = match (true) {
            ! $transaction->isCompleted()
                => 'Only completed payments can be refunded.',
            $refundAmount <= 0 || $refundAmount > (float) $transaction->amount
                => 'The refund must be more than 0 and no more than the payment.',
            ($pending['status'] ?? null) === 'pending'
                && now()->subHour()->lt($pending['requested_at'] ?? now())
                => 'A refund for this payment is already waiting for confirmation.',
            default => null,
        };

        if ($refusal) {
            return PaymentResult::failed($transaction->reference_no, $refusal);
        }

        $driver = $this->manager->driver($transaction->driver);
        $result = $driver->refund($transaction->gateway_ref ?? $transaction->reference_no, $refundAmount);

        if (! $result->success) {
            return $result;
        }

        $refund = [
            'status'          => $result->isCompleted() ? 'completed' : 'pending',
            'amount'          => $refundAmount,
            'conversation_id' => $result->checkoutRequestId,
            'requested_at'    => now()->toIso8601String(),
            'response'        => $result->raw,
        ];

        $transaction->update(array_filter([
            'status' => $result->isCompleted() ? 'refunded' : null,
            'meta'   => array_merge($transaction->meta ?? [], ['refund' => $refund]),
        ]));

        return $result;
    }

    /**
     * Settle a pending refund from the gateway's result (M-Pesa: the B2C
     * result URL). Matched by the conversation id stored by refund(), and
     * only while that refund is pending, so a repeated result changes nothing.
     */
    public function handleRefundResult(array $payload, ?string $driver = null): ?BillingTransaction
    {
        $driverInstance = $this->manager->driver($driver);

        if (! method_exists($driverInstance, 'handleReversalResult')) {
            return null;
        }

        $result         = $driverInstance->handleReversalResult($payload);
        $conversationId = $result->checkoutRequestId ?? $result->reference;

        if (! filled($conversationId)) {
            return null;
        }

        return DB::transaction(function () use ($result, $conversationId) {
            $transaction = BillingTransaction::where('meta->refund->conversation_id', $conversationId)
                ->lockForUpdate()
                ->first();

            if (! $transaction || data_get($transaction->meta, 'refund.status') !== 'pending') {
                return null;
            }

            $refund = array_merge($transaction->meta['refund'], [
                'status'     => $result->isCompleted() ? 'completed' : 'failed',
                'receipt'    => $result->gatewayRef,
                'message'    => $result->message,
                'settled_at' => now()->toIso8601String(),
            ]);

            $transaction->update(array_filter([
                'status' => $result->isCompleted() ? 'refunded' : null,
                'meta'   => array_merge($transaction->meta, ['refund' => $refund]),
            ]));

            return $transaction;
        });
    }
}