@extends('billing::admin.layouts.app')

@section('title', 'Invoice ' . $invoice->invoice_number)
@section('breadcrumb')
    <a href="{{ route('billing.admin.invoices.index') }}">Invoices</a>
    <span class="breadcrumb-sep">/</span>
    <span class="breadcrumb-current">{{ $invoice->invoice_number }}</span>
@endsection

@php
    $badge = match($invoice->status) {
        'paid'    => 'success',
        'unpaid'  => 'warning',
        'overdue' => 'danger',
        default   => 'secondary',
    };
    $symbol = config('billing.currency_symbol');
@endphp

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $invoice->invoice_number }}</h1>
            <p class="page-subtitle">
                <span class="badge badge-{{ $badge }}">{{ $invoice->status }}</span>
            </p>
        </div>
        <div style="display:flex;gap:8px;">
            <a href="{{ route('billing.admin.invoices.pdf', $invoice) }}" class="btn btn-outline" target="_blank">Print / PDF</a>
            <a href="{{ route('billing.admin.invoices.index') }}" class="btn btn-ghost">← Back</a>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header"><span class="card-title">Invoice Details</span></div>
            <div class="card-body" style="padding:0;">
                @php
                    $rows = [
                        'Invoice Number' => $invoice->invoice_number,
                        'Customer'       => $invoice->billable->name ?? '—',
                        'Email'          => $invoice->billable->email ?? '—',
                        'Plan'           => $invoice->subscription->plan->name ?? '—',
                        'Amount'         => $symbol . ' ' . number_format($invoice->amount, 2),
                        'Tax'            => $symbol . ' ' . number_format($invoice->tax, 2),
                        'Total'          => $invoice->formatted_total,
                        'Currency'       => $invoice->currency,
                        'Due Date'       => $invoice->due_date?->format('d M Y') ?? '—',
                        'Paid At'        => $invoice->paid_at?->format('d M Y, H:i') ?? '—',
                        'Created At'     => $invoice->created_at->format('d M Y, H:i'),
                    ];
                @endphp
                @foreach($rows as $key => $val)
                    <div class="detail-row" style="padding:12px 20px;">
                        <span class="detail-key">{{ $key }}</span>
                        <span class="detail-val mono">{{ $val }}</span>
                    </div>
                @endforeach
                @if($invoice->notes)
                    <div class="detail-row" style="padding:12px 20px;">
                        <span class="detail-key">Notes</span>
                        <span class="detail-val">{{ $invoice->notes }}</span>
                    </div>
                @endif
            </div>
        </div>

        <div>
            <div class="card" style="margin-bottom:16px;">
                <div class="card-header"><span class="card-title">Line Items</span></div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Description</th><th>Qty</th><th>Amount</th></tr></thead>
                        <tbody>
                            @forelse($invoice->line_items ?? [] as $item)
                                <tr>
                                    <td>{{ $item['description'] ?? '—' }}</td>
                                    <td class="mono">{{ $item['quantity'] ?? 1 }}</td>
                                    <td class="mono">{{ $symbol }} {{ number_format($item['amount'] ?? 0, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" style="color:var(--text-muted);">No line items.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><span class="card-title">Transactions</span></div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Reference</th><th>Amount</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            @forelse($invoice->transactions as $tx)
                                <tr>
                                    <td class="mono">{{ $tx->reference_no }}</td>
                                    <td class="mono">{{ $tx->formatted_amount }}</td>
                                    <td><span class="badge badge-{{ $tx->status_badge }}">{{ $tx->status }}</span></td>
                                    <td><a href="{{ route('billing.admin.transactions.show', $tx) }}" class="btn btn-ghost btn-sm">→</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" style="color:var(--text-muted);">No transactions linked.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
