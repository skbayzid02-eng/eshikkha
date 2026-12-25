<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassAttendanceAuditLog extends Model
{
    protected $fillable = [
        'institution_id',
        'class_attendance_id',
        'student_id',
        'date',
        'old_status',
        'new_status',
        'changed_by_user_id',
        'ip_address',
    ];

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function classAttendance(): BelongsTo
    {
        return $this->belongsTo(ClassAttendance::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
