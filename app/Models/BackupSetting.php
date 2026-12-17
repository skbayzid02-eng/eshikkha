<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupSetting extends Model
{
    use HasFactory;

    public const FREQUENCIES = ['hourly', 'daily', 'weekly'];

    public const DAYS_OF_WEEK = [
        'sunday' => 'রবিবার (Sunday)',
        'monday' => 'সোমবার (Monday)',
        'tuesday' => 'মঙ্গলবার (Tuesday)',
        'wednesday' => 'বুধবার (Wednesday)',
        'thursday' => 'বৃহস্পতিবার (Thursday)',
        'friday' => 'শুক্রবার (Friday)',
        'saturday' => 'শনিবার (Saturday)',
    ];

    protected $fillable = [
        'auto_backup_enabled',
        'frequency',
        'scheduled_time',
        'scheduled_day',
        'retention_count',
        'last_scheduled_run_at',
        'updated_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'auto_backup_enabled' => 'boolean',
            'retention_count' => 'integer',
            'last_scheduled_run_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return self::first() ?? self::create([
            'auto_backup_enabled' => true,
            'frequency' => 'daily',
            'scheduled_time' => '02:00',
            'scheduled_day' => 'sunday',
            'retention_count' => 14,
        ]);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function frequencyLabel(): string
    {
        return match ($this->frequency) {
            'hourly' => 'প্রতি ঘণ্টা (Hourly)',
            'weekly' => 'প্রতি সপ্তাহে (Weekly)',
            default => 'প্রতিদিন (Daily)',
        };
    }
}
