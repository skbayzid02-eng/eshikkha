<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultEngineSetting extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'institution_id',
        'exam_id',
        'grading_scale',
        'pass_percentage',
        'custom_grading_scale',
        'optional_subject_name',
        'is_published',
        'workflow_status',
        'approved_at',
        'approved_by_user_id',
        'published_at',
        'published_by_user_id',
        'last_processed_at',
        'processed_count',
    ];

    protected function casts(): array
    {
        return [
            'pass_percentage' => 'float',
            'custom_grading_scale' => 'array',
            'is_published' => 'boolean',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'last_processed_at' => 'datetime',
            'processed_count' => 'integer',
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
}
