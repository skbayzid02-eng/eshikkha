<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Institution;
use App\Models\SchoolCalendarEvent;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentLeaveController extends Controller
{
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

        $default = Institution::where('status', 'active')->first() ?? Institution::firstOrFail();
        session(['active_institution_id' => $default->id]);

        return $default;
    }

    protected function getActiveAcademicYear(?Institution $institution = null): ?AcademicYear
    {
        $institution = $institution ?: $this->getActiveInstitution();

        $sessionYearId = session('active_academic_year_id');
        if ($sessionYearId) {
            $year = $institution->academicYears()->find($sessionYearId);
            if ($year) {
                return $year;
            }
        }

        $activeYear = $institution->academicYears()->where('is_current', true)->first()
            ?? $institution->academicYears()->latest('id')->first();

        if ($activeYear) {
            session(['active_academic_year_id' => $activeYear->id]);
        }

        return $activeYear;
    }

    protected function resolvePublicInstitution(string $institutionCode): Institution
    {
        return Institution::where('status', 'active')
            ->where(function ($query) use ($institutionCode) {
                $query->where('code', $institutionCode)
                    ->orWhere('slug', $institutionCode);
            })
            ->firstOrFail();
    }

    /**
     * Institution Panel: Student Leave Management Dashboard.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_current')->orderByDesc('id')->get();

        $activeTab = $request->query('tab', 'pending');
        if (! in_array($activeTab, ['pending', 'guardian', 'applications', 'history'], true)) {
            $activeTab = 'pending';
        }

        $selectedYear = (int) ($request->query('year') ?: now()->year);
        $filterClassId = $request->query('class_id');
        $filterStudentId = $request->query('student_id');
        $filterAppliedBy = $request->query('applied_by_type');
        $filterType = $request->query('leave_type');
        $filterStatus = $request->query('status');

        $classes = $institution->academicClasses()
            ->orderBy('numeric_level')
            ->orderBy('name')
            ->get();

        $students = $institution->students()
            ->with(['academicClass', 'section'])
            ->where('status', 'active')
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->get();

        $yearStart = Carbon::create($selectedYear, 1, 1)->toDateString();
        $yearEnd = Carbon::create($selectedYear, 12, 31)->toDateString();

        $allYearLeaves = $institution->studentLeaves()
            ->with(['student.academicClass', 'student.section'])
            ->whereBetween('start_date', [$yearStart, $yearEnd])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $pendingLeaves = $allYearLeaves
            ->where('status', StudentLeave::STATUS_PENDING)
            ->values();

        $guardianLeaves = $allYearLeaves
            ->where('applied_by_type', 'guardian')
            ->values();

        $filteredLeaves = $allYearLeaves
            ->when($filterClassId, fn (Collection $c) => $c->filter(fn (StudentLeave $l) => (string) $l->student?->academic_class_id === (string) $filterClassId))
            ->when($filterStudentId, fn (Collection $c) => $c->where('student_id', (int) $filterStudentId))
            ->when($filterAppliedBy, fn (Collection $c) => $c->where('applied_by_type', $filterAppliedBy))
            ->when($filterType, fn (Collection $c) => $c->where('leave_type', $filterType))
            ->when($filterStatus, fn (Collection $c) => $c->where('status', $filterStatus))
            ->values();

        $today = now()->toDateString();
        $onLeaveToday = $institution->studentLeaves()
            ->with(['student.academicClass'])
            ->where('status', StudentLeave::STATUS_APPROVED)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->get();

        $stats = [
            'pending_count' => $pendingLeaves->count(),
            'guardian_count' => $guardianLeaves->count(),
            'approved_count' => $allYearLeaves->where('status', StudentLeave::STATUS_APPROVED)->count(),
            'approved_days' => (int) $allYearLeaves->where('status', StudentLeave::STATUS_APPROVED)->sum('days_count'),
            'on_leave_today_count' => $onLeaveToday->count(),
            'rejected_cancelled_count' => $allYearLeaves->whereIn('status', [
                StudentLeave::STATUS_REJECTED,
                StudentLeave::STATUS_CANCELLED,
            ])->count(),
        ];

        $availableYears = range(now()->year + 1, max(2024, now()->year - 3));
        $guardianPortalUrl = route('public.student-leave.form', ['institutionCode' => $institution->code]);

        return view('institution.student_leaves', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'selectedYear',
            'availableYears',
            'classes',
            'students',
            'allYearLeaves',
            'pendingLeaves',
            'guardianLeaves',
            'filteredLeaves',
            'onLeaveToday',
            'stats',
            'guardianPortalUrl',
            'filterClassId',
            'filterStudentId',
            'filterAppliedBy',
            'filterType',
            'filterStatus'
        ));
    }

    /**
     * Store a new Student Leave Application (Student, Guardian, or Office Desk).
     */
    public function store(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'student_id' => 'required|integer|exists:students,id',
            'applied_by_type' => 'required|in:student,guardian,office',
            'guardian_name' => 'nullable|string|max:255',
            'guardian_phone' => 'nullable|string|max:30',
            'guardian_relation' => 'nullable|string|max:50',
            'leave_type' => 'required|in:sick,family,emergency,religious,personal',
            'title' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|max:1500',
            'auto_approve' => 'nullable|boolean',
            'admin_remarks' => 'nullable|string|max:500',
        ]);

        $student = $institution->students()->findOrFail($validated['student_id']);

        // Verify guardian identity when applied_by_type is guardian and phone is supplied
        if ($validated['applied_by_type'] === 'guardian' && ! empty($validated['guardian_phone']) && ! empty($student->guardian_phone)) {
            $inputDigits = preg_replace('/\D+/', '', (string) $validated['guardian_phone']);
            $storedDigits = preg_replace('/\D+/', '', (string) $student->guardian_phone);
            if ($inputDigits !== '' && $storedDigits !== '' && ! str_ends_with($inputDigits, substr($storedDigits, -10)) && ! str_ends_with($storedDigits, substr($inputDigits, -10))) {
                throw ValidationException::withMessages([
                    'guardian_phone' => 'প্রদত্ত অভিভাবকের মোবাইল নম্বর শিক্ষার্থীর নিবন্ধিত অভিভাবকের নম্বরের সাথে মেলেনি।',
                ]);
            }
        }

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'])->startOfDay();
        $daysCount = $this->calculateWorkingLeaveDays($institution, $start, $end);

        $hasOverlap = StudentLeave::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->whereIn('status', [StudentLeave::STATUS_PENDING, StudentLeave::STATUS_APPROVED])
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists();

        if ($hasOverlap) {
            return back()
                ->withInput()
                ->with('error', "'{$student->name}' এর নির্বাচিত তারিখে ({$start->format('d M')} – {$end->format('d M')}) ইতিমধ্যেই একটি ছুটির আবেদন রয়েছে।");
        }

        $autoApprove = $request->boolean('auto_approve');
        $actorName = Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন';

        $leave = StudentLeave::create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'applied_by_type' => $validated['applied_by_type'],
            'guardian_name' => ($validated['guardian_name'] ?? null) ?: ($validated['applied_by_type'] === 'guardian' ? $student->guardian_name : null),
            'guardian_phone' => ($validated['guardian_phone'] ?? null) ?: ($validated['applied_by_type'] === 'guardian' ? $student->guardian_phone : null),
            'guardian_relation' => $validated['guardian_relation'] ?? ($validated['applied_by_type'] === 'guardian' ? ($student->guardian_relation ?? 'অভিভাবক') : null),
            'leave_type' => $validated['leave_type'],
            'title' => trim($validated['title']),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days_count' => $daysCount,
            'reason' => trim($validated['reason']),
            'status' => $autoApprove ? StudentLeave::STATUS_APPROVED : StudentLeave::STATUS_PENDING,
            'approved_by' => $autoApprove ? $actorName : null,
            'approved_by_user_id' => $autoApprove ? Auth::id() : null,
            'admin_remarks' => $validated['admin_remarks'] ?? null,
            'reviewed_at' => $autoApprove ? now() : null,
        ]);

        ActivityLogger::record(
            'student_leave',
            'student_leave.created',
            "শিক্ষার্থী '{$student->name}' এর {$daysCount} দিনের ছুটির আবেদন ({$leave->appliedByLabel()}) জমা হয়েছে।",
            $leave,
            $institution->id,
            ['student_id' => $student->id, 'applied_by_type' => $leave->applied_by_type, 'days_count' => $daysCount],
            'info'
        );

        return redirect()
            ->route('institution.student-leaves', [
                'tab' => $autoApprove ? 'applications' : 'pending',
                'year' => $start->year,
            ])
            ->with('success', "শিক্ষার্থী '{$student->name}' এর {$daysCount} দিনের ছুটির আবেদন সফলভাবে ".($autoApprove ? 'অনুমোদিত হয়েছে।' : 'জমা হয়েছে।'));
    }

    /**
     * Approve a pending student leave application.
     */
    public function approve(Request $request, StudentLeave $studentLeave): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($studentLeave->institution_id !== $institution->id) {
            abort(404);
        }

        if ($studentLeave->status !== StudentLeave::STATUS_PENDING) {
            return back()->with('error', 'শুধুমাত্র অপেক্ষমাণ ছুটির আবেদন অনুমোদন করা যাবে।');
        }

        $validated = $request->validate([
            'admin_remarks' => 'nullable|string|max:500',
        ]);

        $actorName = Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন';
        $actorId = Auth::id();
        $activeYear = $this->getActiveAcademicYear($institution);

        $approved = DB::transaction(function () use ($institution, $studentLeave, $validated, $actorName, $actorId, $activeYear): bool {
            $lockedLeave = StudentLeave::where('id', $studentLeave->id)
                ->where('institution_id', $institution->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedLeave->status !== StudentLeave::STATUS_PENDING) {
                return false;
            }

            $lockedLeave->update([
                'status' => StudentLeave::STATUS_APPROVED,
                'approved_by' => $actorName,
                'approved_by_user_id' => $actorId,
                'admin_remarks' => $validated['admin_remarks'] ?? $lockedLeave->admin_remarks,
                'reviewed_at' => now(),
            ]);

            // Sync approved leave days with Student Attendance as 'excused'
            $cursor = $lockedLeave->start_date->copy()->startOfDay();
            $endDate = $lockedLeave->end_date->copy()->startOfDay();
            while ($cursor->lte($endDate)) {
                $dateStr = $cursor->toDateString();
                $existingAtt = Attendance::where('institution_id', $institution->id)
                    ->where('student_id', $lockedLeave->student_id)
                    ->whereDate('date', $dateStr)
                    ->first();

                if ($existingAtt) {
                    $existingAtt->update([
                        'status' => 'excused',
                        'remarks' => "অনুমোদিত ছুটি (#{$lockedLeave->id}): {$lockedLeave->title}",
                    ]);
                } else {
                    Attendance::create([
                        'institution_id' => $institution->id,
                        'academic_year_id' => $activeYear?->id,
                        'student_id' => $lockedLeave->student_id,
                        'date' => $dateStr,
                        'status' => 'excused',
                        'source_channel' => 'manual',
                        'remarks' => "অনুমোদিত ছুটি (#{$lockedLeave->id}): {$lockedLeave->title}",
                    ]);
                }
                $cursor->addDay();
            }

            return true;
        });

        if (! $approved) {
            return back()->with('error', 'এই ছুটির আবেদনটি ইতিমধ্যেই প্রক্রিয়াকরণ করা হয়েছে।');
        }

        $studentLeave->refresh();
        if ($studentLeave->student) {
            NotificationService::notifyStudent(
                $studentLeave->student,
                'ছুটির আবেদন অনুমোদিত হয়েছে',
                "{$studentLeave->student->name}-এর {$studentLeave->days_count} দিনের ছুটি ({$studentLeave->start_date?->toDateString()} – {$studentLeave->end_date?->toDateString()}) অনুমোদন করা হয়েছে।",
                'student_leave',
                ['leave_id' => $studentLeave->id, 'status' => 'approved']
            );
        }

        $studentName = $studentLeave->student?->name ?? 'শিক্ষার্থী';

        ActivityLogger::record(
            'student_leave',
            'student_leave.approved',
            "শিক্ষার্থী '{$studentName}' এর {$studentLeave->days_count} দিনের ছুটি অনুমোদন করা হয়েছে।",
            $studentLeave,
            $institution->id,
            ['student_id' => $studentLeave->student_id, 'days_count' => $studentLeave->days_count],
            'success'
        );

        return redirect()
            ->route('institution.student-leaves', ['tab' => $request->input('redirect_tab', 'pending')])
            ->with('success', "শিক্ষার্থী '{$studentName}' এর ছুটির আবেদন সফলভাবে অনুমোদন করা হয়েছে।");
    }

    /**
     * Reject a pending student leave application.
     */
    public function reject(Request $request, StudentLeave $studentLeave): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($studentLeave->institution_id !== $institution->id) {
            abort(404);
        }

        if ($studentLeave->status !== StudentLeave::STATUS_PENDING) {
            return back()->with('error', 'শুধুমাত্র অপেক্ষমাণ ছুটির আবেদন প্রত্যাখ্যান করা যাবে।');
        }

        $validated = $request->validate([
            'admin_remarks' => 'nullable|string|max:500',
        ]);

        $actorName = Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন';

        $studentLeave->update([
            'status' => StudentLeave::STATUS_REJECTED,
            'approved_by' => $actorName,
            'admin_remarks' => ($validated['admin_remarks'] ?? null) ?: 'প্রতিষ্ঠান কর্তৃপক্ষ কর্তৃক প্রত্যাখ্যাত',
            'reviewed_at' => now(),
        ]);

        $studentName = $studentLeave->student?->name ?? 'শিক্ষার্থী';

        ActivityLogger::record(
            'student_leave',
            'student_leave.rejected',
            "শিক্ষার্থী '{$studentName}' এর ছুটির আবেদন প্রত্যাখ্যান করা হয়েছে।",
            $studentLeave,
            $institution->id,
            ['student_id' => $studentLeave->student_id],
            'warning'
        );

        return redirect()
            ->route('institution.student-leaves', ['tab' => $request->input('redirect_tab', 'pending')])
            ->with('success', "শিক্ষার্থী '{$studentName}' এর ছুটির আবেদন প্রত্যাখ্যান করা হয়েছে।");
    }

    /**
     * Cancel a pending or approved student leave.
     */
    public function cancel(Request $request, StudentLeave $studentLeave): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($studentLeave->institution_id !== $institution->id) {
            abort(404);
        }

        if (! in_array($studentLeave->status, [StudentLeave::STATUS_PENDING, StudentLeave::STATUS_APPROVED], true)) {
            return back()->with('error', 'এই ছুটির আবেদনটি ইতিমধ্যেই বাতিল বা প্রত্যাখ্যাত অবস্থায় রয়েছে।');
        }

        $validated = $request->validate([
            'admin_remarks' => 'nullable|string|max:500',
        ]);

        $actorName = Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন';

        $studentLeave->update([
            'status' => StudentLeave::STATUS_CANCELLED,
            'cancelled_by' => $actorName,
            'cancelled_at' => now(),
            'admin_remarks' => ($validated['admin_remarks'] ?? null) ?: 'ছুটি বাতিল করা হয়েছে',
        ]);

        $studentName = $studentLeave->student?->name ?? 'শিক্ষার্থী';

        ActivityLogger::record(
            'student_leave',
            'student_leave.cancelled',
            "শিক্ষার্থী '{$studentName}' এর {$studentLeave->days_count} দিনের ছুটি বাতিল করা হয়েছে।",
            $studentLeave,
            $institution->id,
            ['student_id' => $studentLeave->student_id],
            'warning'
        );

        return redirect()
            ->route('institution.student-leaves', ['tab' => $request->input('redirect_tab', 'applications')])
            ->with('success', "শিক্ষার্থী '{$studentName}' এর ছুটি সফলভাবে বাতিল করা হয়েছে।");
    }

    /**
     * Protect historical student leave records from permanent deletion.
     */
    public function destroy(StudentLeave $studentLeave): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($studentLeave->institution_id !== $institution->id) {
            abort(404);
        }

        return back()->with('error', 'পুরোনো ছুটির ইতিহাস মুছে ফেলা যাবে না। প্রয়োজনে ছুটি বাতিল (Cancel) করুন।');
    }

    /**
     * Calculate working leave days excluding weekly off-day (Friday) and institution calendar holidays.
     */
    protected function calculateWorkingLeaveDays(Institution $institution, Carbon $start, Carbon $end): int
    {
        $holidays = SchoolCalendarEvent::where('institution_id', $institution->id)
            ->where('event_type', 'holiday')
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->get(['start_date', 'end_date']);

        $workingDays = 0;
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $isWeekend = $cursor->dayOfWeek === Carbon::FRIDAY;
            $isHoliday = $holidays->contains(function (SchoolCalendarEvent $ev) use ($cursor): bool {
                $evStart = Carbon::parse($ev->start_date)->startOfDay();
                $evEnd = Carbon::parse($ev->end_date ?? $ev->start_date)->startOfDay();

                return $cursor->between($evStart, $evEnd);
            });

            if (! $isWeekend && ! $isHoliday) {
                $workingDays++;
            }

            $cursor->addDay();
        }

        return max(1, $workingDays);
    }

    /**
     * Printable Student Leave Approval Slip or Leave History Register.
     */
    public function print(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $selectedYear = (int) ($request->query('year') ?: now()->year);
        $mode = $request->query('mode', 'history');
        $leaveId = $request->query('leave_id');
        $classId = $request->query('class_id');

        $leave = null;
        if ($leaveId) {
            $leave = $institution->studentLeaves()
                ->with(['student.academicClass', 'student.section'])
                ->findOrFail($leaveId);
        }

        $yearStart = Carbon::create($selectedYear, 1, 1)->toDateString();
        $yearEnd = Carbon::create($selectedYear, 12, 31)->toDateString();

        $leaves = $institution->studentLeaves()
            ->with(['student.academicClass', 'student.section'])
            ->whereBetween('start_date', [$yearStart, $yearEnd])
            ->when($classId, fn ($q) => $q->whereHas('student', fn ($sq) => $sq->where('academic_class_id', $classId)))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        return view('institution.student_leaves_print', compact(
            'institution',
            'selectedYear',
            'mode',
            'leave',
            'leaves'
        ));
    }

    /**
     * Public Guardian Leave Application & Status Tracker Portal.
     */
    public function publicGuardianForm(Request $request, string $institutionCode): View
    {
        $institution = $this->resolvePublicInstitution($institutionCode);

        $classes = $institution->academicClasses()
            ->orderBy('numeric_level')
            ->orderBy('name')
            ->get();

        $trackAdmissionNo = trim((string) $request->query('admission_number', ''));
        $trackPhone = trim((string) $request->query('guardian_phone', ''));
        $trackedStudent = null;
        $trackedLeaves = collect();

        if ($trackAdmissionNo !== '' && $trackPhone !== '') {
            $rateKey = 'public-leave-track:'.$institution->id.':'.$request->ip();
            if (RateLimiter::tooManyAttempts($rateKey, 10)) {
                abort(429, 'অতিরিক্ত অনুসন্ধানের চেষ্টা করা হয়েছে। অনুগ্রহ করে ১ মিনিট পর আবার চেষ্টা করুন।');
            }
            RateLimiter::hit($rateKey, 60);

            $trackedStudent = $institution->students()
                ->with(['academicClass', 'section'])
                ->where('admission_number', $trackAdmissionNo)
                ->where('guardian_phone', $trackPhone)
                ->first();

            if ($trackedStudent) {
                $trackedLeaves = $institution->studentLeaves()
                    ->where('student_id', $trackedStudent->id)
                    ->orderByDesc('start_date')
                    ->orderByDesc('id')
                    ->limit(15)
                    ->get();
            }
        }

        return view('leave.guardian_apply', compact(
            'institution',
            'classes',
            'trackAdmissionNo',
            'trackPhone',
            'trackedStudent',
            'trackedLeaves'
        ));
    }

    /**
     * Public Guardian Leave Application Submission (verified by admission number / class+roll + guardian phone).
     */
    public function publicGuardianSubmit(Request $request, string $institutionCode): RedirectResponse
    {
        $institution = $this->resolvePublicInstitution($institutionCode);

        $validated = $request->validate([
            'admission_number' => 'nullable|string|max:100',
            'academic_class_id' => 'nullable|integer|exists:academic_classes,id',
            'roll_number' => 'nullable|integer|min:1',
            'guardian_name' => 'required|string|max:255',
            'guardian_phone' => 'required|string|max:30',
            'guardian_relation' => 'required|string|max:50',
            'leave_type' => 'required|in:sick,family,emergency,religious,personal',
            'title' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|max:1500',
        ]);

        $phone = trim($validated['guardian_phone']);
        $studentQuery = $institution->students()->where('guardian_phone', $phone);

        if (! empty($validated['admission_number'])) {
            $studentQuery->where('admission_number', trim($validated['admission_number']));
        } elseif (! empty($validated['academic_class_id']) && ! empty($validated['roll_number'])) {
            $studentQuery->where('academic_class_id', $validated['academic_class_id'])
                ->where('roll_number', $validated['roll_number']);
        } else {
            return back()
                ->withInput()
                ->with('error', 'শিক্ষার্থী যাচাইয়ের জন্য ভর্তি নম্বর (Admission No) অথবা শ্রেণি ও রোল নম্বর প্রদান করুন।');
        }

        $student = $studentQuery->first();
        if (! $student) {
            return back()
                ->withInput()
                ->with('error', 'প্রদত্ত তথ্য ও অভিভাবকের মোবাইল নম্বরের সাথে কোনো সক্রিয় শিক্ষার্থী মেলেনি।');
        }

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'])->startOfDay();
        $daysCount = (int) $start->diffInDays($end) + 1;

        $hasOverlap = StudentLeave::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->whereIn('status', [StudentLeave::STATUS_PENDING, StudentLeave::STATUS_APPROVED])
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists();

        if ($hasOverlap) {
            return back()
                ->withInput()
                ->with('error', 'নির্বাচিত তারিখে এই শিক্ষার্থীর ইতিমধ্যেই একটি ছুটির আবেদন রয়েছে।');
        }

        StudentLeave::create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'applied_by_type' => 'guardian',
            'guardian_name' => trim($validated['guardian_name']),
            'guardian_phone' => $phone,
            'guardian_relation' => trim($validated['guardian_relation']),
            'leave_type' => $validated['leave_type'],
            'title' => trim($validated['title']),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days_count' => $daysCount,
            'reason' => trim($validated['reason']),
            'status' => StudentLeave::STATUS_PENDING,
        ]);

        return redirect()
            ->route('public.student-leave.form', [
                'institutionCode' => $institution->code,
                'admission_number' => $student->admission_number,
                'guardian_phone' => $phone,
            ])
            ->with('success', "অভিভাবকের মাধ্যমে শিক্ষার্থী '{$student->name}' এর {$daysCount} দিনের ছুটির আবেদন সফলভাবে জমা হয়েছে! অনুমোদনের জন্য অপেক্ষমাণ।");
    }
}
