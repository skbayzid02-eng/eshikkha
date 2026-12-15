<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostelMealLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'hostel_allocation_id',
        'student_id',
        'log_date',
        'breakfast',
        'lunch',
        'dinner',
        'night_roll_status',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'breakfast' => 'boolean',
            'lunch' => 'boolean',
            'dinner' => 'boolean',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(HostelAllocation::class, 'hostel_allocation_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
