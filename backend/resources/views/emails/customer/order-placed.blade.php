@extends('emails.customer.layout')

@section('header_badge')
    <span class="badge badge-blue">Order Placed</span>
@endsection

@section('content')
    <h1 class="greeting">Hello, {{ $customerName }}!</h1>
    
    <p class="intro-text">
        Great news! Your custom manufacturing order has been officially recorded in our system. Below are the confirmed details of your order.
    </p>

    <div class="card-box">
        <div class="card-title">Order Summary</div>
        
        <div class="detail-row">
            <span class="detail-label">Order Number:</span>
            <span class="detail-value" style="font-family: monospace; color: #1E40AF; font-size: 14px;">#ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Order Date:</span>
            <span class="detail-value">{{ $order->created_at ? $order->created_at->format('M d, Y') : now()->format('M d, Y') }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Current Status:</span>
            <span class="detail-value">
                <span class="badge badge-blue">{{ ucwords(str_replace('_', ' ', $order->status ?? 'Placed')) }}</span>
            </span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Product Name:</span>
            <span class="detail-value">{{ $productName ?? 'Custom OEM Formulation' }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Ordered Quantity:</span>
            <span class="detail-value">{{ number_format($quantity) }} units</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Total Contract Value:</span>
            <span class="detail-value" style="color: #0F172A; font-weight: 700;">₱{{ number_format((float)$order->total_amount, 2) }}</span>
        </div>

        @if((float)($order->initial_payment_amount ?? 0) > 0)
        <div class="detail-row">
            <span class="detail-label">Initial Down Payment (50%):</span>
            <span class="detail-value" style="color: #047857;">₱{{ number_format((float)$order->initial_payment_amount, 2) }}</span>
        </div>
        @endif
    </div>

    <div class="highlight-box">
        <strong>Next Steps in Fulfillment:</strong><br>
        Your order is now undergoing final review and material allocation. Once approved by our production managers, raw materials will be staged and manufacturing will begin according to schedule.
    </div>

    <p style="font-size: 13px; color: #64748B;">
        You can track the progress of your batch in real time using the <strong>BMANNY Mobile App</strong> under the Orders tab.
    </p>
@endsection
