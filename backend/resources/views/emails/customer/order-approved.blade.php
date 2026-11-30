@extends('emails.customer.layout')

@section('header_badge')
    <span class="badge badge-green">Order Approved</span>
@endsection

@section('content')
    <h1 class="greeting">Hello, {{ $customerName }}!</h1>
    
    <p class="intro-text">
        We are pleased to inform you that <strong>Order #ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</strong> has been officially reviewed and <strong>Approved</strong> for production!
    </p>

    <div class="card-box">
        <div class="card-title">Approved Specifications</div>
        
        <div class="detail-row">
            <span class="detail-label">Order Reference:</span>
            <span class="detail-value" style="font-family: monospace; color: #1E40AF;">#ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Product / Formulation:</span>
            <span class="detail-value">{{ $productName ?? 'Custom OEM Formulation' }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Batch Quantity:</span>
            <span class="detail-value">{{ number_format($quantity) }} units</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Status:</span>
            <span class="detail-value">
                <span class="badge badge-green">Approved for Production</span>
            </span>
        </div>

        @if(!empty($estimatedCompletion))
        <div class="detail-row">
            <span class="detail-label">Est. Completion Target:</span>
            <span class="detail-value" style="color: #1E40AF;">{{ $estimatedCompletion }}</span>
        </div>
        @endif
    </div>

    <div class="highlight-box">
        <strong>Material Allocation Complete:</strong><br>
        All raw materials, extracts, and packaging stocks for your brand have been reserved and assigned to the production floor. You will receive an update as soon as the blending and filling process begins.
    </div>

    <p style="font-size: 13px; color: #64748B;">
        Thank you for trusting BMANNY Partners Inc. We are committed to delivering the highest quality finished products for your brand.
    </p>
@endsection
