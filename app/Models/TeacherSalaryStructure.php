<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
