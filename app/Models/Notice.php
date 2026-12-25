<?php

namespace App\Models;

use App\Models\Concerns\HasAttachment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Notice extends Model
{
    use HasAttachment, HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'academic_class_id',
        'section_id',
        'title',
        'content',
        'attachment_path',
        'audience',
        'status',
        'scope_type',
        'target_division',
        'target_district',
        'recipient_type',
        'recipient_id',
        'recipient_name',
        'published_at',
        'is_pinned',
        'sent_via_sms',
        'channels',
        'sent_via_email',
        'sent_via_push',
        'created_by_user_id',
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
            'sent_via_email' => 'boolean',
            'sent_via_push' => 'boolean',
            'channels' => 'array',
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

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NoticeDelivery::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(NoticeRevision::class)->orderByDesc('version_number');
    }
}
