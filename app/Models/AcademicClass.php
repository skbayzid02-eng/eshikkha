<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicClass extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'name',
        'numeric_level',
        'group',
        'medium',
    ];

    /**
     * Only classes 9 and above support academic groups (Science, Arts, Commerce).
     * Classes 1 to 8 have no groups or sections.
     */
    public function supportsGroups(): bool
    {
        return (int) $this->numeric_level >= 9;
    }

    /**
     * Available academic groups for classes 9+.
     *
     * @return array<string, string>
     */
    public static function groupOptions(): array
    {
        return [
            'science' => 'বিজ্ঞান (Science)',
            'humanities' => 'মানবিক (Arts)',
            'business' => 'ব্যবসায় শিক্ষা (Commerce)',
        ];
    }

    public static function groupLabel(?string $group): ?string
    {
        return match ($group) {
            'science' => 'বিজ্ঞান (Science)',
            'humanities' => 'মানবিক (Arts)',
            'business' => 'ব্যবসায় শিক্ষা (Commerce)',
            default => null,
        };
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function classRoutines(): HasMany
    {
        return $this->hasMany(ClassRoutine::class);
    }

    public function homeworks(): HasMany
    {
        return $this->hasMany(Homework::class);
    }

    public function classReports(): HasMany
    {
        return $this->hasMany(ClassReport::class);
    }
}
