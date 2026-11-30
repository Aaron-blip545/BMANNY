@extends('emails.customer.layout')

@section('header_badge')
    <span class="badge badge-amber">Ready for Pickup / Dispatch</span>
@endsection

@section('content')
    <h1 class="greeting">Hello, {{ $customerName }}!</h1>
    
    <p class="intro-text">
        Great news! Your batch for <strong>Order #ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</strong> has passed final quality inspection and is now <strong>Ready for Pickup or Delivery</strong>.
    </p>

    <div class="card-box">
        <div class="card-title">Fulfillment Details</div>
        
        <div class="detail-row">
            <span class="detail-label">Order Number:</span>
            <span class="detail-value" style="font-family: monospace; color: #1E40AF;">#ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Product:</span>
            <span class="detail-value">{{ $productName ?? 'Custom OEM Formulation' }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Packed Quantity:</span>
            <span class="detail-value">{{ number_format($quantity) }} units</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Fulfillment Status:</span>
            <span class="detail-value">
                <span class="badge badge-amber">Ready at Dispatch Bay</span>
            </span>
        </div>

        @if(!empty($courierName) || !empty($trackingNumber))
        <div class="detail-row">
            <span class="detail-label">Courier & Tracking:</span>
            <span class="detail-value" style="font-weight: 700; color: #1E40AF;">
                {{ $courierName ?? 'Designated Courier' }} {{ $trackingNumber ? '(' . $trackingNumber . ')' : '' }}
            </span>
        </div>
        @endif
    </div>

    @if((float)($order->balance_payment_amount ?? 0) > 0 && ! $order->balance_payment_verified_at)
    <div class="warning-box">
        <strong>Remaining Balance Due Before Release:</strong><br>
        Our loading dock requires 100% balance clearance prior to releasing cargo. Please settle your remaining balance of <strong>₱{{ number_format((float)$order->balance_payment_amount, 2) }}</strong> via the BMANNY mobile app or contact your Sales Agent.
    </div>
    @endif

    <div class="card-box" style="background-color: #FFFFFF;">
        <div class="card-title">Warehouse Pickup & Dispatch Instructions</div>
        <div style="font-size: 13px; color: #334155; line-height: 1.6;">
            @if(!empty($instructions))
                <p style="margin: 0 0 10px;">{{ $instructions }}</p>
            @endif
            <strong>Warehouse Address:</strong> BMANNY Partners Inc., Bolonsiri Main Rd, corner Tambis St, Camaman-an, Cagayan De Oro City, 9000 Misamis Oriental<br>
            <strong>Operating Schedule:</strong> Monday &ndash; Friday, 9:00 AM &ndash; 5:00 PM PHT<br>
            <strong>Cargo Clearance Requirement:</strong> Present your Order Confirmation Number (#ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}) and a valid government ID or courier authorization letter.
        </div>
    </div>

    <div class="highlight-box">
        <strong>Storage Reminder:</strong><br>
        Finished goods are stored free of charge for <strong>5 business days</strong> following this notification. Please arrange pickup within this window to avoid pallet holding demurrage fees.
    </div>
@endsection
