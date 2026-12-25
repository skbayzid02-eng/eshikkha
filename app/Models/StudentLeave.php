<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentLeave extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * @var array<string, string>
     */
    public const LEAVE_TYPES = [
        'sick' => 'অসুস্থতাজনিত ছুটি',
        'family' => 'পারিবারিক প্রয়োজন',
        'emergency' => 'জরুরি ছুটি',
        'religious' => 'ধর্মীয় / সামাজিক অনুষ্ঠান',
        'personal' => 'ব্যক্তিগত ছুটি',
    ];

    /**
     * @var array<string, string>
     */
    public const APPLIED_BY_TYPES = [
        'student' => 'শিক্ষার্থী',
        'guardian' => 'অভিভাবক',
        'office' => 'অফিস ডেস্ক',
    ];

    protected $fillable = [
        'institution_id',
        'student_id',
        'applied_by_type',
        'guardian_name',
        'guardian_phone',
        'guardian_relation',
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

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function leaveTypeLabel(): string
    {
        return self::LEAVE_TYPES[$this->leave_type] ?? $this->leave_type;
    }

    public function appliedByLabel(): string
    {
        return self::APPLIED_BY_TYPES[$this->applied_by_type ?? 'student'] ?? ($this->applied_by_type ?? 'শিক্ষার্থী');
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
