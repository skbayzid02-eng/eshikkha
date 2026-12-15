<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostelGatePass extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'hostel_allocation_id',
        'student_id',
        'pass_type',
        'out_at',
        'expected_return_at',
        'actual_return_at',
        'escort_name',
        'escort_phone',
        'reason',
        'status',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'out_at' => 'datetime',
            'expected_return_at' => 'datetime',
            'actual_return_at' => 'datetime',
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
