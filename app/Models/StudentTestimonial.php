<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentTestimonial extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'student_id',
        'serial_no',
        'certificate_type',
        'language',
        'template_style',
        'student_name',
        'father_name',
        'mother_name',
        'date_of_birth',
        'gender',
        'class_name',
        'section_name',
        'group_name',
        'session_year',
        'roll_number',
        'registration_no',
        'exam_name',
        'passing_year',
        'board_name',
        'gpa',
        'grade',
        'address',
        'conduct_remarks',
        'signatory_name',
        'signatory_designation',
        'issue_date',
        'verification_code',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'issue_date' => 'date',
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

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
