<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerEmailLog extends Model
{
    use HasFactory;

    protected $primaryKey = 'log_id';

    protected $fillable = [
        'entity_type',
        'entity_id',
        'event_type',
        'recipient_email',
        'subject',
        'status',
        'error_message',
        'sent_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
    ];

    /**
     * Check if a specific customer email was already logged as sent.
     */
    public static function hasBeenSent(string $entityType, int $entityId, string $eventType): bool
    {
        return self::where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->where('event_type', $eventType)
            ->where('status', 'sent')
            ->exists();
    }
}
