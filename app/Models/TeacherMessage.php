<?php

namespace App\Models;

use App\Models\Concerns\HasAttachment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherMessage extends Model
{
    use HasAttachment, HasFactory;

    protected $fillable = [
        'teacher_id',
        'institution_id',
        'academic_year_id',
        'sender_name',
        'sender_role',
        'category',
        'title',
        'message',
        'attachment_path',
        'sent_via_sms',
        'sms_phone',
        'is_read',
    ];

    protected $appends = [
        'attachment_url',
        'attachment_type',
    ];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'sent_via_sms' => 'boolean',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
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
