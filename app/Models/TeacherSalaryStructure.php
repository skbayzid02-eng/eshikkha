<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class TeacherSalaryStructure extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'teacher_id',
        'pay_grade',
        'basic_salary',
        'house_rent_allowance',
        'medical_allowance',
        'transport_allowance',
        'other_allowance',
        'provident_fund_deduction',
        'tax_deduction',
        'payment_method',
        'bank_name',
        'account_number',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $structure): void {
            if ($structure->teacher_id) {
                $teacher = Teacher::query()->find($structure->teacher_id);
                if ($teacher && (int) $teacher->institution_id !== (int) $structure->institution_id) {
                    throw new InvalidArgumentException('Salary structure teacher must belong to the same institution.');
                }
            }
        });

        static::updated(function (self $structure): void {
            $changed = $structure->getChanges();
            unset($changed['updated_at']);
            if ($changed === []) {
                return;
            }

            $old = array_intersect_key($structure->getOriginal(), $changed);
            ActivityLogger::recordAudit(
                category: 'finance',
                action: 'teacher_salary_changed',
                description: "Teacher #{$structure->teacher_id} salary structure updated.",
                subject: $structure,
                institutionId: (int) $structure->institution_id,
                oldData: $old,
                newData: $changed,
                referenceId: "SAL-{$structure->teacher_id}"
            );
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
            'provident_fund_deduction' => 'decimal:2',
            'tax_deduction' => 'decimal:2',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function getGrossSalaryAttribute(): float
    {
        return (float) $this->basic_salary
            + (float) $this->house_rent_allowance
            + (float) $this->medical_allowance
            + (float) $this->transport_allowance
            + (float) $this->other_allowance;
    }

    public function getTotalDeductionAttribute(): float
    {
        return (float) $this->provident_fund_deduction + (float) $this->tax_deduction;
    }

    public function getNetSalaryAttribute(): float
    {
        return max(0.0, $this->gross_salary - $this->total_deduction);
    }
}
