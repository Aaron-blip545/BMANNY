@extends('emails.customer.layout')

@section('header_badge')
    <span class="badge badge-purple">In Production</span>
@endsection

@section('content')
    <h1 class="greeting">Hello, {{ $customerName }}!</h1>
    
    <p class="intro-text">
        Exciting news! Manufacturing has commenced for <strong>Order #ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</strong>. Your custom formulation has entered the active factory schedule.
    </p>

    <div class="card-box">
        <div class="card-title">Manufacturing Milestones</div>
        
        <div class="detail-row">
            <span class="detail-label">Order Number:</span>
            <span class="detail-value" style="font-family: monospace; color: #1E40AF;">#ORD-{{ str_pad($order->order_id, 4, '0', STR_PAD_LEFT) }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Product / Formulation:</span>
            <span class="detail-value">{{ $productName ?? 'Custom OEM Formulation' }}</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Batch Size:</span>
            <span class="detail-value">{{ number_format($quantity) }} units</span>
        </div>

        <div class="detail-row">
            <span class="detail-label">Current Stage:</span>
            <span class="detail-value">
                <span class="badge badge-purple">Blender & Packaging Line Active</span>
            </span>
        </div>

        @if(!empty($targetCompletion))
        <div class="detail-row">
            <span class="detail-label">Target Completion:</span>
            <span class="detail-value" style="font-weight: 700; color: #1E40AF;">{{ $targetCompletion }}</span>
        </div>
        @endif
    </div>

    @if(!empty($remarks))
    <div class="card-box" style="background-color: #FFFFFF;">
        <div class="card-title">Production Notes & Remarks</div>
        <div style="font-size: 13px; color: #475569; line-height: 1.6;">
            {{ $remarks }}
        </div>
    </div>
    @endif

    <div class="highlight-box">
        <strong>Quality Control in Progress:</strong><br>
        During this run, our laboratory technicians perform rigorous quality checks including blend uniformity testing, moisture content verification, pouch seal integrity, and weight tolerance audits.
    </div>

    <p style="font-size: 13px; color: #64748B;">
        We will alert you immediately once your batch finishes final packing and enters the dispatch staging bay.
    </p>
@endsection
