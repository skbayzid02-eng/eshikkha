<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class Fee extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'student_id',
        'invoice_no',
        'title',
        'category',
        'amount',
        'discount_amount',
        'waiver_amount',
        'waiver_reason',
        'due_date',
        'status',
        'paid_amount',
        'payment_method',
        'transaction_id',
        'notes',
        'recorded_by_user_id',
        'paid_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $fee): void {
            $institutionId = (int) $fee->institution_id;

            if ($fee->student_id) {
                $student = Student::query()->find($fee->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Fee student must belong to the same institution.');
                }
            }

            if ($fee->academic_year_id) {
                $year = AcademicYear::query()->find($fee->academic_year_id);
                if ($year && (int) $year->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Fee academic year must belong to the same institution.');
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'waiver_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public function netPayableAmount(): float
    {
        return max(0.0, round((float) $this->amount - (float) $this->discount_amount - (float) $this->waiver_amount, 2));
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

    public function payments(): HasMany
    {
        return $this->hasMany(StudentFeePayment::class);
    }
}
