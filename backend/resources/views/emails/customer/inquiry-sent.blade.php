@extends('emails.customer.layout')

@section('header_badge')
    <span class="badge badge-blue">Inquiry Received</span>
@endsection

@section('content')
    <h1 class="greeting">Hello, {{ $customerName }}!</h1>
    
    <p class="intro-text">
        Thank you for choosing <strong>BMANNY</strong> for your custom OEM rebranding and manufacturing needs. We have successfully received your inquiry and our team is already reviewing your product specifications.
    </p>

    <div class="card-box">
        <div class="card-title">Inquiry Overview</div>
        
        <div class="detail-row">
            <span class="detail-label">Reference Number:</span>
            <span class="detail-value" style="font-family: monospace; color: #1E40AF;">#INQ-{{ str_pad($inquiry->inquiry_id, 4, '0', STR_PAD_LEFT) }}</span>
        </div>
        
        <div class="detail-row">
            <span class="detail-label">Submission Date:</span>
            <span class="detail-value">{{ $inquiry->created_at ? $inquiry->created_at->format('M d, Y h:i A') : now()->format('M d, Y h:i A') }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Current Status:</span>
            <span class="detail-value">
                <span class="badge badge-amber">{{ ucfirst($inquiry->status ?? 'Under Review') }}</span>
            </span>
        </div>

        @if(!empty($packageType))
        <div class="detail-row">
            <span class="detail-label">Selected Package:</span>
            <span class="detail-value">{{ $packageType }}</span>
        </div>
        @endif

        @if(!empty($packagingFormat))
        <div class="detail-row">
            <span class="detail-label">Packaging Type:</span>
            <span class="detail-value">{{ $packagingFormat }}</span>
        </div>
        @endif

        @if(!empty($requestedQuantity))
        <div class="detail-row">
            <span class="detail-label">Requested Quantity:</span>
            <span class="detail-value">{{ number_format($requestedQuantity) }} units</span>
        </div>
        @endif
    </div>

    @if(!empty($inquirySummary))
    <div class="card-box" style="background-color: #FFFFFF;">
        <div class="card-title">Customization Notes</div>
        <div style="font-size: 13px; color: #475569; line-height: 1.6; white-space: pre-line;">
            {{ $inquirySummary }}
        </div>
    </div>
    @endif

    <div class="highlight-box">
        <strong>What happens next?</strong><br>
        Our Product Engineering and Formulation team will evaluate your ingredients, packaging options, and MOQ requirements. A dedicated Sales Agent will follow up with an official quotation within <strong>1 to 2 business days</strong>.
    </div>

    <p style="font-size: 13px; color: #64748B; margin-top: 24px;">
        Need to update your specifications before we quote? Simply message us through the BMANNY mobile app or contact your sales representative directly.
    </p>
@endsection
