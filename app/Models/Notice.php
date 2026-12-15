<?php

namespace App\Models;

use App\Models\Concerns\HasAttachment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notice extends Model
{
    use HasAttachment, HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'title',
        'content',
        'attachment_path',
        'audience',
        'recipient_type',
        'recipient_id',
        'recipient_name',
        'published_at',
        'is_pinned',
        'sent_via_sms',
    ];

    protected $appends = [
        'attachment_url',
        'attachment_type',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'date',
            'is_pinned' => 'boolean',
            'sent_via_sms' => 'boolean',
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
}
