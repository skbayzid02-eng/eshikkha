<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherLeave extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Annual leave quotas aligned with TeacherApiController.
     *
     * @var array<string, array{label_bn: string, quota: int}>
     */
    public const LEAVE_QUOTAS = [
        'casual' => ['label_bn' => 'নৈমিত্তিক ছুটি', 'quota' => 15],
        'sick' => ['label_bn' => 'অসুস্থতাজনিত ছুটি', 'quota' => 14],
        'earned' => ['label_bn' => 'অর্জিত ছুটি', 'quota' => 10],
        'emergency' => ['label_bn' => 'জরুরি ছুটি', 'quota' => 5],
        'unpaid' => ['label_bn' => 'বিনা বেতনে ছুটি', 'quota' => 0],
    ];

    public const TOTAL_PAID_QUOTA = 44;

    protected $fillable = [
        'institution_id',
        'teacher_id',
        'leave_type',
        'title',
        'start_date',
        'end_date',
        'days_count',
        'reason',
        'status',
        'approved_by',
        'approved_by_user_id',
        'admin_remarks',
        'reviewed_at',
        'cancelled_by',
        'cancelled_by_user_id',
        'cancelled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'days_count' => 'integer',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function leaveTypeLabel(): string
    {
        return self::LEAVE_QUOTAS[$this->leave_type]['label_bn'] ?? $this->leave_type;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'অনুমোদনের অপেক্ষায়',
            self::STATUS_APPROVED => 'অনুমোদিত',
            self::STATUS_REJECTED => 'প্রত্যাখ্যাত',
            self::STATUS_CANCELLED => 'বাতিলকৃত',
            default => $this->status,
        };
    }
}
