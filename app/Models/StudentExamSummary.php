<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class StudentExamSummary extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'exam_id',
        'student_id',
        'total_marks_possible',
        'total_marks_obtained',
        'percentage',
        'gpa',
        'cgpa',
        'grade',
        'section_merit_rank',
        'class_merit_rank',
        'total_students_section',
        'total_students_class',
        'status',
        'remarks',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $summary): void {
            $institutionId = (int) $summary->institution_id;

            if ($summary->exam_id) {
                $exam = Exam::query()->find($summary->exam_id);
                if ($exam && (int) $exam->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Exam summary exam must belong to the same institution.');
                }
            }

            if ($summary->student_id) {
                $student = Student::query()->find($summary->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Exam summary student must belong to the same institution.');
                }
            }

            $status = (string) ($summary->status ?? 'pending');
            if ($status !== 'pending') {
                if ((float) ($summary->total_marks_possible ?? 0) <= 0) {
                    throw new InvalidArgumentException('Cannot finalize exam summary without positive total_marks_possible.');
                }

                if ($summary->gpa === null || $summary->grade === null || trim((string) $summary->grade) === '') {
                    throw new InvalidArgumentException('Finalized exam summary requires explicitly computed GPA and grade.');
                }

                if ($summary->exam_id && $summary->student_id) {
                    $hasResults = ExamResult::query()
                        ->where('institution_id', $institutionId)
                        ->where('exam_id', $summary->exam_id)
                        ->where('student_id', $summary->student_id)
                        ->exists();

                    if (! $hasResults) {
                        throw new InvalidArgumentException('Cannot finalize exam summary when student has no exam results.');
                    }
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'total_marks_possible' => 'decimal:2',
            'total_marks_obtained' => 'decimal:2',
            'percentage' => 'decimal:2',
            'gpa' => 'decimal:2',
            'cgpa' => 'decimal:2',
            'section_merit_rank' => 'integer',
            'class_merit_rank' => 'integer',
            'total_students_section' => 'integer',
            'total_students_class' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
