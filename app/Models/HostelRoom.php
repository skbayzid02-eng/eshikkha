<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class HostelRoom extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'institution_id',
        'hostel_building_id',
        'room_number',
        'floor_label',
        'room_type',
        'bed_capacity',
        'monthly_seat_fee',
        'monthly_meal_fee',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'bed_capacity' => 'integer',
            'monthly_seat_fee' => 'decimal:2',
            'monthly_meal_fee' => 'decimal:2',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(HostelBuilding::class, 'hostel_building_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(HostelAllocation::class);
    }

    public function activeAllocations(): HasMany
    {
        return $this->hasMany(HostelAllocation::class)->whereIn('status', ['active', 'on_leave']);
    }
}
