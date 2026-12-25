<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use InvalidArgumentException;

class Exam extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'academic_class_id',
        'exam_type_id',
        'title',
        'exam_code',
        'start_date',
        'end_date',
        'session_year',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $exam): void {
            $institutionId = (int) $exam->institution_id;

            if ($exam->academic_year_id) {
                $year = AcademicYear::query()->find($exam->academic_year_id);
                if ($year && (int) $year->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Exam academic year must belong to the same institution.');
                }
            }

            if ($exam->academic_class_id) {
                $class = AcademicClass::query()->find($exam->academic_class_id);
                if ($class && (int) $class->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Exam class must belong to the same institution.');
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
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

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    public function examType(): BelongsTo
    {
        return $this->belongsTo(ExamType::class);
    }

    public function examResults(): HasMany
    {
        return $this->hasMany(ExamResult::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ExamSchedule::class);
    }

    public function summaries(): HasMany
    {
        return $this->hasMany(StudentExamSummary::class);
    }

    public function resultEngineSetting(): HasOne
    {
        return $this->hasOne(ResultEngineSetting::class);
    }

    public function publishAudits(): HasMany
    {
        return $this->hasMany(ResultPublishAudit::class);
    }
}
