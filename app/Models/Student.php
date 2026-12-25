<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

class Student extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'institution_id',
        'user_id',
        'academic_class_id',
        'group',
        'section_id',
        'admission_number',
        'id_card_number',
        'id_card_generated_at',
        'roll_number',
        'name',
        'photo',
        'gender',
        'dob',
        'birth_certificate_no',
        'blood_group',
        'guardian_name',
        'father_name',
        'mother_name',
        'guardian_phone',
        'guardian_relation',
        'address',
        'present_village',
        'present_post_office',
        'present_upazila',
        'present_district',
        'permanent_village',
        'permanent_post_office',
        'permanent_upazila',
        'permanent_district',
        'permanent_address',
        'status',
        'transferred_at',
        'transfer_reason',
        'transferred_to_institution',
        'graduated_at',
        'graduation_note',
    ];

    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'id_card_generated_at' => 'datetime',
            'transferred_at' => 'datetime',
            'graduated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $student): void {
            if ($student->academic_class_id) {
                $class = AcademicClass::find($student->academic_class_id);
                if ($class && (int) $class->institution_id !== (int) $student->institution_id) {
                    throw new InvalidArgumentException('Student academic_class_id must belong to the same institution.');
                }
            }

            if ($student->section_id) {
                $section = Section::withTrashed()->find($student->section_id);
                if ($section) {
                    if ((int) $section->institution_id !== (int) $student->institution_id) {
                        throw new InvalidArgumentException('Student section_id must belong to the same institution.');
                    }
                    if ($student->academic_class_id && (int) $section->academic_class_id !== (int) $student->academic_class_id) {
                        throw new InvalidArgumentException('Student section_id must belong to the student academic_class_id.');
                    }
                }
            }
        });

        static::forceDeleting(function (self $student): void {
            if (
                $student->attendances()->exists()
                || $student->examResults()->exists()
                || $student->fees()->exists()
                || $student->enrollments()->exists()
            ) {
                throw new \LogicException('Cannot permanently delete student with historical attendance, result, fee, or enrollment records. Archive or transfer instead.');
            }
        });

        static::updated(function (self $student): void {
            $changed = $student->getChanges();
            unset($changed['updated_at']);
            if ($changed === []) {
                return;
            }

            $old = array_intersect_key($student->getOriginal(), $changed);
            ActivityLogger::recordAudit(
                category: 'student',
                action: 'student_information_changed',
                description: "Student #{$student->id} ({$student->name}) information updated.",
                subject: $student,
                institutionId: (int) $student->institution_id,
                oldData: $old,
                newData: $changed,
                referenceId: $student->admission_number ?: "STU-{$student->id}"
            );
        });
    }

    /**
     * Resolve the student's profile photo path (admin-uploaded photo takes priority).
     */
    public function resolvedPhotoPath(): ?string
    {
        $path = $this->photo ?: $this->user?->avatar;

        return is_string($path) && trim($path) !== '' ? trim($path) : null;
    }

    /**
     * Public URL for the student's profile photo.
     */
    public function getPhotoUrlAttribute(): ?string
    {
        $path = $this->resolvedPhotoPath();
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return asset('storage/'.ltrim($path, '/'));
    }

    /**
     * Resolve displayable academic group label (null for Class 1-8; Science/Arts/Commerce for Class 9+).
     */
    public function displayGroupLabel(): ?string
    {
        if (! $this->academicClass || ! $this->academicClass->supportsGroups()) {
            return null;
        }

        $group = $this->group ?: $this->academicClass->group;

        return AcademicClass::groupLabel($group);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function academicClass(): BelongsTo
    {
        return $this->belongsTo(AcademicClass::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function examResults(): HasMany
    {
        return $this->hasMany(ExamResult::class);
    }

    public function fees(): HasMany
    {
        return $this->hasMany(Fee::class);
    }

    public function feePayments(): HasMany
    {
        return $this->hasMany(StudentFeePayment::class);
    }

    public function guardianStudents(): HasMany
    {
        return $this->hasMany(GuardianStudent::class);
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_students', 'student_id', 'guardian_user_id')
            ->withPivot(['relationship', 'status', 'verification_otp', 'verified_at'])
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(StudentMessage::class);
    }

    public function homeworks(): HasMany
    {
        return $this->hasMany(Homework::class, 'academic_class_id', 'academic_class_id');
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(StudentLeave::class);
    }

    public function examSummaries(): HasMany
    {
        return $this->hasMany(StudentExamSummary::class);
    }

    public function studentAppSubscription(): HasOne
    {
        return $this->hasOne(StudentAppSubscription::class);
    }

    public function studentAppDevices(): HasMany
    {
        return $this->hasMany(StudentAppDevice::class);
    }
}
