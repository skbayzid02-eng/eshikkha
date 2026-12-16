<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAppSubscription extends Model
{
    use HasFactory;

    public const DEFAULT_PRICE_PER_DEVICE = 100;

    protected $fillable = [
        'institution_id',
        'student_id',
        'status',
        'allowed_devices',
        'price_per_device',
        'total_amount',
        'payment_method',
        'payment_reference',
        'approved_at',
        'expires_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allowed_devices' => 'integer',
            'price_per_device' => 'integer',
            'total_amount' => 'integer',
            'approved_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public static function calculateTotalAmount(int $allowedDevices, int $pricePerDevice = self::DEFAULT_PRICE_PER_DEVICE): int
    {
        return max($allowedDevices, 1) * max($pricePerDevice, 0);
    }

    public function isActive(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return $this->allowed_devices >= 1;
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
