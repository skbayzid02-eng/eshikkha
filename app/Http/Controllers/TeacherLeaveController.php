<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Institution;
use App\Models\PushNotification;
use App\Models\SchoolCalendarEvent;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TeacherLeaveController extends Controller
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

    /**
     * Build per-teacher annual leave balance summary.
     *
     * @param  Collection<int, Teacher>  $teachers
     * @param  Collection<int, TeacherLeave>  $yearLeaves
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildLeaveBalances(Collection $teachers, Collection $yearLeaves): Collection
    {
        $leavesByTeacher = $yearLeaves->groupBy('teacher_id');

        return $teachers->map(function (Teacher $teacher) use ($leavesByTeacher): array {
            $teacherLeaves = $leavesByTeacher->get($teacher->id, collect());

            $byType = [];
            foreach (TeacherLeave::LEAVE_QUOTAS as $key => $meta) {
                $byType[$key] = [
                    'label_bn' => $meta['label_bn'],
                    'quota' => $meta['quota'],
                    'used' => 0,
                    'pending' => 0,
                    'remaining' => $meta['quota'],
                ];
            }

            $paidUsedDays = 0;
            $unpaidUsedDays = 0;
            $pendingDays = 0;
            $approvedCount = 0;
            $pendingCount = 0;
            $rejectedOrCancelledCount = 0;

            foreach ($teacherLeaves as $leave) {
                $type = array_key_exists($leave->leave_type, $byType) ? $leave->leave_type : 'casual';
                $days = (int) $leave->days_count;

                if ($leave->status === TeacherLeave::STATUS_APPROVED) {
                    $byType[$type]['used'] += $days;
                    $approvedCount++;
                    if ($type === 'unpaid') {
                        $unpaidUsedDays += $days;
                    } else {
                        $paidUsedDays += $days;
                    }
                } elseif ($leave->status === TeacherLeave::STATUS_PENDING) {
                    $byType[$type]['pending'] += $days;
                    $pendingDays += $days;
                    $pendingCount++;
                } else {
                    $rejectedOrCancelledCount++;
                }
            }

            foreach ($byType as $key => $row) {
                $byType[$key]['remaining'] = $row['quota'] > 0
                    ? max(0, $row['quota'] - $row['used'])
                    : 0;
            }

            $totalQuota = TeacherLeave::TOTAL_PAID_QUOTA;
            $remainingDays = max(0, $totalQuota - $paidUsedDays);
            $usagePercent = $totalQuota > 0 ? min(100, (int) round(($paidUsedDays / $totalQuota) * 100)) : 0;

            return [
                'teacher' => $teacher,
                'total_quota' => $totalQuota,
                'used_days' => $paidUsedDays,
                'unpaid_days' => $unpaidUsedDays,
                'pending_days' => $pendingDays,
                'remaining_days' => $remainingDays,
                'usage_percent' => $usagePercent,
                'approved_count' => $approvedCount,
                'pending_count' => $pendingCount,
                'rejected_or_cancelled_count' => $rejectedOrCancelledCount,
                'total_applications' => $teacherLeaves->count(),
                'by_type' => $byType,
            ];
        });
    }

    /**
     * Institution Panel: Teacher & Staff Leave Management Dashboard.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_current')->orderByDesc('id')->get();

        $activeTab = $request->query('tab', 'pending');
        if (! in_array($activeTab, ['pending', 'applications', 'balances', 'history'], true)) {
            $activeTab = 'pending';
        }

        $selectedYear = (int) ($request->query('year') ?: now()->year);
        $filterTeacherId = $request->query('teacher_id');
        $filterType = $request->query('leave_type');
        $filterStatus = $request->query('status');

        $teachers = $institution->teachers()
            ->orderBy('name')
            ->get();

        $yearStart = Carbon::create($selectedYear, 1, 1)->toDateString();
        $yearEnd = Carbon::create($selectedYear, 12, 31)->toDateString();

        $allYearLeaves = $institution->teacherLeaves()
            ->with('teacher')
            ->whereBetween('start_date', [$yearStart, $yearEnd])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $filteredLeaves = $allYearLeaves
            ->when($filterTeacherId, fn (Collection $c) => $c->where('teacher_id', (int) $filterTeacherId))
            ->when($filterType, fn (Collection $c) => $c->where('leave_type', $filterType))
            ->when($filterStatus, fn (Collection $c) => $c->where('status', $filterStatus))
            ->values();

        $pendingLeaves = $allYearLeaves
            ->where('status', TeacherLeave::STATUS_PENDING)
            ->values();

        $today = now()->toDateString();
        $onLeaveToday = $institution->teacherLeaves()
            ->with('teacher')
            ->where('status', TeacherLeave::STATUS_APPROVED)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->get();

        $leaveBalances = $this->buildLeaveBalances($teachers, $allYearLeaves);
        $balanceByTeacherId = $leaveBalances->keyBy(fn (array $row) => $row['teacher']->id);

        $stats = [
            'pending_count' => $pendingLeaves->count(),
            'pending_days' => (int) $pendingLeaves->sum('days_count'),
            'approved_count' => $allYearLeaves->where('status', TeacherLeave::STATUS_APPROVED)->count(),
            'approved_days' => (int) $allYearLeaves->where('status', TeacherLeave::STATUS_APPROVED)->sum('days_count'),
            'on_leave_today_count' => $onLeaveToday->count(),
            'rejected_cancelled_count' => $allYearLeaves->whereIn('status', [
                TeacherLeave::STATUS_REJECTED,
                TeacherLeave::STATUS_CANCELLED,
            ])->count(),
            'total_staff' => $teachers->count(),
        ];

        $availableYears = range(now()->year + 1, max(2024, now()->year - 3));

        return view('institution.teacher_leaves', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'selectedYear',
            'availableYears',
            'teachers',
            'allYearLeaves',
            'filteredLeaves',
            'pendingLeaves',
            'onLeaveToday',
            'leaveBalances',
            'balanceByTeacherId',
            'stats',
            'filterTeacherId',
            'filterType',
            'filterStatus'
        ));
    }

    /**
     * Store a new Teacher/Staff Leave Application.
     */
    public function store(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'teacher_id' => 'required|integer|exists:teachers,id',
            'leave_type' => 'required|in:casual,sick,earned,emergency,unpaid',
            'title' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|max:1500',
            'auto_approve' => 'nullable|boolean',
            'admin_remarks' => 'nullable|string|max:500',
        ]);

        $teacher = $institution->teachers()->findOrFail($validated['teacher_id']);

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'])->startOfDay();
        $daysCount = $this->calculateWorkingLeaveDays($institution, $start, $end);

        $hasOverlap = TeacherLeave::where('institution_id', $institution->id)
            ->where('teacher_id', $teacher->id)
            ->whereIn('status', [TeacherLeave::STATUS_PENDING, TeacherLeave::STATUS_APPROVED])
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists();

        if ($hasOverlap) {
            return back()
                ->withInput()
                ->with('error', "'{$teacher->name}' এর নির্বাচিত তারিখে ({$start->format('d M')} – {$end->format('d M')}) ইতিমধ্যেই একটি ছুটির আবেদন রয়েছে।");
        }

        $autoApprove = $request->boolean('auto_approve');
        $actorName = Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন';

        $leave = TeacherLeave::create([
            'institution_id' => $institution->id,
            'teacher_id' => $teacher->id,
            'leave_type' => $validated['leave_type'],
            'title' => trim($validated['title']),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days_count' => $daysCount,
            'reason' => trim($validated['reason']),
            'status' => $autoApprove ? TeacherLeave::STATUS_APPROVED : TeacherLeave::STATUS_PENDING,
            'approved_by' => $autoApprove ? $actorName : null,
            'approved_by_user_id' => $autoApprove ? Auth::id() : null,
            'admin_remarks' => $validated['admin_remarks'] ?? null,
            'reviewed_at' => $autoApprove ? now() : null,
        ]);

        ActivityLogger::record(
            'teacher_leave',
            'teacher_leave.created',
            "'{$teacher->name}' এর {$daysCount} দিনের {$leave->leaveTypeLabel()} আবেদন জমা হয়েছে।",
            $leave,
            $institution->id,
            ['teacher_id' => $teacher->id, 'leave_type' => $leave->leave_type, 'days_count' => $daysCount, 'status' => $leave->status],
            'info'
        );

        return redirect()
            ->route('institution.teacher-leaves', [
                'tab' => $autoApprove ? 'applications' : 'pending',
                'year' => $start->year,
            ])
            ->with('success', "'{$teacher->name}' এর {$daysCount} দিনের ছুটির আবেদন সফলভাবে ".($autoApprove ? 'অনুমোদিত হয়েছে।' : 'জমা হয়েছে।'));
    }

    /**
     * Approve a pending leave application.
     */
    public function approve(Request $request, TeacherLeave $teacherLeave): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($teacherLeave->institution_id !== $institution->id) {
            abort(404);
        }

        if ($teacherLeave->status !== TeacherLeave::STATUS_PENDING) {
            return back()->with('error', 'শুধুমাত্র অপেক্ষমাণ ছুটির আবেদন অনুমোদন করা যাবে।');
        }

        $validated = $request->validate([
            'admin_remarks' => 'nullable|string|max:500',
        ]);

        $actorName = Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন';
        $actorId = Auth::id();

        $approved = DB::transaction(function () use ($institution, $teacherLeave, $validated, $actorName, $actorId): bool {
            $lockedLeave = TeacherLeave::where('id', $teacherLeave->id)
                ->where('institution_id', $institution->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedLeave->status !== TeacherLeave::STATUS_PENDING) {
                return false;
            }

            $lockedLeave->update([
                'status' => TeacherLeave::STATUS_APPROVED,
                'approved_by' => $actorName,
                'approved_by_user_id' => $actorId,
                'admin_remarks' => $validated['admin_remarks'] ?? $lockedLeave->admin_remarks,
                'reviewed_at' => now(),
            ]);

            // Sync approved leave days with Teacher Attendance records
            $cursor = $lockedLeave->start_date->copy()->startOfDay();
            $endDate = $lockedLeave->end_date->copy()->startOfDay();
            while ($cursor->lte($endDate)) {
                $dateStr = $cursor->toDateString();
                $attExists = Attendance::where('institution_id', $institution->id)
                    ->where('teacher_id', $lockedLeave->teacher_id)
                    ->whereNull('student_id')
                    ->whereDate('date', $dateStr)
                    ->first();
                if ($attExists) {
                    $attExists->update([
                        'status' => 'leave',
                        'remarks' => "অনুমোদিত ছুটি (#{$lockedLeave->id}): {$lockedLeave->title}",
                    ]);
                } else {
                    Attendance::create([
                        'institution_id' => $institution->id,
                        'student_id' => null,
                        'teacher_id' => $lockedLeave->teacher_id,
                        'date' => $dateStr,
                        'status' => 'leave',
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

        $teacherLeave->refresh();

        // 148: Notify Teacher upon Leave Approval
        $teacherUserId = $teacherLeave->teacher?->user_id;
        if ($teacherUserId) {
            PushNotification::create([
                'institution_id' => $institution->id,
                'user_id' => $teacherUserId,
                'title' => 'ছুটির আবেদন অনুমোদিত হয়েছে',
                'body' => "আপনার {$teacherLeave->days_count} দিনের {$teacherLeave->leaveTypeLabel()} ({$teacherLeave->start_date?->toDateString()} থেকে {$teacherLeave->end_date?->toDateString()}) অনুমোদন করা হয়েছে।",
                'type' => 'teacher_leave_status',
                'data' => [
                    'teacher_leave_id' => $teacherLeave->id,
                    'status' => TeacherLeave::STATUS_APPROVED,
                    'days_count' => $teacherLeave->days_count,
                ],
            ]);
        }

        $teacherName = $teacherLeave->teacher?->name ?? 'শিক্ষক';

        ActivityLogger::record(
            'teacher_leave',
            'teacher_leave.approved',
            "'{$teacherName}' এর {$teacherLeave->days_count} দিনের {$teacherLeave->leaveTypeLabel()} অনুমোদন করা হয়েছে।",
            $teacherLeave,
            $institution->id,
            ['teacher_id' => $teacherLeave->teacher_id, 'days_count' => $teacherLeave->days_count],
            'success'
        );

        return redirect()
            ->route('institution.teacher-leaves', ['tab' => $request->input('redirect_tab', 'pending')])
            ->with('success', "'{$teacherName}' এর ছুটির আবেদন সফলভাবে অনুমোদন করা হয়েছে।");
    }

    /**
     * Reject a pending leave application.
     */
    public function reject(Request $request, TeacherLeave $teacherLeave): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($teacherLeave->institution_id !== $institution->id) {
            abort(404);
        }

        if ($teacherLeave->status !== TeacherLeave::STATUS_PENDING) {
            return back()->with('error', 'শুধুমাত্র অপেক্ষমাণ ছুটির আবেদন প্রত্যাখ্যান করা যাবে।');
        }

        $validated = $request->validate([
            'admin_remarks' => 'nullable|string|max:500',
        ]);

        $actorName = Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন';

        $teacherLeave->update([
            'status' => TeacherLeave::STATUS_REJECTED,
            'approved_by' => $actorName,
            'admin_remarks' => $validated['admin_remarks'] ?: 'প্রতিষ্ঠান কর্তৃপক্ষ কর্তৃক প্রত্যাখ্যাত',
            'reviewed_at' => now(),
        ]);

        // 148: Notify Teacher upon Leave Rejection
        $teacherUserId = $teacherLeave->teacher?->user_id;
        if ($teacherUserId) {
            PushNotification::create([
                'institution_id' => $institution->id,
                'user_id' => $teacherUserId,
                'title' => 'ছুটির আবেদন প্রত্যাখ্যাত হয়েছে',
                'body' => "আপনার ছুটির আবেদন ({$teacherLeave->start_date?->toDateString()} – {$teacherLeave->end_date?->toDateString()}) প্রত্যাখ্যাত হয়েছে। মন্তব্য: {$teacherLeave->admin_remarks}",
                'type' => 'teacher_leave_status',
                'data' => [
                    'teacher_leave_id' => $teacherLeave->id,
                    'status' => TeacherLeave::STATUS_REJECTED,
                ],
            ]);
        }

        $teacherName = $teacherLeave->teacher?->name ?? 'শিক্ষক';

        ActivityLogger::record(
            'teacher_leave',
            'teacher_leave.rejected',
            "'{$teacherName}' এর ছুটির আবেদন প্রত্যাখ্যান করা হয়েছে।",
            $teacherLeave,
            $institution->id,
            ['teacher_id' => $teacherLeave->teacher_id, 'remarks' => $teacherLeave->admin_remarks],
            'warning'
        );

        return redirect()
            ->route('institution.teacher-leaves', ['tab' => $request->input('redirect_tab', 'pending')])
            ->with('success', "'{$teacherName}' এর ছুটির আবেদন প্রত্যাখ্যান করা হয়েছে।");
    }

    /**
     * Cancel a pending or already-approved leave (restores teacher's leave balance).
     */
    public function cancel(Request $request, TeacherLeave $teacherLeave): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($teacherLeave->institution_id !== $institution->id) {
            abort(404);
        }

        if (! in_array($teacherLeave->status, [TeacherLeave::STATUS_PENDING, TeacherLeave::STATUS_APPROVED], true)) {
            return back()->with('error', 'এই ছুটির আবেদনটি ইতিমধ্যেই বাতিল বা প্রত্যাখ্যাত অবস্থায় রয়েছে।');
        }

        $validated = $request->validate([
            'admin_remarks' => 'nullable|string|max:500',
        ]);

        $actorName = Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন';

        $teacherLeave->update([
            'status' => TeacherLeave::STATUS_CANCELLED,
            'cancelled_by' => $actorName,
            'cancelled_by_user_id' => Auth::id(),
            'cancelled_at' => now(),
            'admin_remarks' => $validated['admin_remarks'] ?: 'ছুটি বাতিল করা হয়েছে',
        ]);

        // Restore auto-synced leave attendance rows when an approved leave is cancelled
        Attendance::where('institution_id', $institution->id)
            ->where('teacher_id', $teacherLeave->teacher_id)
            ->whereNull('student_id')
            ->where('status', 'leave')
            ->where('remarks', 'like', "%(#{$teacherLeave->id})%")
            ->delete();

        $teacherName = $teacherLeave->teacher?->name ?? 'শিক্ষক';

        ActivityLogger::record(
            'teacher_leave',
            'teacher_leave.cancelled',
            "'{$teacherName}' এর {$teacherLeave->days_count} দিনের ছুটি বাতিল করা হয়েছে (ব্যালেন্স পুনঃস্থাপিত)।",
            $teacherLeave,
            $institution->id,
            ['teacher_id' => $teacherLeave->teacher_id, 'days_count' => $teacherLeave->days_count],
            'warning'
        );

        return redirect()
            ->route('institution.teacher-leaves', ['tab' => $request->input('redirect_tab', 'applications')])
            ->with('success', "'{$teacherName}' এর ছুটি বাতিল করা হয়েছে এবং ছুটির ব্যালেন্স পুনঃস্থাপিত হয়েছে।");
    }

    /**
     * Protect historical leave records from permanent deletion.
     */
    public function destroy(TeacherLeave $teacherLeave): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($teacherLeave->institution_id !== $institution->id) {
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
     * Printable Leave Order, Annual Balance Sheet, or Staff Leave History Register.
     */
    public function print(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $selectedYear = (int) ($request->query('year') ?: now()->year);
        $mode = $request->query('mode', 'history');
        $leaveId = $request->query('leave_id');
        $teacherId = $request->query('teacher_id');

        $leave = null;
        if ($leaveId) {
            $leave = $institution->teacherLeaves()->with('teacher')->findOrFail($leaveId);
        }

        $teachers = $institution->teachers()
            ->when($teacherId, fn ($q) => $q->where('id', $teacherId))
            ->orderBy('name')
            ->get();

        $yearStart = Carbon::create($selectedYear, 1, 1)->toDateString();
        $yearEnd = Carbon::create($selectedYear, 12, 31)->toDateString();

        $leaves = $institution->teacherLeaves()
            ->with('teacher')
            ->whereBetween('start_date', [$yearStart, $yearEnd])
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $leaveBalances = $this->buildLeaveBalances($teachers, $leaves);

        return view('institution.teacher_leaves_print', compact(
            'institution',
            'selectedYear',
            'mode',
            'leave',
            'leaves',
            'leaveBalances'
        ));
    }
}
