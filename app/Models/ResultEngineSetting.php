<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultEngineSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'exam_id',
        'grading_scale',
        'pass_percentage',
        'optional_subject_name',
        'is_published',
        'published_at',
        'last_processed_at',
        'processed_count',
    ];

    protected function casts(): array
    {
        return [
            'pass_percentage' => 'float',
            'is_published' => 'boolean',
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
