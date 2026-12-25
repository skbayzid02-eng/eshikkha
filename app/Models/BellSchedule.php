<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BellSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'title',
        'bell_time',
        'end_time',
        'period_number',
        'bell_type',
        'shift',
        'schedule_mode',
        'days',
        'weekly_off_days',
        'ring_duration',
        'ring_count',
        'sound_tone',
        'voice_announcement',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'days' => 'array',
            'weekly_off_days' => 'array',
            'period_number' => 'integer',
            'ring_duration' => 'integer',
            'ring_count' => 'integer',
            'voice_announcement' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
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

    public function histories(): HasMany
    {
        return $this->hasMany(BellScheduleHistory::class)->latest();
    }
}
