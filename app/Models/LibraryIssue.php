<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class LibraryIssue extends Model
{
    use HasFactory;

    public const STATUS_ISSUED = 'issued';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_LOST = 'lost';

    protected $fillable = [
        'institution_id',
        'library_book_id',
        'student_id',
        'issue_no',
        'issue_date',
        'due_date',
        'returned_at',
        'status',
        'active_issue_lock',
        'daily_fine_rate',
        'late_days',
        'fine_amount',
        'fine_paid_amount',
        'fine_status',
        'fine_calculated_at',
        'fine_payment_method',
        'fine_paid_at',
        'account_transaction_id',
        'issued_by',
        'returned_by',
        'remarks',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $issue): void {
            $institutionId = (int) $issue->institution_id;

            if ($issue->library_book_id) {
                $book = LibraryBook::withTrashed()->find($issue->library_book_id);
                if ($book && (int) $book->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Library issue book must belong to the same institution.');
                }
            }

            if ($issue->student_id) {
                $student = Student::query()->find($issue->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Library issue student must belong to the same institution.');
                }
            }

            $issue->active_issue_lock = ((string) $issue->status === self::STATUS_ISSUED) ? 1 : null;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'returned_at' => 'datetime',
            'active_issue_lock' => 'integer',
            'daily_fine_rate' => 'decimal:2',
            'late_days' => 'integer',
            'fine_amount' => 'decimal:2',
            'fine_paid_amount' => 'decimal:2',
            'fine_paid_at' => 'datetime',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(LibraryBook::class, 'library_book_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function accountTransaction(): BelongsTo
    {
        return $this->belongsTo(AccountTransaction::class);
    }

    public function isOverdue(): bool
    {
        return $this->status === self::STATUS_ISSUED
            && $this->due_date !== null
            && now()->startOfDay()->gt($this->due_date->copy()->startOfDay());
    }

    public function currentLateDays(?Carbon $referenceDate = null): int
    {
        if ($this->status !== self::STATUS_ISSUED) {
            return (int) $this->late_days;
        }

        if (! $this->due_date) {
            return 0;
        }

        $ref = ($referenceDate ?? now())->copy()->startOfDay();
        $due = $this->due_date->copy()->startOfDay();

        return $ref->gt($due) ? (int) $due->diffInDays($ref) : 0;
    }

    public function estimatedFine(?Carbon $referenceDate = null): float
    {
        if ($this->status !== self::STATUS_ISSUED) {
            return (float) $this->fine_amount;
        }

        return round($this->currentLateDays($referenceDate) * (float) $this->daily_fine_rate, 2);
    }

    public function dueFineAmount(): float
    {
        if (in_array($this->fine_status, ['paid', 'waived'], true)) {
            return 0.0;
        }

        return max(0.0, (float) $this->fine_amount - (float) $this->fine_paid_amount);
    }

    public function statusLabel(): string
    {
        if ($this->isOverdue()) {
            return 'মেয়াদোত্তীর্ণ (Overdue)';
        }

        return match ($this->status) {
            self::STATUS_ISSUED => 'প্রদানকৃত (Issued)',
            self::STATUS_RETURNED => 'ফেরত প্রাপ্ত',
            self::STATUS_LOST => 'হারিয়ে গেছে',
            default => $this->status,
        };
    }

    public function fineStatusLabel(): string
    {
        return match ($this->fine_status) {
            'unpaid' => 'বকেয়া জরিমানা',
            'paid' => 'জরিমানা পরিশোধিত',
            'waived' => 'জরিমানা মওকুফ',
            default => 'জরিমানা নেই',
        };
    }
}
