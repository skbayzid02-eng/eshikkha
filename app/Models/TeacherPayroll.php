<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class TeacherPayroll extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'teacher_id',
        'teacher_salary_structure_id',
        'payroll_month',
        'month_label',
        'payslip_no',
        'basic_salary',
        'house_rent_allowance',
        'medical_allowance',
        'transport_allowance',
        'other_allowance',
        'bonus_amount',
        'provident_fund_deduction',
        'tax_deduction',
        'absent_days',
        'absent_deduction',
        'advance_deduction',
        'gross_salary',
        'total_deduction',
        'net_salary',
        'paid_amount',
        'payment_status',
        'payment_method',
        'transaction_ref',
        'paid_at',
        'remarks',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $payroll): void {
            $institutionId = (int) $payroll->institution_id;

            if ($payroll->teacher_id) {
                $teacher = Teacher::query()->find($payroll->teacher_id);
                if ($teacher && (int) $teacher->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Teacher payroll teacher must belong to the same institution.');
                }
            }

            if ($payroll->academic_year_id) {
                $year = AcademicYear::query()->find($payroll->academic_year_id);
                if ($year && (int) $year->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Teacher payroll academic year must belong to the same institution.');
                }
            }

            if ($payroll->teacher_salary_structure_id) {
                $structure = TeacherSalaryStructure::query()->find($payroll->teacher_salary_structure_id);
                if ($structure && (int) $structure->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Teacher payroll salary structure must belong to the same institution.');
                }
                if ($structure && $payroll->teacher_id && (int) $structure->teacher_id !== (int) $payroll->teacher_id) {
                    throw new InvalidArgumentException('Teacher payroll salary structure must belong to the same teacher.');
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'basic_salary' => 'decimal:2',
            'house_rent_allowance' => 'decimal:2',
            'medical_allowance' => 'decimal:2',
            'transport_allowance' => 'decimal:2',
            'other_allowance' => 'decimal:2',
            'bonus_amount' => 'decimal:2',
            'provident_fund_deduction' => 'decimal:2',
            'tax_deduction' => 'decimal:2',
            'absent_days' => 'integer',
            'absent_deduction' => 'decimal:2',
            'advance_deduction' => 'decimal:2',
            'gross_salary' => 'decimal:2',
            'total_deduction' => 'decimal:2',
            'net_salary' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'paid_at' => 'datetime',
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

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function salaryStructure(): BelongsTo
    {
        return $this->belongsTo(TeacherSalaryStructure::class, 'teacher_salary_structure_id');
    }
}
