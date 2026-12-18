<?php

namespace SmartGuyCodes\Billing\Support;

use Carbon\Carbon;
use Illuminate\Support\Str;

class ReferenceGenerator
{
    /**
     * A transaction reference: PREFIX-yymmddHHMMSS-XXXX.
     * The prefix defaults to billing.reference.prefix (BILLING_REF_PREFIX).
     */
    public static function generate(?string $prefix = null): string
    {
        $prefix    = strtoupper($prefix ?? config('billing.reference.prefix', 'TXN'));
        $timestamp = Carbon::now()->format('ymdHis');
        $random    = strtoupper(Str::random(4));

        return "{$prefix}-{$timestamp}-{$random}";
    }

    /**
     * An invoice number: PREFIX-YYYY-NNNNN.
     * The prefix defaults to billing.invoice.prefix (BILLING_INVOICE_PREFIX).
     */
    public static function generateInvoice(?string $prefix = null): string
    {
        $prefix = strtoupper($prefix ?? config('billing.invoice.prefix', 'INV'));
        $year   = Carbon::now()->format('Y');
        $seq    = str_pad(random_int(1, 99999), 5, '0', STR_PAD_LEFT);

        return "{$prefix}-{$year}-{$seq}";
    }
}
