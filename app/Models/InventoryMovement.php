<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    use HasFactory;

    public const TYPE_PURCHASE = 'purchase';

    public const TYPE_SALE = 'sale';

    public const TYPE_DAMAGED = 'damaged';

    public const TYPE_LOST = 'lost';

    public const TYPE_ADJUSTMENT = 'adjustment';

    protected $fillable = [
        'institution_id',
        'inventory_item_id',
        'reference_no',
        'dedup_key',
        'movement_type',
        'quantity',
        'unit_price',
        'total_amount',
        'party_name',
        'payment_method',
        'movement_date',
        'account_transaction_id',
        'recorded_by',
        'recorded_by_user_id',
        'remarks',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'movement_date' => 'date',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function accountTransaction(): BelongsTo
    {
        return $this->belongsTo(AccountTransaction::class);
    }

    public function movementTypeLabel(): string
    {
        return match ($this->movement_type) {
            self::TYPE_PURCHASE => 'ক্রয় (Purchase)',
            self::TYPE_SALE => 'বিক্রয় (Sale)',
            self::TYPE_DAMAGED => 'নষ্ট (Damaged)',
            self::TYPE_LOST => 'হারানো (Lost)',
            self::TYPE_ADJUSTMENT => 'স্টক সমন্বয় (Adjustment)',
            default => $this->movement_type,
        };
    }
}
