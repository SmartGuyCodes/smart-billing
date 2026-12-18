<?php

namespace SmartGuyCodes\Billing\Events;

use SmartGuyCodes\Billing\Models\BillingSubscription;
use SmartGuyCodes\Billing\Support\PaymentResult;

class DunningAttempted
{
    public function __construct(
        public readonly BillingSubscription $subscription,
        public readonly PaymentResult $result,
        public readonly int $attemptNumber,
    ) {}
}
