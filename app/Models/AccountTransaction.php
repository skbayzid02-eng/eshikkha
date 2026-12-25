<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'account_head_id',
        'fee_id',
        'voucher_no',
        'type',
        'is_reversal',
        'reversed_transaction_id',
        'category_name',
        'title',
        'amount',
        'payment_method',
        'transaction_ref',
        'party_name',
        'transaction_date',
        'notes',
        'recorded_by',
        'recorded_by_user_id',
    ];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new \LogicException('Account transaction records are immutable and cannot be deleted. Record a reversal entry instead.');
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'is_reversal' => 'boolean',
            'transaction_date' => 'date',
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

    public function head(): BelongsTo
    {
        return $this->belongsTo(AccountHead::class, 'account_head_id');
    }

    public function fee(): BelongsTo
    {
        return $this->belongsTo(Fee::class);
    }
}
