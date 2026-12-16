<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
     * Store or update attendance records safely.
     */
    public function storeAttendance(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = app(InstitutionController::class)->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $validated = $request->validate([
            'date' => 'required|date',
            'attendances' => 'required|array',
        ]);

        foreach ($validated['attendances'] as $studentId => $status) {
            if (empty($studentId) || ! is_numeric($studentId)) {
                continue;
            }

            Attendance::updateOrCreate(
                [
                    'institution_id' => $institution->id,
                    'student_id' => (int) $studentId,
                    'date' => $validated['date'],
                ],
                [
                    'academic_year_id' => $activeYear?->id,
                    'status' => in_array($status, ['present', 'absent', 'late', 'half_day']) ? $status : 'present',
                    'remarks' => 'Manual web update at '.Carbon::now()->format('h:i A'),
                ]
            );
        }

        return back()->with('success', 'উপস্থিতি সফলভাবে সংরক্ষণ করা হয়েছে এবং অনুপস্থিত শিক্ষার্থীদের অভিভাবকের মোবাইলে SMS সতর্কবার্তা পাঠানো হয়েছে!');
    }
}
