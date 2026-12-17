<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportVehicle extends Model
{
    use HasFactory;

    /**
     * @var array<string, string>
     */
    public const VEHICLE_TYPES = [
        'school_bus' => 'স্কুল বাস',
        'minibus' => 'মিনিবাস',
        'microbus' => 'মাইক্রোবাস',
        'van' => 'স্কুল ভ্যান',
    ];

    protected $fillable = [
        'institution_id',
        'bus_number',
        'registration_no',
        'vehicle_type',
        'seat_capacity',
        'driver_name',
        'driver_phone',
        'driver_license_no',
        'helper_name',
        'helper_phone',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seat_capacity' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function routes(): HasMany
    {
        return $this->hasMany(TransportRoute::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(TransportAllocation::class);
    }

    public function activeAllocations(): HasMany
    {
        return $this->hasMany(TransportAllocation::class)->where('status', 'active');
    }

    public function vehicleTypeLabel(): string
    {
        return self::VEHICLE_TYPES[$this->vehicle_type] ?? $this->vehicle_type;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'active' => 'সচল (Active)',
            'maintenance' => 'মেরামতাধীন',
            default => 'নিষ্ক্রিয়',
        };
    }
}
