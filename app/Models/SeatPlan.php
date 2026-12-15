<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SeatPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'exam_id',
        'exam_title',
        'exam_room_id',
        'room_name',
        'invigilator_id',
        'rows_count',
        'columns_count',
        'seats_per_bench',
        'allocation_mode',
        'exam_date',
        'shift',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rows_count' => 'integer',
            'columns_count' => 'integer',
            'seats_per_bench' => 'integer',
            'exam_date' => 'date',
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

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function examRoom(): BelongsTo
    {
        return $this->belongsTo(ExamRoom::class);
    }

    public function invigilator(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'invigilator_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SeatPlanAllocation::class)->orderBy('bench_no')->orderBy('seat_index');
    }
}
