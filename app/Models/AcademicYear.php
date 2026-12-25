<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicYear extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'name',
        'start_date',
        'end_date',
        'is_current',
        'current_lock',
        'status',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $year): void {
            $year->current_lock = $year->is_current ? 1 : null;
        });
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_current' => 'boolean',
            'current_lock' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function gateAttendances(): HasMany
    {
        return $this->hasMany(GateAttendance::class);
    }

    public function classAttendances(): HasMany
    {
        return $this->hasMany(ClassAttendance::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    public function examResults(): HasMany
    {
        return $this->hasMany(ExamResult::class);
    }

    public function fees(): HasMany
    {
        return $this->hasMany(Fee::class);
    }

    public function academicClasses(): HasMany
    {
        return $this->hasMany(AcademicClass::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function classRoutines(): HasMany
    {
        return $this->hasMany(ClassRoutine::class);
    }

    public function homeworks(): HasMany
    {
        return $this->hasMany(Homework::class);
    }

    public function notices(): HasMany
    {
        return $this->hasMany(Notice::class);
    }

    public function classReports(): HasMany
    {
        return $this->hasMany(ClassReport::class);
    }

    public function bellSchedules(): HasMany
    {
        return $this->hasMany(BellSchedule::class);
    }

    public function seatPlans(): HasMany
    {
        return $this->hasMany(SeatPlan::class);
    }

    /**
     * Determine if this academic year has operational records.
     */
    public function hasOperationalData(): bool
    {
        return $this->enrollments()->exists()
            || $this->attendances()->exists()
            || $this->gateAttendances()->exists()
            || $this->classAttendances()->exists()
            || $this->exams()->exists()
            || $this->examResults()->exists()
            || $this->fees()->exists()
            || $this->classRoutines()->exists()
            || $this->homeworks()->exists()
            || $this->notices()->exists();
    }
}
