<?php

namespace SmartGuyCodes\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingPlan extends Model
{
    protected $guarded = [];

    protected $casts = [
        'price'       => 'float',
        'features'    => 'array',
        'metadata'    => 'array',
        'is_active'   => 'boolean',
        'is_popular'  => 'boolean',
        'trial_days'  => 'integer',
    ];

    public function getTable(): string
    {
        return config('billing.tables.plans', 'billing_plans');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(BillingSubscription::class, 'plan_id');
    }

    /**
     * Resolve a plan given as a model, an id or a slug.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public static function resolve(self|int|string $plan): self
    {
        if ($plan instanceof self) {
            return $plan;
        }

        return is_int($plan) || ctype_digit($plan)
            ? static::findOrFail((int) $plan)
            : static::where('slug', $plan)->firstOrFail();
    }

    public function scopeActive($q) { return $q->where('is_active', true); }

    public function getFormattedPriceAttribute(): string
    {
        return config('billing.currency_symbol') . ' ' . number_format($this->price, 2) . '/' . $this->interval;
    }
}