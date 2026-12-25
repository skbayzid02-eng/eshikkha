<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolCalendarEvent extends Model
{
    use HasFactory;

    public const TYPE_GOVERNMENT_HOLIDAY = 'government_holiday';

    public const TYPE_INSTITUTION_HOLIDAY = 'institution_holiday';

    public const TYPE_ACADEMIC_CALENDAR = 'academic_calendar';

    public const TYPE_SPECIAL_EVENT = 'special_event';

    /**
     * @var array<string, string>
     */
    public const EVENT_TYPES = [
        self::TYPE_GOVERNMENT_HOLIDAY => 'সরকারি ছুটি',
        self::TYPE_INSTITUTION_HOLIDAY => 'প্রতিষ্ঠানের নিজস্ব ছুটি',
        self::TYPE_ACADEMIC_CALENDAR => 'বার্ষিক শিক্ষাপঞ্জি',
        self::TYPE_SPECIAL_EVENT => 'বিশেষ অনুষ্ঠান',
    ];

    /**
     * @var array<string, string>
     */
    public const AUDIENCES = [
        'all' => 'সকলের জন্য',
        'students' => 'শিক্ষার্থী',
        'teachers' => 'শিক্ষক ও স্টাফ',
        'guardians' => 'অভিভাবক',
    ];

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'notice_id',
        'title',
        'event_type',
        'start_date',
        'end_date',
        'days_count',
        'is_school_closed',
        'audience',
        'description',
        'notice_published_at',
        'is_archived',
        'archived_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'days_count' => 'integer',
            'is_school_closed' => 'boolean',
            'notice_published_at' => 'datetime',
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

    public function notice(): BelongsTo
    {
        return $this->belongsTo(Notice::class);
    }

    public function eventTypeLabel(): string
    {
        return self::EVENT_TYPES[$this->event_type] ?? $this->event_type;
    }

    public function audienceLabel(): string
    {
        return self::AUDIENCES[$this->audience] ?? $this->audience;
    }
}
