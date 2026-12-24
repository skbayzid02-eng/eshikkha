<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeworkSubmission extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'homework_id',
        'student_id',
        'answer_text',
        'attachment_url',
        'attachment_name',
        'attachment_type',
        'status',
        'marks_obtained',
        'teacher_feedback',
        'submitted_at',
        'graded_at',
        'graded_by_teacher_id',
    ];

    protected function casts(): array
    {
        return [
            'marks_obtained' => 'integer',
            'submitted_at' => 'datetime',
            'graded_at' => 'datetime',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function homework(): BelongsTo
    {
        return $this->belongsTo(Homework::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function gradedByTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'graded_by_teacher_id');
    }
}
