<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicClass extends Model
{
    use HasFactory;

    /**
     * Supported academic program types across Play/Nursery/KG, Class 1-12, Madrasah, Vocational, Degree & Masters.
     *
     * @var list<string>
     */
    public const PROGRAM_TYPES = [
        'pre_primary',
        'primary',
        'school',
        'college',
        'madrasah',
        'vocational',
        'degree',
        'masters',
    ];

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'name',
        'numeric_level',
        'program_type',
        'group',
        'medium',
        'is_archived',
        'archived_at',
    ];

    public static function inferProgramType(int $level, string $name = ''): string
    {
        $lower = mb_strtolower($name);
        if (str_contains($lower, 'masters') || str_contains($lower, 'm.sc') || str_contains($lower, 'm.a') || str_contains($name, 'মাস্টার্স')) {
            return 'masters';
        }
        if (str_contains($lower, 'degree') || str_contains($lower, 'honours') || str_contains($lower, 'b.sc') || str_contains($name, 'ডিগ্রি')) {
            return 'degree';
        }
        if (str_contains($lower, 'vocational') || str_contains($lower, 'diploma') || str_contains($name, 'ভোকেশনাল') || str_contains($name, 'ডিপ্লোমা')) {
            return 'vocational';
        }
        if ($level <= 0) {
            return 'pre_primary';
        }
        if ($level <= 5) {
            return 'primary';
        }
        if ($level <= 10) {
            return 'school';
        }
        if ($level <= 12) {
            return 'college';
        }

        return 'degree';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_archived' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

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

    /**
     * Count all historical and operational records linked to this class across all academic years.
     *
     * @return array<string, int>
     */
    public function historicalDependencyCounts(): array
    {
        return [
            'students' => $this->students()->count(),
            'enrollments' => $this->enrollments()->count(),
            'exams' => $this->exams()->count(),
            'exam_results' => ExamResult::whereIn('exam_id', $this->exams()->select('id'))->count(),
            'class_routines' => $this->classRoutines()->count(),
            'homeworks' => $this->homeworks()->count(),
            'class_reports' => $this->classReports()->count(),
            'subjects' => $this->subjects()->count(),
        ];
    }

    public function hasHistoricalDependencies(): bool
    {
        return array_sum($this->historicalDependencyCounts()) > 0;
    }
}
