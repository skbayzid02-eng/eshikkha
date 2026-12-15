<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HostelAllocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'hostel_building_id',
        'hostel_room_id',
        'student_id',
        'bed_number',
        'monthly_seat_fee',
        'monthly_meal_fee',
        'meal_plan',
        'check_in_date',
        'check_out_date',
        'guardian_emergency_phone',
        'status',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'monthly_seat_fee' => 'decimal:2',
            'monthly_meal_fee' => 'decimal:2',
            'check_in_date' => 'date',
            'check_out_date' => 'date',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(HostelBuilding::class, 'hostel_building_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(HostelRoom::class, 'hostel_room_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function gatePasses(): HasMany
    {
        return $this->hasMany(HostelGatePass::class);
    }

    public function mealLogs(): HasMany
    {
        return $this->hasMany(HostelMealLog::class);
    }

    public function getMonthlyTotalAttribute(): float
    {
        return (float) $this->monthly_seat_fee + (float) $this->monthly_meal_fee;
    }
}
