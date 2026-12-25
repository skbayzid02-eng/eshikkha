<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultPublishAudit extends Model
{
    protected $fillable = [
        'institution_id',
        'exam_id',
        'old_status',
        'new_status',
        'published_by_user_id',
        'ip_address',
        'notes',
    ];

    protected static function booted(): void
    {
        static::created(function (self $audit): void {
            ActivityLogger::recordAudit(
                category: 'academic',
                action: 'result_publish_changed',
                description: "Exam #{$audit->exam_id} publish status changed from '{$audit->old_status}' to '{$audit->new_status}'.",
                subject: $audit,
                institutionId: (int) $audit->institution_id,
                oldData: ['status' => $audit->old_status],
                newData: ['status' => $audit->new_status],
                referenceId: "EXM-{$audit->exam_id}"
            );
        });
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by_user_id');
    }
}
