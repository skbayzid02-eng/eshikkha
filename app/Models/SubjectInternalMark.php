<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class SubjectInternalMark extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_result_id',
        'item_name',
        'marks_obtained',
        'total_marks',
        'attendance_rate',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $mark): void {
            $mark->item_name = trim((string) $mark->item_name);

            if ($mark->item_name === '') {
                throw new InvalidArgumentException('Internal assessment item_name cannot be empty.');
            }

            if ((float) $mark->marks_obtained < 0) {
                throw new InvalidArgumentException('Internal assessment marks_obtained cannot be negative.');
            }

            if ((float) $mark->total_marks > 0 && (float) $mark->marks_obtained > (float) $mark->total_marks) {
                throw new InvalidArgumentException('Internal assessment marks_obtained cannot exceed total_marks.');
            }

            if ($mark->attendance_rate !== null) {
                $rate = (float) $mark->attendance_rate;
                if ($rate < 0 || $rate > 100) {
                    throw new InvalidArgumentException('Attendance rate must be between 0 and 100.');
                }
            }
        });
    }

    /**
     * Compute real attendance percentage for an ExamResult from Attendance records.
     * Returns null when no attendance records exist (never fabricates a default rate).
     */
    public static function calculateAttendanceRateForResult(ExamResult $result): ?float
    {
        $query = Attendance::query()
            ->where('institution_id', $result->institution_id)
            ->where('student_id', $result->student_id);

        if ($result->academic_year_id) {
            $query->where('academic_year_id', $result->academic_year_id);
        }

        $total = (clone $query)->count();
        if ($total === 0) {
            return null;
        }

        $present = (clone $query)
            ->whereIn('status', ['present', 'late', 'half_day'])
            ->count();

        return round(($present / $total) * 100, 2);
    }

    protected function casts(): array
    {
        return [
            'marks_obtained' => 'decimal:2',
            'total_marks' => 'decimal:2',
            'attendance_rate' => 'decimal:2',
        ];
    }

    public function examResult(): BelongsTo
    {
        return $this->belongsTo(ExamResult::class);
    }
}
