<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentFeePayment extends Model
{
    use HasFactory;

    public const SOURCE_INSTITUTION_PANEL = 'institution_panel';

    public const SOURCE_TEACHER_APP = 'teacher_app';

    public const SOURCE_STUDENT_APP = 'student_app';

    public const SOURCE_GUARDIAN_APP = 'guardian_app';

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'student_id',
        'fee_id',
        'receipt_no',
        'category',
        'title',
        'amount',
        'is_refund',
        'reversed_payment_id',
        'payment_method',
        'transaction_ref',
        'collected_by_user_id',
        'collected_by_teacher_id',
        'collected_by_name',
        'collected_by_role',
        'source',
        'notes',
        'paid_at',
    ];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new \LogicException('Student fee payment records are immutable and cannot be deleted. Record a refund/reversal instead.');
        });

        static::created(function (self $payment): void {
            ActivityLogger::recordAudit(
                category: 'finance',
                action: $payment->is_refund ? 'fee_refund' : 'fee_collection',
                description: ($payment->is_refund ? 'Fee refund recorded' : 'Fee payment collected')." ({$payment->receipt_no}) for Student #{$payment->student_id}.",
                subject: $payment,
                institutionId: (int) $payment->institution_id,
                oldData: null,
                newData: [
                    'amount' => (string) $payment->amount,
                    'payment_method' => $payment->payment_method,
                    'is_refund' => (bool) $payment->is_refund,
                ],
                referenceId: $payment->receipt_no ?: "PAY-{$payment->id}"
            );
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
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

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function fee(): BelongsTo
    {
        return $this->belongsTo(Fee::class);
    }

    public function collectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by_user_id');
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_TEACHER_APP => 'শিক্ষক অ্যাপ',
            self::SOURCE_STUDENT_APP => 'স্টুডেন্ট অ্যাপ',
            self::SOURCE_GUARDIAN_APP => 'অভিভাবক অ্যাপ',
            default => 'প্রতিষ্ঠান প্যানেল',
        };
    }

    public function roleLabel(): string
    {
        return match ($this->collected_by_role) {
            'teacher' => 'শিক্ষক',
            'guardian' => 'অভিভাবক',
            'student' => 'শিক্ষার্থী',
            'super_admin' => 'সুপার অ্যাডমিন',
            default => 'প্রতিষ্ঠান কর্তৃপক্ষ',
        };
    }
}
