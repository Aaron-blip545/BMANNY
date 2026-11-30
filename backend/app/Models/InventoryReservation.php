<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryReservation extends Model
{
    protected $table = 'inventory_reservations';

    protected $primaryKey = 'reservation_id';

    protected $fillable = [
        'quotation_id',
        'product_id',
        'quantity',
        'status',
        'expires_at',
        'released_at',
        'release_reason',
    ];

    protected $casts = [
        'quantity'    => 'float',
        'expires_at'  => 'datetime',
        'released_at' => 'datetime',
    ];

    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_id', 'quotation_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }
}
