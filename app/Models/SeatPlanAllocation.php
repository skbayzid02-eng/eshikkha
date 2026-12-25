<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class SeatPlanAllocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'seat_plan_id',
        'student_id',
        'academic_class_id',
        'section_id',
        'row_no',
        'col_no',
        'bench_no',
        'seat_index',
        'seat_code',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $allocation): void {
            $seatPlan = $allocation->seat_plan_id
                ? SeatPlan::query()->find($allocation->seat_plan_id)
                : null;

            if ($seatPlan && ! $allocation->institution_id) {
                $allocation->institution_id = $seatPlan->institution_id;
            }

            $institutionId = (int) $allocation->institution_id;

            if ($seatPlan && $institutionId > 0 && (int) $seatPlan->institution_id !== $institutionId) {
                throw new InvalidArgumentException('Seat plan allocation seat plan must belong to the same institution.');
            }

            if ($allocation->student_id && $institutionId > 0) {
                $student = Student::query()->find($allocation->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Seat plan allocation student must belong to the same institution.');
                }
            }

            if ($allocation->academic_class_id && $institutionId > 0) {
                $class = AcademicClass::query()->find($allocation->academic_class_id);
                if ($class && (int) $class->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Seat plan allocation class must belong to the same institution.');
                }
            }

            if ($allocation->section_id && $institutionId > 0) {
                $section = Section::query()->find($allocation->section_id);
                if ($section && (int) $section->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Seat plan allocation section must belong to the same institution.');
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_no' => 'integer',
            'col_no' => 'integer',
            'bench_no' => 'integer',
            'seat_index' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function seatPlan(): BelongsTo
    {
        return $this->belongsTo(SeatPlan::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
