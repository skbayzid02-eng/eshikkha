<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class GateAttendance extends Model
{
    use HasFactory;

    public const ALLOWED_STATUSES = [
        'present',
        'late',
        'absent',
        'left_early',
    ];

    public const ALLOWED_CHANNELS = [
        'manual',
        'qr',
        'rfid',
        'biometric',
    ];

    protected $fillable = [
        'institution_id',
        'student_id',
        'academic_year_id',
        'date',
        'entry_sequence',
        'entry_time',
        'exit_time',
        'status',
        'source_channel',
        'gate_number',
        'device_id',
        'device_verified',
        'remarks',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            if (! $record->entry_sequence) {
                $record->entry_sequence = 1;
            }

            if (! $record->source_channel) {
                $record->source_channel = 'manual';
            }

            if ($record->status && ! in_array($record->status, self::ALLOWED_STATUSES, true)) {
                throw new InvalidArgumentException("Invalid gate attendance status '{$record->status}'.");
            }

            if (! in_array($record->source_channel, self::ALLOWED_CHANNELS, true)) {
                throw new InvalidArgumentException("Invalid gate attendance source channel '{$record->source_channel}'.");
            }

            $institutionId = (int) $record->institution_id;

            if ($record->student_id) {
                $student = Student::query()->find($record->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Gate attendance student must belong to the same institution.');
                }
            }

            if ($record->academic_year_id) {
                $year = AcademicYear::query()->find($record->academic_year_id);
                if ($year && (int) $year->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Gate attendance academic year must belong to the same institution.');
                }
            }

            if ($record->entry_time && $record->exit_time) {
                $entryTs = strtotime('1970-01-01 '.trim((string) $record->entry_time));
                $exitTs = strtotime('1970-01-01 '.trim((string) $record->exit_time));
                if ($entryTs !== false && $exitTs !== false && $exitTs < $entryTs) {
                    throw new InvalidArgumentException('Gate attendance exit_time cannot be earlier than entry_time.');
                }
            }

            if ($record->device_id !== null) {
                $record->device_id = trim((string) $record->device_id) ?: null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'date' => 'string',
            'entry_sequence' => 'integer',
            'device_verified' => 'boolean',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }
}
