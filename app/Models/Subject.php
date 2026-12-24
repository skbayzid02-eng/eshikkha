<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_class_id',
        'group',
        'name',
        'code',
        'full_marks',
        'pass_marks',
        'status',
    ];

    public function groupLabel(): string
    {
        return match ($this->group) {
            'science' => 'বিজ্ঞান (Science)',
            'humanities' => 'মানবিক (Arts)',
            'business' => 'ব্যবসায় শিক্ষা (Commerce)',
            default => 'আবশ্যিক / সাধারণ',
        };
    }

    protected function casts(): array
    {
        return [
            'full_marks' => 'float',
            'pass_marks' => 'float',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    public function examResults(): HasMany
    {
        return $this->hasMany(ExamResult::class);
    }
}
