<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class ClassAttendance extends Model
{
    use HasFactory;

    public const ALLOWED_STATUSES = [
        'present',
        'absent',
        'late',
        'excused',
        'half_day',
    ];

    protected $fillable = [
        'business_key',
        'institution_id',
        'student_id',
        'academic_class_id',
        'section_id',
        'subject_id',
        'teacher_id',
        'academic_year_id',
        'period_number',
        'subject_name',
        'date',
        'status',
        'remarks',
    ];

    /**
     * Build a NULL-safe canonical business key for uniqueness across MySQL and SQLite:
     * institution_id:student_id:academic_year_id:date:period_number:subject_id
     */
    public static function buildBusinessKey(
        int $institutionId,
        int $studentId,
        ?int $academicYearId,
        string $date,
        ?int $periodNumber,
        ?int $subjectId
    ): string {
        return implode(':', [
            $institutionId,
            $studentId,
            $academicYearId ?? 0,
            substr($date, 0, 10),
            $periodNumber ?? 0,
            $subjectId ?? 0,
        ]);
    }

    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            if ($record->status && ! in_array($record->status, self::ALLOWED_STATUSES, true)) {
                throw new InvalidArgumentException("Invalid class attendance status '{$record->status}'.");
            }

            $institutionId = (int) $record->institution_id;

            if ($record->student_id) {
                $student = Student::query()->find($record->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Class attendance student must belong to the same institution.');
                }
            }

            if ($record->academic_class_id) {
                $class = AcademicClass::query()->find($record->academic_class_id);
                if ($class && (int) $class->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Class attendance class must belong to the same institution.');
                }
            }

            if ($record->section_id) {
                $section = Section::query()->find($record->section_id);
                if ($section && (int) $section->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Class attendance section must belong to the same institution.');
                }
                if ($section && $record->academic_class_id && (int) $section->academic_class_id !== (int) $record->academic_class_id) {
                    throw new InvalidArgumentException('Class attendance section must belong to the selected class.');
                }
            }

            if ($record->subject_id) {
                $subject = Subject::query()->find($record->subject_id);
                if ($subject && (int) $subject->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Class attendance subject must belong to the same institution.');
                }
            }

            if ($record->teacher_id) {
                $teacher = Teacher::query()->find($record->teacher_id);
                if ($teacher && (int) $teacher->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Class attendance teacher must belong to the same institution.');
                }
            }

            if ($record->academic_year_id) {
                $year = AcademicYear::query()->find($record->academic_year_id);
                if ($year && (int) $year->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Class attendance academic year must belong to the same institution.');
                }
            }

            $record->business_key = self::buildBusinessKey(
                $institutionId,
                (int) $record->student_id,
                $record->academic_year_id ? (int) $record->academic_year_id : null,
                (string) $record->date,
                $record->period_number !== null ? (int) $record->period_number : null,
                $record->subject_id ? (int) $record->subject_id : null
            );
        });

        static::updated(function (self $record): void {
            if ($record->wasChanged('status')) {
                ClassAttendanceAuditLog::query()->create([
                    'institution_id' => $record->institution_id,
                    'class_attendance_id' => $record->id,
                    'student_id' => $record->student_id,
                    'date' => substr((string) $record->date, 0, 10),
                    'old_status' => $record->getOriginal('status'),
                    'new_status' => $record->status,
                    'changed_by_user_id' => Auth::id(),
                    'ip_address' => request()?->ip(),
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'date' => 'string',
            'period_number' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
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

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ClassAttendanceAuditLog::class);
    }
}
