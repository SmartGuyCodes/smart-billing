<?php

namespace SmartGuyCodes\Billing\Events;

use SmartGuyCodes\Billing\Models\BillingSubscription;

class SubscriptionRenewed
{
    public function __construct(public readonly BillingSubscription $subscription) {}
}
