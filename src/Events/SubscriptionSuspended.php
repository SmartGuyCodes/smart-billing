<?php

namespace SmartGuyCodes\Billing\Events;

use SmartGuyCodes\Billing\Models\BillingSubscription;

class SubscriptionSuspended
{
    public function __construct(public readonly BillingSubscription $subscription) {}
}
