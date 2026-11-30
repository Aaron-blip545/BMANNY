<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InquiryCustomization extends Model
{
    use HasFactory;

    protected $primaryKey = 'customization_id';

    protected $fillable = [
        'inquiry_id',
        'customization_type',
        'selected_package',
        'packaging_type',
        'packaging_finish',
        'serving_size',
        'formulation_notes',
        'requested_ingredient_note',
        'design_file_path',
        'logo_status',
        'logo_verified_by',
        'logo_verified_at',
        'logo_remarks',
        'client_notes',
    ];

    protected $casts = [
        'logo_verified_at' => 'datetime',
    ];

    public function inquiry()
    {
        return $this->belongsTo(Inquiry::class, 'inquiry_id', 'inquiry_id');
    }

    public function logoVerifier()
    {
        return $this->belongsTo(User::class, 'logo_verified_by', 'user_id');
    }
}
