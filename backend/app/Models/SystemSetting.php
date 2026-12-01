<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    protected $table = 'system_settings';

    protected $fillable = [
        'key',
        'value',
        'updated_by',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return $default;
            }

            $record = static::where('key', $key)->first();

            return $record?->value ?? $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function setValue(string $key, mixed $value, ?int $updatedBy = null): static
    {
        return static::updateOrCreate(
            ['key' => $key],
            [
                'value'      => $value !== null ? (string) $value : null,
                'updated_by' => $updatedBy,
            ]
        );
    }
}
