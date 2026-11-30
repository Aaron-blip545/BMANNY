@extends('emails.customer.layout')

@section('header_badge')
    <span class="badge badge-red">Order Cancelled</span>
@endsection

@section('content')
    <h1 class="greeting">Hello, {{ $customerName }}</h1>
    
    <p class="intro-text">
        This is an official notice that <strong>Order #ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</strong> has been <strong>Cancelled</strong>.
    </p>

    <div class="card-box">
        <div class="card-title">Cancelled Order Details</div>
        
        <div class="detail-row">
            <span class="detail-label">Order Number:</span>
            <span class="detail-value" style="font-family: monospace; color: #1E40AF;">#ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Product / Formulation:</span>
            <span class="detail-value">{{ $productName ?? 'Custom OEM Formulation' }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Status:</span>
            <span class="detail-value">
                <span class="badge badge-red">Cancelled</span>
            </span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Date Processed:</span>
            <span class="detail-value">{{ now()->format('M d, Y h:i A') }}</span>
        </div>
    </div>

    @if(!empty($cancellationReason))
    <div class="warning-box">
        <strong>Reason for Cancellation:</strong><br>
        {{ $cancellationReason }}
    </div>
    @endif

    <div class="card-box" style="background-color: #FFFFFF;">
        <div class="card-title">Next Steps & Refund Assistance</div>
        <div style="font-size: 13px; color: #334155; line-height: 1.6;">
            If you deposited advance payments or submitted custom design materials for this order, your designated Sales Agent will reach out regarding refund processing, credit reallocation, or alternative product options.
        </div>
    </div>

    <p style="font-size: 13px; color: #64748B;">
        If you believe this cancellation was made in error, please immediately contact BMANNY Support at <a href="mailto:support@bmanny.com" style="color: #3B82F6;">support@bmanny.com</a> or call (+63) 912 345 6789.
    </p>
@endsection
