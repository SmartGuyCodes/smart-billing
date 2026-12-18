<?php

namespace SmartGuyCodes\Billing\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use SmartGuyCodes\Billing\Concerns\Billable;

/** A second billable type, to check queries match billable_type as well as billable_id. */
class Team extends Model
{
    use Billable;

    protected $table   = 'teams';
    protected $guarded = [];
}
