<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Quotation extends Model
{
    // FIXED: this was an empty stub. Every other model in this project
    // declares its primary key explicitly - Quotation was the odd one out,
    // which is what let QuotationController's whereHas('inquiry') call
    // silently have no relationship to actually use.
    protected $primaryKey = 'quotation_id';

    protected $fillable = [
        'inquiry_id',
        'total_amount',
        'initial_payment_amount',
        'balance_payment_amount',
        'item_details',
        'product_specification',
        'status',
        'is_rush',
        'rush_fee',
        'valid_until',
        'stock_reserved_until',
        'reservation_status',
        'payment_method',
        'payment_proof_path',
        'payment_submitted_at',
        'payment_rejection_reason',
    ];

    protected $casts = [
        'initial_payment_amount' => 'decimal:2',
        'balance_payment_amount' => 'decimal:2',
        'is_rush'                => 'boolean',
        'rush_fee'               => 'decimal:2',
        'valid_until'            => 'date:Y-m-d',
        'stock_reserved_until'   => 'datetime',
        'payment_submitted_at'   => 'datetime',
        'product_specification'  => 'array',
    ];

    protected $appends = [
        'payment_proof_url',
        'is_expired',
    ];

    public function inquiry()
    {
        return $this->belongsTo(Inquiry::class, 'inquiry_id', 'inquiry_id');
    }

    public function order()
    {
        return $this->hasOne(Order::class, 'quotation_id', 'quotation_id');
    }

    public function inventoryReservations()
    {
        return $this->hasMany(InventoryReservation::class, 'quotation_id', 'quotation_id');
    }

    public function getPaymentProofUrlAttribute(): ?string
    {
        return $this->payment_proof_path
            ? Storage::disk('public')->url($this->payment_proof_path)
            : null;
    }

    public function getIsExpiredAttribute(): bool
    {
        if ($this->status === 'expired') {
            return true;
        }
        if ($this->status !== 'sent' || $this->payment_submitted_at) {
            return false;
        }
        if (! $this->valid_until) {
            return false;
        }

        return $this->valid_until->copy()->endOfDay()->isPast();
    }

    /**
     * Mark any past-due unpaid 'sent' quotations as 'expired' and
     * automatically cancel the parent inquiry with lost_reason = 'Quotation Expired'.
     */
    public static function expireOverdue(): int
    {
        \App\Services\InventoryService::releaseExpiredReservations();

        $overdue = static::with(['inquiry.client.user'])
            ->where('status', 'sent')
            ->whereNull('payment_submitted_at')
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', now()->toDateString())
            ->get();

        foreach ($overdue as $quote) {
            $quote->update(['status' => 'expired']);
            \App\Services\InventoryService::releaseQuotationReservations($quote, 'expired', 'Quotation expired');
            if ($quote->inquiry && ! in_array($quote->inquiry->status, ['converted', 'lost', 'cancelled'], true) && ! $quote->inquiry->cancelled_at) {
                $prev = $quote->inquiry->status;
                $expiryStr = $quote->valid_until->format('Y-m-d');
                $remark = "Auto-cancelled: Quotation #{$quote->quotation_id} expired on {$expiryStr} without payment.";

                $quote->inquiry->update([
                    'status'              => 'cancelled',
                    'cancelled_at'        => now(),
                    'lost_reason'         => 'Quotation Expired',
                    'cancellation_reason' => "Quotation #{$quote->quotation_id} expired past its validity date ({$expiryStr}).",
                    'status_remarks'      => $remark,
                ]);
                $quote->inquiry->recordStatusChange(
                    $prev,
                    'cancelled',
                    'Quotation Expired',
                    $remark
                );

                if ($quote->inquiry->client && $quote->inquiry->client->user) {
                    \App\Services\NotificationService::send(
                        $quote->inquiry->client->user->user_id,
                        'quotation',
                        "Quotation #{$quote->quotation_id} Expired",
                        "Your quotation expired on {$expiryStr} and Inquiry #{$quote->inquiry->inquiry_id} was automatically cancelled. Submit a new inquiry or contact Sales anytime to request a fresh quote.",
                        [
                            'inquiry_id'   => $quote->inquiry->inquiry_id,
                            'quotation_id' => $quote->quotation_id,
                            'status'       => 'expired',
                        ]
                    );
                }

                if ($quote->inquiry->client_id) {
                    \App\Services\ClientRiskService::evaluateClient((int) $quote->inquiry->client_id);
                }
            }
        }

        return $overdue->count();
    }
}
