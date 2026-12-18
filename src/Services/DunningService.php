<?php

namespace SmartGuyCodes\Billing\Services;

use Illuminate\Support\Facades\Log;
use SmartGuyCodes\Billing\Events\DunningAttempted;
use SmartGuyCodes\Billing\Events\SubscriptionSuspended;
use SmartGuyCodes\Billing\Events\SubscriptionCancelled;
use SmartGuyCodes\Billing\Models\BillingSubscription;
use SmartGuyCodes\Billing\Models\BillingTransaction;
use SmartGuyCodes\Billing\Support\PaymentResult;

class DunningService
{
    public function __construct(protected PaymentService $paymentService) {}

    /**
     * Process all subscriptions in past_due state and attempt retry.
     */
    public function processAll(): void
    {
        if (!config('billing.dunning.enabled', true)) return;

        $intervals = config('billing.dunning.retry_intervals', [1, 3, 7]);
        $maxRetries = config('billing.dunning.max_retries', 3);

        BillingSubscription::pastDue()
            ->with(['plan', 'billable'])
            ->each(function (BillingSubscription $subscription) use ($intervals, $maxRetries) {
                $this->processSubscription($subscription, $intervals, $maxRetries);
            });
    }

    protected function processSubscription(BillingSubscription $subscription, array $intervals, int $maxRetries): void
    {
        $retryCount = $subscription->retry_count ?? 0;

        if ($retryCount >= $maxRetries) {
            $this->suspend($subscription);
            return;
        }

        // Check if it's time to retry based on last_failed_at
        $lastFailed = $subscription->last_failed_at;
        if ($lastFailed) {
            // Carbon 3 returns a signed diff (target minus caller), so measure
            // from the past date forward to get a positive number of days.
            $daysSinceFail = $lastFailed->diffInDays(now());
            $requiredDays  = $intervals[$retryCount] ?? 7;

            if ($daysSinceFail < $requiredDays) {
                return; // Not yet time to retry
            }
        }

        // Prefer the customer's current default payment method: they may have
        // added or changed it since the renewal failed. Otherwise retry the
        // details of the last failed attempt.
        $source = $subscription->billable?->billingPaymentMethods()->where('is_default', true)->first()
            ?? BillingTransaction::where('subscription_id', $subscription->id)
                ->failed()
                ->latest()
                ->first();

        $attempt = $retryCount + 1;

        if ($source) {
            Log::info("Dunning: Retrying payment for subscription #{$subscription->id}, attempt {$attempt}");

            $result = $this->paymentService->initiate($subscription->billable, [
                'amount'           => $subscription->plan->price,
                'account_number'   => $source->account_number,
                'account_type'     => $source->account_type ?? $source->type ?? 'mobile',
                'transaction_type' => 'income',
                'description'      => "Renewal retry #{$attempt} - {$subscription->plan->name}",
                'subscription_id'  => $subscription->id,
                'driver'           => $source->driver,
            ]);
        } else {
            // Nothing to charge. Count it as a failed attempt anyway, so the
            // subscription still reaches suspension instead of staying
            // past_due forever.
            Log::warning("Dunning: No payment method for subscription #{$subscription->id}, attempt {$attempt} counted as failed");

            $result = PaymentResult::failed('', 'No payment method on file.');
        }

        $subscription->increment('retry_count');
        $subscription->update(['last_failed_at' => now()]);

        event(new DunningAttempted($subscription, $result, $attempt));
    }

    protected function suspend(BillingSubscription $subscription): void
    {
        $graceDays = config('billing.dunning.grace_period_days', 3);

        if ($subscription->current_period_end?->addDays($graceDays)->isPast()) {
            $subscription->update(['status' => 'suspended']);
            event(new SubscriptionSuspended($subscription));
        }
    }

    /**
     * Hard cancel subscriptions that have been suspended too long.
     */
    public function cancelSuspended(): void
    {
        $cancelAfter = config('billing.dunning.cancel_after_days', 30);

        BillingSubscription::where('status', 'suspended')
            ->where('updated_at', '<', now()->subDays($cancelAfter))
            ->each(function (BillingSubscription $subscription) {
                $subscription->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                event(new SubscriptionCancelled($subscription));
            });
    }
}