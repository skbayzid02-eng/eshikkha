<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class ExamResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'exam_id',
        'exam_type_id',
        'student_id',
        'subject_id',
        'subject_name',
        'credits',
        'total_marks',
        'theory_marks',
        'practical_marks',
        'internal_marks',
        'obtained_marks',
        'highest_marks',
        'grade',
        'grade_point',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $result): void {
            $institutionId = (int) $result->institution_id;

            if ($result->exam_id) {
                $exam = Exam::query()->find($result->exam_id);
                if ($exam && (int) $exam->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Exam result exam must belong to the same institution.');
                }
            }

            if ($result->student_id) {
                $student = Student::query()->find($result->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Exam result student must belong to the same institution.');
                }
            }

            if ($result->subject_id) {
                $subject = Subject::query()->find($result->subject_id);
                if ($subject && (int) $subject->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Exam result subject must belong to the same institution.');
                }
            }

            if ($result->academic_year_id) {
                $year = AcademicYear::query()->find($result->academic_year_id);
                if ($year && (int) $year->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Exam result academic year must belong to the same institution.');
                }
            }
        });

        static::updated(function (self $result): void {
            $changed = $result->getChanges();
            unset($changed['updated_at']);
            if ($changed === []) {
                return;
            }

            $old = array_intersect_key($result->getOriginal(), $changed);
            ActivityLogger::recordAudit(
                category: 'academic',
                action: 'exam_marks_changed',
                description: "Exam #{$result->exam_id} marks updated for Student #{$result->student_id} ({$result->subject_name}).",
                subject: $result,
                institutionId: (int) $result->institution_id,
                oldData: $old,
                newData: $changed,
                referenceId: "EXM-{$result->exam_id}-STU-{$result->student_id}"
            );
        });
    }

    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'total_marks' => 'integer',
            'theory_marks' => 'decimal:2',
            'practical_marks' => 'decimal:2',
            'internal_marks' => 'decimal:2',
            'obtained_marks' => 'decimal:2',
            'highest_marks' => 'decimal:2',
            'grade_point' => 'decimal:2',
        ];
    }

    public function internalItems(): HasMany
    {
        return $this->hasMany(SubjectInternalMark::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function examType(): BelongsTo
    {
        return $this->belongsTo(ExamType::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
