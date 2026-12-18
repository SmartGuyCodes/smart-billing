@php
    $company = config('billing.invoice');
    $symbol  = config('billing.currency_symbol');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; color: #1f2937; font-size: 13px; margin: 40px; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 40px; }
        .company { font-size: 20px; font-weight: 700; }
        .muted { color: #6b7280; }
        h1 { font-size: 24px; margin: 0 0 4px; text-align: right; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid #e5e7eb; }
        th { font-size: 11px; text-transform: uppercase; color: #6b7280; }
        .right { text-align: right; }
        .totals td { border: none; padding: 4px 8px; }
        .grand td { font-weight: 700; font-size: 15px; border-top: 2px solid #1f2937; }
        .status { display: inline-block; padding: 2px 10px; border-radius: 10px; font-size: 11px; text-transform: uppercase; background: #f3f4f6; }
        .footer { margin-top: 48px; text-align: center; }
        @media print { body { margin: 0; } }
    </style>
</head>
<body>
    <div class="header">
        <div>
            @if($company['logo'])
                <img src="{{ $company['logo'] }}" alt="" style="max-height:48px;margin-bottom:8px;"><br>
            @endif
            <div class="company">{{ $company['company_name'] }}</div>
            @if($company['company_address'])<div class="muted">{{ $company['company_address'] }}</div>@endif
            @if($company['company_phone'])<div class="muted">{{ $company['company_phone'] }}</div>@endif
        </div>
        <div style="text-align:right;">
            <h1>INVOICE</h1>
            <div class="muted">{{ $invoice->invoice_number }}</div>
            <div class="muted">Issued {{ $invoice->created_at->format('d M Y') }}</div>
            @if($invoice->due_date)<div class="muted">Due {{ $invoice->due_date->format('d M Y') }}</div>@endif
            <div style="margin-top:6px;"><span class="status">{{ $invoice->status }}</span></div>
        </div>
    </div>

    <div>
        <div class="muted" style="font-size:11px;text-transform:uppercase;">Bill to</div>
        <div style="font-weight:600;">{{ $invoice->billable->name ?? '—' }}</div>
        <div class="muted">{{ $invoice->billable->email ?? '' }}</div>
    </div>

    <table>
        <thead><tr><th>Description</th><th class="right">Qty</th><th class="right">Amount</th></tr></thead>
        <tbody>
            @forelse($invoice->line_items ?? [] as $item)
                <tr>
                    <td>{{ $item['description'] ?? '—' }}</td>
                    <td class="right">{{ $item['quantity'] ?? 1 }}</td>
                    <td class="right">{{ $symbol }} {{ number_format($item['amount'] ?? 0, 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td>{{ $invoice->subscription->plan->name ?? 'Subscription' }}</td>
                    <td class="right">1</td>
                    <td class="right">{{ $symbol }} {{ number_format($invoice->amount, 2) }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals" style="width:40%;margin-left:auto;">
        <tr><td>Subtotal</td><td class="right">{{ $symbol }} {{ number_format($invoice->amount, 2) }}</td></tr>
        <tr><td>Tax</td><td class="right">{{ $symbol }} {{ number_format($invoice->tax, 2) }}</td></tr>
        <tr class="grand"><td>Total</td><td class="right">{{ $invoice->formatted_total }}</td></tr>
    </table>

    @if($invoice->notes)
        <p class="muted" style="margin-top:24px;">{{ $invoice->notes }}</p>
    @endif

    <div class="footer muted">{{ $company['footer_note'] }}</div>
</body>
</html>
