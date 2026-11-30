@extends('emails.customer.layout')

@section('header_badge')
    <span class="badge badge-green">Order Completed</span>
@endsection

@section('content')
    <h1 class="greeting">Congratulations, {{ $customerName }}!</h1>
    
    <p class="intro-text">
        We are delighted to confirm that <strong>Order #ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</strong> has been fulfilled and marked <strong>Completed</strong>.
    </p>

    <div class="card-box">
        <div class="card-title">Completed Order Summary</div>
        
        <div class="detail-row">
            <span class="detail-label">Order Number:</span>
            <span class="detail-value" style="font-family: monospace; color: #1E40AF;">#ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Product Name:</span>
            <span class="detail-value">{{ $productName ?? 'Custom OEM Formulation' }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Fulfill Quantity:</span>
            <span class="detail-value">{{ number_format($quantity) }} units</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Final Status:</span>
            <span class="detail-value">
                <span class="badge badge-green">Fulfilled & Closed</span>
            </span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Completion Date:</span>
            <span class="detail-value">{{ $order->completed_at ? $order->completed_at->format('M d, Y') : now()->format('M d, Y') }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Total Contract Value:</span>
            <span class="detail-value" style="font-weight: 700; color: #0F172A;">₱{{ number_format((float)$order->total_amount, 2) }}</span>
        </div>
    </div>

    @if(!empty($remarks))
    <div class="card-box" style="background-color: #FFFFFF;">
        <div class="card-title">Closing Remarks</div>
        <div style="font-size: 13px; color: #475569; line-height: 1.6;">
            {{ $remarks }}
        </div>
    </div>
    @endif

    <div class="highlight-box" style="background-color: #ECFDF5; border-color: #10B981; color: #065F46;">
        <strong>Thank You for Partnering with BMANNY!</strong><br>
        We take great pride in helping build your brand. If you have custom packaging film or cylinders stored under our care, you can commission your next batch anytime via the <strong>Reorder Batch</strong> option in the BMANNY Mobile App.
    </div>

    <p style="font-size: 13px; color: #64748B;">
        For commercial feedback, quality inquiries, or new custom formulations, please reach out to your account manager or email <a href="mailto:sales@bmanny.com" style="color: #3B82F6;">sales@bmanny.com</a>.
    </p>
@endsection
