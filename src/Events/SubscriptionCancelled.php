<?php

namespace SmartGuyCodes\Billing\Events;

use SmartGuyCodes\Billing\Models\BillingSubscription;

class SubscriptionCancelled
{
    public function __construct(public readonly BillingSubscription $subscription) {}
}
