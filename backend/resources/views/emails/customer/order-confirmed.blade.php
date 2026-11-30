@extends('emails.customer.layout')

@section('header_badge')
    <span class="badge badge-green">Order Confirmed & Approved</span>
@endsection

@section('content')
    <h1 class="greeting">Hello, {{ $customerName }}!</h1>
    
    <p class="intro-text">
        Great news! Your custom manufacturing order has been successfully recorded, your initial deposit is verified, and your batch has been officially <strong>Approved for Production</strong>.
    </p>

    <div class="card-box">
        <div class="card-title">Order & Specification Summary</div>
        
        <div class="detail-row">
            <span class="detail-label">Order Reference:</span>
            <span class="detail-value" style="font-family: monospace; color: #1E40AF; font-size: 14px;">#ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Order Date:</span>
            <span class="detail-value">{{ $order->created_at ? $order->created_at->format('M d, Y') : now()->format('M d, Y') }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Current Status:</span>
            <span class="detail-value">
                <span class="badge badge-green">Approved for Production</span>
            </span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Product / Formulation:</span>
            <span class="detail-value">{{ $productName ?? 'Custom OEM Formulation' }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Batch Quantity:</span>
            <span class="detail-value">{{ number_format($quantity) }} units</span>
        </div>

        @if(($order->priority ?? '') === 'rush')
        <div class="detail-row">
            <span class="detail-label">Production Priority:</span>
            <span class="detail-value">
                <span style="background-color: #FEE2E2; color: #991B1B; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 800; text-transform: uppercase;">
                    &#9889; Expedited Rush (Fast-Tracked)
                </span>
            </span>
        </div>
        @endif

        @if(!empty($estimatedCompletion))
        <div class="detail-row">
            <span class="detail-label">Est. Completion Target:</span>
            <span class="detail-value" style="color: #1E40AF;">{{ $estimatedCompletion }}</span>
        </div>
        @endif
    </div>

    <div class="card-box" style="margin-top: 16px;">
        <div class="card-title">Payment & Balance Details</div>

        @if(($order->quotation?->is_rush ?? false) && (float)($order->quotation?->rush_fee ?? 0) > 0)
        <div class="detail-row">
            <span class="detail-label">Rush Turnaround Fee (20%):</span>
            <span class="detail-value" style="color: #DC2626; font-weight: 700;">
                +₱{{ number_format((float)$order->quotation->rush_fee, 2) }}
            </span>
        </div>
        @endif

        <div class="detail-row">
            <span class="detail-label">Total Contract Value:</span>
            <span class="detail-value" style="color: #0F172A; font-weight: 700;">₱{{ number_format((float)$order->total_amount, 2) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Initial Deposit Paid (50%):</span>
            <span class="detail-value" style="color: #047857; font-weight: 700;">₱{{ number_format((float)$initialPaymentAmount, 2) }} &nbsp;<span style="font-size: 11px; background-color: #D1FAE5; color: #065F46; padding: 2px 6px; border-radius: 4px;">VERIFIED</span></span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Outstanding Balance Due:</span>
            <span class="detail-value" style="color: {{ $remainingBalance <= 0 ? '#047857' : '#B45309' }}; font-weight: 700;">
                {{ $remainingBalance <= 0 ? '₱0.00 (Fully Settled)' : '₱' . number_format((float)$remainingBalance, 2) }}
            </span>
        </div>
    </div>

    @if(($order->priority ?? '') === 'rush')
    <div class="highlight-box" style="background-color: #FEF2F2; border-color: #F87171; color: #991B1B;">
        <strong>Expedited Rush Batch Allocated:</strong><br>
        Your order is flagged for high-priority fast-track production scheduling (3–5 business days). Raw materials have been staged for priority machine run allocation and dedicated shift scheduling.
    </div>
    @else
    <div class="highlight-box">
        <strong>Material Allocation & Scheduling in Progress:</strong><br>
        Your 50% deposit has unlocked raw material allocation. Raw components, custom packaging, and formulation assets are currently being reserved for the production floor. You will receive an automated email notification as soon as active manufacturing begins.
    </div>
    @endif

    <p style="font-size: 13px; color: #64748B;">
        Thank you for trusting BMANNY Partners Inc. We are dedicated to delivering premium quality OEM products for your brand.
    </p>
@endsection
