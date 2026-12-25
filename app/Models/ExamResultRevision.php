<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamResultRevision extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'exam_id',
        'exam_result_id',
        'student_id',
        'subject_name',
        'old_obtained_marks',
        'new_obtained_marks',
        'old_grade',
        'new_grade',
        'workflow_status_at_edit',
        'reason',
        'edited_by_user_id',
        'ip_address',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_obtained_marks' => 'decimal:2',
            'new_obtained_marks' => 'decimal:2',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function examResult(): BelongsTo
    {
        return $this->belongsTo(ExamResult::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function editedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by_user_id');
    }
}
