@extends('emails.customer.layout')

@section('header_badge')
    <span class="badge badge-green">Payment Verified</span>
@endsection

@section('content')
    <h1 class="greeting">Hello, {{ $customerName }}!</h1>
    
    <p class="intro-text">
        This is an official confirmation that your payment for <strong>Order #ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</strong> has been verified and posted to your account.
    </p>

    <div class="card-box">
        <div class="card-title">Payment Receipt Details</div>
        
        <div class="detail-row">
            <span class="detail-label">Order Number:</span>
            <span class="detail-value" style="font-family: monospace; color: #1E40AF;">#ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Payment Milestone:</span>
            <span class="detail-value" style="font-weight: 700; color: #047857;">
                {{ $paymentType === 'balance' ? 'Remaining Balance Payment (100% Settled)' : 'Initial Down Payment (50% Deposit)' }}
            </span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Amount Received:</span>
            <span class="detail-value" style="font-size: 15px; font-weight: 800; color: #0F172A;">
                ₱{{ number_format((float)$amount, 2) }}
            </span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Verification Date:</span>
            <span class="detail-value">{{ now()->format('M d, Y h:i A') }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Total Order Value:</span>
            <span class="detail-value">₱{{ number_format((float)$order->total_amount, 2) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Outstanding Balance:</span>
            <span class="detail-value" style="font-weight: 700; color: {{ $remainingBalance <= 0 ? '#047857' : '#B45309' }};">
                {{ $remainingBalance <= 0 ? '₱0.00 (Fully Paid)' : '₱' . number_format((float)$remainingBalance, 2) }}
            </span>
        </div>
    </div>

    @if($paymentType === 'initial')
    <div class="highlight-box">
        <strong>Down Payment Confirmed:</strong><br>
        Your 50% deposit has unlocked raw material allocation and queued your batch for factory scheduling. The remaining 50% balance will be due upon completion when the order is ready for pickup or dispatch.
    </div>
    @else
    <div class="highlight-box" style="background-color: #ECFDF5; border-color: #10B981; color: #065F46;">
        <strong>Full Settlement Complete:</strong><br>
        Your order is completely paid! All financial clearances are completed and your goods are fully cleared for release at our warehouse loading dock or delivery courier.
    </div>
    @endif

    <p style="font-size: 13px; color: #64748B;">
        Official receipts and Statement of Account (SOA) are accessible through your BMANNY mobile account.
    </p>
@endsection
