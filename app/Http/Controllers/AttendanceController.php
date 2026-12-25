<?php

namespace App\Http\Controllers;

use App\Http\Requests\Institution\StoreAttendanceRequest;
use App\Models\Attendance;
use App\Models\AttendanceAuditLog;
use App\Models\AttendanceNotificationLog;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /**
     * Resolve the current institution context safely with strict tenant isolation.
     */
    protected function getActiveInstitution(): Institution
    {
        $user = Auth::user();

        if ($user && $user->role !== 'super_admin') {
            $institution = $user->institution_id ? Institution::find($user->institution_id) : null;
            if (! $institution) {
                abort(403, 'আপনার অ্যাকাউন্টের সাথে কোনো বৈধ শিক্ষা প্রতিষ্ঠান যুক্ত নেই।');
            }
            session(['active_institution_id' => $institution->id]);

            return $institution;
        }

        $sessionInstitutionId = session('active_institution_id');

        if ($sessionInstitutionId) {
            $institution = Institution::find($sessionInstitutionId);
            if ($institution) {
                return $institution;
            }
        }

        $default = Institution::where('status', 'active')->first() ?? Institution::first();
        if ($default) {
            session(['active_institution_id' => $default->id]);

            return $default;
        }

        abort(404, 'কোনো প্রতিষ্ঠান সক্রিয় নেই।');
    }

    /**
     * Filter students and attendance records by class_id, section_id, and date.
     * Prevents any null value query errors.
     */
    public function filter(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = app(InstitutionController::class)->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        // 1. Fetch academic classes for this institution and active year with their sections
        $classesQuery = $institution->academicClasses()->with('sections');
        if ($activeYear) {
            $classesQuery->where(function ($q) use ($activeYear) {
                $q->where('academic_year_id', $activeYear->id);
                if ($activeYear->name === '2026') {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }
        $classes = $classesQuery->get();

        // 2. Sanitize and validate class_id from request
        $rawClassId = $request->input('class_id');
        $selectedClassId = null;

        if (! empty($rawClassId) && $rawClassId !== 'null' && $rawClassId !== 'undefined' && $rawClassId !== 'all') {
            $parsedClassId = filter_var($rawClassId, FILTER_VALIDATE_INT);
            if ($parsedClassId !== false && $parsedClassId > 0) {
                // Confirm the class belongs to this institution
                if ($classes->contains('id', $parsedClassId)) {
                    $selectedClassId = $parsedClassId;
                }
            }
        }

        // If no class is passed or matching, default to the first class
        if ($selectedClassId === null && $classes->isNotEmpty()) {
            $selectedClassId = $classes->first()->id;
        }

        // Resolve the selected class object safely
        $selectedClass = $classes->firstWhere('id', $selectedClassId);

        // 3. Sanitize and validate section_id from request
        $rawSectionId = $request->input('section_id');
        $selectedSectionId = null;

        if (! empty($rawSectionId) && $rawSectionId !== 'null' && $rawSectionId !== 'undefined' && $rawSectionId !== 'all') {
            $parsedSectionId = filter_var($rawSectionId, FILTER_VALIDATE_INT);
            if ($parsedSectionId !== false && $parsedSectionId > 0) {
                // Confirm section belongs to selected class
                if ($selectedClass && $selectedClass->sections->contains('id', $parsedSectionId)) {
                    $selectedSectionId = $parsedSectionId;
                } elseif ($selectedClass === null) {
                    $selectedSectionId = $parsedSectionId;
                }
            }
        }

        // If no section passed and request doesn't explicitly want all sections, default to first section of the class
        if ($selectedSectionId === null && $selectedClass && $selectedClass->sections->isNotEmpty() && ! $request->has('section_id')) {
            $selectedSectionId = $selectedClass->sections->first()->id;
        }

        // 4. Sanitize date with fallback to today
        $rawDate = $request->input('date');
        $selectedDate = Carbon::today()->toDateString();
        if (! empty($rawDate) && is_string($rawDate) && $rawDate !== 'null' && $rawDate !== 'undefined') {
            try {
                $selectedDate = Carbon::parse($rawDate)->toDateString();
            } catch (\Throwable $e) {
                $selectedDate = Carbon::today()->toDateString();
            }
        }

        // 5. Query students safely without passing any null values to WHERE clauses
        $studentsQuery = Student::where('institution_id', $institution->id);

        if ($activeYear && $activeYear->enrollments()->exists()) {
            $enrolledIds = $activeYear->enrollments()->pluck('student_id');
            if ($activeYear->is_current || $activeYear->name === '2026') {
                $otherYearIds = StudentEnrollment::where('institution_id', $institution->id)
                    ->where('academic_year_id', '!=', $activeYear->id)
                    ->pluck('student_id');
                $studentsQuery->where(function ($q) use ($enrolledIds, $otherYearIds) {
                    $q->whereIn('id', $enrolledIds)
                        ->orWhereNotIn('id', $otherYearIds);
                });
            } else {
                $studentsQuery->whereIn('id', $enrolledIds);
            }
        } elseif ($activeYear && $activeYear->name !== '2026') {
            $studentsQuery->whereRaw('1 = 0');
        } elseif ($activeYear && $activeYear->name !== '2026') {
            $studentsQuery->whereRaw('1 = 0');
        }

        if (! empty($selectedClassId)) {
            $studentsQuery->where('academic_class_id', $selectedClassId);
        }

        if (! empty($selectedSectionId)) {
            $studentsQuery->where('section_id', $selectedSectionId);
        }

        $students = $studentsQuery->with(['academicClass', 'section'])
            ->orderBy('roll_number', 'asc')
            ->get();

        // 6. Query attendance records safely
        $attendanceRecords = [];
        if ($students->isNotEmpty()) {
            $studentIds = $students->pluck('id')->filter()->values()->all();

            if (! empty($studentIds)) {
                $attendanceRecords = Attendance::where('institution_id', $institution->id)
                    ->whereDate('date', $selectedDate)
                    ->whereIn('student_id', $studentIds)
                    ->pluck('status', 'student_id')
                    ->toArray();
            }
        }

        return view('institution.attendance', compact(
            'institution',
            'allInstitutions',
            'classes',
            'selectedClassId',
            'selectedSectionId',
            'selectedDate',
            'students',
            'attendanceRecords',
            'activeYear',
            'allAcademicYears'
        ));
    }

    /**
     * Standard index method invoking filter.
     */
    public function index(Request $request): View
    {
        return $this->filter($request);
    }

    /**
     * Method alias for attendance.
     */
    public function attendance(Request $request): View
    {
        return $this->filter($request);
    }

    /**
     * Store or update attendance records safely with strict tenant and class/section batch validation.
     */
    public function storeAttendance(StoreAttendanceRequest $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = app(InstitutionController::class)->getActiveAcademicYear($institution);

        $validated = $request->validated();

        // Validate every submitted student ID key before saving any record (all-or-nothing batch)
        $normalizedAttendances = [];
        foreach ($validated['attendances'] as $rawStudentId => $status) {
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

        if (! empty($validated['class_id'])) {
            $validStudentsQuery->where('academic_class_id', (int) $validated['class_id']);
        }

        if (! empty($validated['section_id'])) {
            $validStudentsQuery->where('section_id', (int) $validated['section_id']);
        }

        $validStudents = $validStudentsQuery->get()->keyBy('id');

        if ($validStudents->count() !== count($submittedStudentIds)) {
            throw ValidationException::withMessages([
                'attendances' => 'এক বা একাধিক শিক্ষার্থী বর্তমান প্রতিষ্ঠান বা নির্বাচিত শ্রেণি/সেকশনের অন্তর্ভুক্ত নয়। পুরো উপস্থিতি ব্যাচটি বাতিল করা হয়েছে।',
            ]);
        }

        $existingByStudent = Attendance::where('institution_id', $institution->id)
            ->whereDate('date', $validated['date'])
            ->whereIn('student_id', $submittedStudentIds)
            ->get()
            ->keyBy('student_id');

        $savedRecords = [];

        DB::transaction(function () use (
            $request,
            $institution,
            $activeYear,
            $validated,
            $normalizedAttendances,
            $existingByStudent,
            &$savedRecords
        ): void {
            $remarks = 'Manual web update at '.Carbon::now()->format('h:i A');
            $actorId = Auth::id();
            $ipAddress = $request->ip();

            foreach ($normalizedAttendances as $studentId => $status) {
                $existing = $existingByStudent->get($studentId);
                $oldStatus = $existing?->status;
                $oldRemarks = $existing?->remarks;

                if ($existing) {
                    $existing->update([
                        'academic_year_id' => $activeYear?->id,
                        'status' => $status,
                        'source_channel' => 'manual',
                        'remarks' => $remarks,
                    ]);
                    $attendance = $existing;
                } else {
                    $attendance = Attendance::create([
                        'institution_id' => $institution->id,
                        'student_id' => $studentId,
                        'date' => $validated['date'],
                        'academic_year_id' => $activeYear?->id,
                        'status' => $status,
                        'source_channel' => 'manual',
                        'remarks' => $remarks,
                    ]);
                }

                // Record audit log on creation or status modification
                if ($oldStatus === null || $oldStatus !== $status) {
                    AttendanceAuditLog::create([
                        'institution_id' => $institution->id,
                        'attendance_id' => $attendance->id,
                        'student_id' => $studentId,
                        'date' => $validated['date'],
                        'old_status' => $oldStatus,
                        'new_status' => $status,
                        'old_remarks' => $oldRemarks,
                        'new_remarks' => $remarks,
                        'changed_by_user_id' => $actorId,
                        'source' => 'manual',
                        'ip_address' => $ipAddress,
                    ]);
                }

                $savedRecords[$studentId] = [$attendance, $oldStatus];
            }
        });

        // Dispatch real Push notifications for newly marked absent/late students and log actual delivery status
        $pushSentCount = 0;
        foreach ($savedRecords as $studentId => [$attendance, $oldStatus]) {
            if (! in_array($attendance->status, ['absent', 'late'], true) || $oldStatus === $attendance->status) {
                continue;
            }

            $student = $validStudents->get($studentId);
            if (! $student) {
                continue;
            }

            $statusLabel = $attendance->status === 'absent' ? 'অনুপস্থিত' : 'দেরিতে উপস্থিত';

            try {
                NotificationService::notifyStudent(
                    $student,
                    "হাজিরা আপডেট ({$validated['date']})",
                    "{$student->name} আজ ({$validated['date']}) {$statusLabel} হিসেবে চিহ্নিত হয়েছে।",
                    'attendance',
                    ['attendance_id' => $attendance->id, 'status' => $attendance->status, 'date' => $validated['date']]
                );

                AttendanceNotificationLog::create([
                    'institution_id' => $institution->id,
                    'attendance_id' => $attendance->id,
                    'student_id' => $student->id,
                    'channel' => 'push',
                    'recipient' => $student->user_id ? "user:{$student->user_id}" : 'guardians',
                    'status' => 'sent',
                    'provider_response' => NotificationService::isFcmConfigured() ? 'fcm+in_app' : 'in_app',
                    'sent_at' => now(),
                ]);
                $pushSentCount++;
            } catch (\Throwable $e) {
                AttendanceNotificationLog::create([
                    'institution_id' => $institution->id,
                    'attendance_id' => $attendance->id,
                    'student_id' => $student->id,
                    'channel' => 'push',
                    'recipient' => $student->user_id ? "user:{$student->user_id}" : 'guardians',
                    'status' => 'failed',
                    'provider_response' => mb_substr($e->getMessage(), 0, 240),
                ]);
            }

            // Record truthful SMS delivery status (no SMS gateway configured in manual attendance)
            AttendanceNotificationLog::create([
                'institution_id' => $institution->id,
                'attendance_id' => $attendance->id,
                'student_id' => $student->id,
                'channel' => 'sms',
                'recipient' => $student->guardian_phone,
                'status' => 'skipped',
                'provider_response' => 'sms_gateway_not_configured',
            ]);
        }

        $message = $pushSentCount > 0
            ? "উপস্থিতি সফলভাবে সংরক্ষণ করা হয়েছে ({$pushSentCount}টি ইন-অ্যাপ/Push নোটিফিকেশন প্রেরিত হয়েছে)।"
            : 'উপস্থিতি সফলভাবে সংরক্ষণ করা হয়েছে।';

        return back()->with('success', $message);
    }
}
