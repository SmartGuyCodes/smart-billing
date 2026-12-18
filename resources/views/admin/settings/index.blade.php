@extends('billing::admin.layouts.app')

@section('title', 'Settings')
@section('breadcrumb')<span class="breadcrumb-current">Settings</span>@endsection

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Settings</h1>
        <p class="page-subtitle">Current billing configuration. Edit <span class="mono">config/billing.php</span> or your <span class="mono">.env</span> to change these values.</p>
    </div>
</div>

@php
    $yesNo = fn ($v) => $v ? 'Enabled' : 'Disabled';
    $list  = fn ($v) => is_array($v) && count($v) ? implode(', ', $v) : '—';

    $sections = [
        'General' => [
            'Default Driver' => strtoupper($config['default_driver'] ?? '—'),
            'Currency'       => $config['currency'] ?? '—',
        ],
        'M-Pesa' => [
            'Environment' => ucfirst($config['drivers']['mpesa']['environment'] ?? '—'),
            'Shortcode'   => $config['drivers']['mpesa']['shortcode'] ?: '—',
            'Type'        => ucfirst($config['drivers']['mpesa']['type'] ?? '—'),
        ],
        'Dunning' => [
            'Status'             => $yesNo($config['dunning']['enabled'] ?? false),
            'Max Retries'        => $config['dunning']['max_retries'] ?? '—',
            'Retry Intervals'    => $list($config['dunning']['retry_intervals'] ?? []) . ' day(s)',
            'Grace Period'       => ($config['dunning']['grace_period_days'] ?? '—') . ' day(s)',
            'Cancel After'       => ($config['dunning']['cancel_after_days'] ?? '—') . ' day(s)',
        ],
        'Renewal Reminders' => [
            'Status'      => $yesNo($config['reminders']['enabled'] ?? false),
            'Days Before' => $list($config['reminders']['days_before'] ?? []),
            'Channels'    => $list($config['reminders']['channels'] ?? []),
        ],
        'Invoices' => [
            'Prefix'          => $config['invoice']['prefix'] ?? '—',
            'Company Name'    => $config['invoice']['company_name'] ?: '—',
            'Company Address' => $config['invoice']['company_address'] ?: '—',
            'Company Phone'   => $config['invoice']['company_phone'] ?: '—',
            'Footer Note'     => $config['invoice']['footer_note'] ?: '—',
        ],
    ];
@endphp

<div class="grid-2">
    @foreach($sections as $title => $rows)
        <div class="card" style="margin-bottom:16px;">
            <div class="card-header"><span class="card-title">{{ $title }}</span></div>
            <div class="card-body" style="padding:0;">
                @foreach($rows as $key => $val)
                    <div class="detail-row" style="padding:12px 20px;">
                        <span class="detail-key">{{ $key }}</span>
                        <span class="detail-val mono">{{ $val }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
@endsection
