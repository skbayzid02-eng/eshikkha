<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeatPlanAllocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'seat_plan_id',
        'student_id',
        'academic_class_id',
        'section_id',
        'row_no',
        'col_no',
        'bench_no',
        'seat_index',
        'seat_code',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row_no' => 'integer',
            'col_no' => 'integer',
            'bench_no' => 'integer',
            'seat_index' => 'integer',
        ];
    }

    public function seatPlan(): BelongsTo
    {
        return $this->belongsTo(SeatPlan::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
