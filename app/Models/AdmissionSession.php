<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'academic_class_id',
        'title',
        'code',
        'application_start_date',
        'application_end_date',
        'exam_date',
        'exam_total_marks',
        'exam_pass_marks',
        'seat_limit',
        'application_fee',
        'admission_fee',
        'is_online_open',
        'status',
        'merit_published_at',
        'merit_locked',
        'instructions',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'application_start_date' => 'date',
            'application_end_date' => 'date',
            'exam_date' => 'date',
            'exam_total_marks' => 'decimal:2',
            'exam_pass_marks' => 'decimal:2',
            'seat_limit' => 'integer',
            'application_fee' => 'decimal:2',
            'admission_fee' => 'decimal:2',
            'is_online_open' => 'boolean',
            'merit_published_at' => 'datetime',
            'merit_locked' => 'boolean',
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

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class);
    }

    public function isAcceptingOnlineApplications(): bool
    {
        if (! $this->is_online_open || $this->status !== 'open') {
            return false;
        }

        $today = now()->toDateString();

        return $today >= $this->application_start_date->toDateString()
            && $today <= $this->application_end_date->toDateString();
    }
}
