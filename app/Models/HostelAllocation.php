<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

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
        'active_lock',
        'remarks',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $allocation): void {
            $institutionId = (int) $allocation->institution_id;

            if ($allocation->hostel_building_id) {
                $building = HostelBuilding::withTrashed()->find($allocation->hostel_building_id);
                if ($building && (int) $building->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Hostel allocation building must belong to the same institution.');
                }
            }

            if ($allocation->hostel_room_id) {
                $room = HostelRoom::withTrashed()->find($allocation->hostel_room_id);
                if ($room && (int) $room->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Hostel allocation room must belong to the same institution.');
                }
                if ($room && $allocation->hostel_building_id && (int) $room->hostel_building_id !== (int) $allocation->hostel_building_id) {
                    throw new InvalidArgumentException('Hostel allocation room must belong to the selected building.');
                }
            }

            if ($allocation->student_id) {
                $student = Student::query()->find($allocation->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Hostel allocation student must belong to the same institution.');
                }
            }

            if ($allocation->academic_year_id) {
                $year = AcademicYear::query()->find($allocation->academic_year_id);
                if ($year && (int) $year->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Hostel allocation academic year must belong to the same institution.');
                }
            }

            $allocation->active_lock = in_array((string) $allocation->status, ['active', 'on_leave'], true)
                ? 1
                : null;
        });
    }

    protected function casts(): array
    {
        return [
            'monthly_seat_fee' => 'decimal:2',
            'monthly_meal_fee' => 'decimal:2',
            'check_in_date' => 'date',
            'check_out_date' => 'date',
            'active_lock' => 'integer',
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
