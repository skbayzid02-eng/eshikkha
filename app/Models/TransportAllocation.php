<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class TransportAllocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'academic_year_id',
        'student_id',
        'transport_vehicle_id',
        'transport_route_id',
        'transport_stop_id',
        'seat_no',
        'monthly_fee',
        'start_date',
        'end_date',
        'status',
        'active_lock',
        'remarks',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $allocation): void {
            $institutionId = (int) $allocation->institution_id;

            if ($allocation->student_id) {
                $student = Student::query()->find($allocation->student_id);
                if ($student && (int) $student->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Transport allocation student must belong to the same institution.');
                }
            }

            if ($allocation->transport_vehicle_id) {
                $vehicle = TransportVehicle::query()->find($allocation->transport_vehicle_id);
                if ($vehicle && (int) $vehicle->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Transport allocation vehicle must belong to the same institution.');
                }
            }

            if ($allocation->transport_route_id) {
                $route = TransportRoute::query()->find($allocation->transport_route_id);
                if ($route && (int) $route->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Transport allocation route must belong to the same institution.');
                }
            }

            if ($allocation->transport_stop_id) {
                $stop = TransportStop::query()->find($allocation->transport_stop_id);
                if ($stop && (int) $stop->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Transport allocation stop must belong to the same institution.');
                }
                if ($stop && $allocation->transport_route_id && (int) $stop->transport_route_id !== (int) $allocation->transport_route_id) {
                    throw new InvalidArgumentException('Transport allocation stop must belong to the selected route.');
                }
            }

            if ($allocation->academic_year_id) {
                $year = AcademicYear::query()->find($allocation->academic_year_id);
                if ($year && (int) $year->institution_id !== $institutionId) {
                    throw new InvalidArgumentException('Transport allocation academic year must belong to the same institution.');
                }
            }

            $allocation->active_lock = ((string) $allocation->status === 'active') ? 1 : null;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monthly_fee' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
            'active_lock' => 'integer',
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

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class, 'transport_vehicle_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'transport_route_id');
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(TransportStop::class, 'transport_stop_id');
    }
}
