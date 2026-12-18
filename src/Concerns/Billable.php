<?php

namespace SmartGuyCodes\Billing\Concerns;

use SmartGuyCodes\Billing\Models\BillingInvoice;
use SmartGuyCodes\Billing\Models\BillingPaymentMethod;
use SmartGuyCodes\Billing\Models\BillingPlan;
use SmartGuyCodes\Billing\Models\BillingSubscription;
use SmartGuyCodes\Billing\Models\BillingTransaction;
use SmartGuyCodes\Billing\Services\PaymentService;
use SmartGuyCodes\Billing\Services\SubscriptionService;
use SmartGuyCodes\Billing\Support\PaymentResult;

/**
 * Add this trait to your User (or any billable) model:
 *
 *   use SmartGuyCodes\Billing\Concerns\Billable;
 */
trait Billable
{
    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    public function billingTransactions()
    {
        return $this->morphMany(BillingTransaction::class, 'billable');
    }

    public function billingSubscriptions()
    {
        return $this->morphMany(BillingSubscription::class, 'billable');
    }

    public function billingInvoices()
    {
        return $this->morphMany(BillingInvoice::class, 'billable');
    }

    public function billingPaymentMethods()
    {
        return $this->morphMany(BillingPaymentMethod::class, 'billable');
    }

    // -------------------------------------------------------------------------
    // Subscription helpers
    // -------------------------------------------------------------------------

    public function activeSubscription(): ?BillingSubscription
    {
        return $this->billingSubscriptions()
            ->whereIn('status', ['active', 'trialing'])
            ->latest()
            ->first();
    }

    /**
     * Whether this billable has an active or trialing subscription to a plan,
     * given as a model, an id or a slug.
     */
    public function subscribedTo(BillingPlan|int|string $plan): bool
    {
        $bySlug = is_string($plan) && ! ctype_digit($plan);

        return $this->billingSubscriptions()
            ->whereIn('status', ['active', 'trialing'])
            ->when(
                $bySlug,
                fn ($query) => $query->whereHas('plan', fn ($plans) => $plans->where('slug', $plan)),
                fn ($query) => $query->where('plan_id', $plan instanceof BillingPlan ? $plan->id : (int) $plan),
            )
            ->exists();
    }

    public function isSubscribed(): bool
    {
        return $this->billingSubscriptions()
            ->whereIn('status', ['active', 'trialing'])
            ->exists();
    }

    public function onTrial(): bool
    {
        return $this->billingSubscriptions()
            ->where('status', 'trialing')
            ->exists();
    }

    // -------------------------------------------------------------------------
    // Actions
    // -------------------------------------------------------------------------

    public function subscribeTo(BillingPlan|int|string $plan, array $options = []): BillingSubscription
    {
        return app(SubscriptionService::class)->subscribe($this, $plan, $options);
    }

    public function charge(array $payload): PaymentResult
    {
        return app(PaymentService::class)->initiate($this, $payload);
    }

    public function cancelSubscription(bool $immediately = false): BillingSubscription
    {
        $subscription = $this->activeSubscription();

        if (!$subscription) {
            throw new \RuntimeException("No active subscription found.");
        }

        return app(SubscriptionService::class)->cancel($subscription, $immediately);
    }
}