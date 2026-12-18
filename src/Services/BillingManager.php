<?php

namespace SmartGuyCodes\Billing\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Manager;
use InvalidArgumentException;
use SmartGuyCodes\Billing\Contracts\PaymentDriver;
use SmartGuyCodes\Billing\Drivers\MpesaDriver;
use SmartGuyCodes\Billing\Models\BillingPlan;
use SmartGuyCodes\Billing\Models\BillingSubscription;
use SmartGuyCodes\Billing\Models\BillingTransaction;
use SmartGuyCodes\Billing\Support\PaymentResult;

/**
 * BillingManager: behind the Billing facade.
 *
 * Resolves payment drivers. Extend with your own driver:
 *   app('billing')->extend('mypay', fn($app) => new MyPayDriver($config));
 *
 * It also exposes the payment and subscription operations, so that
 * Billing::initiate() and friends go through the services (which record
 * transactions and renew subscriptions) instead of falling through to a
 * raw driver via Manager::__call.
 */
class BillingManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return config('billing.default_driver', 'mpesa');
    }

    protected function createMpesaDriver(): PaymentDriver
    {
        $config = config('billing.drivers.mpesa', []);
        return new MpesaDriver($config);
    }

    protected function createStripeDriver(): PaymentDriver
    {
        $config = config('billing.drivers.stripe', []);
        // Placeholder — implement StripeDriver similarly to MpesaDriver
        throw new InvalidArgumentException("Stripe driver not yet implemented. Extend BillingManager.");
    }

    protected function createFlutterwaveDriver(): PaymentDriver
    {
        $config = config('billing.drivers.flutterwave', []);
        throw new InvalidArgumentException("Flutterwave driver not yet implemented.");
    }

    /**
     * Get a configured driver instance.
     */
    public function driver($driver = null): PaymentDriver
    {
        return parent::driver($driver);
    }

    // -------------------------------------------------------------------------
    // Payments (PaymentService)
    // -------------------------------------------------------------------------

    public function initiate(Model $billable, array $payload): PaymentResult
    {
        return $this->payments()->initiate($billable, $payload);
    }

    public function handleCallback(array $payload, ?string $driver = null): PaymentResult
    {
        return $this->payments()->handleCallback($payload, $driver);
    }

    public function verify(BillingTransaction $transaction): PaymentResult
    {
        return $this->payments()->verify($transaction);
    }

    public function refund(BillingTransaction $transaction, ?float $amount = null): PaymentResult
    {
        return $this->payments()->refund($transaction, $amount);
    }

    // -------------------------------------------------------------------------
    // Subscriptions (SubscriptionService)
    // -------------------------------------------------------------------------

    public function subscribe(Model $billable, BillingPlan|int|string $plan, array $options = []): BillingSubscription
    {
        return $this->subscriptions()->subscribe($billable, $plan, $options);
    }

    public function cancel(BillingSubscription $subscription, bool $immediately = false): BillingSubscription
    {
        return $this->subscriptions()->cancel($subscription, $immediately);
    }

    public function resume(BillingSubscription $subscription): BillingSubscription
    {
        return $this->subscriptions()->resume($subscription);
    }

    public function changePlan(BillingSubscription $subscription, BillingPlan|int|string $plan): BillingSubscription
    {
        return $this->subscriptions()->changePlan($subscription, $plan);
    }

    // Resolved lazily: PaymentService itself depends on this manager.
    protected function payments(): PaymentService
    {
        return $this->container->make(PaymentService::class);
    }

    protected function subscriptions(): SubscriptionService
    {
        return $this->container->make(SubscriptionService::class);
    }
}