<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class StudentEnrollment extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'student_id',
        'academic_class_id',
        'section_id',
        'roll_number',
        'enrollment_date',
        'status',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $enrollment): void {
            $institutionId = (int) $enrollment->institution_id;

            if ($enrollment->academic_year_id) {
                $year = AcademicYear::query()->find($enrollment->academic_year_id);
                if ($year && (int) $year->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Enrollment academic year must belong to the same institution.');
                }
            }

            if ($enrollment->student_id) {
                $student = Student::query()->find($enrollment->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Enrollment student must belong to the same institution.');
                }
            }

            if ($enrollment->academic_class_id) {
                $class = AcademicClass::query()->find($enrollment->academic_class_id);
                if ($class && (int) $class->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Enrollment class must belong to the same institution.');
                }
            }

            if ($enrollment->section_id) {
                $section = Section::query()->find($enrollment->section_id);
                if ($section && (int) $section->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Enrollment section must belong to the same institution.');
                }
                if ($section && $enrollment->academic_class_id && (int) $section->academic_class_id !== (int) $enrollment->academic_class_id) {
                    throw new InvalidArgumentException('Enrollment section must belong to the selected class.');
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'enrollment_date' => 'date',
            'roll_number' => 'integer',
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
