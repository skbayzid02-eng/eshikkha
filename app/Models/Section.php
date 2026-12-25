<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;
use LogicException;

class Section extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'institution_id',
        'academic_class_id',
        'academic_year_id',
        'name',
        'shift',
        'room_number',
        'is_archived',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'is_archived' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $section): void {
            if ($section->academic_class_id) {
                $class = AcademicClass::find($section->academic_class_id);
                if ($class) {
                    if ((int) $class->institution_id !== (int) $section->institution_id) {
                        throw new InvalidArgumentException('Section institution_id must match AcademicClass institution_id.');
                    }
                    if ($class->academic_year_id && (int) $section->academic_year_id !== (int) $class->academic_year_id) {
                        $section->academic_year_id = $class->academic_year_id;
                    }
                }
            }
        });

        static::forceDeleting(function (self $section): void {
            if ($section->students()->exists() || $section->enrollments()->exists() || $section->classRoutines()->exists()) {
                throw new LogicException('Cannot permanently delete section with historical students, enrollments, or routines. Archive it instead.');
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_archived', false);
    }

    public function archive(): bool
    {
        return $this->update([
            'is_archived' => true,
            'archived_at' => now(),
        ]);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function classRoutines(): HasMany
    {
        return $this->hasMany(ClassRoutine::class);
    }
}
