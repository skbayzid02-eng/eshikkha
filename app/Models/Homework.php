<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Homework extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'homeworks';

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'academic_class_id',
        'section_id',
        'teacher_id',
        'subject_id',
        'subject',
        'book_name',
        'chapter_name',
        'page_number',
        'title',
        'description',
        'assigned_date',
        'due_date',
        'total_marks',
        'status',
        'notification_sent_count',
        'notification_sent_at',
        'color_theme',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'assigned_date' => 'date',
            'due_date' => 'date',
            'submitted_at' => 'datetime',
            'notification_sent_count' => 'integer',
            'notification_sent_at' => 'datetime',
        ];
    }

    public function effectiveStatus(): string
    {
        if (in_array($this->status, ['submitted', 'completed'], true)) {
            return (string) $this->status;
        }

        if ($this->due_date && $this->due_date->isBefore(today())) {
            return 'overdue';
        }

        return (string) ($this->status ?: 'pending');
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

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(HomeworkSubmission::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(HomeworkRevision::class)->latest();
    }
}
