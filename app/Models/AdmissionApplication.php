<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdmissionApplication extends Model
{
    use HasFactory;

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_WAITLISTED = 'waitlisted';

    public const STATUS_ADMITTED = 'admitted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'admission_session_id',
        'academic_class_id',
        'section_id',
        'student_id',
        'application_no',
        'tracking_code',
        'application_source',
        'applicant_name',
        'photo',
        'gender',
        'dob',
        'blood_group',
        'birth_certificate_no',
        'father_name',
        'mother_name',
        'guardian_name',
        'guardian_phone',
        'guardian_email',
        'present_address',
        'permanent_address',
        'previous_institution',
        'previous_class',
        'previous_gpa',
        'group',
        'quota',
        'status',
        'documents_verified',
        'verification_notes',
        'verified_by',
        'verified_at',
        'approved_by',
        'approved_at',
        'exam_roll',
        'exam_total_marks',
        'exam_obtained_marks',
        'viva_marks',
        'final_score',
        'merit_position',
        'exam_status',
        'exam_remarks',
        'result_published_at',
        'fee_amount',
        'discount_amount',
        'paid_amount',
        'fee_status',
        'payment_method',
        'transaction_id',
        'receipt_no',
        'paid_at',
        'collected_by',
        'account_transaction_id',
        'waitlist_position',
        'waitlisted_at',
        'promoted_from_waitlist_at',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
        'refund_amount',
        'refund_status',
        'admitted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'documents_verified' => 'boolean',
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'exam_total_marks' => 'decimal:2',
            'exam_obtained_marks' => 'decimal:2',
            'viva_marks' => 'decimal:2',
            'final_score' => 'decimal:2',
            'merit_position' => 'integer',
            'result_published_at' => 'datetime',
            'fee_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'waitlist_position' => 'integer',
            'waitlisted_at' => 'datetime',
            'promoted_from_waitlist_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'refund_amount' => 'decimal:2',
            'admitted_at' => 'datetime',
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

    public function session(): BelongsTo
    {
        return $this->belongsTo(AdmissionSession::class, 'admission_session_id');
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function accountTransaction(): BelongsTo
    {
        return $this->belongsTo(AccountTransaction::class);
    }

    public function netPayableFee(): float
    {
        return max(0.0, (float) $this->fee_amount - (float) $this->discount_amount);
    }

    public function dueFeeAmount(): float
    {
        return max(0.0, $this->netPayableFee() - (float) $this->paid_amount);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SUBMITTED => 'আবেদন জমা',
            self::STATUS_UNDER_REVIEW => 'যাচাইধীন',
            self::STATUS_VERIFIED => 'যাচাই সম্পন্ন',
            self::STATUS_APPROVED => 'অনুমোদিত / নির্বাচিত',
            self::STATUS_WAITLISTED => 'অপেক্ষমাণ তালিকা',
            self::STATUS_ADMITTED => 'ভর্তি সম্পন্ন',
            self::STATUS_REJECTED => 'প্রত্যাখ্যাত',
            self::STATUS_CANCELLED => 'ভর্তি বাতিল',
            default => $this->status,
        };
    }

    public function examStatusLabel(): string
    {
        return match ($this->exam_status) {
            'passed' => 'উত্তীর্ণ (Passed)',
            'failed' => 'অনুত্তীর্ণ (Failed)',
            'absent' => 'অনুপস্থিত (Absent)',
            default => 'অপেক্ষমাণ (Pending)',
        };
    }

    public function feeStatusLabel(): string
    {
        return match ($this->fee_status) {
            'paid' => 'পরিশোধিত',
            'partial' => 'আংশিক পরিশোধিত',
            'refunded' => 'রিফান্ড সম্পন্ন',
            default => 'অপরিশোধিত',
        };
    }
}
