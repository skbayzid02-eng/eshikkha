<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryItem extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @var array<string, string>
     */
    public const CATEGORIES = [
        'furniture' => 'স্কুলের আসবাবপত্র',
        'computer_equipment' => 'কম্পিউটার ও অন্যান্য সরঞ্জাম',
        'lab_science' => 'ল্যাব ও বিজ্ঞান সরঞ্জাম',
        'stationery' => 'স্টেশনারি ও অফিস সামগ্রী',
        'sports' => 'খেলাধুলা ও সাংস্কৃতিক সামগ্রী',
        'other' => 'অন্যান্য মালামাল',
    ];

    protected $fillable = [
        'institution_id',
        'item_code',
        'name',
        'category',
        'unit',
        'location',
        'brand_model',
        'unit_price',
        'stock_quantity',
        'min_stock_level',
        'damaged_quantity',
        'lost_quantity',
        'condition_status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'min_stock_level' => 'integer',
            'damaged_quantity' => 'integer',
            'lost_quantity' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function stockValue(): float
    {
        return round((float) $this->unit_price * (int) $this->stock_quantity, 2);
    }

    public function isLowStock(): bool
    {
        return (int) $this->stock_quantity <= (int) $this->min_stock_level;
    }
}
