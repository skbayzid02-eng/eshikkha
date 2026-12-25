<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceAuditLog;
use App\Models\Institution;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    /**
     * Validate and atomically save a daily attendance batch for an institution.
     *
     * @param  array<int|string, string>  $rawAttendances
     * @return array{saved_count: int, absent_count: int}
     */
    public function storeDailyBatch(
        Institution $institution,
        ?AcademicYear $activeYear,
        string $date,
        array $rawAttendances,
        ?int $classId = null,
        ?int $sectionId = null,
        ?int $actorUserId = null,
        ?string $ipAddress = null
    ): array {
        $normalizedAttendances = [];
        foreach ($rawAttendances as $rawStudentId => $status) {
            $parsedId = filter_var($rawStudentId, FILTER_VALIDATE_INT);
            if ($parsedId === false || $parsedId <= 0) {
                throw ValidationException::withMessages([
                    'attendances' => 'অবৈধ শিক্ষার্থী আইডি পাওয়া গেছে। পুরো উপস্থিতি ব্যাচটি বাতিল করা হয়েছে।',
                ]);
            }

            $normalizedAttendances[(int) $parsedId] = $status;
        }

        $submittedStudentIds = array_keys($normalizedAttendances);

        $validStudentsQuery = Student::where('institution_id', $institution->id)
            ->whereIn('id', $submittedStudentIds);

        if ($classId) {
            $validStudentsQuery->where('academic_class_id', $classId);
        }

        if ($sectionId) {
            $validStudentsQuery->where('section_id', $sectionId);
        }

        $validStudents = $validStudentsQuery->get()->keyBy('id');

        if ($validStudents->count() !== count($submittedStudentIds)) {
            throw ValidationException::withMessages([
                'attendances' => 'এক বা একাধিক শিক্ষার্থী বর্তমান প্রতিষ্ঠান বা নির্বাচিত শ্রেণি/সেকশনের অন্তর্ভুক্ত নয়। পুরো উপস্থিতি ব্যাচটি বাতিল করা হয়েছে।',
            ]);
        }

        $existingByStudent = Attendance::where('institution_id', $institution->id)
            ->whereDate('date', $date)
            ->whereIn('student_id', $submittedStudentIds)
            ->get()
            ->keyBy('student_id');

        $absentCount = 0;

        DB::transaction(function () use (
            $institution,
            $activeYear,
            $date,
            $normalizedAttendances,
            $existingByStudent,
            $actorUserId,
            $ipAddress,
            &$absentCount
        ): void {
            foreach ($normalizedAttendances as $studentId => $status) {
                if ($status === 'absent') {
                    $absentCount++;
                }

                $existing = $existingByStudent->get($studentId);
                $oldStatus = $existing?->status;

                if ($existing) {
                    $existing->update([
                        'academic_year_id' => $activeYear?->id ?? $existing->academic_year_id,
                        'status' => $status,
                        'source_channel' => 'manual',
                    ]);
                    $attendance = $existing;
                } else {
                    $attendance = Attendance::create([
                        'institution_id' => $institution->id,
                        'academic_year_id' => $activeYear?->id,
                        'student_id' => $studentId,
                        'date' => $date,
                        'status' => $status,
                        'source_channel' => 'manual',
                    ]);
                }

                if ($oldStatus !== $status) {
                    AttendanceAuditLog::create([
                        'institution_id' => $institution->id,
                        'attendance_id' => $attendance->id,
                        'student_id' => $studentId,
                        'date' => $date,
                        'old_status' => $oldStatus,
                        'new_status' => $status,
                        'changed_by_user_id' => $actorUserId,
                        'source' => 'manual',
                        'ip_address' => $ipAddress,
                    ]);
                }
            }
        });

        return [
            'saved_count' => count($normalizedAttendances),
            'absent_count' => $absentCount,
        ];
    }
}
