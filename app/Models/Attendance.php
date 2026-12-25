<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class Attendance extends Model
{
    use HasFactory;

    /**
     * Canonical attendance statuses supported consistently across web, API, and reports.
     *
     * @var list<string>
     */
    public const VALID_STATUSES = [
        'present',
        'absent',
        'late',
        'excused',
        'half_day',
    ];

    /**
     * Statuses counted as attended/present in attendance rate calculations.
     *
     * @var list<string>
     */
    public const PRESENT_EQUIVALENT_STATUSES = [
        'present',
        'late',
        'half_day',
    ];

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'student_id',
        'teacher_id',
        'date',
        'status',
        'source_channel',
        'check_in_at',
        'check_out_at',
        'check_in_method',
        'check_in_lat',
        'check_in_lng',
        'check_out_lat',
        'check_out_lng',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'check_in_lat' => 'float',
            'check_in_lng' => 'float',
            'check_out_lat' => 'float',
            'check_out_lng' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $attendance): void {
            $allowed = array_merge(self::VALID_STATUSES, ['leave']);
            if ($attendance->status !== null && ! in_array($attendance->status, $allowed, true)) {
                throw new InvalidArgumentException("Invalid attendance status: {$attendance->status}");
            }

            if ($attendance->student_id) {
                $student = Student::withTrashed()->find($attendance->student_id);
                if ($student && (int) $student->institution_id !== (int) $attendance->institution_id) {
                    throw new InvalidArgumentException('Attendance student_id must belong to the same institution.');
                }
            }

            if ($attendance->academic_year_id) {
                $year = AcademicYear::find($attendance->academic_year_id);
                if ($year && (int) $year->institution_id !== (int) $attendance->institution_id) {
                    throw new InvalidArgumentException('Attendance academic_year_id must belong to the same institution.');
                }
            }
        });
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

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AttendanceAuditLog::class);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(AttendanceNotificationLog::class);
    }
}
