<?php

namespace SmartGuyCodes\Billing\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SmartGuyCodes\Billing\Concerns\Billable;

class User extends Authenticatable
{
    use Billable, Notifiable;

    protected $table   = 'users';
    protected $guarded = [];
    protected $casts   = ['is_admin' => 'boolean'];
}
