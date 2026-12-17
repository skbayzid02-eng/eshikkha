<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformTransaction extends Model
{
    use HasFactory;

    public const PAYMENT_METHODS = ['bKash', 'Nagad', 'Rocket', 'Bank', 'Cash'];

    public const STATUSES = ['pending', 'verified', 'rejected', 'refunded', 'partially_refunded'];

    protected $fillable = [
        'invoice_no',
        'institution_id',
        'student_id',
        'student_app_subscription_id',
        'transaction_type',
        'billing_period',
        'devices_count',
        'amount',
        'refunded_amount',
        'payment_method',
        'payment_reference',
        'payer_phone',
        'status',
        'due_date',
        'paid_at',
        'verified_at',
        'verified_by_user_id',
        'verification_notes',
        'rejection_reason',
        'refund_reason',
        'refund_reference',
        'refunded_at',
        'refunded_by_user_id',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'devices_count' => 'integer',
            'amount' => 'integer',
            'refunded_amount' => 'integer',
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public static function generateInvoiceNumber(): string
    {
        do {
            $invoice = 'FIN-'.date('Ym').'-'.random_int(10000, 99999);
        } while (self::where('invoice_no', $invoice)->exists());

        return $invoice;
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function studentAppSubscription(): BelongsTo
    {
        return $this->belongsTo(StudentAppSubscription::class);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function netAmount(): int
    {
        if (! in_array($this->status, ['verified', 'partially_refunded', 'refunded'], true)) {
            return 0;
        }

        return max($this->amount - $this->refunded_amount, 0);
    }

    public function refundableAmount(): int
    {
        if (! in_array($this->status, ['verified', 'partially_refunded'], true)) {
            return 0;
        }

        return max($this->amount - $this->refunded_amount, 0);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'verified' => 'যাচাইকৃত ও পরিশোধিত',
            'pending' => 'বকেয়া / যাচাই বাকি',
            'rejected' => 'বাতিল (Rejected)',
            'refunded' => 'সম্পূর্ণ রিফান্ড',
            'partially_refunded' => 'আংশিক রিফান্ড',
            default => ucfirst($this->status),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'verified' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
            'pending' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
            'rejected' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
            'refunded' => 'bg-violet-500/15 text-violet-300 border-violet-500/30',
            'partially_refunded' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',
            default => 'bg-slate-800 text-slate-300 border-slate-700',
        };
    }
}
