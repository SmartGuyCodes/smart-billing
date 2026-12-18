<?php

namespace SmartGuyCodes\Billing\Facades;

use Illuminate\Support\Facades\Facade;
use SmartGuyCodes\Billing\Services\BillingManager;

/**
 * Drivers
 * @method static \SmartGuyCodes\Billing\Contracts\PaymentDriver driver(?string $driver = null)
 * @method static \SmartGuyCodes\Billing\Services\BillingManager extend(string $driver, \Closure $callback)
 *
 * Payments
 * @method static \SmartGuyCodes\Billing\Support\PaymentResult initiate(\Illuminate\Database\Eloquent\Model $billable, array $payload)
 * @method static \SmartGuyCodes\Billing\Support\PaymentResult handleCallback(array $payload, ?string $driver = null)
 * @method static \SmartGuyCodes\Billing\Support\PaymentResult verify(\SmartGuyCodes\Billing\Models\BillingTransaction $transaction)
 * @method static \SmartGuyCodes\Billing\Support\PaymentResult refund(\SmartGuyCodes\Billing\Models\BillingTransaction $transaction, ?float $amount = null)
 *
 * Subscriptions (a plan can be a BillingPlan, an id or a slug)
 * @method static \SmartGuyCodes\Billing\Models\BillingSubscription subscribe(\Illuminate\Database\Eloquent\Model $billable, \SmartGuyCodes\Billing\Models\BillingPlan|int|string $plan, array $options = [])
 * @method static \SmartGuyCodes\Billing\Models\BillingSubscription cancel(\SmartGuyCodes\Billing\Models\BillingSubscription $subscription, bool $immediately = false)
 * @method static \SmartGuyCodes\Billing\Models\BillingSubscription resume(\SmartGuyCodes\Billing\Models\BillingSubscription $subscription)
 * @method static \SmartGuyCodes\Billing\Models\BillingSubscription changePlan(\SmartGuyCodes\Billing\Models\BillingSubscription $subscription, \SmartGuyCodes\Billing\Models\BillingPlan|int|string $plan)
 *
 * @see BillingManager
 */
class Billing extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'billing';
    }
}
