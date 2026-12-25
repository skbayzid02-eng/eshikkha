<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Teacher extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'institution_id',
        'user_id',
        'employee_id',
        'id_card_number',
        'id_card_generated_at',
        'name',
        'photo',
        'designation',
        'department',
        'phone',
        'email',
        'qualification',
        'joining_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'id_card_generated_at' => 'datetime',
        ];
    }

    /**
     * Protect historical attendance and payroll records from permanent teacher deletion.
     */
    protected static function booted(): void
    {
        static::forceDeleting(function (self $teacher): void {
            if ($teacher->attendances()->exists() || $teacher->payrolls()->exists()) {
                throw new \LogicException('Cannot permanently delete teacher with historical attendance or payroll records. Mark inactive/archived instead.');
            }
        });
    }

    /**
     * Resolve the teacher's profile photo path (admin-uploaded photo takes priority).
     */
    public function resolvedPhotoPath(): ?string
    {
        $path = $this->photo ?: $this->user?->avatar;

        return is_string($path) && trim($path) !== '' ? trim($path) : null;
    }

    /**
     * Public URL for the teacher's profile photo.
     */
    public function getPhotoUrlAttribute(): ?string
    {
        $path = $this->resolvedPhotoPath();
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return asset('storage/'.ltrim($path, '/'));
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function classRoutines(): HasMany
    {
        return $this->hasMany(ClassRoutine::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TeacherMessage::class);
    }

    public function salaryStructure(): HasOne
    {
        return $this->hasOne(TeacherSalaryStructure::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(TeacherPayroll::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(TeacherLeave::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(TeacherTransfer::class)->latest('effective_date');
    }

    public function employmentHistories(): HasMany
    {
        return $this->hasMany(TeacherEmploymentHistory::class)->latest('start_date');
    }

    /**
     * Check if this teacher has historical records that must never be destroyed.
     *
     * @return array<string, int>
     */
    public function historicalRecordCounts(): array
    {
        return [
            'attendances' => $this->attendances()->count(),
            'payrolls' => $this->payrolls()->count(),
            'leaves' => $this->leaves()->count(),
            'class_routines' => $this->classRoutines()->count(),
        ];
    }
}
