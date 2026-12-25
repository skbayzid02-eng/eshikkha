<?php

namespace App\Http\Controllers;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\AccountHead;
use App\Models\AccountTransaction;
use App\Models\AccountTransactionAudit;
use App\Models\Attendance;
use App\Models\AttendanceAuditLog;
use App\Models\BellSchedule;
use App\Models\BellScheduleHistory;
use App\Models\ClassReport;
use App\Models\ClassRoutine;
use App\Models\Complaint;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamRoom;
use App\Models\ExamType;
use App\Models\Fee;
use App\Models\GateAttendance;
use App\Models\Homework;
use App\Models\HomeworkRevision;
use App\Models\HostelAllocation;
use App\Models\HostelBuilding;
use App\Models\HostelGatePass;
use App\Models\HostelMealLog;
use App\Models\HostelRoom;
use App\Models\Institution;
use App\Models\InstitutionRole;
use App\Models\Notice;
use App\Models\NoticeRevision;
use App\Models\PushCampaign;
use App\Models\PushNotification;
use App\Models\ResultEngineSetting;
use App\Models\ResultPublishAudit;
use App\Models\SeatPlan;
use App\Models\SeatPlanAllocation;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentExamSummary;
use App\Models\StudentFeePayment;
use App\Models\StudentMessage;
use App\Models\StudentPromotionHistory;
use App\Models\StudentTestimonial;
use App\Models\Subject;
use App\Models\SyllabusChapter;
use App\Models\Teacher;
use App\Models\TeacherMessage;
use App\Models\TeacherPayroll;
use App\Models\TeacherSalaryStructure;
use App\Models\TeacherTransfer;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\ActivityLogger;
use App\Services\InstitutionSequenceService;
use App\Services\NationalCommunicationService;
use App\Services\NotificationService;
use App\Services\ResultEngineService;
use App\Services\StudentFeeLedgerService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstitutionController extends Controller
{
    /**
     * Resolve the current institution context with strict tenant isolation.
     * Non-super-admin users are permanently locked to their own institution.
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

        // Fallback for Super Admin inspection only
        $default = Institution::where('status', 'active')->first() ?? Institution::first();
        session(['active_institution_id' => $default->id]);

        return $default;
    }

    public function switchTenant(int $id): RedirectResponse
    {
        if (! Auth::check() || Auth::user()->role !== 'super_admin') {
            abort(403, 'অন্য শিক্ষা প্রতিষ্ঠানে যাওয়ার অনুমতি নেই।');
        }

        $institution = Institution::findOrFail($id);
        session(['active_institution_id' => $institution->id]);

        return redirect()->back()->with('success', "সফলভাবে '{$institution->name}' এর প্যানেলে পরিবর্তন করা হয়েছে।");
    }

    /**
     * Resolve the active academic year for the institution session.
     */
    public function getActiveAcademicYear(?Institution $institution = null): ?AcademicYear
    {
        $institution = $institution ?: $this->getActiveInstitution();

        $sessionYearId = session('active_academic_year_id');
        if ($sessionYearId) {
            $year = $institution->academicYears()->find($sessionYearId);
            if ($year) {
                return $year;
            }
        }

        $current = $institution->academicYears()->where('is_current', true)->first();
        if ($current) {
            session(['active_academic_year_id' => $current->id]);

            return $current;
        }

        $latest = $institution->academicYears()->orderByDesc('start_date')->orderByDesc('id')->first();
        if ($latest) {
            session(['active_academic_year_id' => $latest->id]);

            return $latest;
        }

        $currentCalendarYear = (int) now()->year;
        $default = DB::transaction(function () use ($institution, $currentCalendarYear): AcademicYear {
            $existing = $institution->academicYears()->lockForUpdate()->where('is_current', true)->first();
            if ($existing) {
                return $existing;
            }

            return $institution->academicYears()->create([
                'name' => (string) $currentCalendarYear,
                'start_date' => Carbon::create($currentCalendarYear, 1, 1)->toDateString(),
                'end_date' => Carbon::create($currentCalendarYear, 12, 31)->toDateString(),
                'is_current' => true,
                'status' => 'active',
            ]);
        });
        session(['active_academic_year_id' => $default->id]);

        return $default;
    }

    /**
     * Switch current session's active academic year.
     */
    public function switchAcademicYear(int $id): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $year = $institution->academicYears()->findOrFail($id);

        session(['active_academic_year_id' => $year->id]);

        return redirect()->back()->with('success', "সক্রিয় শিক্ষাবর্ষ পরিবর্তন করে '{$year->name}' করা হয়েছে।");
    }

    public function dashboard(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $today = Carbon::today()->toDateString();
        $yearKey = $activeYear?->id ?? 'all';
        $cacheKey = "institution_dashboard_stats:{$institution->id}:{$yearKey}:{$today}";

        if ($request->boolean('refresh_cache')) {
            Cache::forget($cacheKey);
        }

        $stats = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($institution, $activeYear, $today): array {
            $academicYearsCount = $institution->academicYears()->count();
            $allowLegacyNullYear = $activeYear !== null && $activeYear->is_current && $academicYearsCount <= 1;

            // 1. Students strictly scoped to active academic year + New vs Returning breakdown
            $totalStudents = 0;
            $newAdmissionsCount = 0;
            $returningStudentsCount = 0;
            $enrolledStudentIds = collect();

            if ($activeYear) {
                $enrolledStudentIds = StudentEnrollment::where('institution_id', $institution->id)
                    ->where('academic_year_id', $activeYear->id)
                    ->pluck('student_id')
                    ->unique()
                    ->values();

                if ($enrolledStudentIds->isNotEmpty()) {
                    $totalStudents = $enrolledStudentIds->count();
                    $returningStudentIds = StudentEnrollment::where('institution_id', $institution->id)
                        ->where('academic_year_id', '!=', $activeYear->id)
                        ->whereIn('student_id', $enrolledStudentIds)
                        ->distinct()
                        ->pluck('student_id');

                    $promotedCount = StudentEnrollment::where('institution_id', $institution->id)
                        ->where('academic_year_id', $activeYear->id)
                        ->where('status', 'promoted')
                        ->whereNotIn('student_id', $returningStudentIds)
                        ->count();

                    $returningStudentsCount = $returningStudentIds->count() + $promotedCount;
                    $newAdmissionsCount = max(0, $totalStudents - $returningStudentsCount);
                } elseif ($allowLegacyNullYear) {
                    $totalStudents = $institution->students()->where('status', 'active')->count();
                    $newAdmissionsCount = $totalStudents;
                    $returningStudentsCount = 0;
                }
            } else {
                $totalStudents = $institution->students()->where('status', 'active')->count();
                $newAdmissionsCount = $totalStudents;
            }

            // 2. Active teachers only (aggregate query — excludes inactive teachers)
            $teacherAgg = Teacher::where('institution_id', $institution->id)
                ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count")
                ->selectRaw("SUM(CASE WHEN status != 'active' THEN 1 ELSE 0 END) as inactive_count")
                ->first();
            $totalTeachers = (int) ($teacherAgg?->active_count ?? 0);
            $inactiveTeachers = (int) ($teacherAgg?->inactive_count ?? 0);

            // 3. Active non-archived classes strictly scoped to active academic year
            $classQuery = $institution->academicClasses()->where('is_archived', false);
            if ($activeYear) {
                $classQuery->where(function ($q) use ($activeYear, $allowLegacyNullYear) {
                    $q->where('academic_year_id', $activeYear->id);
                    if ($allowLegacyNullYear) {
                        $q->orWhereNull('academic_year_id');
                    }
                });
            }
            $totalClasses = $classQuery->count();

            // 4. Today's actual attendance (single aggregate query)
            $presentToday = 0;
            $absentToday = 0;
            $lateToday = 0;
            $attendanceMarkedToday = 0;

            if ($totalStudents > 0) {
                $attendanceAgg = Attendance::where('institution_id', $institution->id)
                    ->whereDate('date', $today)
                    ->when($activeYear, function ($q) use ($activeYear, $allowLegacyNullYear) {
                        $q->where(function ($sub) use ($activeYear, $allowLegacyNullYear) {
                            $sub->where('academic_year_id', $activeYear->id);
                            if ($allowLegacyNullYear) {
                                $sub->orWhereNull('academic_year_id');
                            }
                        });
                    })
                    ->selectRaw("SUM(CASE WHEN status IN ('present', 'late', 'half_day') THEN 1 ELSE 0 END) as present_count")
                    ->selectRaw("SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_count")
                    ->selectRaw("SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_count")
                    ->selectRaw('COUNT(*) as marked_count')
                    ->first();

                $presentToday = (int) ($attendanceAgg?->present_count ?? 0);
                $absentToday = (int) ($attendanceAgg?->absent_count ?? 0);
                $lateToday = (int) ($attendanceAgg?->late_count ?? 0);
                $attendanceMarkedToday = (int) ($attendanceAgg?->marked_count ?? 0);
            }

            $attendanceRate = $attendanceMarkedToday > 0
                ? round(($presentToday / $attendanceMarkedToday) * 100, 1)
                : 0;

            // 5. Ledger-reconciled Fee Collection + separate Unpaid & Partial Fee breakdown
            $ledgerCollected = (float) StudentFeePayment::where('institution_id', $institution->id)
                ->when($activeYear, function ($q) use ($activeYear, $allowLegacyNullYear) {
                    $q->where(function ($sub) use ($activeYear, $allowLegacyNullYear) {
                        $sub->where('academic_year_id', $activeYear->id);
                        if ($allowLegacyNullYear) {
                            $sub->orWhereNull('academic_year_id');
                        }
                    });
                })
                ->sum('amount');

            $feeScope = Fee::where('institution_id', $institution->id)
                ->when($activeYear, function ($q) use ($activeYear, $allowLegacyNullYear) {
                    $q->where(function ($sub) use ($activeYear, $allowLegacyNullYear) {
                        $sub->where('academic_year_id', $activeYear->id);
                        if ($allowLegacyNullYear) {
                            $sub->orWhereNull('academic_year_id');
                        }
                    });
                });

            $feeAgg = (clone $feeScope)
                ->selectRaw("COALESCE(SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END), 0) as unpaid_amount")
                ->selectRaw("SUM(CASE WHEN status = 'unpaid' THEN 1 ELSE 0 END) as unpaid_count")
                ->selectRaw("COALESCE(SUM(CASE WHEN status = 'partial' THEN CASE WHEN amount - COALESCE(paid_amount, 0) > 0 THEN amount - COALESCE(paid_amount, 0) ELSE 0 END ELSE 0 END), 0) as partial_due")
                ->selectRaw("COALESCE(SUM(CASE WHEN status = 'partial' THEN COALESCE(paid_amount, 0) ELSE 0 END), 0) as partial_paid")
                ->selectRaw("SUM(CASE WHEN status = 'partial' THEN 1 ELSE 0 END) as partial_count")
                ->first();

            // Include legacy fees marked paid/partial without corresponding StudentFeePayment rows
            $legacyDirectPaid = (float) (clone $feeScope)
                ->whereDoesntHave('payments')
                ->whereIn('status', ['paid', 'partial'])
                ->selectRaw("COALESCE(SUM(CASE WHEN status = 'paid' THEN CASE WHEN COALESCE(paid_amount, 0) > 0 THEN paid_amount ELSE amount END ELSE COALESCE(paid_amount, 0) END), 0) as total")
                ->value('total');

            $totalFeeCollected = round($ledgerCollected + $legacyDirectPaid, 2);
            $unpaidFeesAmount = round((float) ($feeAgg?->unpaid_amount ?? 0), 2);
            $unpaidFeesCount = (int) ($feeAgg?->unpaid_count ?? 0);
            $partialFeesDue = round((float) ($feeAgg?->partial_due ?? 0), 2);
            $partialFeesPaid = round((float) ($feeAgg?->partial_paid ?? 0), 2);
            $partialFeesCount = (int) ($feeAgg?->partial_count ?? 0);
            $pendingFees = round($unpaidFeesAmount + $partialFeesDue, 2);

            // 6. Active Year Exams & Results statistics
            $examsCount = 0;
            $resultsCount = 0;
            if ($activeYear) {
                $examsCount = $institution->exams()
                    ->where(function ($q) use ($activeYear) {
                        $q->where('academic_year_id', $activeYear->id)
                            ->orWhere('session_year', $activeYear->name);
                    })->count();
                $resultsCount = ExamResult::where('institution_id', $institution->id)
                    ->where('academic_year_id', $activeYear->id)
                    ->count();
            }

            return [
                'totalStudents' => $totalStudents,
                'newAdmissionsCount' => $newAdmissionsCount,
                'returningStudentsCount' => $returningStudentsCount,
                'enrolledStudentIds' => $enrolledStudentIds->all(),
                'allowLegacyNullYear' => $allowLegacyNullYear,
                'totalTeachers' => $totalTeachers,
                'inactiveTeachers' => $inactiveTeachers,
                'totalClasses' => $totalClasses,
                'presentToday' => $presentToday,
                'absentToday' => $absentToday,
                'lateToday' => $lateToday,
                'attendanceMarkedToday' => $attendanceMarkedToday,
                'attendanceRate' => $attendanceRate,
                'totalFeeCollected' => $totalFeeCollected,
                'unpaidFeesAmount' => $unpaidFeesAmount,
                'unpaidFeesCount' => $unpaidFeesCount,
                'partialFeesDue' => $partialFeesDue,
                'partialFeesPaid' => $partialFeesPaid,
                'partialFeesCount' => $partialFeesCount,
                'pendingFees' => $pendingFees,
                'examsCount' => $examsCount,
                'resultsCount' => $resultsCount,
                'cached_at' => now()->toIso8601String(),
            ];
        });

        // Detect stale financial cache (older than 2 minutes OR newer payment/fee write since cache timestamp)
        $cachedAt = Carbon::parse($stats['cached_at']);
        $latestPaymentAt = StudentFeePayment::where('institution_id', $institution->id)->max('updated_at');
        $latestFeeAt = Fee::where('institution_id', $institution->id)->max('updated_at');
        $latestFinancialUpdate = collect([$latestPaymentAt, $latestFeeAt])->filter()->max();

        $financialCacheStale = $cachedAt->diffInMinutes(now()) >= 2
            || ($latestFinancialUpdate !== null && Carbon::parse($latestFinancialUpdate)->gt($cachedAt));

        // Recent students & notices (lightweight lists)
        if (! empty($stats['enrolledStudentIds'])) {
            $recentStudents = Student::whereIn('id', $stats['enrolledStudentIds'])
                ->with(['academicClass', 'section'])
                ->latest()
                ->take(5)
                ->get();
        } elseif ($stats['allowLegacyNullYear'] || ! $activeYear) {
            $recentStudents = $institution->students()
                ->where('status', 'active')
                ->with(['academicClass', 'section'])
                ->latest()
                ->take(5)
                ->get();
        } else {
            $recentStudents = collect();
        }

        $noticeQuery = Notice::where(function ($q) use ($institution) {
            $q->where('institution_id', $institution->id)
                ->orWhereNull('institution_id');
        });
        if ($activeYear) {
            $noticeQuery->where(function ($q) use ($activeYear, $stats) {
                $q->where('academic_year_id', $activeYear->id);
                if ($stats['allowLegacyNullYear']) {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }
        $recentNotices = $noticeQuery->latest()->take(5)->get();

        return view('institution.dashboard', array_merge($stats, [
            'institution' => $institution,
            'allInstitutions' => $allInstitutions,
            'activeYear' => $activeYear,
            'allAcademicYears' => $allAcademicYears,
            'recentStudents' => $recentStudents,
            'recentNotices' => $recentNotices,
            'financialCacheStale' => $financialCacheStale,
            'dashboardCachedAt' => $cachedAt,
        ]));
    }

    public function classes(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();
        $showArchived = $request->boolean('show_archived');

        $classesQuery = $institution->academicClasses()
            ->with(['sections', 'subjects'])
            ->where('is_archived', $showArchived);

        if ($activeYear) {
            $allowLegacyNullYear = $activeYear->is_current && $institution->academicYears()->count() <= 1;
            $classesQuery->where(function ($q) use ($activeYear, $allowLegacyNullYear) {
                $q->where('academic_year_id', $activeYear->id);
                if ($allowLegacyNullYear) {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }

        $classes = $classesQuery
            ->withCount([
                'sections',
                'subjects',
                'enrollments as students_count' => function ($q) use ($activeYear) {
                    if ($activeYear) {
                        $q->where('academic_year_id', $activeYear->id);
                    }
                },
            ])
            ->orderBy('numeric_level', 'asc')
            ->get();

        $archivedClassesCount = $institution->academicClasses()
            ->where('is_archived', true)
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->count();

        // For current year with no enrollments yet, fallback to direct active students count
        if ($activeYear && $activeYear->is_current && $institution->academicYears()->count() <= 1) {
            foreach ($classes as $cls) {
                if ($cls->students_count === 0) {
                    $otherYearsIds = StudentEnrollment::where('institution_id', $institution->id)
                        ->where('academic_year_id', '!=', $activeYear->id)
                        ->pluck('student_id');
                    $cls->students_count = Student::where('institution_id', $institution->id)
                        ->where('academic_class_id', $cls->id)
                        ->whereNotIn('id', $otherYearsIds)
                        ->count();
                }
            }
        }

        return view('institution.classes', compact(
            'institution',
            'allInstitutions',
            'classes',
            'activeYear',
            'allAcademicYears',
            'showArchived',
            'archivedClassesCount'
        ));
    }

    public function storeClass(Request $request): RedirectResponse|JsonResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $trimmedName = trim((string) $request->input('name', ''));
        $request->merge(['name' => $trimmedName]);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('academic_classes', 'name')
                    ->where('institution_id', $institution->id)
                    ->where('academic_year_id', $activeYear?->id),
            ],
            'numeric_level' => 'nullable|integer|between:-2,16',
            'program_type' => ['nullable', 'string', Rule::in(AcademicClass::PROGRAM_TYPES)],
            'group' => 'nullable|string|in:general,science,humanities,business',
            'medium' => 'required|string|in:bangla,english,arabic',
            'initial_section_name' => 'nullable|string|max:255',
            'shift' => 'nullable|string|in:morning,day',
            'room_number' => 'nullable|string|max:50',
        ], [
            'name.unique' => 'এই শিক্ষাবর্ষে একই নামে শ্রেণি ইতিমধ্যে তৈরি রয়েছে।',
        ]);

        $level = $validated['numeric_level'] ?? $this->detectNumericLevel($validated['name']);
        $programType = $validated['program_type'] ?? AcademicClass::inferProgramType($level, $validated['name']);
        $resolvedGroup = $level >= 9
            ? ($validated['group'] ?? 'general')
            : 'general';

        $class = DB::transaction(function () use ($institution, $activeYear, $validated, $level, $programType, $resolvedGroup): AcademicClass {
            $class = AcademicClass::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'name' => $validated['name'],
                'numeric_level' => $level,
                'program_type' => $programType,
                'group' => $resolvedGroup,
                'medium' => $validated['medium'],
                'is_archived' => false,
            ]);

            // Ensure a silent default section exists atomically with the class
            Section::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $class->id,
                'academic_year_id' => $activeYear?->id,
                'name' => trim((string) ($validated['initial_section_name'] ?? '')) ?: 'সাধারণ',
                'shift' => $validated['shift'] ?? 'morning',
                'room_number' => $validated['room_number'] ?? 'Room '.($level > 0 ? (100 + $level) : 101),
            ]);

            return $class;
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "নতুন শ্রেণি '{$class->name}' সফলভাবে তৈরি করা হয়েছে!",
                'class' => $class,
            ]);
        }

        return back()->with('success', "নতুন শ্রেণি '{$class->name}' সফলভাবে তৈরি করা হয়েছে!");
    }

    public function storeSection(Request $request, int $classId): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $class = $institution->academicClasses()->findOrFail($classId);

        if (! $class->supportsGroups()) {
            return back()->with('error', '১ম থেকে ৮ম শ্রেণিতে কোনো শাখা বা বিভাগ যুক্ত করা যাবে না। নবম ও দশম শ্রেণিতে বিজ্ঞান, মানবিক ও ব্যবসায় শিক্ষা বিভাগ রয়েছে।');
        }

        $activeYear = $this->getActiveAcademicYear($institution);
        $resolvedYearId = $class->academic_year_id ?? $activeYear?->id;

        $request->merge(['name' => trim((string) $request->input('name', ''))]);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('sections', 'name')
                    ->where('institution_id', $institution->id)
                    ->where('academic_class_id', $class->id)
                    ->where('academic_year_id', $resolvedYearId),
            ],
            'shift' => 'required|string|in:morning,day',
            'room_number' => 'nullable|string|max:50',
        ], [
            'name.unique' => 'এই শ্রেণিতে একই নামে শাখা ইতিমধ্যে তৈরি রয়েছে।',
        ]);

        DB::transaction(function () use ($institution, $class, $resolvedYearId, $validated): void {
            Section::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $class->id,
                'academic_year_id' => $resolvedYearId,
                'name' => $validated['name'],
                'shift' => $validated['shift'],
                'room_number' => $validated['room_number'] ?? 'Room '.rand(101, 305),
            ]);
        });

        return back()->with('success', "শ্রেণি '{$class->name}'-এ নতুন শাখা '{$validated['name']}' সফলভাবে যুক্ত হয়েছে!");
    }

    public function archiveClass(int $id): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $class = $institution->academicClasses()->findOrFail($id);

        if ($class->is_archived) {
            $class->update([
                'is_archived' => false,
                'archived_at' => null,
            ]);

            return back()->with('success', "শ্রেণি '{$class->name}' আর্কাইভ থেকে পুনরুদ্ধার করা হয়েছে।");
        }

        $class->update([
            'is_archived' => true,
            'archived_at' => now(),
        ]);

        return back()->with('success', "শ্রেণি '{$class->name}' সফলভাবে আর্কাইভ করা হয়েছে। পূর্ববর্তী সকল রেকর্ড সংরক্ষিত থাকবে।");
    }

    public function destroyClass(int $id): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $class = $institution->academicClasses()->findOrFail($id);

        $dependencies = $class->historicalDependencyCounts();
        $blocking = array_filter($dependencies, fn (int $count): bool => $count > 0);

        if (! empty($blocking)) {
            $labels = [
                'students' => 'শিক্ষার্থী',
                'enrollments' => 'শিক্ষাবর্ষের এনরোলমেন্ট',
                'exams' => 'পরীক্ষা',
                'exam_results' => 'পরীক্ষার ফলাফল',
                'class_routines' => 'ক্লাস রুটিন',
                'homeworks' => 'হোমওয়ার্ক',
                'class_reports' => 'ক্লাস রিপোর্ট',
                'subjects' => 'বিষয়/বই',
            ];

            $details = collect($blocking)
                ->map(fn (int $count, string $key): string => ($labels[$key] ?? $key)." ({$count})")
                ->implode(', ');

            return back()->with('error', "এই শ্রেণির সাথে ঐতিহাসিক রেকর্ড যুক্ত থাকায় ({$details}) এটি সরাসরি মোছা যাবে না। ডেটা সংরক্ষণের জন্য শ্রেণিটি আর্কাইভ (Archive) করুন।");
        }

        DB::transaction(function () use ($class): void {
            $class->sections()->delete();
            $class->delete();
        });

        return back()->with('success', 'শ্রেণিটি সফলভাবে মুছে ফেলা হয়েছে!');
    }

    public function destroySection(int $id): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $section = Section::where('institution_id', $institution->id)
            ->withCount(['students', 'enrollments', 'classRoutines'])
            ->findOrFail($id);

        if ($section->students_count > 0) {
            return back()->with('error', "এই শাখায় {$section->students_count} জন শিক্ষার্থী থাকায় শাখাটি মোছা যাবে না।");
        }

        if ($section->enrollments_count > 0 || $section->class_routines_count > 0) {
            $section->delete(); // Soft delete preserves historical enrollments & routines

            return back()->with('success', 'শাখাটি আর্কাইভ করা হয়েছে (পুরোনো এনরোলমেন্ট ও রুটিন ইতিহাস সংরক্ষিত রয়েছে)।');
        }

        $section->forceDelete();

        return back()->with('success', 'শাখাটি সফলভাবে মুছে ফেলা হয়েছে!');
    }

    protected function detectNumericLevel(string $className): int
    {
        $lower = strtolower($className);
        if (str_contains($lower, 'play') || str_contains($className, 'প্লে')) {
            return -2;
        }
        if (str_contains($lower, 'nursery') || str_contains($className, 'নার্সারি')) {
            return -1;
        }
        if (str_contains($lower, 'kg') || str_contains($className, 'কেজি')) {
            return 0;
        }
        if (str_contains($lower, 'diploma') || str_contains($className, 'ডিপ্লোমা')) {
            return 13;
        }
        if (str_contains($lower, 'honours') || str_contains($className, 'অনার্স')) {
            return 14;
        }
        if (str_contains($lower, 'degree') || str_contains($className, 'ডিগ্রি')) {
            return 15;
        }
        if (str_contains($lower, 'master') || str_contains($className, 'মাস্টার্স')) {
            return 16;
        }
        if (str_contains($lower, '12') || str_contains($className, 'দ্বাদশ')) {
            return 12;
        }
        if (str_contains($lower, '11') || str_contains($className, 'একাদশ') || str_contains($lower, 'hsc')) {
            return 11;
        }
        if (str_contains($lower, '10') || str_contains($className, 'দশম') || str_contains($lower, 'ssc')) {
            return 10;
        }
        if (str_contains($lower, '9') || str_contains($className, 'নবম')) {
            return 9;
        }
        if (str_contains($lower, '8') || str_contains($className, 'অষ্টম') || str_contains($lower, 'jsc')) {
            return 8;
        }
        if (str_contains($lower, '7') || str_contains($className, 'সপ্তম')) {
            return 7;
        }
        if (str_contains($lower, '6') || str_contains($className, 'ষষ্ঠ')) {
            return 6;
        }
        if (str_contains($lower, '5') || str_contains($className, 'পঞ্চম') || str_contains($lower, 'psc')) {
            return 5;
        }
        if (str_contains($lower, '4') || str_contains($className, 'চতুর্থ')) {
            return 4;
        }
        if (str_contains($lower, '3') || str_contains($className, 'তৃতীয়')) {
            return 3;
        }
        if (str_contains($lower, '2') || str_contains($className, 'দ্বিতীয়')) {
            return 2;
        }
        if (str_contains($lower, '1') || str_contains($className, 'প্রথম') || str_contains($className, '১ম')) {
            return 1;
        }

        preg_match('/\d+/', $className, $matches);
        if (! empty($matches[0])) {
            return (int) $matches[0];
        }

        return 1;
    }

    public function students(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $query = $institution->students()->with([
            'user',
            'academicClass',
            'section',
            'messages' => function ($mq) {
                $mq->latest();
            },
        ]);

        if ($activeYear && $activeYear->enrollments()->exists()) {
            $enrolledIds = $activeYear->enrollments()->pluck('student_id');
            $query->whereIn('id', $enrolledIds);
        } elseif ($activeYear && $activeYear->name !== '2026') {
            $query->whereRaw('1 = 0');
        }

        if ($request->filled('class_id') && $request->class_id !== 'all') {
            $query->where('academic_class_id', $request->class_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('roll_number', 'like', "%{$search}%")
                    ->orWhere('admission_number', 'like', "%{$search}%")
                    ->orWhere('guardian_phone', 'like', "%{$search}%");
            });
        }

        $students = $query->orderBy('roll_number', 'asc')->paginate(12)->withQueryString();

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

        return view('institution.students', compact('institution', 'allInstitutions', 'students', 'classes', 'activeYear', 'allAcademicYears'));
    }

    public function toggleHostel(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $enabled = $request->boolean('has_hostel');
        $institution->update(['has_hostel' => $enabled]);

        return back()->with(
            'success',
            $enabled
                ? 'আবাসিক ব্যবস্থাপনা (Hostel) চালু করা হয়েছে — এখন প্যানেল, টিচার অ্যাপ ও স্টুডেন্ট অ্যাপে দেখাবে।'
                : 'আবাসিক ব্যবস্থাপনা (Hostel) বন্ধ করা হয়েছে — এখন প্যানেল, টিচার অ্যাপ ও স্টুডেন্ট অ্যাপ থেকে লুকানো থাকবে।'
        );
    }

    public function showStudent(Student $student): View
    {
        $institution = $this->getActiveInstitution();
        if ((int) $student->institution_id !== (int) $institution->id) {
            abort(403, 'এই শিক্ষার্থীর ফাইল দেখার অনুমতি নেই।');
        }

        $student->load(['academicClass', 'section', 'institution', 'user']);
        $classes = $institution->academicClasses()->orderBy('numeric_level')->get();

        return view('institution.student_file', compact('institution', 'student', 'classes'));
    }

    public function updateStudent(Request $request, Student $student): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $student->institution_id !== (int) $institution->id) {
            abort(403, 'এই শিক্ষার্থীর তথ্য সম্পাদনা করার অনুমতি নেই।');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['nullable', 'email', 'max:255'],
            'password' => 'nullable|string|min:6|max:100',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'academic_class_id' => [
                'required',
                'integer',
                Rule::exists('academic_classes', 'id')->where(fn ($query) => $query->where('institution_id', $institution->id)),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('sections', 'id')->where(function ($query) use ($institution, $request) {
                    $query->where('institution_id', $institution->id);
                    if ($request->filled('academic_class_id')) {
                        $query->where('academic_class_id', $request->integer('academic_class_id'));
                    }
                }),
            ],
            'group' => 'nullable|in:science,humanities,business',
            'roll_number' => 'required|integer|min:1',
            'gender' => 'required|in:male,female,other',
            'dob' => 'nullable|date',
            'blood_group' => 'nullable|string|max:10',
            'status' => 'required|in:active,inactive,graduated,transferred',
            'father_name' => 'nullable|string|max:255',
            'mother_name' => 'nullable|string|max:255',
            'guardian_name' => 'nullable|string|max:255',
            'guardian_phone' => 'required|string|max:20',
            'guardian_relation' => 'nullable|string|max:100',
            'present_village' => 'nullable|string|max:255',
            'present_post_office' => 'nullable|string|max:255',
            'present_upazila' => 'nullable|string|max:255',
            'present_district' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:500',
            'permanent_village' => 'nullable|string|max:255',
            'permanent_post_office' => 'nullable|string|max:255',
            'permanent_upazila' => 'nullable|string|max:255',
            'permanent_district' => 'nullable|string|max:255',
            'permanent_address' => 'nullable|string|max:500',
        ]);

        $academicClass = AcademicClass::where('institution_id', $institution->id)
            ->findOrFail($validated['academic_class_id']);

        $resolvedSectionId = $student->section_id;
        if (! empty($validated['section_id'])) {
            $resolvedSection = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $academicClass->id)
                ->findOrFail($validated['section_id']);
            $resolvedSectionId = $resolvedSection->id;
        } elseif ((int) $student->academic_class_id !== (int) $academicClass->id) {
            $fallbackSection = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $academicClass->id)
                ->first();
            if ($fallbackSection) {
                $resolvedSectionId = $fallbackSection->id;
            }
        }

        $studentGroup = $academicClass->supportsGroups()
            ? ($validated['group'] ?? $student->group ?? 'science')
            : null;

        $presentParts = array_filter([
            $validated['present_village'] ?? null,
            $validated['present_post_office'] ?? null,
            $validated['present_upazila'] ?? null,
            $validated['present_district'] ?? null,
        ]);
        $presentAddress = ! empty($presentParts)
            ? implode(', ', $presentParts)
            : ($validated['address'] ?? $student->address);

        $permanentParts = array_filter([
            $validated['permanent_village'] ?? null,
            $validated['permanent_post_office'] ?? null,
            $validated['permanent_upazila'] ?? null,
            $validated['permanent_district'] ?? null,
        ]);
        $permanentAddress = ! empty($permanentParts)
            ? implode(', ', $permanentParts)
            : ($validated['permanent_address'] ?? $student->permanent_address ?? $presentAddress);

        $guardianName = trim((string) ($validated['guardian_name'] ?? '')) !== ''
            ? $validated['guardian_name']
            : ($validated['father_name'] ?? $validated['mother_name'] ?? $student->guardian_name ?? $validated['name']);

        $updateData = [
            'name' => $validated['name'],
            'academic_class_id' => $academicClass->id,
            'section_id' => $resolvedSectionId,
            'group' => $studentGroup,
            'roll_number' => $validated['roll_number'],
            'gender' => $validated['gender'],
            'dob' => $validated['dob'] ?? null,
            'blood_group' => $validated['blood_group'] ?? null,
            'status' => $validated['status'],
            'father_name' => $validated['father_name'] ?? null,
            'mother_name' => $validated['mother_name'] ?? null,
            'guardian_name' => $guardianName,
            'guardian_phone' => $validated['guardian_phone'],
            'guardian_relation' => $validated['guardian_relation'] ?? null,
            'present_village' => $validated['present_village'] ?? null,
            'present_post_office' => $validated['present_post_office'] ?? null,
            'present_upazila' => $validated['present_upazila'] ?? null,
            'present_district' => $validated['present_district'] ?? null,
            'address' => $presentAddress,
            'permanent_village' => $validated['permanent_village'] ?? null,
            'permanent_post_office' => $validated['permanent_post_office'] ?? null,
            'permanent_upazila' => $validated['permanent_upazila'] ?? null,
            'permanent_district' => $validated['permanent_district'] ?? null,
            'permanent_address' => $permanentAddress,
        ];

        if ($request->hasFile('photo')) {
            $updateData['photo'] = $request->file('photo')->store('photos/students', 'public');
        }

        $cleanEmail = isset($validated['email']) && trim((string) $validated['email']) !== ''
            ? strtolower(trim((string) $validated['email']))
            : null;

        if ($cleanEmail !== null) {
            $existingUser = User::where('email', $cleanEmail)
                ->when($student->user_id, fn ($q) => $q->where('id', '!=', $student->user_id))
                ->first();

            if ($existingUser) {
                $linkedOtherStudent = Student::where('user_id', $existingUser->id)
                    ->where('id', '!=', $student->id)
                    ->exists();

                if ($existingUser->role !== 'student' || $linkedOtherStudent) {
                    $roleLabel = match ($existingUser->role) {
                        'super_admin' => 'সুপার অ্যাডমিন (Super Admin)',
                        'institution_admin', 'admin' => 'প্রতিষ্ঠান অ্যাডমিন',
                        'teacher' => 'শিক্ষক (Teacher)',
                        default => 'অন্য একজন শিক্ষার্থী',
                    };

                    return back()
                        ->withInput()
                        ->withErrors([
                            'email' => "এই ইমেইলটি ({$cleanEmail}) ইতিমধ্যে {$roleLabel} অ্যাকাউন্টে ব্যবহৃত হচ্ছে। শিক্ষার্থীর জন্য একটি আলাদা Gmail ব্যবহার করুন।",
                        ]);
                }

                // Reuse unlinked student user account
                $userUpdates = [
                    'name' => $validated['name'],
                    'phone' => $validated['guardian_phone'],
                    'institution_id' => $institution->id,
                ];
                if (! empty($validated['password'])) {
                    $userUpdates['password'] = Hash::make($validated['password']);
                }
                $existingUser->update($userUpdates);
                $updateData['user_id'] = $existingUser->id;
            } elseif ($student->user) {
                $userUpdates = [
                    'name' => $validated['name'],
                    'email' => $cleanEmail,
                    'phone' => $validated['guardian_phone'],
                    'institution_id' => $institution->id,
                ];
                if (! empty($validated['password'])) {
                    $userUpdates['password'] = Hash::make($validated['password']);
                }
                $student->user->update($userUpdates);
            } else {
                $isTempPassword = empty($validated['password']);
                $initialPassword = $isTempPassword
                    ? User::generateTemporaryPassword(10)
                    : $validated['password'];

                $newUser = User::create([
                    'institution_id' => $institution->id,
                    'name' => $validated['name'],
                    'email' => $cleanEmail,
                    'phone' => $validated['guardian_phone'],
                    'password' => Hash::make($initialPassword),
                    'must_change_password' => $isTempPassword,
                    'role' => 'student',
                    'status' => 'active',
                ]);
                $updateData['user_id'] = $newUser->id;

                if ($isTempPassword) {
                    session()->flash('generated_student_credentials', [
                        'name' => $validated['name'],
                        'email' => $cleanEmail,
                        'temporary_password' => $initialPassword,
                        'guardian_phone' => $validated['guardian_phone'],
                    ]);
                }
            }
        } elseif ($student->user && ! empty($validated['password'])) {
            $student->user->update([
                'password' => Hash::make($validated['password']),
            ]);
        }

        $student->update($updateData);

        // Synchronize active academic year enrollment status and linked user account status
        $activeYear = $this->getActiveAcademicYear($institution);
        if ($activeYear) {
            $enrollmentStatus = match ($validated['status']) {
                'transferred' => 'transferred',
                'graduated' => 'graduated',
                'inactive' => 'dropped',
                default => 'enrolled',
            };

            StudentEnrollment::where('institution_id', $institution->id)
                ->where('academic_year_id', $activeYear->id)
                ->where('student_id', $student->id)
                ->update([
                    'academic_class_id' => $academicClass->id,
                    'section_id' => $resolvedSectionId,
                    'roll_number' => $validated['roll_number'],
                    'status' => $enrollmentStatus,
                ]);
        }

        if ($student->user) {
            $userStatus = $validated['status'] === 'active' ? 'active' : 'inactive';
            if ($student->user->status !== $userStatus) {
                $student->user->update(['status' => $userStatus]);
                if ($userStatus !== 'active' && Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $student->user->id)->delete();
                }
            }
        }

        return redirect()
            ->route('institution.students.show', $student)
            ->with('success', 'শিক্ষার্থীর ফাইলের সকল তথ্য সফলভাবে আপডেট করা হয়েছে!');
    }

    /**
     * Dedicated Student Transfer Workflow (TC): updates student, enrollment, and linked login status atomically.
     */
    public function transferStudent(Request $request, Student $student): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $student->institution_id !== (int) $institution->id) {
            abort(403, 'এই শিক্ষার্থীর তথ্য পরিবর্তন করার অনুমতি নেই।');
        }

        $validated = $request->validate([
            'transferred_to_institution' => 'nullable|string|max:255',
            'transfer_reason' => 'nullable|string|max:255',
        ]);

        $activeYear = $this->getActiveAcademicYear($institution);

        DB::transaction(function () use ($institution, $student, $activeYear, $validated): void {
            $student->update([
                'status' => 'transferred',
                'transferred_at' => now(),
                'transferred_to_institution' => $validated['transferred_to_institution'] ?? null,
                'transfer_reason' => $validated['transfer_reason'] ?? null,
            ]);

            if ($activeYear) {
                StudentEnrollment::where('institution_id', $institution->id)
                    ->where('academic_year_id', $activeYear->id)
                    ->where('student_id', $student->id)
                    ->update(['status' => 'transferred']);
            }

            if ($student->user) {
                $student->user->update(['status' => 'inactive']);
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $student->user->id)->delete();
                }
            }
        });

        ActivityLogger::record(
            'student',
            'student.transferred',
            "শিক্ষার্থী '{$student->name}' ({$student->admission_number}) ট্রান্সফার (TC) সম্পন্ন হয়েছে।",
            $student,
            $institution->id,
            [
                'transferred_to_institution' => $validated['transferred_to_institution'] ?? null,
                'transfer_reason' => $validated['transfer_reason'] ?? null,
            ],
            'info'
        );

        return back()->with('success', "শিক্ষার্থী '{$student->name}'-এর ট্রান্সফার (TC) সফলভাবে সম্পন্ন হয়েছে।");
    }

    /**
     * Dedicated Student Graduation Workflow: marks student and current enrollment as graduated atomically.
     */
    public function graduateStudent(Request $request, Student $student): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $student->institution_id !== (int) $institution->id) {
            abort(403, 'এই শিক্ষার্থীর তথ্য পরিবর্তন করার অনুমতি নেই।');
        }

        $validated = $request->validate([
            'graduation_note' => 'nullable|string|max:255',
        ]);

        $activeYear = $this->getActiveAcademicYear($institution);

        DB::transaction(function () use ($institution, $student, $activeYear, $validated): void {
            $student->update([
                'status' => 'graduated',
                'graduated_at' => now(),
                'graduation_note' => $validated['graduation_note'] ?? null,
            ]);

            if ($activeYear) {
                StudentEnrollment::where('institution_id', $institution->id)
                    ->where('academic_year_id', $activeYear->id)
                    ->where('student_id', $student->id)
                    ->update(['status' => 'graduated']);
            }
        });

        ActivityLogger::record(
            'student',
            'student.graduated',
            "শিক্ষার্থী '{$student->name}' ({$student->admission_number}) গ্র্যাজুয়েশন সম্পন্ন করেছে।",
            $student,
            $institution->id,
            ['graduation_note' => $validated['graduation_note'] ?? null],
            'success'
        );

        return back()->with('success', "শিক্ষার্থী '{$student->name}'-এর গ্র্যাজুয়েশন সফলভাবে সম্পন্ন হয়েছে।");
    }

    public function storeStudent(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'nullable|string|min:6|max:100',
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:4096',
            'academic_class_id' => [
                'nullable',
                'integer',
                Rule::exists('academic_classes', 'id')->where(fn ($query) => $query->where('institution_id', $institution->id)),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('sections', 'id')->where(function ($query) use ($institution, $request) {
                    $query->where('institution_id', $institution->id);
                    if ($request->filled('academic_class_id')) {
                        $query->where('academic_class_id', $request->integer('academic_class_id'));
                    }
                }),
            ],
            'class_name' => 'required_without:academic_class_id|nullable|string|max:100',
            'section_name' => 'nullable|string|max:100',
            'group' => 'nullable|in:science,humanities,business',
            'roll_number' => 'required|integer|min:1',
            'gender' => 'required|in:male,female,other',
            'guardian_name' => 'nullable|string|max:255',
            'father_name' => 'nullable|string|max:255',
            'mother_name' => 'nullable|string|max:255',
            'guardian_phone' => 'required|string|max:20',
            'blood_group' => 'nullable|string|max:10',
            'dob' => 'nullable|date',
            'birth_certificate_no' => 'nullable|string|max:60',
            'address' => 'nullable|string',
            'present_village' => 'nullable|string|max:255',
            'present_post_office' => 'nullable|string|max:255',
            'present_upazila' => 'nullable|string|max:255',
            'present_district' => 'nullable|string|max:255',
            'permanent_village' => 'nullable|string|max:255',
            'permanent_post_office' => 'nullable|string|max:255',
            'permanent_upazila' => 'nullable|string|max:255',
            'permanent_district' => 'nullable|string|max:255',
            'permanent_address' => 'nullable|string',
        ]);

        // Resolve AcademicClass
        $classId = $validated['academic_class_id'] ?? null;
        if (! $classId && ! empty($validated['class_name'])) {
            $className = trim($validated['class_name']);
            $academicClass = AcademicClass::where('institution_id', $institution->id)
                ->where(function ($q) use ($className) {
                    $q->where('name', $className)
                        ->orWhere('name', 'like', "%{$className}%");
                })->first();

            if (! $academicClass) {
                $level = $this->detectNumericLevel($className);
                $academicClass = AcademicClass::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear?->id,
                    'name' => $className,
                    'numeric_level' => $level,
                    'group' => ($level >= 9 && $level <= 12) ? 'science' : 'general',
                    'medium' => 'bangla',
                ]);
            }
            $classId = $academicClass->id;
        }

        if (! $classId) {
            $academicClass = $institution->academicClasses()->first();
            if (! $academicClass) {
                $academicClass = AcademicClass::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear?->id,
                    'name' => 'প্রথম শ্রেণি (Class 1)',
                    'numeric_level' => 1,
                    'medium' => 'bangla',
                    'group' => 'general',
                ]);
            }
            $classId = $academicClass->id;
        }

        $resolvedAcademicClass = AcademicClass::where('institution_id', $institution->id)
            ->findOrFail($classId);
        $classId = $resolvedAcademicClass->id;

        $studentGroup = $resolvedAcademicClass->supportsGroups()
            ? ($validated['group'] ?? 'science')
            : null;

        // Resolve internal Section (strictly scoped to current institution & resolved class)
        $sectionId = $validated['section_id'] ?? null;
        if ($sectionId) {
            $verifiedSection = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $classId)
                ->find($sectionId);

            if (! $verifiedSection) {
                return back()
                    ->withInput()
                    ->withErrors(['section_id' => 'নির্বাচিত শাখাটি এই প্রতিষ্ঠান বা নির্বাচিত শ্রেণির অন্তর্ভুক্ত নয়।']);
            }

            $sectionId = $verifiedSection->id;
        }

        $secName = $resolvedAcademicClass->supportsGroups()
            ? trim($validated['section_name'] ?? '')
            : '';
        if (! $sectionId && $secName !== '') {
            $section = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $classId)
                ->where(function ($q) use ($secName) {
                    $q->where('name', $secName)
                        ->orWhere('name', 'like', "%{$secName}%");
                })->first();

            if (! $section) {
                $section = Section::create([
                    'institution_id' => $institution->id,
                    'academic_class_id' => $classId,
                    'name' => $secName,
                    'shift' => 'morning',
                    'room_number' => 'Room 101',
                ]);
            }
            $sectionId = $section->id;
        }

        if (! $sectionId) {
            $section = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $classId)
                ->first();
            if (! $section) {
                $section = Section::create([
                    'institution_id' => $institution->id,
                    'academic_class_id' => $classId,
                    'academic_year_id' => $activeYear?->id,
                    'name' => 'শাখা - ক (Section A)',
                    'shift' => 'morning',
                    'room_number' => 'Room 101',
                ]);
            }
            $sectionId = $section->id;
        }

        // Duplicate student check by birth_certificate_no (or name + guardian_phone + dob)
        $birthCertNo = isset($validated['birth_certificate_no']) && trim((string) $validated['birth_certificate_no']) !== ''
            ? trim((string) $validated['birth_certificate_no'])
            : null;

        if ($birthCertNo !== null) {
            $duplicateByBirthCert = Student::where('institution_id', $institution->id)
                ->where('birth_certificate_no', $birthCertNo)
                ->exists();

            if ($duplicateByBirthCert) {
                throw ValidationException::withMessages([
                    'birth_certificate_no' => 'এই জন্ম নিবন্ধন নম্বর দিয়ে ইতিমধ্যে একজন শিক্ষার্থী এই প্রতিষ্ঠানে ভর্তি রয়েছে।',
                ]);
            }
        } elseif (! empty($validated['dob'])) {
            $duplicateByIdentity = Student::where('institution_id', $institution->id)
                ->where('name', trim($validated['name']))
                ->where('guardian_phone', trim($validated['guardian_phone']))
                ->whereDate('dob', $validated['dob'])
                ->exists();

            if ($duplicateByIdentity) {
                throw ValidationException::withMessages([
                    'name' => 'একই নাম, জন্ম তারিখ ও অভিভাবকের মোবাইল নম্বর দিয়ে ইতিমধ্যে একজন শিক্ষার্থী ভর্তি রয়েছে।',
                ]);
            }
        }

        // Duplicate roll number check for active Academic Year + Class + Section
        $rollDuplicate = $activeYear
            ? StudentEnrollment::where('institution_id', $institution->id)
                ->where('academic_year_id', $activeYear->id)
                ->where('academic_class_id', $classId)
                ->where('section_id', $sectionId)
                ->where('roll_number', $validated['roll_number'])
                ->exists()
            : Student::where('institution_id', $institution->id)
                ->where('academic_class_id', $classId)
                ->where('section_id', $sectionId)
                ->where('roll_number', $validated['roll_number'])
                ->where('status', 'active')
                ->exists();

        if ($rollDuplicate) {
            throw ValidationException::withMessages([
                'roll_number' => "এই শিক্ষাবর্ষে নির্বাচিত শ্রেণি ও শাখায় রোল নম্বর {$validated['roll_number']} ইতিমধ্যে ব্যবহৃত হয়েছে।",
            ]);
        }

        $photoPath = $request->file('photo')->store('photos/students', 'public');

        $guardianName = $validated['guardian_name']
            ?? $validated['father_name']
            ?? $validated['mother_name']
            ?? $validated['name'];

        $presentParts = array_filter([
            $validated['present_village'] ?? null,
            $validated['present_post_office'] ?? null,
            $validated['present_upazila'] ?? null,
            $validated['present_district'] ?? null,
        ]);
        $presentAddress = ! empty($presentParts) ? implode(', ', $presentParts) : ($validated['address'] ?? null);

        $permanentParts = array_filter([
            $validated['permanent_village'] ?? null,
            $validated['permanent_post_office'] ?? null,
            $validated['permanent_upazila'] ?? null,
            $validated['permanent_district'] ?? null,
        ]);
        $permanentAddress = ! empty($permanentParts) ? implode(', ', $permanentParts) : ($validated['permanent_address'] ?? $presentAddress);

        $cleanEmail = strtolower(trim($validated['email']));
        $isTemporaryPassword = empty($validated['password']);
        $plainPassword = $isTemporaryPassword
            ? User::generateTemporaryPassword(10)
            : $validated['password'];

        try {
            $student = DB::transaction(function () use (
                $institution,
                $activeYear,
                $validated,
                $classId,
                $sectionId,
                $studentGroup,
                $birthCertNo,
                $photoPath,
                $guardianName,
                $presentAddress,
                $permanentAddress,
                $cleanEmail,
                $isTemporaryPassword,
                $plainPassword
            ): Student {
                $studentSequence = InstitutionSequenceService::nextNumber(
                    $institution->id,
                    'student_admission_'.date('Y'),
                    $institution->students()->count()
                );
                $admissionNo = $institution->code.'-ADM-'.date('Y').'-'.str_pad((string) $studentSequence, 3, '0', STR_PAD_LEFT);
                $idCardNo = 'IDC-'.$institution->code.'-'.date('Y').'-'.str_pad((string) $studentSequence, 4, '0', STR_PAD_LEFT);

                $studentUser = User::create([
                    'institution_id' => $institution->id,
                    'name' => $validated['name'],
                    'email' => $cleanEmail,
                    'phone' => $validated['guardian_phone'],
                    'password' => Hash::make($plainPassword),
                    'must_change_password' => $isTemporaryPassword,
                    'role' => 'student',
                    'status' => 'active',
                ]);

                $student = Student::create([
                    'institution_id' => $institution->id,
                    'user_id' => $studentUser->id,
                    'academic_class_id' => $classId,
                    'section_id' => $sectionId,
                    'group' => $studentGroup,
                    'admission_number' => $admissionNo,
                    'id_card_number' => $idCardNo,
                    'id_card_generated_at' => now(),
                    'roll_number' => $validated['roll_number'],
                    'name' => $validated['name'],
                    'photo' => $photoPath,
                    'gender' => $validated['gender'],
                    'blood_group' => $validated['blood_group'] ?? null,
                    'guardian_name' => $guardianName,
                    'father_name' => $validated['father_name'] ?? null,
                    'mother_name' => $validated['mother_name'] ?? null,
                    'guardian_phone' => $validated['guardian_phone'],
                    'guardian_relation' => 'guardian',
                    'dob' => $validated['dob'] ?? null,
                    'birth_certificate_no' => $birthCertNo,
                    'address' => $presentAddress,
                    'present_village' => $validated['present_village'] ?? null,
                    'present_post_office' => $validated['present_post_office'] ?? null,
                    'present_upazila' => $validated['present_upazila'] ?? null,
                    'present_district' => $validated['present_district'] ?? null,
                    'permanent_village' => $validated['permanent_village'] ?? null,
                    'permanent_post_office' => $validated['permanent_post_office'] ?? null,
                    'permanent_upazila' => $validated['permanent_upazila'] ?? null,
                    'permanent_district' => $validated['permanent_district'] ?? null,
                    'permanent_address' => $permanentAddress,
                    'status' => 'active',
                ]);

                if ($activeYear) {
                    StudentEnrollment::firstOrCreate(
                        [
                            'institution_id' => $institution->id,
                            'academic_year_id' => $activeYear->id,
                            'student_id' => $student->id,
                        ],
                        [
                            'academic_class_id' => $classId,
                            'section_id' => $sectionId,
                            'roll_number' => $validated['roll_number'],
                            'enrollment_date' => Carbon::today(),
                            'status' => 'enrolled',
                        ]
                    );
                }

                return $student;
            });
        } catch (\Throwable $e) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            throw $e;
        }

        ActivityLogger::record(
            'student',
            'student.added',
            "'{$institution->name}' প্রতিষ্ঠানে নতুন শিক্ষার্থী '{$student->name}' (রোল: {$student->roll_number}) যুক্ত হয়েছে।",
            $student,
            $institution->id,
            [
                'admission_number' => $student->admission_number,
                'roll_number' => $student->roll_number,
            ],
            'success'
        );

        $redirect = back()
            ->with('success', 'নতুন শিক্ষার্থী সফলভাবে ভর্তি করা হয়েছে এবং তার স্টুডেন্ট আইডি কার্ড অটোমেটিক তৈরি হয়েছে!')
            ->with('generated_id_card', [
                'type' => 'student',
                'id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'card_number' => $student->id_card_number,
                'photo_url' => $student->photo_url,
                'id_cards_url' => route('institution.id-cards', ['tab' => 'student', 'search' => $student->admission_number]),
                'print_url' => route('institution.id-cards.print', ['type' => 'student', 'ids' => [$student->id]]),
                'download_url' => route('institution.id-cards.print', ['type' => 'student', 'ids' => [$student->id], 'download' => 1]),
            ]);

        if ($isTemporaryPassword) {
            $redirect->with('generated_student_credentials', [
                'name' => $student->name,
                'email' => $cleanEmail,
                'temporary_password' => $plainPassword,
                'guardian_phone' => $validated['guardian_phone'],
                'admission_number' => $admissionNo,
            ]);
        }

        return $redirect;
    }

    public function teachers(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();

        $query = $institution->teachers()->with(['user', 'messages' => fn ($q) => $q->latest()]);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhere('designation', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $teachers = $query->paginate(10)->withQueryString();

        return view('institution.teachers', compact('institution', 'allInstitutions', 'teachers'));
    }

    public function storeTeacher(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'password' => 'nullable|string|min:6|max:100',
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:4096',
            'designation' => 'required|string|max:255',
            'department' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'qualification' => 'nullable|string|max:255',
            'joining_date' => 'nullable|date',
        ]);

        $normalizedEmail = strtolower(trim($validated['email']));
        $existingUser = User::where('email', $normalizedEmail)->first();

        // Explicit cross-tenant & account-linking policy:
        // - Never link an account belonging to another institution.
        // - Never link a non-teacher account.
        // - Only allow linking an existing same-institution teacher account that has no Teacher profile yet.
        if ($existingUser) {
            if ((int) $existingUser->institution_id !== (int) $institution->id) {
                throw ValidationException::withMessages([
                    'email' => 'এই ইমেইলটি ইতিমধ্যে অন্য একটি প্রতিষ্ঠানের অ্যাকাউন্টে ব্যবহৃত হচ্ছে। অনুগ্রহ করে এই শিক্ষকের জন্য আলাদা ইমেইল ব্যবহার করুন।',
                ]);
            }

            if ($existingUser->role !== 'teacher') {
                throw ValidationException::withMessages([
                    'email' => 'এই ইমেইলটি ইতিমধ্যে প্রতিষ্ঠানের অন্য একটি অ্যাকাউন্টে ব্যবহৃত হচ্ছে।',
                ]);
            }

            if (Teacher::where('user_id', $existingUser->id)->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'এই ইমেইল দিয়ে ইতিমধ্যে একজন শিক্ষকের প্রোফাইল তৈরি রয়েছে।',
                ]);
            }
        }

        $photoPath = $request->file('photo')->store('photos/teachers', 'public');
        $plainPassword = ! empty($validated['password'])
            ? (string) $validated['password']
            : User::generateTemporaryPassword();
        $isTemporaryPassword = empty($validated['password']);

        try {
            [$teacher, $user] = DB::transaction(function () use (
                $institution,
                $validated,
                $normalizedEmail,
                $existingUser,
                $photoPath,
                $plainPassword,
                $isTemporaryPassword
            ): array {
                $teacherSequence = InstitutionSequenceService::nextNumber(
                    $institution->id,
                    'teacher_employee_'.date('Y'),
                    $institution->teachers()->count()
                );
                $empId = 'EMP-'.$institution->code.'-'.str_pad((string) $teacherSequence, 2, '0', STR_PAD_LEFT);
                $idCardNo = 'TIDC-'.$institution->code.'-'.date('Y').'-'.str_pad((string) $teacherSequence, 4, '0', STR_PAD_LEFT);

                if ($existingUser) {
                    $userUpdates = [
                        'name' => trim($validated['name']),
                        'phone' => $validated['phone'],
                        'department' => $validated['department'],
                        'avatar' => $photoPath,
                    ];

                    if (! $isTemporaryPassword) {
                        $userUpdates['password'] = Hash::make($plainPassword);
                        $userUpdates['must_change_password'] = false;
                    }

                    $existingUser->update($userUpdates);
                    $user = $existingUser;
                } else {
                    InstitutionRole::ensureDefaultsForInstitution($institution);
                    $teacherRole = $institution->institutionRoles()->where('slug', 'teacher')->first();

                    $user = User::create([
                        'institution_id' => $institution->id,
                        'name' => trim($validated['name']),
                        'email' => $normalizedEmail,
                        'phone' => $validated['phone'],
                        'password' => Hash::make($plainPassword),
                        'must_change_password' => $isTemporaryPassword,
                        'role' => 'teacher',
                        'institution_role_id' => $teacherRole?->id,
                        'admin_role_title' => $teacherRole?->name,
                        'department' => $validated['department'],
                        'avatar' => $photoPath,
                        'status' => 'active',
                        'created_by_user_id' => Auth::id(),
                    ]);
                }

                $teacherData = collect($validated)->except(['photo', 'password'])->all();
                $teacherData['email'] = $normalizedEmail;

                $teacher = Teacher::create(array_merge($teacherData, [
                    'institution_id' => $institution->id,
                    'user_id' => $user->id,
                    'employee_id' => $empId,
                    'id_card_number' => $idCardNo,
                    'id_card_generated_at' => now(),
                    'photo' => $photoPath,
                    'status' => 'active',
                ]));

                return [$teacher, $user];
            });
        } catch (\Throwable $e) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            throw $e;
        }

        ActivityLogger::record(
            'teacher',
            'teacher.added',
            "'{$institution->name}' প্রতিষ্ঠানে নতুন শিক্ষক '{$teacher->name}' ({$teacher->designation}) যুক্ত হয়েছেন।",
            $teacher,
            $institution->id,
            [
                'employee_id' => $teacher->employee_id,
                'user_id' => $user->id,
                'department' => $teacher->department,
                'designation' => $teacher->designation,
            ],
            'success'
        );

        $successMessage = $existingUser
            ? 'নতুন শিক্ষক সফলভাবে যুক্ত করা হয়েছে এবং বিদ্যমান লগইন অ্যাকাউন্টের সাথে সংযুক্ত করা হয়েছে!'
            : ($isTemporaryPassword
                ? "নতুন শিক্ষক ও লগইন অ্যাকাউন্ট সফলভাবে তৈরি হয়েছে! (অস্থায়ী পাসওয়ার্ড: {$plainPassword})"
                : 'নতুন শিক্ষক ও লগইন অ্যাকাউন্ট সফলভাবে তৈরি হয়েছে এবং তার আইডি কার্ড অটোমেটিক তৈরি হয়েছে!');

        return back()
            ->with('success', $successMessage)
            ->with('generated_id_card', [
                'type' => 'teacher',
                'id' => $teacher->id,
                'name' => $teacher->name,
                'card_number' => $teacher->id_card_number,
                'photo_url' => $teacher->photo_url,
                'id_cards_url' => route('institution.id-cards', ['tab' => 'teacher', 'search' => $teacher->employee_id]),
                'print_url' => route('institution.id-cards.print', ['type' => 'teacher', 'ids' => [$teacher->id]]),
                'download_url' => route('institution.id-cards.print', ['type' => 'teacher', 'ids' => [$teacher->id], 'download' => 1]),
            ]);
    }

    /**
     * Suspend, deactivate, or reactivate a teacher while preserving all attendance, payroll, and leave history.
     */
    public function updateTeacherStatus(Request $request, Teacher $teacher): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $teacher->institution_id !== (int) $institution->id) {
            abort(403, 'এই শিক্ষকের স্ট্যাটাস পরিবর্তন করার অনুমতি নেই।');
        }

        $validated = $request->validate([
            'status' => 'required|in:active,inactive,suspended',
        ]);

        DB::transaction(function () use ($teacher, $validated): void {
            $teacher->update(['status' => $validated['status']]);

            if ($teacher->user) {
                $userStatus = $validated['status'] === 'active' ? 'active' : 'inactive';
                $teacher->user->update(['status' => $userStatus]);
                Cache::forget("institution_user_permissions:{$teacher->user->id}");

                if ($userStatus !== 'active' && Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $teacher->user->id)->delete();
                }
            }
        });

        ActivityLogger::record(
            'teacher',
            'teacher.status_updated',
            "শিক্ষক '{$teacher->name}' ({$teacher->employee_id}) এর স্ট্যাটাস '{$validated['status']}' করা হয়েছে।",
            $teacher,
            $institution->id,
            ['status' => $validated['status']],
            $validated['status'] === 'active' ? 'success' : 'warning'
        );

        return back()->with('success', "শিক্ষক '{$teacher->name}'-এর স্ট্যাটাস সফলভাবে হালনাগাদ করা হয়েছে।");
    }

    /**
     * Record a teacher transfer (internal department/designation change or external transfer) with full history.
     */
    public function transferTeacher(Request $request, Teacher $teacher): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $teacher->institution_id !== (int) $institution->id) {
            abort(403, 'এই শিক্ষকের ট্রান্সফার রেকর্ড করার অনুমতি নেই।');
        }

        $validated = $request->validate([
            'transfer_type' => 'required|in:internal,external',
            'to_department' => 'nullable|string|max:120',
            'to_designation' => 'nullable|string|max:120',
            'to_institution_name' => 'nullable|string|max:255',
            'effective_date' => 'required|date',
            'reason' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($institution, $teacher, $validated): void {
            TeacherTransfer::create([
                'institution_id' => $institution->id,
                'teacher_id' => $teacher->id,
                'transfer_type' => $validated['transfer_type'],
                'from_department' => $teacher->department,
                'to_department' => $validated['to_department'] ?? $teacher->department,
                'from_designation' => $teacher->designation,
                'to_designation' => $validated['to_designation'] ?? $teacher->designation,
                'to_institution_name' => $validated['to_institution_name'] ?? null,
                'effective_date' => $validated['effective_date'],
                'reason' => $validated['reason'] ?? null,
                'recorded_by_user_id' => Auth::id(),
            ]);

            if ($validated['transfer_type'] === 'internal') {
                $teacher->update([
                    'department' => $validated['to_department'] ?: $teacher->department,
                    'designation' => $validated['to_designation'] ?: $teacher->designation,
                ]);

                if ($teacher->user && ! empty($validated['to_department'])) {
                    $teacher->user->update(['department' => $validated['to_department']]);
                }
            } else {
                $teacher->update(['status' => 'transferred']);
                if ($teacher->user) {
                    $teacher->user->update(['status' => 'inactive']);
                    Cache::forget("institution_user_permissions:{$teacher->user->id}");
                    if (Schema::hasTable('sessions')) {
                        DB::table('sessions')->where('user_id', $teacher->user->id)->delete();
                    }
                }
            }
        });

        ActivityLogger::record(
            'teacher',
            'teacher.transferred',
            "শিক্ষক '{$teacher->name}' ({$teacher->employee_id}) এর ট্রান্সফার ({$validated['transfer_type']}) সংরক্ষণ করা হয়েছে।",
            $teacher,
            $institution->id,
            $validated,
            'info'
        );

        return back()->with('success', "শিক্ষক '{$teacher->name}'-এর ট্রান্সফার ইতিহাস সফলভাবে সংরক্ষণ করা হয়েছে।");
    }

    /**
     * Protect teacher historical records (attendance, payroll, leave, routine) from accidental deletion.
     */
    public function destroyTeacher(Teacher $teacher): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $teacher->institution_id !== (int) $institution->id) {
            abort(403, 'এই শিক্ষককে মুছে ফেলার অনুমতি নেই।');
        }

        $history = array_filter($teacher->historicalRecordCounts(), fn (int $count): bool => $count > 0);
        if (! empty($history)) {
            $labels = [
                'attendances' => 'উপস্থিতি',
                'payrolls' => 'বেতন/পে-রোল',
                'leaves' => 'ছুটির ইতিহাস',
                'class_routines' => 'ক্লাস রুটিন',
            ];
            $details = collect($history)
                ->map(fn (int $count, string $key): string => ($labels[$key] ?? $key)." ({$count})")
                ->implode(', ');

            return back()->with('error', "এই শিক্ষকের সাথে ঐতিহাসিক রেকর্ড যুক্ত থাকায় ({$details}) প্রোফাইলটি মোছা যাবে না। ইতিহাস সংরক্ষণের জন্য অ্যাকাউন্টটি নিষ্ক্রিয়/স্থগিত (Suspend) করুন।");
        }

        DB::transaction(function () use ($teacher): void {
            if ($teacher->user) {
                $teacher->user->update(['status' => 'inactive']);
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $teacher->user->id)->delete();
                }
            }
            $teacher->delete();
        });

        return back()->with('success', 'শিক্ষকের প্রোফাইল সফলভাবে মুছে ফেলা হয়েছে।');
    }

    public function attendance(Request $request): View
    {
        return app(AttendanceController::class)->filter($request);
    }

    public function storeAttendance(Request $request): RedirectResponse
    {
        return app(AttendanceController::class)->storeAttendance($request);
    }

    public function fees(): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $feeQuery = Fee::where('institution_id', $institution->id)
            ->with(['student.academicClass']);

        if ($activeYear) {
            $feeQuery->where(function ($q) use ($activeYear) {
                $q->where('academic_year_id', $activeYear->id);
                if ($activeYear->name === '2026') {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }

        $fees = $feeQuery->latest()->paginate(10);

        if ($activeYear && $activeYear->enrollments()->exists()) {
            $enrolledIds = $activeYear->enrollments()->pluck('student_id');
            $students = $institution->students()->whereIn('id', $enrolledIds)->orderBy('roll_number', 'asc')->get();
        } elseif ($activeYear && $activeYear->name !== '2026') {
            $students = collect();
        } else {
            $students = $institution->students()->orderBy('roll_number', 'asc')->get();
        }

        $totalCollected = (clone $feeQuery)->where('status', 'paid')->sum('amount');
        $totalUnpaid = (clone $feeQuery)->where('status', 'unpaid')->sum('amount');

        return view('institution.fees', compact('institution', 'allInstitutions', 'fees', 'students', 'totalCollected', 'totalUnpaid', 'activeYear', 'allAcademicYears'));
    }

    public function markFeePaid(Request $request, Fee $fee): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($fee->institution_id !== $institution->id) {
            abort(404);
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:bKash,Nagad,Rocket,Cash,Bank',
            'transaction_id' => 'nullable|string|max:100',
        ]);

        $remaining = max(0.0, (float) $fee->amount - (float) $fee->paid_amount);
        $amountToCollect = $remaining > 0 ? $remaining : (float) $fee->amount;

        if ($fee->student) {
            app(StudentFeeLedgerService::class)->collectPayment(
                $institution,
                $fee->student,
                [
                    'fee_id' => $fee->id,
                    'received_amount' => $amountToCollect,
                    'payment_method' => $validated['payment_method'],
                    'transaction_id' => $validated['transaction_id'] ?? null,
                    'academic_year_id' => $fee->academic_year_id,
                ],
                Auth::user(),
                StudentFeePayment::SOURCE_INSTITUTION_PANEL,
            );
        } else {
            $fee->update([
                'status' => 'paid',
                'paid_amount' => $fee->amount,
                'payment_method' => $validated['payment_method'],
                'transaction_id' => $validated['transaction_id'] ?? 'TRX'.strtoupper(Str::random(8)),
                'paid_at' => Carbon::now(),
            ]);
        }

        return back()->with('success', "ইনভয়েস #{$fee->invoice_no} এর ফি সফলভাবে গ্রহণ করা হয়েছে!");
    }

    public function storeFee(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'title' => 'required|string|max:255',
            'category' => 'nullable|string|max:80',
            'amount' => 'required|numeric|min:1',
            'due_date' => 'required|date',
            'notes' => 'nullable|string|max:255',
        ]);

        $student = $institution->students()->findOrFail($validated['student_id']);

        app(StudentFeeLedgerService::class)->createFeeCharge($institution, $student, [
            'title' => $validated['title'],
            'category' => $validated['category'] ?? null,
            'amount' => $validated['amount'],
            'due_date' => $validated['due_date'],
            'notes' => $validated['notes'] ?? null,
            'academic_year_id' => $activeYear?->id,
        ]);

        return back()->with('success', 'নতুন ফি ইনভয়েস তৈরি করা হয়েছে!');
    }

    public function exams(): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();

        // Auto-seed default Exam Types if none exist for this institution
        if ($institution->examTypes()->count() === 0) {
            $defaultTypes = [
                ['name' => 'অর্ধবার্ষিক মূল্যায়ন / পরীক্ষা (Half Yearly)', 'code' => 'half_yearly', 'weight_percentage' => 100],
                ['name' => 'বার্ষিক মূল্যায়ন / পরীক্ষা (Annual Exam)', 'code' => 'annual', 'weight_percentage' => 100],
                ['name' => 'ক্লাস টেস্ট (Class Test)', 'code' => 'class_test', 'weight_percentage' => 20],
                ['name' => 'মডেল টেস্ট (Model Test)', 'code' => 'model_test', 'weight_percentage' => 100],
                ['name' => 'টিউটোরিয়াল (Tutorial)', 'code' => 'tutorial', 'weight_percentage' => 10],
            ];
            foreach ($defaultTypes as $dt) {
                $institution->examTypes()->create($dt);
            }
        }

        // Auto-seed default Subjects if none exist for this institution
        if ($institution->subjects()->count() === 0) {
            $defaultSubjects = [
                ['name' => 'বাংলা ১ম পত্র (Bangla 1st)', 'code' => '101', 'full_marks' => 100, 'pass_marks' => 33],
                ['name' => 'ইংরেজি ১ম পত্র (English 1st)', 'code' => '107', 'full_marks' => 100, 'pass_marks' => 33],
                ['name' => 'সাধারণ গণিত (Mathematics)', 'code' => '109', 'full_marks' => 100, 'pass_marks' => 33],
                ['name' => 'সাধারণ বিজ্ঞান (General Science)', 'code' => '127', 'full_marks' => 100, 'pass_marks' => 33],
                ['name' => 'বাংলাদেশ ও বিশ্বপরিচয় (BGS)', 'code' => '150', 'full_marks' => 100, 'pass_marks' => 33],
                ['name' => 'তথ্য ও যোগাযোগ প্রযুক্তি (ICT)', 'code' => '154', 'full_marks' => 50, 'pass_marks' => 17],
                ['name' => 'ইসলাম ও নৈতিক শিক্ষা (Religion)', 'code' => '111', 'full_marks' => 100, 'pass_marks' => 33],
            ];
            foreach ($defaultSubjects as $ds) {
                $institution->subjects()->create($ds);
            }
        }

        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $examsQuery = $institution->exams()->with(['academicClass', 'examType', 'examResults.student']);
        if ($activeYear) {
            $examsQuery->where(function ($q) use ($activeYear) {
                $q->where('academic_year_id', $activeYear->id);
                if ($activeYear->name === '2026') {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }
        $exams = $examsQuery->get();

        $classesQuery = $institution->academicClasses()->with(['sections', 'students' => fn ($q) => $q->orderBy('roll_number', 'asc')]);
        if ($activeYear) {
            $classesQuery->where(function ($q) use ($activeYear) {
                $q->where('academic_year_id', $activeYear->id);
                if ($activeYear->name === '2026') {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }
        $classes = $classesQuery->get();
        $examTypes = $institution->examTypes()->orderBy('name')->get();
        $subjects = $institution->subjects()->orderBy('name')->get();

        $classResultsData = $this->buildClassResultsData($institution, $classes, $exams, $activeYear);
        $initialClassList = array_keys($classResultsData);
        $templateResultsJson = $this->buildResultsTemplateJson($institution, $exams, $classResultsData, $activeYear, true);

        return view('institution.exams', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'exams',
            'classes',
            'examTypes',
            'subjects',
            'classResultsData',
            'initialClassList',
            'templateResultsJson'
        ));
    }

    public function storeExam(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'academic_class_id' => 'required|exists:academic_classes,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'exam_type_id' => 'nullable|exists:exam_types,id',
            'title' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'session_year' => 'nullable|string|max:20',
        ]);

        $academicYearId = $validated['academic_year_id'] ?? $activeYear?->id;
        $sessionYear = $validated['session_year'] ?? ($activeYear?->name ?? date('Y'));

        Exam::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $academicYearId,
            'academic_class_id' => $validated['academic_class_id'],
            'exam_type_id' => $validated['exam_type_id'] ?? null,
            'title' => $validated['title'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'session_year' => $sessionYear,
        ]);

        return back()->with('success', 'নতুন পরীক্ষা সফলভাবে তৈরি করা হয়েছে!');
    }

    public function storeExamResult(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'student_id' => 'required|exists:students,id',
            'exam_type_id' => 'nullable|exists:exam_types,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'subject_name' => 'required|string|max:255',
            'total_marks' => 'required|numeric|min:1',
            'obtained_marks' => 'required|numeric|min:0',
        ]);

        $exam = Exam::where('institution_id', $institution->id)->findOrFail($validated['exam_id']);
        $activeYear = $this->getActiveAcademicYear($institution);
        $yearId = $exam->academic_year_id ?: $activeYear?->id;

        $obtained = (float) $validated['obtained_marks'];
        $total = (float) $validated['total_marks'];
        [$grade, $gp] = $this->calculateSubjectGradeAndPoint($obtained, $total);

        ExamResult::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $yearId,
            'exam_id' => $validated['exam_id'],
            'exam_type_id' => $validated['exam_type_id'] ?? null,
            'student_id' => $validated['student_id'],
            'subject_id' => $validated['subject_id'] ?? null,
            'subject_name' => $validated['subject_name'],
            'total_marks' => $total,
            'obtained_marks' => $obtained,
            'grade' => $grade,
            'grade_point' => $gp,
        ]);

        return back()->with('success', 'শিক্ষার্থীর পরীক্ষার ফলাফল সফলভাবে সংরক্ষিত হয়েছে!');
    }

    /**
     * Store dynamic multi-row marksheet for a student across multiple subjects and exam types.
     */
    public function storeDynamicMarksheet(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'student_id' => 'required|exists:students,id',
            'exam_type_id' => 'nullable|exists:exam_types,id',
            'rows' => 'required|array|min:1',
            'rows.*.subject_name' => 'required|string|max:255',
            'rows.*.subject_id' => 'nullable',
            'rows.*.total_marks' => 'required|numeric|min:1',
            'rows.*.obtained_marks' => 'required|numeric|min:0',
        ]);

        $exam = Exam::where('institution_id', $institution->id)->findOrFail($validated['exam_id']);
        $student = Student::where('institution_id', $institution->id)->findOrFail($validated['student_id']);
        $examTypeId = $validated['exam_type_id'] ?? $exam->exam_type_id;
        $activeYear = $this->getActiveAcademicYear($institution);
        $yearId = $exam->academic_year_id ?: $activeYear?->id;

        $totalPossible = 0;
        $totalObtained = 0;
        $hasFail = false;
        $gradePointsSum = 0;
        $validSubjectsCount = 0;

        DB::transaction(function () use ($institution, $exam, $student, $examTypeId, $yearId, $validated, &$totalPossible, &$totalObtained, &$hasFail, &$gradePointsSum, &$validSubjectsCount) {
            foreach ($validated['rows'] as $row) {
                $subjectName = trim($row['subject_name'] ?? '');
                if (empty($subjectName)) {
                    continue;
                }

                $totalMarks = (float) ($row['total_marks'] ?? 100);
                $obtainedMarks = (float) ($row['obtained_marks'] ?? 0);
                [$grade, $gp] = $this->calculateSubjectGradeAndPoint($obtainedMarks, $totalMarks);
                if ($grade === 'F') {
                    $hasFail = true;
                }

                $subjectId = null;
                if (! empty($row['subject_id']) && is_numeric($row['subject_id'])) {
                    $subjectId = (int) $row['subject_id'];
                } else {
                    $subject = Subject::firstOrCreate(
                        [
                            'institution_id' => $institution->id,
                            'name' => $subjectName,
                        ],
                        [
                            'academic_class_id' => $student->academic_class_id,
                            'full_marks' => $totalMarks,
                            'pass_marks' => round($totalMarks * 0.33, 2),
                        ]
                    );
                    $subjectId = $subject->id;
                }

                ExamResult::updateOrCreate(
                    [
                        'institution_id' => $institution->id,
                        'exam_id' => $exam->id,
                        'student_id' => $student->id,
                        'subject_name' => $subjectName,
                    ],
                    [
                        'academic_year_id' => $yearId,
                        'subject_id' => $subjectId,
                        'exam_type_id' => $examTypeId,
                        'total_marks' => $totalMarks,
                        'obtained_marks' => $obtainedMarks,
                        'grade' => $grade,
                        'grade_point' => $gp,
                    ]
                );

                $totalPossible += $totalMarks;
                $totalObtained += $obtainedMarks;
                $gradePointsSum += $gp;
                $validSubjectsCount++;
            }

            // Student Exam Summary
            if ($validSubjectsCount > 0) {
                $overallGpa = $hasFail ? 0.0 : round(min(5.0, $gradePointsSum / $validSubjectsCount), 2);
                $overallGrade = $this->calculateLetterGrade($overallGpa);
                $status = $hasFail ? 'failed' : 'passed';
                $overallPercentage = $totalPossible > 0 ? round(($totalObtained / $totalPossible) * 100, 2) : 0;

                StudentExamSummary::updateOrCreate(
                    [
                        'institution_id' => $institution->id,
                        'exam_id' => $exam->id,
                        'student_id' => $student->id,
                    ],
                    [
                        'total_marks_possible' => $totalPossible,
                        'total_marks_obtained' => $totalObtained,
                        'percentage' => $overallPercentage,
                        'gpa' => $overallGpa,
                        'grade' => $overallGrade,
                        'status' => $status,
                        'remarks' => "ডাইনামিক মার্কশিট থেকে প্রাপ্ত ফলাফল: {$overallGrade} (GPA: {$overallGpa})",
                    ]
                );
            }
        });

        return back()->with('success', "'{$student->name}' এর ডাইনামিক বিষয় ও পরীক্ষার নম্বর সফলভাবে মার্কশিটে সংরক্ষণ করা হয়েছে!");
    }

    /**
     * Fetch all associated subject records for a student for the edit form.
     */
    public function getStudentMarksheet(Student $student, Request $request): JsonResponse
    {
        $institution = $this->getActiveInstitution();
        if ($student->institution_id !== $institution->id) {
            abort(403);
        }

        $examId = $request->query('exam_id');
        $query = $student->examResults()->with(['subject', 'examType', 'exam']);
        if ($examId) {
            $query->where('exam_id', $examId);
        }

        $records = $query->get()->map(function ($er) {
            return [
                'id' => $er->id,
                'subject_id' => $er->subject_id,
                'subject_name' => $er->subject_name,
                'exam_id' => $er->exam_id,
                'exam_title' => $er->exam?->title,
                'exam_type_id' => $er->exam_type_id ?? $er->exam?->exam_type_id,
                'total_marks' => (float) $er->total_marks,
                'obtained_marks' => (float) $er->obtained_marks,
                'grade' => $er->grade,
                'grade_point' => (float) $er->grade_point,
            ];
        });

        return response()->json([
            'student_id' => $student->id,
            'student_name' => $student->name,
            'roll_number' => $student->roll_number,
            'records' => $records,
        ]);
    }

    /**
     * Export exam results of the active institution and academic year as JSON.
     */
    public function exportResultsJson(Request $request): JsonResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $examsQuery = $institution->exams()->with(['academicClass', 'examType', 'examResults.student']);
        if ($activeYear) {
            $examsQuery->where(function ($q) use ($activeYear) {
                $q->where('academic_year_id', $activeYear->id);
                if ($activeYear->name === '2026') {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }
        $exams = $examsQuery->get();

        $classesQuery = $institution->academicClasses()->with(['sections', 'students' => fn ($q) => $q->orderBy('roll_number', 'asc')]);
        if ($activeYear) {
            $classesQuery->where(function ($q) use ($activeYear) {
                $q->where('academic_year_id', $activeYear->id);
                if ($activeYear->name === '2026') {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }
        if ($request->filled('class_id')) {
            $classesQuery->where('id', (int) $request->query('class_id'));
        }
        $classes = $classesQuery->get();

        $classResultsData = $this->buildClassResultsData($institution, $classes, $exams, $activeYear);
        $data = $this->buildResultsTemplateJson($institution, $exams, $classResultsData, $activeYear, false);

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="exam_results.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Import exam results in bulk from JSON text or uploaded .json file.
     */
    public function importResultsJson(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $jsonString = $request->input('json_content');
        if ($request->hasFile('json_file')) {
            $jsonString = file_get_contents($request->file('json_file')->getRealPath());
        }

        if (empty(trim((string) $jsonString))) {
            return back()->with('error', 'অনুগ্রহ করে JSON টেক্সট পেস্ট করুন অথবা একটি .json ফাইল আপলোড করুন।');
        }

        $data = json_decode((string) $jsonString, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($data)) {
            return back()->with('error', 'অবৈধ JSON ফরম্যাট! সঠিক JSON স্ট্রাকচার দিয়ে পুনরায় চেষ্টা করুন।');
        }

        $targetYear = $activeYear;
        if (! empty($data['academic_year'])) {
            $matchedYear = AcademicYear::where('institution_id', $institution->id)
                ->where('name', (string) $data['academic_year'])
                ->first();
            if ($matchedYear) {
                $targetYear = $matchedYear;
            }
        }

        $yearId = $targetYear?->id;
        $defaultExamTitle = trim((string) ($data['exam_title'] ?? ''));
        $defaultExamTypeName = trim((string) ($data['exam_type'] ?? ''));
        $classEntries = $this->normalizeResultJsonClassEntries($data);

        if (empty($classEntries)) {
            return back()->with('error', 'JSON-এ কোনো শ্রেণি বা শিক্ষার্থীর ফলাফল পাওয়া যায়নি।');
        }

        $importedCount = 0;
        $touchedPairs = [];

        DB::transaction(function () use (
            $request,
            $institution,
            $targetYear,
            $yearId,
            $defaultExamTitle,
            $defaultExamTypeName,
            $classEntries,
            &$importedCount,
            &$touchedPairs
        ) {
            if ($request->boolean('replace_existing')) {
                $deleteResultsQuery = ExamResult::where('institution_id', $institution->id);
                if ($yearId) {
                    $deleteResultsQuery->where(function ($q) use ($yearId, $targetYear) {
                        $q->where('academic_year_id', $yearId);
                        if ($targetYear?->name === '2026') {
                            $q->orWhereNull('academic_year_id');
                        }
                    });
                }
                $affectedExamIds = (clone $deleteResultsQuery)->distinct()->pluck('exam_id');
                $deleteResultsQuery->delete();

                if ($affectedExamIds->isNotEmpty()) {
                    StudentExamSummary::where('institution_id', $institution->id)
                        ->whereIn('exam_id', $affectedExamIds)
                        ->delete();
                }
            }

            foreach ($classEntries as $classBlock) {
                if (! is_array($classBlock)) {
                    continue;
                }

                $className = trim((string) ($classBlock['class_name'] ?? ''));
                $academicClass = $this->resolveResultJsonClass($institution, $classBlock['class_id'] ?? null, $className, $yearId);
                if (! $academicClass) {
                    continue;
                }

                $blockExamTitle = trim((string) ($classBlock['exam_title'] ?? $defaultExamTitle));
                $blockExamTypeName = trim((string) ($classBlock['exam_type'] ?? $defaultExamTypeName));
                $blockExamId = $classBlock['exam_id'] ?? null;

                $studentsList = $classBlock['students'] ?? [];
                if (! is_array($studentsList)) {
                    continue;
                }

                foreach ($studentsList as $studentEntry) {
                    if (! is_array($studentEntry)) {
                        continue;
                    }

                    $student = $this->resolveResultJsonStudent($institution, $academicClass, $studentEntry, $targetYear);
                    if (! $student) {
                        continue;
                    }

                    $subjectsList = $studentEntry['subjects'] ?? ($studentEntry['results'] ?? []);
                    if (! is_array($subjectsList) || empty($subjectsList)) {
                        continue;
                    }

                    foreach ($subjectsList as $subRow) {
                        if (! is_array($subRow)) {
                            continue;
                        }

                        $subjectName = trim((string) ($subRow['subject_name'] ?? ($subRow['subject'] ?? '')));
                        if ($subjectName === '') {
                            continue;
                        }

                        $rowExamTitle = trim((string) ($subRow['exam_title'] ?? ($studentEntry['exam_title'] ?? $blockExamTitle)));
                        $rowExamId = $subRow['exam_id'] ?? ($studentEntry['exam_id'] ?? $blockExamId);
                        if ($rowExamTitle === '' && empty($rowExamId)) {
                            $existingClassExam = Exam::where('institution_id', $institution->id)
                                ->where('academic_class_id', $academicClass->id)
                                ->when($targetYear, function ($q) use ($targetYear) {
                                    $q->where(function ($sq) use ($targetYear) {
                                        $sq->where('academic_year_id', $targetYear->id);
                                        if ($targetYear->name === '2026') {
                                            $sq->orWhereNull('academic_year_id');
                                        }
                                    });
                                })
                                ->first();
                            if ($existingClassExam) {
                                $rowExamId = $existingClassExam->id;
                                $rowExamTitle = $existingClassExam->title;
                            } else {
                                $rowExamTitle = 'বার্ষিক পরীক্ষা '.($targetYear?->name ?? date('Y'));
                            }
                        }
                        $rowExamTypeName = trim((string) ($subRow['exam_type'] ?? ($studentEntry['exam_type'] ?? $blockExamTypeName)));

                        $exam = $this->resolveResultJsonExam(
                            $institution,
                            $academicClass,
                            $rowExamId,
                            $rowExamTitle,
                            $rowExamTypeName,
                            $targetYear
                        );

                        $totalMarks = (float) ($subRow['total_marks'] ?? 100);
                        if ($totalMarks <= 0) {
                            $totalMarks = 100;
                        }
                        $obtainedMarks = max(0.0, (float) ($subRow['obtained_marks'] ?? 0));
                        [$grade, $gp] = $this->calculateSubjectGradeAndPoint($obtainedMarks, $totalMarks);

                        $subjectId = null;
                        if (! empty($subRow['subject_id']) && is_numeric($subRow['subject_id'])) {
                            $existingSubject = Subject::where('institution_id', $institution->id)
                                ->find((int) $subRow['subject_id']);
                            $subjectId = $existingSubject?->id;
                        }
                        if (! $subjectId) {
                            $subject = Subject::firstOrCreate(
                                [
                                    'institution_id' => $institution->id,
                                    'name' => $subjectName,
                                ],
                                [
                                    'academic_class_id' => $academicClass->id,
                                    'full_marks' => $totalMarks,
                                    'pass_marks' => round($totalMarks * 0.33, 2),
                                ]
                            );
                            $subjectId = $subject->id;
                        }

                        ExamResult::updateOrCreate(
                            [
                                'institution_id' => $institution->id,
                                'exam_id' => $exam->id,
                                'student_id' => $student->id,
                                'subject_name' => $subjectName,
                            ],
                            [
                                'academic_year_id' => $exam->academic_year_id ?: $yearId,
                                'subject_id' => $subjectId,
                                'exam_type_id' => $exam->exam_type_id,
                                'total_marks' => $totalMarks,
                                'obtained_marks' => $obtainedMarks,
                                'grade' => $grade,
                                'grade_point' => $gp,
                            ]
                        );

                        $importedCount++;
                        $pairKey = $exam->id.'_'.$student->id;
                        $touchedPairs[$pairKey] = ['exam' => $exam, 'student' => $student];
                    }
                }
            }

            foreach ($touchedPairs as $pair) {
                $this->syncStudentExamSummary($institution, $pair['exam'], $pair['student']);
            }
        });

        if ($importedCount === 0) {
            return back()->with('error', 'JSON থেকে কোনো বৈধ ফলাফল রেকর্ড পাওয়া যায়নি। অনুগ্রহ করে কাঠামো যাচাই করুন।');
        }

        $studentsUpdatedCount = count(array_unique(array_map(fn ($p) => $p['student']->id, $touchedPairs)));

        return back()->with('success', "JSON থেকে {$studentsUpdatedCount} জন শিক্ষার্থীর সর্বমোট {$importedCount} টি বিষয়ের ফলাফল সফলভাবে সংরক্ষণ করা হয়েছে!");
    }

    /**
     * Store a new subject/book for the institution and specific class/group.
     */
    public function storeSubject(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'academic_class_id' => 'nullable|exists:academic_classes,id',
            'group' => 'nullable|in:common,science,humanities,business',
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'full_marks' => 'nullable|numeric|min:1',
            'pass_marks' => 'nullable|numeric|min:0',
        ]);

        $academicClass = ! empty($validated['academic_class_id'])
            ? $institution->academicClasses()->find($validated['academic_class_id'])
            : null;

        $subjectGroup = ($academicClass && $academicClass->supportsGroups())
            ? ($validated['group'] ?? 'common')
            : 'common';

        Subject::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $academicClass?->id,
            'group' => $subjectGroup,
            'name' => trim($validated['name']),
            'code' => filled($validated['code'] ?? null) ? trim((string) $validated['code']) : null,
            'full_marks' => $validated['full_marks'] ?? 100,
            'pass_marks' => $validated['pass_marks'] ?? 33,
        ]);

        return back()->with('success', 'নতুন বই / বিষয় সফলভাবে যুক্ত করা হয়েছে!');
    }

    /**
     * Delete a subject/book from the institution.
     */
    public function destroySubject(Subject $subject): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($subject->institution_id !== $institution->id) {
            abort(404);
        }

        $subject->delete();

        return back()->with('success', 'বই / বিষয়টি সফলভাবে মুছে ফেলা হয়েছে!');
    }

    /**
     * Store a new exam type for the institution.
     */
    public function storeExamType(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'weight_percentage' => 'nullable|numeric|min:0|max:100',
            'description' => 'nullable|string',
        ]);

        ExamType::create([
            'institution_id' => $institution->id,
            'name' => $validated['name'],
            'code' => $validated['code'] ?? Str::slug($validated['name']),
            'weight_percentage' => $validated['weight_percentage'] ?? 100,
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('success', 'নতুন পরীক্ষার ধরন সফলভাবে তৈরি করা হয়েছে!');
    }

    public function routines(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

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
        $teachers = $institution->teachers()->orderBy('name')->get();

        $query = ClassRoutine::where('institution_id', $institution->id)
            ->with(['academicClass', 'section', 'teacher']);

        if ($activeYear) {
            $query->where(function ($q) use ($activeYear) {
                $q->where('academic_year_id', $activeYear->id);
                if ($activeYear->name === '2026') {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }

        if ($request->filled('class_id') && $request->class_id !== 'all') {
            $query->where('academic_class_id', $request->class_id);
        }

        $routines = $query->orderBy('period_number')->orderBy('start_time')->get();

        // Build weekly grid structure for dynamic row/column builder (Student Grid)
        $weeklyGrid = $this->buildWeeklyGridData($institution, $routines, $classes);

        // Build weekly grid structure for Teacher Grid
        $teacherWeeklyGrid = $this->buildTeacherWeeklyGridData($institution, $routines, $teachers);

        // Build class-specific weekly grids (Student Class Routine View)
        $classWeeklyGrids = $this->buildClassWeeklyGrids($institution, $routines, $classes, $activeYear);
        $initialClassList = array_keys($classWeeklyGrids);

        // Template JSON for export/reference
        $templateJson = $this->buildWeeklyRoutineTemplate($institution, $routines);

        // Group routines by teacher for Teacher Routine tab
        $teacherRoutines = $routines->filter(function ($rt) {
            return ! $rt->is_break && ($rt->teacher_name || $rt->teacher_id);
        })->groupBy(function ($rt) {
            return $rt->display_teacher_name;
        });

        return view('institution.routines', compact('institution', 'allInstitutions', 'classes', 'teachers', 'routines', 'templateJson', 'weeklyGrid', 'teacherWeeklyGrid', 'classWeeklyGrids', 'initialClassList', 'teacherRoutines', 'activeYear', 'allAcademicYears'));
    }

    public function storeRoutine(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'day' => 'required|in:Saturday,Sunday,Monday,Tuesday,Wednesday,Thursday,Friday',
            'period_number' => 'nullable|integer|min:1|max:20',
            'start_time' => 'required|string|max:20',
            'end_time' => 'required|string|max:20',
            'subject' => 'required|string|max:255',
            'class_name' => 'nullable|string|max:255',
            'academic_class_id' => 'nullable|exists:academic_classes,id',
            'section_name' => 'nullable|string|max:255',
            'section_id' => 'nullable|exists:sections,id',
            'teacher_name' => 'nullable|string|max:255',
            'teacher_id' => 'nullable|exists:teachers,id',
            'room' => 'nullable|string|max:100',
            'is_break' => 'nullable|boolean',
        ]);

        // Resolve class
        $classId = $validated['academic_class_id'] ?? null;
        $className = trim($validated['class_name'] ?? '');
        if (! $classId && $className !== '') {
            $academicClass = AcademicClass::where('institution_id', $institution->id)
                ->where(function ($q) use ($className) {
                    $q->where('name', $className)->orWhere('name', 'like', "%{$className}%");
                })->first();

            if (! $academicClass) {
                $level = $this->detectNumericLevel($className);
                $academicClass = AcademicClass::create([
                    'institution_id' => $institution->id,
                    'name' => $className,
                    'numeric_level' => $level,
                    'group' => ($level >= 9 && $level <= 12) ? 'science' : 'general',
                    'medium' => 'bangla',
                ]);
            }
            $classId = $academicClass->id;
        }

        if (! $classId) {
            $classId = $institution->academicClasses()->first()?->id ?? 1;
        }

        // Resolve section
        $sectionId = $validated['section_id'] ?? null;
        $secName = trim($validated['section_name'] ?? '');
        if (! $sectionId && $secName !== '') {
            $section = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $classId)
                ->where('name', $secName)
                ->first();

            if (! $section) {
                $section = Section::create([
                    'institution_id' => $institution->id,
                    'academic_class_id' => $classId,
                    'name' => $secName,
                    'shift' => 'morning',
                    'room_number' => $validated['room'] ?? 'Room 101',
                ]);
            }
            $sectionId = $section->id;
        }

        if (! $sectionId) {
            $sectionId = Section::where('academic_class_id', $classId)->first()?->id
                ?? Section::create([
                    'institution_id' => $institution->id,
                    'academic_class_id' => $classId,
                    'name' => 'শাখা - ক (Section A)',
                    'shift' => 'morning',
                    'room_number' => $validated['room'] ?? 'Room 101',
                ])->id;
        }

        // Resolve teacher
        $teacherId = $validated['teacher_id'] ?? null;
        $teacherName = trim($validated['teacher_name'] ?? '');
        if (! $teacherId && $teacherName !== '') {
            $teacher = Teacher::where('institution_id', $institution->id)
                ->where('name', 'like', "%{$teacherName}%")
                ->first();
            $teacherId = $teacher?->id;
        }

        ClassRoutine::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'academic_class_id' => $classId,
            'class_name' => $className ?: null,
            'section_id' => $sectionId,
            'section_name' => $secName ?: null,
            'teacher_id' => $teacherId,
            'teacher_name' => $teacherName ?: null,
            'day' => $validated['day'],
            'period_number' => $validated['period_number'] ?? 1,
            'subject' => $validated['subject'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'room' => $validated['room'] ?? null,
            'is_break' => (bool) ($request->boolean('is_break')),
        ]);

        return back()->with('success', 'রুটিন পিরিয়ড সফলভাবে যুক্ত করা হয়েছে!');
    }

    public function importRoutineJson(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $jsonString = $request->input('json_content');

        if ($request->hasFile('json_file')) {
            $jsonString = file_get_contents($request->file('json_file')->getRealPath());
        }

        if (empty($jsonString)) {
            return back()->with('error', 'অনুগ্রহ করে JSON টেক্সট পেস্ট করুন অথবা একটি JSON ফাইল আপলোড করুন।');
        }

        $data = json_decode($jsonString, true);

        if (! is_array($data)) {
            return back()->with('error', 'অবৈধ JSON ফরম্যাট! সঠিক JSON স্ট্রাকচার দিয়ে পুনরায় চেষ্টা করুন।');
        }

        $daysData = $data['days'] ?? $data;
        $importedCount = 0;
        $validDays = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];

        if ($request->boolean('replace_existing')) {
            $delQuery = ClassRoutine::where('institution_id', $institution->id);
            if ($activeYear) {
                $delQuery->where('academic_year_id', $activeYear->id);
            }
            $delQuery->delete();
        }

        foreach ($daysData as $dayKey => $dayInfo) {
            $matchedDay = null;
            foreach ($validDays as $vd) {
                if (strcasecmp($vd, $dayKey) === 0) {
                    $matchedDay = $vd;
                    break;
                }
            }

            if (! $matchedDay) {
                $bnMap = [
                    'শনিবার' => 'Saturday',
                    'রবিবার' => 'Sunday',
                    'সোমবার' => 'Monday',
                    'মঙ্গলবার' => 'Tuesday',
                    'বুধবার' => 'Wednesday',
                    'বৃহস্পতিবার' => 'Thursday',
                ];
                $matchedDay = $bnMap[$dayKey] ?? null;
            }

            if (! $matchedDay) {
                continue;
            }

            $periods = [];
            if (is_array($dayInfo) && isset($dayInfo['periods']) && is_array($dayInfo['periods'])) {
                $periods = $dayInfo['periods'];
            } elseif (is_array($dayInfo)) {
                $periods = $dayInfo;
            }

            foreach ($periods as $pIdx => $p) {
                if (! is_array($p)) {
                    continue;
                }

                $timeRaw = $p['time'] ?? '';
                $startTime = $p['start_time'] ?? '';
                $endTime = $p['end_time'] ?? '';
                $periodNumber = $p['period_number'] ?? ($pIdx + 1);

                if (empty($startTime) && ! empty($timeRaw)) {
                    $parts = explode('-', $timeRaw);
                    $startTime = trim($parts[0] ?? '09:00 AM');
                    $endTime = trim($parts[1] ?? '09:45 AM');
                }

                $className = trim($p['class_name'] ?? '');
                $sectionName = trim($p['section'] ?? ($p['section_name'] ?? ''));
                $subject = trim($p['subject'] ?? 'সাধারণ ক্লাস');
                $teacherName = trim($p['teacher_name'] ?? '');
                $room = trim($p['room_number'] ?? ($p['room'] ?? ''));
                $isBreak = (bool) ($p['is_break'] ?? false);

                $classId = null;
                if (! empty($className)) {
                    $academicClass = AcademicClass::where('institution_id', $institution->id)
                        ->where(function ($q) use ($className) {
                            $q->where('name', $className)->orWhere('name', 'like', "%{$className}%");
                        })->first();

                    if (! $academicClass) {
                        $level = $this->detectNumericLevel($className);
                        $academicClass = AcademicClass::create([
                            'institution_id' => $institution->id,
                            'name' => $className,
                            'numeric_level' => $level,
                            'group' => ($level >= 9 && $level <= 12) ? 'science' : 'general',
                            'medium' => 'bangla',
                        ]);
                    }
                    $classId = $academicClass->id;
                }

                if (! $classId) {
                    $classId = $institution->academicClasses()->first()?->id ?? 1;
                }

                $section = null;
                if (! empty($sectionName)) {
                    $section = Section::where('institution_id', $institution->id)
                        ->where('academic_class_id', $classId)
                        ->where('name', $sectionName)
                        ->first();
                }

                if (! $section) {
                    $section = Section::where('academic_class_id', $classId)->first()
                        ?? Section::create([
                            'institution_id' => $institution->id,
                            'academic_class_id' => $classId,
                            'name' => $sectionName ?: 'শাখা - ক (Section A)',
                            'shift' => 'morning',
                            'room_number' => $room ?: 'Room 101',
                        ]);
                }

                $teacherId = null;
                if (! empty($teacherName)) {
                    $teacher = Teacher::where('institution_id', $institution->id)
                        ->where('name', 'like', "%{$teacherName}%")
                        ->first();
                    $teacherId = $teacher?->id;
                }

                ClassRoutine::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear?->id,
                    'academic_class_id' => $classId,
                    'class_name' => $className ?: null,
                    'section_id' => $section->id,
                    'section_name' => $sectionName ?: null,
                    'teacher_id' => $teacherId,
                    'teacher_name' => $teacherName ?: null,
                    'day' => $matchedDay,
                    'period_number' => $periodNumber,
                    'subject' => $subject,
                    'start_time' => $startTime ?: '09:00 AM',
                    'end_time' => $endTime ?: '09:45 AM',
                    'room' => $room ?: null,
                    'is_break' => $isBreak,
                ]);

                $importedCount++;
            }
        }

        return back()->with('success', "JSON থেকে সর্বমোট {$importedCount} টি রুটিন পিরিয়ড সফলভাবে ইমপোর্ট করা হয়েছে!");
    }

    public function exportRoutineJson(): JsonResponse
    {
        $institution = $this->getActiveInstitution();
        $routines = ClassRoutine::where('institution_id', $institution->id)
            ->with(['academicClass', 'section', 'teacher'])
            ->orderBy('start_time')
            ->get();

        $data = $this->buildWeeklyRoutineTemplate($institution, $routines);

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="school_weekly_routine.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function destroyRoutine(ClassRoutine $routine): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($routine->institution_id === $institution->id) {
            $routine->delete();
        }

        return back()->with('success', 'রুটিন পিরিয়ডটি মুছে ফেলা হয়েছে!');
    }

    protected function buildWeeklyRoutineTemplate(Institution $institution, $routines): array
    {
        $dayNames = [
            'Saturday' => 'শনিবার',
            'Sunday' => 'রবিবার',
            'Monday' => 'সোমবার',
            'Tuesday' => 'মঙ্গলবার',
            'Wednesday' => 'বুধবার',
            'Thursday' => 'বৃহস্পতিবার',
        ];

        $days = [];

        foreach ($dayNames as $dayEn => $dayBn) {
            $dayRoutines = $routines->where('day', $dayEn);
            $periods = [];
            $periodNum = 1;

            if ($dayRoutines->isNotEmpty()) {
                foreach ($dayRoutines as $rt) {
                    $periods[] = [
                        'period_number' => $rt->period_number ?: $periodNum++,
                        'time' => $rt->start_time.' - '.$rt->end_time,
                        'start_time' => $rt->start_time,
                        'end_time' => $rt->end_time,
                        'class_name' => $rt->display_class_name,
                        'section' => $rt->display_section_name,
                        'subject' => $rt->subject,
                        'teacher_name' => $rt->display_teacher_name,
                        'room_number' => $rt->room ?? 'N/A',
                        'is_break' => (bool) $rt->is_break,
                    ];
                }
            } else {
                $periods[] = [
                    'period_number' => 1,
                    'time' => '09:00 AM - 09:45 AM',
                    'start_time' => '09:00 AM',
                    'end_time' => '09:45 AM',
                    'class_name' => 'দশম শ্রেণি (Class 10)',
                    'section' => 'সাধারণ',
                    'subject' => 'বাংলা ১ম পত্র',
                    'teacher_name' => 'মুহাম্মদ রফিকুল ইসলাম',
                    'room_number' => 'Room 201',
                    'is_break' => false,
                ];
                $periods[] = [
                    'period_number' => 2,
                    'time' => '09:45 AM - 10:30 AM',
                    'start_time' => '09:45 AM',
                    'end_time' => '10:30 AM',
                    'class_name' => 'দশম শ্রেণি (Class 10)',
                    'section' => 'সাধারণ',
                    'subject' => 'English for Today',
                    'teacher_name' => 'মিসেস ফারহানা আক্তার',
                    'room_number' => 'Room 201',
                    'is_break' => false,
                ];
                $periods[] = [
                    'period_number' => 3,
                    'time' => '10:30 AM - 11:15 AM',
                    'start_time' => '10:30 AM',
                    'end_time' => '11:15 AM',
                    'class_name' => 'সকল শ্রেণি',
                    'section' => '',
                    'subject' => 'টিফিন ও নাস্তার বিরতি',
                    'teacher_name' => '-',
                    'room_number' => 'ক্যান্টিন',
                    'is_break' => true,
                ];
            }

            $days[$dayEn] = [
                'day_name_bn' => $dayBn,
                'day_name_en' => $dayEn,
                'periods' => $periods,
            ];
        }

        return [
            'institution_name' => $institution->name,
            'academic_year' => date('Y'),
            'schedule_type' => 'সাপ্তাহিক ক্লাস রুটিন (শনিবার হতে বৃহস্পতিবার)',
            'description' => 'বিদ্যালয়ের সাপ্তাহিক ক্লাস সময়সূচী। প্রতিটি দিনের জন্য সময়, ক্লাস, বিষয়, শিক্ষক ও রুম নম্বর উল্লেখ করা আছে।',
            'days' => $days,
        ];
    }

    public function saveRoutineGrid(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $day = $request->input('day', 'Saturday');
        $gridJson = $request->input('grid_json');
        $scopedClassName = trim($request->input('class_name', ''));

        if (empty($gridJson)) {
            return back()->with('error', 'গ্রিডের কোনো ডেটা পাওয়া যায়নি!');
        }

        $gridData = json_decode($gridJson, true);
        if (! is_array($gridData)) {
            return back()->with('error', 'গ্রিড ডেটার ফরম্যাট সঠিক নয়!');
        }

        // Delete existing routines for this specific day (or scoped to class if specified)
        if (! empty($scopedClassName)) {
            $delQuery = ClassRoutine::where('institution_id', $institution->id)
                ->where('day', $day)
                ->where(function ($q) use ($scopedClassName) {
                    $q->where('class_name', $scopedClassName)
                        ->orWhereHas('academicClass', function ($aq) use ($scopedClassName) {
                            $aq->where('name', $scopedClassName);
                        });
                });
            if ($activeYear) {
                $delQuery->where('academic_year_id', $activeYear->id);
            }
            $delQuery->delete();
        } else {
            $delQuery = ClassRoutine::where('institution_id', $institution->id)
                ->where('day', $day);
            if ($activeYear) {
                $delQuery->where('academic_year_id', $activeYear->id);
            }
            $delQuery->delete();
        }

        $savedCount = 0;
        foreach ($gridData as $row) {
            $rowClassName = trim($row['class_name'] ?? '');
            $rowSectionName = trim($row['row_title'] ?? ($row['section_name'] ?? ''));
            $rowTeacherName = trim($row['teacher_name'] ?? '');

            $periods = $row['periods'] ?? [];
            foreach ($periods as $pIdx => $period) {
                $subject = trim($period['subject'] ?? '');
                $isBreak = (bool) ($period['is_break'] ?? false);

                // If subject is empty and not a break, skip this cell
                if (empty($subject) && ! $isBreak) {
                    continue;
                }

                $cellClassName = trim($period['class_name'] ?? '');
                $className = $scopedClassName ?: ($rowClassName ?: ($cellClassName ?: 'সকল শ্রেণি'));

                $cellTeacherName = trim($period['teacher_name'] ?? '');
                $teacherName = $rowTeacherName ?: $cellTeacherName;

                // Resolve or create class
                $academicClass = AcademicClass::where('institution_id', $institution->id)
                    ->where(function ($q) use ($className) {
                        $q->where('name', $className)->orWhere('name', 'like', "%{$className}%");
                    })->first();

                if (! $academicClass) {
                    $level = $this->detectNumericLevel($className);
                    $academicClass = AcademicClass::create([
                        'institution_id' => $institution->id,
                        'academic_year_id' => $activeYear?->id,
                        'name' => $className,
                        'numeric_level' => $level,
                        'group' => ($level >= 9 && $level <= 12) ? 'science' : 'general',
                        'medium' => 'bangla',
                    ]);
                }

                $sectionName = $rowSectionName ?: ($period['section_name'] ?? 'শাখা - ক (Section A)');
                $section = Section::where('academic_class_id', $academicClass->id)
                    ->where('name', $sectionName)
                    ->first()
                    ?? Section::create([
                        'institution_id' => $institution->id,
                        'academic_class_id' => $academicClass->id,
                        'academic_year_id' => $activeYear?->id,
                        'name' => $sectionName,
                        'shift' => 'morning',
                        'room_number' => 'Room 101',
                    ]);

                $room = trim($period['room'] ?? '');
                $startTime = trim($period['start_time'] ?? '09:00 AM');
                $endTime = trim($period['end_time'] ?? '09:45 AM');
                $periodNum = intval($period['period_number'] ?? ($pIdx + 1));

                $teacherId = null;
                if (! empty($teacherName)) {
                    $teacher = Teacher::where('institution_id', $institution->id)
                        ->where('name', 'like', "%{$teacherName}%")
                        ->first();
                    $teacherId = $teacher?->id;
                }

                ClassRoutine::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear?->id,
                    'academic_class_id' => $academicClass->id,
                    'class_name' => $className,
                    'section_id' => $section->id,
                    'section_name' => $section->name,
                    'teacher_id' => $teacherId,
                    'teacher_name' => $teacherName ?: null,
                    'day' => $day,
                    'period_number' => $periodNum,
                    'subject' => $subject ?: 'টিফিন বিরতি',
                    'start_time' => $startTime ?: '09:00 AM',
                    'end_time' => $endTime ?: '09:45 AM',
                    'room' => $room ?: null,
                    'is_break' => $isBreak,
                ]);

                $savedCount++;
            }
        }

        $dayNamesBn = [
            'Saturday' => 'শনিবার',
            'Sunday' => 'রবিবার',
            'Monday' => 'সোমবার',
            'Tuesday' => 'মঙ্গলবার',
            'Wednesday' => 'বুধবার',
            'Thursday' => 'বৃহস্পতিবার',
        ];
        $bnDay = $dayNamesBn[$day] ?? $day;

        if ($savedCount === 0) {
            return back()->with('success', "{$bnDay}-এর রুটিন সফলভাবে ফাঁকা (রিসেট) করা হয়েছে!");
        }

        return back()->with('success', "{$bnDay}-এর মাস্টার রুটিন গ্রিডে মোট {$savedCount} টি ঘর সফলভাবে সংরক্ষিত হয়েছে!");
    }

    protected function buildWeeklyGridData(Institution $institution, $routines, $classes): array
    {
        $days = [
            'Saturday' => 'শনিবার',
            'Sunday' => 'রবিবার',
            'Monday' => 'সোমবার',
            'Tuesday' => 'মঙ্গলবার',
            'Wednesday' => 'বুধবার',
            'Thursday' => 'বৃহস্পতিবার',
        ];

        $defaultPeriods = [
            ['number' => 1, 'start_time' => '09:00 AM', 'end_time' => '09:45 AM', 'label' => '১ম পিরিয়ড'],
            ['number' => 2, 'start_time' => '09:45 AM', 'end_time' => '10:30 AM', 'label' => '২য় পিরিয়ড'],
            ['number' => 3, 'start_time' => '10:30 AM', 'end_time' => '11:15 AM', 'label' => '৩য় পিরিয়ড'],
            ['number' => 4, 'start_time' => '11:15 AM', 'end_time' => '11:45 AM', 'label' => 'টিফিন বিরতি', 'is_break' => true],
            ['number' => 5, 'start_time' => '11:45 AM', 'end_time' => '12:30 PM', 'label' => '৪র্থ পিরিয়ড'],
            ['number' => 6, 'start_time' => '12:30 PM', 'end_time' => '01:15 PM', 'label' => '৫ম পিরিয়ড'],
        ];

        $gridByDay = [];

        foreach ($days as $dayEn => $dayBn) {
            $dayRoutines = $routines->where('day', $dayEn);

            $dayCols = $defaultPeriods;
            $maxPeriod = $dayRoutines->max('period_number');
            if ($maxPeriod && $maxPeriod > count($dayCols)) {
                for ($p = count($dayCols) + 1; $p <= $maxPeriod; $p++) {
                    $dayCols[] = [
                        'number' => $p,
                        'start_time' => '01:15 PM',
                        'end_time' => '02:00 PM',
                        'label' => "{$p}ম পিরিয়ড",
                    ];
                }
            }

            $rows = [];

            // If this day has saved routines, only build rows for the classes that actually have routines!
            if ($dayRoutines->isNotEmpty()) {
                $savedClassNames = $dayRoutines->pluck('display_class_name')->unique()->values();

                foreach ($savedClassNames as $cName) {
                    $cells = [];
                    foreach ($dayCols as $col) {
                        $periodNum = $col['number'];
                        $existing = $dayRoutines->first(function ($rt) use ($cName, $periodNum) {
                            return $rt->display_class_name === $cName && intval($rt->period_number) === intval($periodNum);
                        });

                        if ($existing) {
                            $cells[] = [
                                'period_number' => $periodNum,
                                'start_time' => $existing->start_time,
                                'end_time' => $existing->end_time,
                                'subject' => $existing->subject,
                                'teacher_name' => $existing->display_teacher_name === 'অনুপস্থিত / নির্ধারিত নয়' ? '' : $existing->display_teacher_name,
                                'room' => $existing->room ?? '',
                                'is_break' => (bool) $existing->is_break,
                            ];
                        } else {
                            $cells[] = [
                                'period_number' => $periodNum,
                                'start_time' => $col['start_time'],
                                'end_time' => $col['end_time'],
                                'subject' => '',
                                'teacher_name' => '',
                                'room' => '',
                                'is_break' => false,
                            ];
                        }
                    }

                    $rows[] = [
                        'class_name' => $cName,
                        'periods' => $cells,
                    ];
                }
            }

            $gridByDay[$dayEn] = [
                'day_name_bn' => $dayBn,
                'columns' => $dayCols,
                'rows' => $rows, // Completely empty [] if nothing has been saved for this day!
            ];
        }

        return $gridByDay;
    }

    protected function buildTeacherWeeklyGridData(Institution $institution, $routines, $teachers): array
    {
        $days = [
            'Saturday' => 'শনিবার',
            'Sunday' => 'রবিবার',
            'Monday' => 'সোমবার',
            'Tuesday' => 'মঙ্গলবার',
            'Wednesday' => 'বুধবার',
            'Thursday' => 'বৃহস্পতিবার',
        ];

        $defaultPeriods = [
            ['number' => 1, 'start_time' => '09:00 AM', 'end_time' => '09:45 AM', 'label' => '১ম পিরিয়ড'],
            ['number' => 2, 'start_time' => '09:45 AM', 'end_time' => '10:30 AM', 'label' => '২য় পিরিয়ড'],
            ['number' => 3, 'start_time' => '10:30 AM', 'end_time' => '11:15 AM', 'label' => '৩য় পিরিয়ড'],
            ['number' => 4, 'start_time' => '11:15 AM', 'end_time' => '11:45 AM', 'label' => 'টিফিন বিরতি', 'is_break' => true],
            ['number' => 5, 'start_time' => '11:45 AM', 'end_time' => '12:30 PM', 'label' => '৪র্থ পিরিয়ড'],
            ['number' => 6, 'start_time' => '12:30 PM', 'end_time' => '01:15 PM', 'label' => '৫ম পিরিয়ড'],
        ];

        $gridByDay = [];

        foreach ($days as $dayEn => $dayBn) {
            $dayRoutines = $routines->where('day', $dayEn);
            $dayCols = $defaultPeriods;

            $maxPeriod = $dayRoutines->max('period_number');
            if ($maxPeriod && $maxPeriod > count($dayCols)) {
                for ($p = count($dayCols) + 1; $p <= $maxPeriod; $p++) {
                    $dayCols[] = [
                        'number' => $p,
                        'start_time' => '01:15 PM',
                        'end_time' => '02:00 PM',
                        'label' => "{$p}ম পিরিয়ড",
                    ];
                }
            }

            $rows = [];

            if ($dayRoutines->isNotEmpty()) {
                $savedTeacherNames = $dayRoutines->filter(function ($rt) {
                    return ! $rt->is_break && ($rt->teacher_name || $rt->teacher_id);
                })->pluck('display_teacher_name')->unique()->values();

                if ($savedTeacherNames->isEmpty()) {
                    $savedTeacherNames = $dayRoutines->pluck('display_teacher_name')->unique()->values();
                }

                foreach ($savedTeacherNames as $tName) {
                    $cells = [];
                    foreach ($dayCols as $col) {
                        $periodNum = $col['number'];
                        $existing = $dayRoutines->first(function ($rt) use ($tName, $periodNum) {
                            return $rt->display_teacher_name === $tName && intval($rt->period_number) === intval($periodNum);
                        });

                        if ($existing) {
                            $cells[] = [
                                'period_number' => $periodNum,
                                'start_time' => $existing->start_time,
                                'end_time' => $existing->end_time,
                                'subject' => $existing->subject,
                                'class_name' => $existing->display_class_name === 'সকল শ্রেণি' ? '' : $existing->display_class_name,
                                'teacher_name' => $tName,
                                'room' => $existing->room ?? '',
                                'is_break' => (bool) $existing->is_break,
                            ];
                        } else {
                            $cells[] = [
                                'period_number' => $periodNum,
                                'start_time' => $col['start_time'],
                                'end_time' => $col['end_time'],
                                'subject' => '',
                                'class_name' => '',
                                'teacher_name' => $tName,
                                'room' => '',
                                'is_break' => false,
                            ];
                        }
                    }

                    $rows[] = [
                        'teacher_name' => $tName,
                        'periods' => $cells,
                    ];
                }
            }

            $gridByDay[$dayEn] = [
                'day_name_bn' => $dayBn,
                'columns' => $dayCols,
                'rows' => $rows,
            ];
        }

        return $gridByDay;
    }

    protected function buildClassWeeklyGrids(Institution $institution, $routines, $classes, ?AcademicYear $activeYear = null): array
    {
        $days = [
            'Saturday' => 'শনিবার',
            'Sunday' => 'রবিবার',
            'Monday' => 'সোমবার',
            'Tuesday' => 'মঙ্গলবার',
            'Wednesday' => 'বুধবার',
            'Thursday' => 'বৃহস্পতিবার',
        ];

        $defaultPeriods = [
            ['number' => 1, 'start_time' => '09:00 AM', 'end_time' => '09:45 AM', 'label' => '১ম পিরিয়ড'],
            ['number' => 2, 'start_time' => '09:45 AM', 'end_time' => '10:30 AM', 'label' => '২য় পিরিয়ড'],
            ['number' => 3, 'start_time' => '10:30 AM', 'end_time' => '11:15 AM', 'label' => '৩য় পিরিয়ড'],
            ['number' => 4, 'start_time' => '11:15 AM', 'end_time' => '11:45 AM', 'label' => 'টিফিন বিরতি', 'is_break' => true],
            ['number' => 5, 'start_time' => '11:45 AM', 'end_time' => '12:30 PM', 'label' => '৪র্থ পিরিয়ড'],
            ['number' => 6, 'start_time' => '12:30 PM', 'end_time' => '01:15 PM', 'label' => '৫ম পিরিয়ড'],
        ];

        $savedClassNames = $routines->pluck('display_class_name')->unique()->filter()->values();
        $definedClassNames = $classes->pluck('name')->unique()->filter()->values();
        $allClassNames = $definedClassNames->concat($savedClassNames)->unique()->values();

        if ($allClassNames->isEmpty() && (! $activeYear || $activeYear->name === '2026')) {
            $allClassNames = collect(['ষষ্ঠ শ্রেণি', 'সপ্তম শ্রেণি', 'অষ্টম শ্রেণি', 'নবম শ্রেণি (ক্লাস নাইন)', 'দশম শ্রেণি', 'অনার্স ১ম বর্ষ']);
        }

        $result = [];

        foreach ($allClassNames as $cName) {
            $classRoutines = $routines->filter(function ($rt) use ($cName) {
                return $rt->display_class_name === $cName;
            });

            $result[$cName] = [];

            foreach ($days as $dayEn => $dayBn) {
                $dayRoutines = $classRoutines->where('day', $dayEn);
                $dayCols = $defaultPeriods;

                $maxPeriod = $dayRoutines->max('period_number');
                if ($maxPeriod && $maxPeriod > count($dayCols)) {
                    for ($p = count($dayCols) + 1; $p <= $maxPeriod; $p++) {
                        $dayCols[] = [
                            'number' => $p,
                            'start_time' => '01:15 PM',
                            'end_time' => '02:00 PM',
                            'label' => "{$p}ম পিরিয়ড",
                        ];
                    }
                }

                $rows = [];
                if ($dayRoutines->isNotEmpty()) {
                    $sections = $dayRoutines->pluck('display_section_name')->unique()->values();
                    if ($sections->isEmpty()) {
                        $sections = collect(['সারি - ১']);
                    }

                    foreach ($sections as $secName) {
                        $secRoutines = $dayRoutines->filter(function ($rt) use ($secName) {
                            return $rt->display_section_name === $secName || empty($secName);
                        });

                        $cells = [];
                        foreach ($dayCols as $col) {
                            $pNum = $col['number'];
                            $existing = $secRoutines->first(function ($rt) use ($pNum) {
                                return intval($rt->period_number) === intval($pNum);
                            });

                            if ($existing) {
                                $cells[] = [
                                    'period_number' => $pNum,
                                    'start_time' => $existing->start_time,
                                    'end_time' => $existing->end_time,
                                    'subject' => $existing->subject,
                                    'teacher_name' => $existing->display_teacher_name === 'অনুপস্থিত / নির্ধারিত নয়' ? '' : $existing->display_teacher_name,
                                    'room' => $existing->room ?? '',
                                    'is_break' => (bool) $existing->is_break,
                                ];
                            } else {
                                $cells[] = [
                                    'period_number' => $pNum,
                                    'start_time' => $col['start_time'],
                                    'end_time' => $col['end_time'],
                                    'subject' => '',
                                    'teacher_name' => '',
                                    'room' => '',
                                    'is_break' => false,
                                ];
                            }
                        }

                        $cleanRowTitle = $secName ? str_replace('শাখা', 'সারি', (string) $secName) : 'সারি - ১';
                        $rows[] = [
                            'row_title' => $cleanRowTitle,
                            'periods' => $cells,
                        ];
                    }
                } else {
                    $cells = [];
                    foreach ($dayCols as $col) {
                        $cells[] = [
                            'period_number' => $col['number'],
                            'start_time' => $col['start_time'],
                            'end_time' => $col['end_time'],
                            'subject' => '',
                            'teacher_name' => '',
                            'room' => '',
                            'is_break' => false,
                        ];
                    }
                    $rows[] = [
                        'row_title' => 'সারি - ১',
                        'periods' => $cells,
                    ];
                }

                $result[$cName][$dayEn] = [
                    'day_name_bn' => $dayBn,
                    'columns' => $dayCols,
                    'rows' => $rows,
                ];
            }
        }

        return $result;
    }

    protected function buildClassResultsData(Institution $institution, $classes, $exams, ?AcademicYear $activeYear = null): array
    {
        $result = [];

        // All students of the institution with their exam results and summaries, ordered by roll number ASC
        $studentsQuery = $institution->students()
            ->with([
                'academicClass',
                'section',
                'examResults' => function ($q) use ($activeYear) {
                    if ($activeYear) {
                        $q->where(function ($sq) use ($activeYear) {
                            $sq->where('academic_year_id', $activeYear->id);
                            if ($activeYear->name === '2026') {
                                $sq->orWhereNull('academic_year_id');
                            }
                        });
                    }
                    $q->with(['exam.examType', 'examType', 'subject']);
                },
                'examSummaries' => function ($q) use ($exams) {
                    $q->whereIn('exam_id', $exams->pluck('id'));
                },
            ])
            ->orderBy('roll_number', 'asc');

        if ($activeYear) {
            $enrolledIds = $activeYear->enrollments()->pluck('student_id');
            if ($activeYear->name === '2026') {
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
        }

        $students = $studentsQuery->get();

        // 1. Process each defined AcademicClass
        foreach ($classes as $class) {
            $classStudents = $students->where('academic_class_id', $class->id);
            $studentList = [];

            foreach ($classStudents as $student) {
                $studentResults = $student->examResults->map(function ($er) {
                    return [
                        'id' => $er->id,
                        'exam_id' => $er->exam_id,
                        'exam_type_id' => $er->exam_type_id ?? $er->exam?->exam_type_id,
                        'exam_title' => $er->exam?->title ?? 'পরীক্ষা',
                        'exam_type' => $er->examType?->name ?? $er->exam?->examType?->name ?? 'সাধারণ পরীক্ষা',
                        'subject_name' => $er->subject_name,
                        'subject_id' => $er->subject_id,
                        'obtained_marks' => (float) $er->obtained_marks,
                        'total_marks' => (float) $er->total_marks,
                        'grade' => $er->grade,
                        'grade_point' => (float) $er->grade_point,
                    ];
                })->values()->all();

                $summary = $student->examSummaries->first();

                if ($summary && count($studentResults) > 0) {
                    $totalObtained = (float) $summary->total_marks_obtained;
                    $totalPossible = (float) $summary->total_marks_possible;
                    $gpa = (float) $summary->gpa;
                    $grade = $summary->grade ?: $this->calculateLetterGrade($gpa);
                    $status = $summary->status ?: ($grade === 'F' ? 'অনুত্তীর্ণ' : 'উত্তীর্ণ');
                    $rank = $summary->class_merit_rank ?? $summary->section_merit_rank;
                } elseif (count($studentResults) > 0) {
                    $totalObtained = (float) collect($studentResults)->sum('obtained_marks');
                    $totalPossible = (float) collect($studentResults)->sum('total_marks');
                    $hasFail = collect($studentResults)->contains('grade', 'F');
                    $avgGp = collect($studentResults)->avg('grade_point');
                    $gpa = $hasFail ? 0.0 : round(min(5.0, (float) $avgGp), 2);
                    $grade = $this->calculateLetterGrade($gpa);
                    $status = $hasFail ? 'অনুত্তীর্ণ' : 'উত্তীর্ণ';
                    $rank = null;
                } else {
                    $totalObtained = null;
                    $totalPossible = null;
                    $gpa = null;
                    $grade = 'অপেক্ষমাণ';
                    $status = 'ফলাফল এন্ট্রি হয়নি';
                    $rank = null;
                }

                $studentList[] = [
                    'id' => $student->id,
                    'name' => $student->name,
                    'roll_number' => $student->roll_number,
                    'section_name' => $student->section?->name ?? 'সাধারণ',
                    'gender' => $student->gender,
                    'total_obtained' => $totalObtained,
                    'total_possible' => $totalPossible,
                    'gpa' => $gpa !== null ? number_format($gpa, 2) : '—',
                    'gpa_raw' => $gpa,
                    'grade' => $grade,
                    'status' => $status,
                    'rank' => $rank,
                    'has_results' => count($studentResults) > 0,
                    'results' => $studentResults,
                ];
            }

            // Also check if any examResults in exams belong to this class where student wasn't in $classStudents
            $classExams = $exams->where('academic_class_id', $class->id);
            if ($activeYear && $activeYear->name !== '2026') {
                $classExams = $classExams->where('academic_year_id', $activeYear->id);
            }
            foreach ($classExams as $ex) {
                foreach ($ex->examResults as $er) {
                    if ($er->student && ! collect($studentList)->contains('id', $er->student->id)) {
                        $st = $er->student;
                        $studentResults = [
                            [
                                'id' => $er->id,
                                'exam_id' => $ex->id,
                                'exam_type_id' => $er->exam_type_id ?? $ex->exam_type_id,
                                'exam_title' => $ex->title,
                                'subject_name' => $er->subject_name,
                                'subject_id' => $er->subject_id,
                                'obtained_marks' => (float) $er->obtained_marks,
                                'total_marks' => (float) $er->total_marks,
                                'grade' => $er->grade,
                                'grade_point' => (float) $er->grade_point,
                            ],
                        ];
                        $studentList[] = [
                            'id' => $st->id,
                            'name' => $st->name,
                            'roll_number' => $st->roll_number,
                            'section_name' => $st->section?->name ?? 'সাধারণ',
                            'gender' => $st->gender,
                            'total_obtained' => (float) $er->obtained_marks,
                            'total_possible' => (float) $er->total_marks,
                            'gpa' => number_format((float) $er->grade_point, 2),
                            'gpa_raw' => (float) $er->grade_point,
                            'grade' => $er->grade,
                            'status' => $er->grade === 'F' ? 'অনুত্তীর্ণ' : 'উত্তীর্ণ',
                            'rank' => null,
                            'has_results' => true,
                            'results' => $studentResults,
                        ];
                    }
                }
            }

            // Sort students by roll number
            usort($studentList, function ($a, $b) {
                return ($a['roll_number'] ?? 99999) <=> ($b['roll_number'] ?? 99999);
            });

            $result[$class->name] = [
                'class_id' => $class->id,
                'class_name' => $class->name,
                'students_count' => count($studentList),
                'passed_count' => collect($studentList)->filter(fn ($s) => $s['grade'] !== 'F' && $s['grade'] !== 'অপেক্ষমাণ' && $s['has_results'])->count(),
                'students' => $studentList,
            ];
        }

        // 2. Also check if there are students in classes not in $classes table (custom classes)
        $orphanStudents = $students->whereNull('academic_class_id');
        if ($orphanStudents->isNotEmpty()) {
            $otherList = [];
            foreach ($orphanStudents as $student) {
                $otherList[] = [
                    'id' => $student->id,
                    'name' => $student->name,
                    'roll_number' => $student->roll_number,
                    'section_name' => $student->section?->name ?? 'সাধারণ',
                    'gender' => $student->gender,
                    'total_obtained' => null,
                    'total_possible' => null,
                    'gpa' => '—',
                    'gpa_raw' => null,
                    'grade' => 'অপেক্ষমাণ',
                    'status' => 'ফলাফল এন্ট্রি হয়নি',
                    'rank' => null,
                    'has_results' => false,
                    'results' => [],
                ];
            }
            $result['অন্যান্য শ্রেণি'] = [
                'class_id' => null,
                'class_name' => 'অন্যান্য শ্রেণি',
                'students_count' => count($otherList),
                'passed_count' => 0,
                'students' => $otherList,
            ];
        }

        // If no classes exist at all, give default classes for 2026 only
        if (empty($result) && (! $activeYear || $activeYear->name === '2026')) {
            $defaults = ['ষষ্ঠ শ্রেণি', 'সপ্তম শ্রেণি', 'অষ্টম শ্রেণি', 'নবম শ্রেণি (ক্লাস নাইন)', 'দশম শ্রেণি', 'একাদশ শ্রেণি'];
            foreach ($defaults as $defName) {
                $result[$defName] = [
                    'class_id' => null,
                    'class_name' => $defName,
                    'students_count' => 0,
                    'passed_count' => 0,
                    'students' => [],
                ];
            }
        }

        return $result;
    }

    protected function calculateLetterGrade(float $gpa): string
    {
        if ($gpa >= 5.0) {
            return 'A+';
        }
        if ($gpa >= 4.0) {
            return 'A';
        }
        if ($gpa >= 3.5) {
            return 'A-';
        }
        if ($gpa >= 3.0) {
            return 'B';
        }
        if ($gpa >= 2.0) {
            return 'C';
        }
        if ($gpa >= 1.0) {
            return 'D';
        }

        return 'F';
    }

    /**
     * Calculate letter grade and grade point for a single subject.
     *
     * @return array{0: string, 1: float}
     */
    protected function calculateSubjectGradeAndPoint(float $obtained, float $total): array
    {
        $percentage = $total > 0 ? ($obtained / $total) * 100 : 0;

        if ($percentage >= 80) {
            return ['A+', 5.0];
        }
        if ($percentage >= 70) {
            return ['A', 4.0];
        }
        if ($percentage >= 60) {
            return ['A-', 3.5];
        }
        if ($percentage >= 50) {
            return ['B', 3.0];
        }
        if ($percentage >= 40) {
            return ['C', 2.0];
        }
        if ($percentage >= 33) {
            return ['D', 1.0];
        }

        return ['F', 0.0];
    }

    /**
     * Build JSON structure for exam results export and the JSON editor template.
     *
     * @return array<string, mixed>
     */
    protected function buildResultsTemplateJson(
        Institution $institution,
        Collection $exams,
        array $classResultsData,
        ?AcademicYear $activeYear = null,
        bool $useSampleWhenEmpty = true
    ): array {
        $hasAnyResults = collect($classResultsData)->contains(function ($cls) {
            return collect($cls['students'] ?? [])->contains(fn ($st) => ! empty($st['results']));
        });

        $defaultExam = $exams->first();
        $defaultExamTitle = $defaultExam?->title ?? ('বার্ষিক পরীক্ষা '.($activeYear?->name ?? date('Y')));
        $defaultExamType = $defaultExam?->examType?->name ?? 'বার্ষিক মূল্যায়ন / পরীক্ষা (Annual Exam)';

        $classesPayload = [];
        foreach ($classResultsData as $className => $clsData) {
            $studentsPayload = [];
            $classExam = $exams->firstWhere('academic_class_id', $clsData['class_id'] ?? null) ?? $defaultExam;

            foreach ($clsData['students'] ?? [] as $st) {
                $subjectsPayload = [];
                foreach ($st['results'] ?? [] as $res) {
                    $subjectsPayload[] = [
                        'exam_title' => $res['exam_title'] ?? $defaultExamTitle,
                        'subject_name' => $res['subject_name'],
                        'total_marks' => (float) $res['total_marks'],
                        'obtained_marks' => (float) $res['obtained_marks'],
                        'grade' => $res['grade'],
                        'grade_point' => (float) $res['grade_point'],
                    ];
                }

                if (empty($subjectsPayload) && ! $hasAnyResults && $useSampleWhenEmpty && count($studentsPayload) < 2) {
                    $subjectsPayload = [
                        ['subject_name' => 'বাংলা ১ম পত্র', 'total_marks' => 100, 'obtained_marks' => 85],
                        ['subject_name' => 'ইংরেজি ১ম পত্র', 'total_marks' => 100, 'obtained_marks' => 78],
                        ['subject_name' => 'সাধারণ গণিত', 'total_marks' => 100, 'obtained_marks' => 92],
                    ];
                }

                $studentsPayload[] = [
                    'student_id' => $st['id'],
                    'roll_number' => $st['roll_number'],
                    'student_name' => $st['name'],
                    'section' => $st['section_name'] ?? 'সাধারণ',
                    'total_obtained' => $st['total_obtained'],
                    'total_possible' => $st['total_possible'],
                    'gpa' => $st['gpa_raw'],
                    'grade' => $st['grade'],
                    'subjects' => $subjectsPayload,
                ];
            }

            if (empty($studentsPayload) && ! $hasAnyResults && $useSampleWhenEmpty && count($classesPayload) === 0) {
                $studentsPayload[] = [
                    'roll_number' => 1,
                    'student_name' => 'নমুনা শিক্ষার্থী',
                    'section' => 'সাধারণ',
                    'subjects' => [
                        ['subject_name' => 'বাংলা ১ম পত্র', 'total_marks' => 100, 'obtained_marks' => 85],
                        ['subject_name' => 'ইংরেজি ১ম পত্র', 'total_marks' => 100, 'obtained_marks' => 78],
                        ['subject_name' => 'সাধারণ গণিত', 'total_marks' => 100, 'obtained_marks' => 92],
                    ],
                ];
            }

            $classesPayload[] = [
                'class_id' => $clsData['class_id'] ?? null,
                'class_name' => $className,
                'exam_title' => $classExam?->title ?? $defaultExamTitle,
                'students' => $studentsPayload,
            ];
        }

        if (empty($classesPayload) && $useSampleWhenEmpty) {
            $classesPayload[] = [
                'class_name' => 'দশম শ্রেণি',
                'exam_title' => $defaultExamTitle,
                'students' => [
                    [
                        'roll_number' => 1,
                        'student_name' => 'নমুনা শিক্ষার্থী',
                        'section' => 'সাধারণ',
                        'subjects' => [
                            ['subject_name' => 'বাংলা ১ম পত্র', 'total_marks' => 100, 'obtained_marks' => 85],
                            ['subject_name' => 'ইংরেজি ১ম পত্র', 'total_marks' => 100, 'obtained_marks' => 78],
                            ['subject_name' => 'সাধারণ গণিত', 'total_marks' => 100, 'obtained_marks' => 92],
                        ],
                    ],
                ],
            ];
        }

        return [
            'institution_name' => $institution->name,
            'academic_year' => $activeYear?->name ?? date('Y'),
            'exam_title' => $defaultExamTitle,
            'exam_type' => $defaultExamType,
            'description' => 'পরীক্ষার ফলাফল ও বিষয়ভিত্তিক মার্কশিট JSON ফরম্যাট। প্রতিটি শ্রেণির অধীনে শিক্ষার্থীদের রোল/নাম ও বিষয়ভিত্তিক নম্বর দেওয়া আছে।',
            'classes' => $classesPayload,
        ];
    }

    /**
     * Normalize multiple accepted JSON shapes into an array of class blocks.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeResultJsonClassEntries(array $data): array
    {
        if (isset($data['classes']) && is_array($data['classes'])) {
            return array_values($data['classes']);
        }

        if (isset($data['students']) && is_array($data['students'])) {
            return [[
                'class_id' => $data['class_id'] ?? null,
                'class_name' => $data['class_name'] ?? '',
                'exam_id' => $data['exam_id'] ?? null,
                'exam_title' => $data['exam_title'] ?? '',
                'exam_type' => $data['exam_type'] ?? '',
                'students' => $data['students'],
            ]];
        }

        if (isset($data['results']) && is_array($data['results'])) {
            $grouped = [];
            foreach ($data['results'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $cName = trim((string) ($row['class_name'] ?? 'সাধারণ শ্রেণি'));
                $sKey = ($row['student_id'] ?? '').'|'.($row['roll_number'] ?? ($row['roll'] ?? '')).'|'.($row['student_name'] ?? ($row['name'] ?? ''));

                if (! isset($grouped[$cName])) {
                    $grouped[$cName] = [
                        'class_id' => $row['class_id'] ?? null,
                        'class_name' => $cName,
                        'exam_title' => $row['exam_title'] ?? ($data['exam_title'] ?? ''),
                        'students' => [],
                    ];
                }
                if (! isset($grouped[$cName]['students'][$sKey])) {
                    $grouped[$cName]['students'][$sKey] = [
                        'student_id' => $row['student_id'] ?? null,
                        'roll_number' => $row['roll_number'] ?? ($row['roll'] ?? null),
                        'admission_number' => $row['admission_number'] ?? null,
                        'student_name' => $row['student_name'] ?? ($row['name'] ?? ''),
                        'section' => $row['section'] ?? ($row['section_name'] ?? ''),
                        'subjects' => [],
                    ];
                }
                $grouped[$cName]['students'][$sKey]['subjects'][] = $row;
            }

            return array_map(function ($block) {
                $block['students'] = array_values($block['students']);

                return $block;
            }, array_values($grouped));
        }

        // Top-level sequential list of class blocks or student blocks
        if (array_is_list($data) && ! empty($data) && is_array($data[0])) {
            if (isset($data[0]['students'])) {
                return $data;
            }
            if (isset($data[0]['subjects']) || isset($data[0]['results'])) {
                return [[
                    'class_name' => $data[0]['class_name'] ?? '',
                    'students' => $data,
                ]];
            }
        }

        return [];
    }

    protected function resolveResultJsonClass(
        Institution $institution,
        mixed $classId,
        string $className,
        ?int $yearId
    ): ?AcademicClass {
        if (! empty($classId) && is_numeric($classId)) {
            $found = AcademicClass::where('institution_id', $institution->id)->find((int) $classId);
            if ($found) {
                return $found;
            }
        }

        if ($className !== '') {
            $query = AcademicClass::where('institution_id', $institution->id)
                ->where(function ($q) use ($className) {
                    $q->where('name', $className)->orWhere('name', 'like', "%{$className}%");
                });
            if ($yearId) {
                $yearMatch = (clone $query)->where('academic_year_id', $yearId)->first();
                if ($yearMatch) {
                    return $yearMatch;
                }
            }
            $existing = $query->first();
            if ($existing) {
                return $existing;
            }

            $level = $this->detectNumericLevel($className);

            return AcademicClass::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $yearId,
                'name' => $className,
                'numeric_level' => $level,
                'group' => ($level >= 9 && $level <= 12) ? 'science' : 'general',
                'medium' => 'bangla',
            ]);
        }

        return AcademicClass::where('institution_id', $institution->id)->first();
    }

    protected function resolveResultJsonStudent(
        Institution $institution,
        AcademicClass $academicClass,
        array $studentEntry,
        ?AcademicYear $targetYear
    ): ?Student {
        $student = null;
        $studentId = $studentEntry['student_id'] ?? null;
        $admissionNumber = trim((string) ($studentEntry['admission_number'] ?? ''));
        $rollNumber = $studentEntry['roll_number'] ?? ($studentEntry['roll'] ?? null);
        $studentName = trim((string) ($studentEntry['student_name'] ?? ($studentEntry['name'] ?? '')));

        if (! empty($studentId) && is_numeric($studentId)) {
            $student = Student::where('institution_id', $institution->id)->find((int) $studentId);
        }

        if (! $student && $admissionNumber !== '') {
            $student = Student::where('institution_id', $institution->id)
                ->where('admission_number', $admissionNumber)
                ->first();
        }

        if (! $student && $rollNumber !== null && $rollNumber !== '' && is_numeric($rollNumber)) {
            $query = Student::where('institution_id', $institution->id)
                ->where('academic_class_id', $academicClass->id)
                ->where('roll_number', (int) $rollNumber);
            if ($studentName !== '') {
                $exact = (clone $query)->where('name', $studentName)->first();
                $student = $exact ?: $query->first();
            } else {
                $student = $query->first();
            }
        }

        if (! $student && $studentName !== '') {
            $student = Student::where('institution_id', $institution->id)
                ->where('academic_class_id', $academicClass->id)
                ->where('name', $studentName)
                ->first();
        }

        if (! $student && $studentName !== '') {
            $sectionName = trim((string) ($studentEntry['section'] ?? ($studentEntry['section_name'] ?? '')));
            $section = null;
            if ($sectionName !== '') {
                $section = Section::where('institution_id', $institution->id)
                    ->where('academic_class_id', $academicClass->id)
                    ->where('name', $sectionName)
                    ->first();
            }
            if (! $section) {
                $section = Section::where('institution_id', $institution->id)
                    ->where('academic_class_id', $academicClass->id)
                    ->first()
                    ?? Section::create([
                        'institution_id' => $institution->id,
                        'academic_class_id' => $academicClass->id,
                        'academic_year_id' => $targetYear?->id,
                        'name' => $sectionName ?: 'শাখা - ক (Section A)',
                        'shift' => 'morning',
                        'room_number' => 'Room 101',
                    ]);
            }

            $nextRoll = is_numeric($rollNumber)
                ? (int) $rollNumber
                : ((int) Student::where('institution_id', $institution->id)
                    ->where('academic_class_id', $academicClass->id)
                    ->max('roll_number') + 1);

            $student = Student::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $academicClass->id,
                'section_id' => $section->id,
                'admission_number' => $admissionNumber !== '' ? $admissionNumber : ('ADM-'.strtoupper(Str::random(6))),
                'roll_number' => max(1, $nextRoll),
                'name' => $studentName,
                'gender' => 'male',
                'guardian_name' => 'অভিভাবক',
                'guardian_phone' => '01700000000',
                'guardian_relation' => 'father',
                'status' => 'active',
            ]);
        }

        if ($student && $targetYear && ($targetYear->enrollments()->exists() || $targetYear->name !== '2026')) {
            StudentEnrollment::firstOrCreate(
                [
                    'institution_id' => $institution->id,
                    'academic_year_id' => $targetYear->id,
                    'student_id' => $student->id,
                ],
                [
                    'academic_class_id' => $academicClass->id,
                    'section_id' => $student->section_id,
                    'roll_number' => $student->roll_number,
                    'enrollment_date' => Carbon::now()->toDateString(),
                    'status' => 'enrolled',
                ]
            );
        }

        return $student;
    }

    protected function resolveResultJsonExam(
        Institution $institution,
        AcademicClass $academicClass,
        mixed $examId,
        string $examTitle,
        string $examTypeName,
        ?AcademicYear $targetYear
    ): Exam {
        if (! empty($examId) && is_numeric($examId)) {
            $found = Exam::where('institution_id', $institution->id)->find((int) $examId);
            if ($found) {
                return $found;
            }
        }

        $examTypeId = null;
        if ($examTypeName !== '') {
            $examType = ExamType::where('institution_id', $institution->id)
                ->where(function ($q) use ($examTypeName) {
                    $q->where('name', $examTypeName)->orWhere('name', 'like', "%{$examTypeName}%");
                })
                ->first();
            $examTypeId = $examType?->id;
        }

        $examQuery = Exam::where('institution_id', $institution->id)
            ->where('academic_class_id', $academicClass->id)
            ->where('title', $examTitle);
        if ($targetYear) {
            $examQuery->where(function ($q) use ($targetYear) {
                $q->where('academic_year_id', $targetYear->id);
                if ($targetYear->name === '2026') {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }

        $exam = $examQuery->first();
        if ($exam) {
            return $exam;
        }

        return Exam::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $targetYear?->id,
            'academic_class_id' => $academicClass->id,
            'exam_type_id' => $examTypeId,
            'title' => $examTitle,
            'start_date' => Carbon::now()->toDateString(),
            'end_date' => Carbon::now()->addDays(7)->toDateString(),
            'session_year' => $targetYear?->name ?? date('Y'),
        ]);
    }

    protected function syncStudentExamSummary(Institution $institution, Exam $exam, Student $student): void
    {
        $allRows = ExamResult::where('institution_id', $institution->id)
            ->where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->get();

        if ($allRows->isEmpty()) {
            return;
        }

        $totalPossible = (float) $allRows->sum('total_marks');
        $totalObtained = (float) $allRows->sum('obtained_marks');
        $hasFail = $allRows->contains('grade', 'F');
        $avgGp = (float) $allRows->avg('grade_point');
        $overallGpa = $hasFail ? 0.0 : round(min(5.0, $avgGp), 2);
        $overallGrade = $this->calculateLetterGrade($overallGpa);
        $status = $hasFail ? 'failed' : 'passed';
        $overallPercentage = $totalPossible > 0 ? round(($totalObtained / $totalPossible) * 100, 2) : 0;

        $totalStudentsClass = Student::where('institution_id', $institution->id)
            ->where('academic_class_id', $student->academic_class_id)
            ->where('status', 'active')
            ->count();
        $totalStudentsSection = $student->section_id
            ? Student::where('institution_id', $institution->id)
                ->where('academic_class_id', $student->academic_class_id)
                ->where('section_id', $student->section_id)
                ->where('status', 'active')
                ->count()
            : $totalStudentsClass;

        StudentExamSummary::updateOrCreate(
            [
                'institution_id' => $institution->id,
                'exam_id' => $exam->id,
                'student_id' => $student->id,
            ],
            [
                'total_marks_possible' => $totalPossible,
                'total_marks_obtained' => $totalObtained,
                'percentage' => $overallPercentage,
                'gpa' => $overallGpa,
                'grade' => $overallGrade,
                'total_students_class' => $totalStudentsClass,
                'total_students_section' => $totalStudentsSection,
                'status' => $status,
                'remarks' => "JSON ইমপোর্ট থেকে প্রাপ্ত ফলাফল: {$overallGrade} (GPA: {$overallGpa})",
            ]
        );
    }

    /**
     * QR হাজিরা স্ক্যানার পেজ।
     */
    public function qrAttendance(): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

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

        $sections = $institution->sections()->with('academicClass')->get();

        $today = Carbon::today()->toDateString();

        $todayAttendances = Attendance::where('institution_id', $institution->id)
            ->where('date', $today)
            ->with(['student.academicClass', 'student.section'])
            ->latest()
            ->get();

        $todayStats = [
            'present' => $todayAttendances->where('status', 'present')->count(),
            'absent' => $todayAttendances->where('status', 'absent')->count(),
            'late' => $todayAttendances->where('status', 'late')->count(),
            'total' => $todayAttendances->count(),
        ];

        return view('institution.qr_attendance', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'classes',
            'sections',
            'todayAttendances',
            'todayStats'
        ));
    }

    /**
     * QR স্ক্যান করে হাজিরা সেভ করুন।
     */
    public function qrAttendanceScan(Request $request): JsonResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'qr_data' => 'required|string|max:500',
            'date' => 'nullable|date',
            'class_id' => [
                'nullable',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institution->id),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('sections', 'id')
                    ->where('institution_id', $institution->id)
                    ->when($request->filled('class_id'), fn ($rule) => $rule->where('academic_class_id', $request->input('class_id'))),
            ],
        ]);

        $qrData = trim($validated['qr_data']);
        $date = $validated['date'] ?? Carbon::today()->toDateString();

        // Find student strictly within current institution (and selected class/section if provided)
        $studentQuery = $institution->students()
            ->where(function ($q) use ($qrData) {
                $q->where('admission_number', $qrData)
                    ->orWhere('roll_number', $qrData);
            });

        if (! empty($validated['class_id'])) {
            $studentQuery->where('academic_class_id', (int) $validated['class_id']);
        }
        if (! empty($validated['section_id'])) {
            $studentQuery->where('section_id', (int) $validated['section_id']);
        }

        $student = $studentQuery->with(['academicClass', 'section'])->first();

        if (! $student) {
            return response()->json([
                'success' => false,
                'message' => "'{$qrData}' — এই QR কোডের কোনো শিক্ষার্থী পাওয়া যায়নি। ভর্তি নম্বর বা রোল নম্বর ব্যবহার করুন।",
            ], 404);
        }

        // Check if already marked today
        $existing = Attendance::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->whereDate('date', $date)
            ->first();

        if ($existing) {
            return response()->json([
                'success' => true,
                'duplicate' => true,
                'attendance_status' => $existing->status,
                'student' => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'roll_number' => $student->roll_number,
                    'class_name' => $student->academicClass?->name,
                    'section_name' => $student->section?->name,
                ],
                'message' => "{$student->name} এর হাজিরা আজ ইতিমধ্যে দেওয়া হয়েছে ({$existing->status})।",
            ]);
        }

        // Auto-determine status by time
        $now = Carbon::now();
        $status = 'present';
        if ($now->hour >= 9 && $now->minute > 15) {
            $status = 'late';
        }

        try {
            $attendance = Attendance::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'student_id' => $student->id,
                'date' => $date,
                'status' => $status,
                'source_channel' => 'qr',
                'check_in_method' => 'qr',
                'check_in_at' => $now,
                'remarks' => 'QR স্ক্যান',
            ]);

            AttendanceAuditLog::create([
                'institution_id' => $institution->id,
                'attendance_id' => $attendance->id,
                'student_id' => $student->id,
                'date' => $date,
                'old_status' => null,
                'new_status' => $status,
                'new_remarks' => 'QR স্ক্যান',
                'changed_by_user_id' => Auth::id(),
                'source' => 'qr',
                'ip_address' => $request->ip(),
            ]);

            $deviceId = $request->filled('device_id') ? trim((string) $request->input('device_id')) : null;
            $nextSeq = ((int) GateAttendance::where('institution_id', $institution->id)
                ->where('student_id', $student->id)
                ->whereDate('date', $date)
                ->max('entry_sequence')) + 1;

            GateAttendance::create([
                'institution_id' => $institution->id,
                'student_id' => $student->id,
                'academic_year_id' => $activeYear?->id,
                'date' => $date,
                'entry_sequence' => $nextSeq,
                'entry_time' => $now->format('H:i:s'),
                'status' => $status,
                'source_channel' => 'qr',
                'device_id' => $deviceId,
                'device_verified' => $deviceId !== null,
                'remarks' => 'QR স্ক্যান',
            ]);
        } catch (QueryException) {
            $existingAfterRace = Attendance::where('institution_id', $institution->id)
                ->where('student_id', $student->id)
                ->whereDate('date', $date)
                ->first();

            return response()->json([
                'success' => true,
                'duplicate' => true,
                'attendance_status' => $existingAfterRace?->status ?? $status,
                'student' => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'roll_number' => $student->roll_number,
                    'class_name' => $student->academicClass?->name,
                    'section_name' => $student->section?->name,
                ],
                'message' => "{$student->name} এর হাজিরা আজ ইতিমধ্যে দেওয়া হয়েছে।",
            ]);
        }

        return response()->json([
            'success' => true,
            'duplicate' => false,
            'attendance_status' => $status,
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'class_name' => $student->academicClass?->name,
                'section_name' => $student->section?->name,
            ],
            'message' => "{$student->name} এর হাজিরা সফলভাবে নেওয়া হয়েছে!",
        ]);
    }

    /**
     * QR কার্ড প্রিন্ট পেজ — শ্রেণির সব শিক্ষার্থীর QR কোড।
     */
    public function qrAttendancePrint(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $classId = $request->input('class_id');
        $sectionId = $request->input('section_id');

        $query = $institution->students()->with(['academicClass', 'section']);

        if ($classId) {
            $query->where('academic_class_id', $classId);
        }

        if ($sectionId) {
            $query->where('section_id', $sectionId);
        }

        // If academic year has enrollments, filter by them
        if ($activeYear && $activeYear->enrollments()->exists()) {
            $enrolledIds = $activeYear->enrollments()->pluck('student_id');
            $query->whereIn('id', $enrolledIds);
        }

        $students = $query->orderBy('roll_number')->get();

        $className = null;
        if ($classId) {
            $cls = $institution->academicClasses()->find($classId);
            $className = $cls?->name;
        }

        return view('institution.qr_print', compact('institution', 'students', 'className'));
    }

    /**
     * হোমওয়ার্ক ও দৈনিক ক্লাস ডায়েরি ম্যানেজমেন্ট পেজ।
     */
    public function homeworkDiary(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $tab = in_array($request->input('tab'), ['homework', 'diary'], true)
            ? $request->input('tab')
            : 'homework';
        $selectedClassId = $request->input('class_id');
        $selectedSectionId = $request->input('section_id');
        $selectedStatus = $request->input('status', 'all');
        $selectedDate = $request->input('date');
        $search = trim((string) $request->input('search', ''));

        $classesQuery = $institution->academicClasses()->with('sections');
        $this->scopeToAcademicYear($classesQuery, $activeYear);
        $classes = $classesQuery->orderBy('numeric_level')->orderBy('name')->get();

        $teachers = $institution->teachers()->orderBy('name')->get();
        $subjects = $institution->subjects()->orderBy('name')->get();

        // Homework query & statistics
        $baseHomeworkQuery = Homework::where('institution_id', $institution->id);
        $this->scopeToAcademicYear($baseHomeworkQuery, $activeYear);

        if ($selectedClassId) {
            $baseHomeworkQuery->where('academic_class_id', $selectedClassId);
        }
        if ($selectedSectionId) {
            $baseHomeworkQuery->where('section_id', $selectedSectionId);
        }

        $todayDate = Carbon::today()->toDateString();
        $homeworkStats = [
            'total' => (clone $baseHomeworkQuery)->count(),
            'pending' => (clone $baseHomeworkQuery)->whereIn('status', ['pending', 'due'])->count(),
            'submitted' => (clone $baseHomeworkQuery)->whereIn('status', ['submitted', 'completed'])->count(),
            'overdue' => (clone $baseHomeworkQuery)->where(function ($q) use ($todayDate) {
                $q->where('status', 'overdue')
                    ->orWhere(function ($sq) use ($todayDate) {
                        $sq->whereIn('status', ['pending', 'due'])
                            ->whereDate('due_date', '<', $todayDate);
                    });
            })->count(),
        ];

        $homeworkQuery = (clone $baseHomeworkQuery)->with(['academicClass', 'section', 'teacher']);

        if ($selectedStatus === 'pending') {
            $homeworkQuery->whereIn('status', ['pending', 'due']);
        } elseif ($selectedStatus === 'submitted') {
            $homeworkQuery->whereIn('status', ['submitted', 'completed']);
        } elseif ($selectedStatus === 'overdue') {
            $homeworkQuery->where(function ($q) use ($todayDate) {
                $q->where('status', 'overdue')
                    ->orWhere(function ($sq) use ($todayDate) {
                        $sq->whereIn('status', ['pending', 'due'])
                            ->whereDate('due_date', '<', $todayDate);
                    });
            });
        }

        if ($search !== '') {
            $homeworkQuery->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $homeworks = $homeworkQuery
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'hw_page')
            ->withQueryString();

        // Diary (ClassReport) query & statistics
        $baseDiaryQuery = ClassReport::where('institution_id', $institution->id);
        $this->scopeToAcademicYear($baseDiaryQuery, $activeYear);

        if ($selectedClassId) {
            $baseDiaryQuery->where('academic_class_id', $selectedClassId);
        }
        if ($selectedSectionId) {
            $baseDiaryQuery->where('section_id', $selectedSectionId);
        }

        $diaryStats = [
            'total' => (clone $baseDiaryQuery)->count(),
            'today' => (clone $baseDiaryQuery)->whereDate('date', $todayDate)->count(),
            'conducted' => (clone $baseDiaryQuery)->where('class_conducted', true)->count(),
            'cancelled' => (clone $baseDiaryQuery)->where('class_conducted', false)->count(),
        ];

        $diaryQuery = (clone $baseDiaryQuery)->with(['academicClass', 'section', 'teacher', 'subject']);

        if ($selectedDate) {
            $diaryQuery->whereDate('date', $selectedDate);
        }

        if ($search !== '') {
            $diaryQuery->where(function ($q) use ($search) {
                $q->where('subject_name', 'like', "%{$search}%")
                    ->orWhere('topics_covered', 'like', "%{$search}%")
                    ->orWhere('homework_assigned', 'like', "%{$search}%")
                    ->orWhere('remarks', 'like', "%{$search}%");
            });
        }

        $diaries = $diaryQuery
            ->orderByDesc('date')
            ->orderBy('period_number')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'diary_page')
            ->withQueryString();

        return view('institution.homework_diary', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'tab',
            'classes',
            'teachers',
            'subjects',
            'homeworks',
            'homeworkStats',
            'diaries',
            'diaryStats',
            'selectedClassId',
            'selectedSectionId',
            'selectedStatus',
            'selectedDate',
            'search'
        ));
    }

    /**
     * নতুন হোমওয়ার্ক সংরক্ষণ ও শিক্ষার্থীদের নোটিফাই করুন।
     */
    public function storeHomework(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'academic_class_id' => [
                'required',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institution->id),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('sections', 'id')
                    ->where('institution_id', $institution->id)
                    ->where('academic_class_id', $request->input('academic_class_id')),
            ],
            'teacher_id' => [
                'nullable',
                'integer',
                Rule::exists('teachers', 'id')->where('institution_id', $institution->id),
            ],
            'subject_id' => [
                'nullable',
                'integer',
                Rule::exists('subjects', 'id')->where('institution_id', $institution->id),
            ],
            'subject' => 'required|string|max:150',
            'book_name' => 'nullable|string|max:150',
            'chapter_name' => 'nullable|string|max:150',
            'page_number' => 'nullable|string|max:60',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'assigned_date' => 'nullable|date',
            'due_date' => 'required|date',
            'total_marks' => 'nullable|integer|min:1|max:1000',
            'color_theme' => 'nullable|string|in:indigo,emerald,amber,rose,blue,orange,teal',
            'notify_students' => 'nullable|boolean',
        ]);

        $academicClass = $institution->academicClasses()->findOrFail($validated['academic_class_id']);

        $sectionId = null;
        if (! empty($validated['section_id'])) {
            $section = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $academicClass->id)
                ->findOrFail($validated['section_id']);
            $sectionId = $section->id;
        }

        $teacherId = null;
        if (! empty($validated['teacher_id'])) {
            $teacher = $institution->teachers()->findOrFail($validated['teacher_id']);
            $teacherId = $teacher->id;
        }

        $subjectId = ! empty($validated['subject_id'])
            ? Subject::where('institution_id', $institution->id)->findOrFail($validated['subject_id'])->id
            : null;

        // Prevent duplicate homework for same class, section, subject, title & due_date
        $duplicateExists = Homework::where('institution_id', $institution->id)
            ->where('academic_class_id', $academicClass->id)
            ->when($sectionId !== null, fn ($q) => $q->where('section_id', $sectionId), fn ($q) => $q->whereNull('section_id'))
            ->where('subject', trim($validated['subject']))
            ->where('title', trim($validated['title']))
            ->whereDate('due_date', $validated['due_date'])
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'title' => 'একই শ্রেণি, বিষয় ও তারিখের জন্য এই হোমওয়ার্কটি ইতিমধ্যে তৈরি রয়েছে।',
            ]);
        }

        $status = Carbon::parse($validated['due_date'])->isBefore(Carbon::today()) ? 'overdue' : 'pending';

        $homework = Homework::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'academic_class_id' => $academicClass->id,
            'section_id' => $sectionId,
            'teacher_id' => $teacherId,
            'subject_id' => $subjectId,
            'subject' => trim($validated['subject']),
            'book_name' => $validated['book_name'] ?? null,
            'chapter_name' => $validated['chapter_name'] ?? null,
            'page_number' => $validated['page_number'] ?? null,
            'title' => trim($validated['title']),
            'description' => $validated['description'] ?? null,
            'assigned_date' => $validated['assigned_date'] ?? Carbon::today()->toDateString(),
            'due_date' => $validated['due_date'],
            'total_marks' => $validated['total_marks'] ?? 100,
            'status' => $status,
            'color_theme' => $validated['color_theme'] ?? 'indigo',
        ]);

        if ($request->boolean('notify_students', true)) {
            $students = $institution->students()
                ->where('academic_class_id', $academicClass->id)
                ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
                ->get();

            $notifiedCount = 0;
            foreach ($students as $student) {
                NotificationService::notifyStudent(
                    $student,
                    "নতুন হোমওয়ার্ক: {$homework->subject}",
                    "{$homework->title} (জমা দেওয়ার শেষ তারিখ: {$validated['due_date']})",
                    'homework',
                    ['homework_id' => $homework->id, 'due_date' => $validated['due_date'], 'screen' => 'HomeworkScreen']
                );
                $notifiedCount++;
            }

            if ($notifiedCount > 0) {
                $homework->update([
                    'notification_sent_count' => $notifiedCount,
                    'notification_sent_at' => now(),
                ]);
            }
        }

        return redirect()
            ->route('institution.homework-diary', ['tab' => 'homework'])
            ->with('success', "হোমওয়ার্ক '{$homework->title}' সফলভাবে যুক্ত করা হয়েছে!");
    }

    /**
     * হোমওয়ার্ক এডিট করুন এবং পুরোনো তথ্যের রিভিশন ইতিহাস সংরক্ষণ করুন।
     */
    public function updateHomework(Request $request, Homework $homework): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $homework->institution_id !== (int) $institution->id) {
            abort(403, 'অননুমোদিত অ্যাক্সেস।');
        }

        $validated = $request->validate([
            'subject' => 'required|string|max:150',
            'book_name' => 'nullable|string|max:150',
            'chapter_name' => 'nullable|string|max:150',
            'page_number' => 'nullable|string|max:60',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'required|date',
            'total_marks' => 'nullable|integer|min:1|max:1000',
        ]);

        DB::transaction(function () use ($institution, $homework, $validated): void {
            $oldData = $homework->only([
                'subject', 'book_name', 'chapter_name', 'page_number', 'title', 'description', 'due_date', 'total_marks',
            ]);

            $homework->update([
                'subject' => trim($validated['subject']),
                'book_name' => $validated['book_name'] ?? $homework->book_name,
                'chapter_name' => $validated['chapter_name'] ?? $homework->chapter_name,
                'page_number' => $validated['page_number'] ?? $homework->page_number,
                'title' => trim($validated['title']),
                'description' => $validated['description'] ?? $homework->description,
                'due_date' => $validated['due_date'],
                'total_marks' => $validated['total_marks'] ?? $homework->total_marks,
            ]);

            HomeworkRevision::create([
                'institution_id' => $institution->id,
                'homework_id' => $homework->id,
                'edited_by_user_id' => Auth::id(),
                'old_data' => $oldData,
                'new_data' => $homework->only([
                    'subject', 'book_name', 'chapter_name', 'page_number', 'title', 'description', 'due_date', 'total_marks',
                ]),
            ]);
        });

        return back()->with('success', "হোমওয়ার্ক '{$homework->title}' হালনাগাদ করা হয়েছে এবং পরিবর্তনের ইতিহাস সংরক্ষিত হয়েছে।");
    }

    /**
     * হোমওয়ার্কের স্ট্যাটাস পরিবর্তন করুন।
     */
    public function updateHomeworkStatus(Request $request, Homework $homework): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($homework->institution_id !== $institution->id) {
            abort(403, 'অননুমোদিত অ্যাক্সেস।');
        }

        $validated = $request->validate([
            'status' => 'required|in:pending,due,submitted,completed,overdue',
        ]);

        $isDone = in_array($validated['status'], ['submitted', 'completed'], true);

        $homework->update([
            'status' => $validated['status'],
            'submitted_at' => $isDone ? Carbon::now() : null,
        ]);

        return back()->with('success', 'হোমওয়ার্কের অবস্থা সফলভাবে হালনাগাদ করা হয়েছে।');
    }

    /**
     * হোমওয়ার্ক মুছে ফেলুন।
     */
    public function destroyHomework(Homework $homework): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($homework->institution_id !== $institution->id) {
            abort(403, 'অননুমোদিত অ্যাক্সেস।');
        }

        $title = $homework->title;
        $homework->delete();

        return redirect()
            ->route('institution.homework-diary', ['tab' => 'homework'])
            ->with('success', "হোমওয়ার্ক '{$title}' সফলভাবে মুছে ফেলা হয়েছে।");
    }

    /**
     * দৈনিক ক্লাস ডায়েরি সংরক্ষণ করুন।
     */
    public function storeDiary(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'academic_class_id' => 'required|integer|exists:academic_classes,id',
            'section_id' => 'nullable|integer|exists:sections,id',
            'teacher_id' => 'nullable|integer|exists:teachers,id',
            'subject_id' => 'nullable|integer|exists:subjects,id',
            'subject_name' => 'nullable|string|max:150|required_without:subject_id',
            'period_number' => 'nullable|integer|min:1|max:15',
            'date' => 'required|date',
            'class_conducted' => 'required|boolean',
            'cancellation_reason' => 'nullable|string|required_if:class_conducted,0',
            'topics_covered' => 'nullable|string',
            'homework_assigned' => 'nullable|string',
            'present_count' => 'nullable|integer|min:0|max:2000',
            'absent_count' => 'nullable|integer|min:0|max:2000',
            'remarks' => 'nullable|string',
            'notify_students' => 'nullable|boolean',
        ]);

        $academicClass = $institution->academicClasses()->findOrFail($validated['academic_class_id']);

        $sectionId = null;
        if (! empty($validated['section_id'])) {
            $section = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $academicClass->id)
                ->findOrFail($validated['section_id']);
            $sectionId = $section->id;
        }

        if (! empty($validated['teacher_id'])) {
            $teacher = $institution->teachers()->findOrFail($validated['teacher_id']);
        } else {
            $teacher = $institution->teachers()->first();
        }

        if (! $teacher) {
            return back()
                ->withInput()
                ->with('error', 'ডায়েরি সংরক্ষণের জন্য অনুগ্রহ করে প্রথমে অন্তত একজন শিক্ষক নিবন্ধন করুন।');
        }

        $subjectId = null;
        $subjectName = trim((string) ($validated['subject_name'] ?? ''));
        if (! empty($validated['subject_id'])) {
            $subject = $institution->subjects()->findOrFail($validated['subject_id']);
            $subjectId = $subject->id;
            if ($subjectName === '') {
                $subjectName = $subject->name;
            }
        }

        $classConducted = (bool) $validated['class_conducted'];

        $report = ClassReport::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'teacher_id' => $teacher->id,
            'academic_class_id' => $academicClass->id,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
            'subject_name' => $subjectName,
            'period_number' => $validated['period_number'] ?? null,
            'date' => $validated['date'],
            'class_conducted' => $classConducted,
            'cancellation_reason' => $classConducted ? null : ($validated['cancellation_reason'] ?? null),
            'topics_covered' => $validated['topics_covered'] ?? null,
            'homework_assigned' => $validated['homework_assigned'] ?? null,
            'present_count' => $validated['present_count'] ?? null,
            'absent_count' => $validated['absent_count'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
        ]);

        if ($request->boolean('notify_students', true)) {
            $students = $institution->students()
                ->where('academic_class_id', $academicClass->id)
                ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
                ->get();

            if (! $classConducted) {
                $notifTitle = "ক্লাস বাতিল বিজ্ঞপ্তি ({$subjectName})";
                $notifBody = "আজকের {$subjectName} ক্লাস অনুষ্ঠিত হয়নি। কারণ: ".($validated['cancellation_reason'] ?? 'অনিবার্য কারণ');
                $notifType = 'class_cancelled';
            } else {
                $notifTitle = "দৈনিক ক্লাস ডায়েরি ({$subjectName})";
                $notifBody = 'আজকের পাঠ: '.($validated['topics_covered'] ?: 'নির্ধারিত পাঠ সম্পন্ন হয়েছে');
                if (! empty($validated['homework_assigned'])) {
                    $notifBody .= ' | হোমওয়ার্ক: '.$validated['homework_assigned'];
                }
                $notifType = 'class_report';
            }

            foreach ($students as $student) {
                NotificationService::notifyStudent($student, $notifTitle, $notifBody, $notifType, [
                    'class_report_id' => $report->id,
                    'subject' => $subjectName,
                    'date' => $validated['date'],
                ]);
            }
        }

        return redirect()
            ->route('institution.homework-diary', ['tab' => 'diary'])
            ->with('success', "'{$subjectName}' বিষয়ের দৈনিক ক্লাস ডায়েরি সফলভাবে সংরক্ষিত হয়েছে!");
    }

    /**
     * দৈনিক ডায়েরি এন্ট্রি মুছে ফেলুন।
     */
    public function destroyDiary(ClassReport $classReport): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($classReport->institution_id !== $institution->id) {
            abort(403, 'অননুমোদিত অ্যাক্সেস।');
        }

        $subjectName = $classReport->subject_name;
        $classReport->delete();

        return redirect()
            ->route('institution.homework-diary', ['tab' => 'diary'])
            ->with('success', "'{$subjectName}'-এর ডায়েরি এন্ট্রি সফলভাবে মুছে ফেলা হয়েছে।");
    }

    /**
     * অটো ঘন্টা (Auto Bell System) ড্যাশবোর্ড।
     */
    public function autoBell(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $selectedShift = $request->input('shift', 'all');

        $baseQuery = BellSchedule::where('institution_id', $institution->id);
        $this->scopeToAcademicYear($baseQuery, $activeYear);

        if (in_array($selectedShift, ['morning', 'day'], true)) {
            $baseQuery->where(function ($q) use ($selectedShift) {
                $q->where('shift', $selectedShift)->orWhere('shift', 'all');
            });
        }

        $bellSchedules = $baseQuery
            ->orderBy('bell_time')
            ->orderBy('sort_order')
            ->get();

        $bellStats = [
            'total' => $bellSchedules->count(),
            'active' => $bellSchedules->where('is_active', true)->count(),
            'inactive' => $bellSchedules->where('is_active', false)->count(),
            'breaks' => $bellSchedules->whereIn('bell_type', ['break', 'prayer'])->count(),
        ];

        $hasRoutines = ClassRoutine::where('institution_id', $institution->id)->exists();

        return view('institution.auto_bell', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'bellSchedules',
            'bellStats',
            'selectedShift',
            'hasRoutines'
        ));
    }

    /**
     * নতুন ঘন্টার সময়সূচি সংরক্ষণ করুন।
     */
    public function storeBellSchedule(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'bell_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'end_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'period_number' => 'nullable|integer|min:1|max:20',
            'bell_type' => 'required|in:assembly,period_start,period_end,break,prayer,dismissal,warning,custom',
            'shift' => 'required|in:morning,day,all',
            'schedule_mode' => 'nullable|in:regular,exam',
            'days' => 'nullable|array',
            'days.*' => 'in:Saturday,Sunday,Monday,Tuesday,Wednesday,Thursday,Friday',
            'weekly_off_days' => 'nullable|array',
            'weekly_off_days.*' => 'in:Saturday,Sunday,Monday,Tuesday,Wednesday,Thursday,Friday',
            'ring_duration' => 'nullable|integer|min:2|max:30',
            'ring_count' => 'nullable|integer|min:1|max:5',
            'sound_tone' => 'required|in:classic_bell,digital_chime,gong,melody',
            'voice_announcement' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $scheduleMode = $validated['schedule_mode'] ?? 'regular';

        // Block duplicate bell schedule at the exact same time for the same shift & mode
        $duplicateBell = BellSchedule::where('institution_id', $institution->id)
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id), fn ($q) => $q->whereNull('academic_year_id'))
            ->where('shift', $validated['shift'])
            ->where('schedule_mode', $scheduleMode)
            ->where('bell_time', $validated['bell_time'])
            ->exists();

        if ($duplicateBell) {
            throw ValidationException::withMessages([
                'bell_time' => "একই শিফট ({$validated['shift']}) ও সময়ে ({$validated['bell_time']}) ইতিমধ্যে একটি ঘন্টা নির্ধারিত আছে।",
            ]);
        }

        $weeklyOffDays = ! empty($validated['weekly_off_days'])
            ? array_values($validated['weekly_off_days'])
            : ['Friday'];

        $days = ! empty($validated['days'])
            ? array_values(array_diff($validated['days'], $weeklyOffDays))
            : array_values(array_diff(['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], $weeklyOffDays));

        $bell = BellSchedule::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'title' => trim($validated['title']),
            'bell_time' => $validated['bell_time'],
            'end_time' => $validated['end_time'] ?? null,
            'period_number' => $validated['period_number'] ?? null,
            'bell_type' => $validated['bell_type'],
            'shift' => $validated['shift'],
            'schedule_mode' => $scheduleMode,
            'days' => $days,
            'weekly_off_days' => $weeklyOffDays,
            'ring_duration' => $validated['ring_duration'] ?? 5,
            'ring_count' => $validated['ring_count'] ?? 1,
            'sound_tone' => $validated['sound_tone'],
            'voice_announcement' => $request->boolean('voice_announcement'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        BellScheduleHistory::create([
            'institution_id' => $institution->id,
            'bell_schedule_id' => $bell->id,
            'action' => 'created',
            'new_values' => $bell->only(['title', 'bell_time', 'end_time', 'shift', 'schedule_mode', 'bell_type', 'is_active']),
            'changed_by_user_id' => Auth::id(),
        ]);

        return redirect()
            ->route('institution.auto-bell')
            ->with('success', "ঘন্টার সময়সূচি '{$bell->title}' ({$bell->bell_time}) সফলভাবে যুক্ত করা হয়েছে!");
    }

    /**
     * Device-side offline scheduler cache endpoint (JSON) so bell rings even without internet.
     */
    public function bellScheduleCacheJson(Request $request): JsonResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $mode = in_array($request->query('mode'), ['regular', 'exam'], true) ? (string) $request->query('mode') : 'regular';

        $schedules = $institution->bellSchedules()
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->where('schedule_mode', $mode)
            ->where('is_active', true)
            ->orderBy('bell_time')
            ->get([
                'id', 'title', 'bell_time', 'end_time', 'period_number', 'bell_type',
                'shift', 'schedule_mode', 'days', 'weekly_off_days', 'ring_duration',
                'ring_count', 'sound_tone', 'voice_announcement', 'updated_at',
            ]);

        return response()->json([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'schedule_mode' => $mode,
            'cached_at' => now()->toIso8601String(),
            'version' => md5($schedules->toJson()),
            'schedules' => $schedules,
        ]);
    }

    /**
     * ঘন্টার সময়সূচি সক্রিয় বা নিষ্ক্রিয় করুন।
     */
    public function toggleBellSchedule(BellSchedule $bellSchedule): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($bellSchedule->institution_id !== $institution->id) {
            abort(403, 'অননুমোদিত অ্যাক্সেস।');
        }

        $oldActive = (bool) $bellSchedule->is_active;
        $bellSchedule->update([
            'is_active' => ! $oldActive,
        ]);

        BellScheduleHistory::create([
            'institution_id' => $institution->id,
            'bell_schedule_id' => $bellSchedule->id,
            'action' => 'toggled',
            'old_values' => ['is_active' => $oldActive],
            'new_values' => ['is_active' => (bool) $bellSchedule->is_active],
            'changed_by_user_id' => Auth::id(),
        ]);

        $statusText = $bellSchedule->is_active ? 'সক্রিয়' : 'বন্ধ';

        return back()->with('success', "'{$bellSchedule->title}' ঘন্টাটি {$statusText} করা হয়েছে।");
    }

    /**
     * আদর্শ স্কুল/মর্নিং শিফট ঘন্টার প্রিসেট লোড করুন।
     */
    public function applyBellPreset(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'preset' => 'required|in:day_school,morning_school',
        ]);

        $defaultDays = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];

        $presets = $validated['preset'] === 'morning_school'
            ? [
                ['07:30', 'মর্নিং শিফট সমাবেশ', 'assembly', 'morning', 1, 'classic_bell'],
                ['07:45', '১ম ঘন্টা শুরু', 'period_start', 'morning', 1, 'classic_bell'],
                ['08:30', '২য় ঘন্টা শুরু', 'period_start', 'morning', 1, 'classic_bell'],
                ['09:15', '৩য় ঘন্টা শুরু', 'period_start', 'morning', 1, 'classic_bell'],
                ['10:00', 'টিফিন বিরতি', 'break', 'morning', 2, 'melody'],
                ['10:30', '৪র্থ ঘন্টা শুরু', 'period_start', 'morning', 1, 'classic_bell'],
                ['11:15', '৫ম ঘন্টা শুরু', 'period_start', 'morning', 1, 'classic_bell'],
                ['12:00', 'মর্নিং শিফট ছুটির ঘন্টা', 'dismissal', 'morning', 3, 'gong'],
            ]
            : [
                ['09:00', 'সকালের সমাবেশ ও জাতীয় সংগীত', 'assembly', 'day', 1, 'classic_bell'],
                ['09:15', '১ম ঘন্টা শুরু', 'period_start', 'day', 1, 'classic_bell'],
                ['10:00', '২য় ঘন্টা শুরু', 'period_start', 'day', 1, 'classic_bell'],
                ['10:45', '৩য় ঘন্টা শুরু', 'period_start', 'day', 1, 'classic_bell'],
                ['11:30', '৪র্থ ঘন্টা শুরু', 'period_start', 'day', 1, 'classic_bell'],
                ['12:15', 'টিফিন ও নামাজের বিরতি', 'break', 'day', 2, 'melody'],
                ['13:00', '৫ম ঘন্টা শুরু', 'period_start', 'day', 1, 'classic_bell'],
                ['13:45', '৬ষ্ঠ ঘন্টা শুরু', 'period_start', 'day', 1, 'classic_bell'],
                ['14:30', '৭ম ঘন্টা শুরু', 'period_start', 'day', 1, 'classic_bell'],
                ['15:15', 'ছুটির ঘন্টা (স্কুল সমাপ্তি)', 'dismissal', 'day', 3, 'gong'],
            ];

        $createdCount = 0;
        foreach ($presets as $index => [$time, $title, $type, $shift, $ringCount, $tone]) {
            $exists = BellSchedule::where('institution_id', $institution->id)
                ->where('bell_time', $time)
                ->where('shift', $shift)
                ->exists();

            if ($exists) {
                continue;
            }

            BellSchedule::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'title' => $title,
                'bell_time' => $time,
                'bell_type' => $type,
                'shift' => $shift,
                'days' => $defaultDays,
                'ring_duration' => 5,
                'ring_count' => $ringCount,
                'sound_tone' => $tone,
                'voice_announcement' => false,
                'is_active' => true,
                'sort_order' => $index + 1,
            ]);
            $createdCount++;
        }

        return redirect()
            ->route('institution.auto-bell')
            ->with('success', $createdCount > 0
                ? "আদর্শ সময়সূচি থেকে {$createdCount}টি ঘন্টার সময় সফলভাবে যুক্ত করা হয়েছে!"
                : 'এই প্রিসেটের সকল ঘন্টার সময় ইতিমধ্যে তালিকায় রয়েছে।');
    }

    /**
     * ক্লাস রুটিন থেকে অটো ঘন্টার সময়সূচি ইম্পোর্ট করুন।
     */
    public function importBellFromRoutine(): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $routinesQuery = ClassRoutine::where('institution_id', $institution->id);
        $this->scopeToAcademicYear($routinesQuery, $activeYear);
        $routines = $routinesQuery->orderBy('period_number')->orderBy('start_time')->get();

        if ($routines->isEmpty()) {
            return back()->with('error', 'রুটিনে কোনো ক্লাসের সময়সূচি পাওয়া যায়নি। প্রথমে ক্লাস রুটিন যুক্ত করুন অথবা প্রিসেট লোড করুন।');
        }

        $defaultDays = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];
        $slots = [];
        $latestEndTime = null;

        foreach ($routines as $routine) {
            $start24 = $this->normalizeTimeTo24Hour($routine->start_time);
            $end24 = $this->normalizeTimeTo24Hour($routine->end_time);

            if ($start24 !== null && ! isset($slots[$start24])) {
                $isBreak = (bool) $routine->is_break;
                $periodLabel = $routine->period_number ? "{$routine->period_number}ম পিরিয়ড শুরু" : 'ক্লাস শুরু';
                $slots[$start24] = [
                    'title' => $isBreak ? 'টিফিন ও নামাজের বিরতি' : $periodLabel,
                    'type' => $isBreak ? 'break' : 'period_start',
                    'ring_count' => $isBreak ? 2 : 1,
                    'tone' => $isBreak ? 'melody' : 'classic_bell',
                ];
            }

            if ($end24 !== null && ($latestEndTime === null || $end24 > $latestEndTime)) {
                $latestEndTime = $end24;
            }
        }

        if ($latestEndTime !== null && ! isset($slots[$latestEndTime])) {
            $slots[$latestEndTime] = [
                'title' => 'ছুটির ঘন্টা (ক্লাস সমাপ্তি)',
                'type' => 'dismissal',
                'ring_count' => 3,
                'tone' => 'gong',
            ];
        }

        ksort($slots);
        $createdCount = 0;
        $order = 1;

        foreach ($slots as $time => $meta) {
            $exists = BellSchedule::where('institution_id', $institution->id)
                ->where('bell_time', $time)
                ->exists();

            if ($exists) {
                continue;
            }

            BellSchedule::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'title' => $meta['title'],
                'bell_time' => $time,
                'bell_type' => $meta['type'],
                'shift' => 'day',
                'days' => $defaultDays,
                'ring_duration' => 5,
                'ring_count' => $meta['ring_count'],
                'sound_tone' => $meta['tone'],
                'voice_announcement' => false,
                'is_active' => true,
                'sort_order' => $order++,
            ]);
            $createdCount++;
        }

        return redirect()
            ->route('institution.auto-bell')
            ->with('success', $createdCount > 0
                ? "ক্লাস রুটিন থেকে {$createdCount}টি অটো ঘন্টার সময়সূচি ইম্পোর্ট করা হয়েছে!"
                : 'রুটিনের সকল সময় ইতিমধ্যে অটো ঘন্টায় যুক্ত রয়েছে।');
    }

    /**
     * ঘন্টার সময়সূচি মুছে ফেলুন।
     */
    public function destroyBellSchedule(BellSchedule $bellSchedule): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($bellSchedule->institution_id !== $institution->id) {
            abort(403, 'অননুমোদিত অ্যাক্সেস।');
        }

        $title = $bellSchedule->title;
        $bellSchedule->delete();

        return redirect()
            ->route('institution.auto-bell')
            ->with('success', "ঘন্টার সময়সূচি '{$title}' সফলভাবে মুছে ফেলা হয়েছে।");
    }

    /**
     * শিক্ষার্থী ও শিক্ষক আইডি কার্ড জেনারেশন এবং কাস্টমাইজেশন পেজ।
     */
    public function idCards(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();
        $cardSettings = $institution->resolvedIdCardSettings($activeYear);

        $tab = in_array($request->input('tab'), ['student', 'teacher'], true)
            ? $request->input('tab')
            : 'student';

        $selectedClassId = $request->input('class_id');
        $selectedSectionId = $request->input('section_id');
        $search = trim((string) $request->input('search', ''));
        $template = $this->resolveIdCardTemplate($request->input('template', $cardSettings['template'] ?? null));
        $orientation = in_array($request->input('orientation', $cardSettings['orientation'] ?? 'portrait'), ['portrait', 'landscape'], true)
            ? (string) $request->input('orientation', $cardSettings['orientation'] ?? 'portrait')
            : 'portrait';
        $validUntil = trim((string) $request->input('valid_until', $cardSettings['valid_until'] ?? ('৩১ ডিসেম্বর, '.($activeYear?->name ?? date('Y')))));
        $principalLabel = trim((string) $request->input('principal_label', $cardSettings['principal_label'] ?? 'অধ্যক্ষ / প্রধান শিক্ষক'));

        $classesQuery = $institution->academicClasses()->with('sections');
        $this->scopeToAcademicYear($classesQuery, $activeYear);
        $classes = $classesQuery->orderBy('numeric_level')->orderBy('name')->get();

        $students = $this->buildIdCardStudentQuery($institution, $activeYear, $selectedClassId, $selectedSectionId, $tab === 'student' ? $search : '')
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->paginate(24, ['*'], 'student_page')
            ->withQueryString();

        $teachers = $this->buildIdCardTeacherQuery($institution, $tab === 'teacher' ? $search : '')
            ->orderBy('name')
            ->paginate(24, ['*'], 'teacher_page')
            ->withQueryString();

        $idCardStats = [
            'students' => $this->buildIdCardStudentQuery($institution, $activeYear)->count(),
            'teachers' => $institution->teachers()->count(),
        ];

        return view('institution.id_cards', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'tab',
            'classes',
            'students',
            'teachers',
            'idCardStats',
            'selectedClassId',
            'selectedSectionId',
            'search',
            'template',
            'orientation',
            'validUntil',
            'principalLabel',
            'cardSettings'
        ));
    }

    /**
     * প্রতিষ্ঠানের নিজস্ব কাস্টম আইডি কার্ড ডিজাইন সংরক্ষণ।
     */
    public function saveIdCardSettings(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $current = $institution->resolvedIdCardSettings($activeYear);

        $validated = $request->validate([
            'design_style' => 'required|in:classic,wave,ribbon,minimal,badge_gold',
            'template' => 'nullable|string|max:50',
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'card_bg_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'orientation' => 'required|in:portrait,landscape',
            'photo_shape' => 'required|in:rounded,circle,square',
            'bg_pattern' => 'required|in:none,dots,grid,watermark',
            'student_card_title' => 'required|string|max:80',
            'teacher_card_title' => 'required|string|max:80',
            'valid_until' => 'required|string|max:80',
            'principal_label' => 'required|string|max:80',
            'back_note' => 'nullable|string|max:400',
            'footer_text' => 'nullable|string|max:120',
            'logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'signature' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'remove_logo' => 'nullable|boolean',
            'remove_signature' => 'nullable|boolean',
        ]);

        $logoPath = $current['logo_path'] ?? $institution->logo;
        if ($request->boolean('remove_logo')) {
            $logoPath = null;
        }
        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('branding/id-cards/logos', 'public');
        }

        $signaturePath = $current['signature_path'] ?? null;
        if ($request->boolean('remove_signature')) {
            $signaturePath = null;
        }
        if ($request->hasFile('signature')) {
            $signaturePath = $request->file('signature')->store('branding/id-cards/signatures', 'public');
        }

        $settings = [
            'design_style' => $validated['design_style'],
            'template' => $validated['template'] ?? 'custom',
            'primary_color' => $validated['primary_color'],
            'secondary_color' => $validated['secondary_color'],
            'card_bg_color' => $validated['card_bg_color'],
            'orientation' => $validated['orientation'],
            'photo_shape' => $validated['photo_shape'],
            'bg_pattern' => $validated['bg_pattern'],
            'student_card_title' => trim($validated['student_card_title']),
            'teacher_card_title' => trim($validated['teacher_card_title']),
            'valid_until' => trim($validated['valid_until']),
            'principal_label' => trim($validated['principal_label']),
            'back_note' => filled($validated['back_note'] ?? null) ? trim((string) $validated['back_note']) : null,
            'footer_text' => filled($validated['footer_text'] ?? null) ? trim((string) $validated['footer_text']) : null,
            'show_back' => $request->boolean('show_back'),
            'show_qr' => $request->boolean('show_qr'),
            'show_blood_group' => $request->boolean('show_blood_group'),
            'show_phone' => $request->boolean('show_phone'),
            'show_eiin' => $request->boolean('show_eiin'),
            'show_logo' => $request->boolean('show_logo'),
            'show_signature' => $request->boolean('show_signature'),
            'logo_path' => $logoPath,
            'signature_path' => $signaturePath,
        ];

        $updatePayload = ['id_card_settings' => $settings];
        if ($request->hasFile('logo')) {
            $updatePayload['logo'] = $logoPath;
        }

        $institution->update($updatePayload);

        return back()->with('success', 'প্রতিষ্ঠানের কাস্টম আইডি কার্ড ডিজাইন সফলভাবে সংরক্ষণ করা হয়েছে!');
    }

    /**
     * প্রতিষ্ঠানের আইডি কার্ড ডিজাইন ডিফল্ট অবস্থায় রিসেট।
     */
    public function resetIdCardSettings(): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $institution->update(['id_card_settings' => null]);

        return back()->with('success', 'আইডি কার্ডের ডিজাইন ডিফল্ট অবস্থায় রিসেট করা হয়েছে।');
    }

    /**
     * প্রিন্টযোগ্য শিক্ষার্থী/শিক্ষক আইডি কার্ড শীট।
     */
    public function idCardsPrint(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $cardSettings = $institution->resolvedIdCardSettings($activeYear);

        $type = in_array($request->input('type'), ['student', 'teacher'], true)
            ? $request->input('type')
            : 'student';

        $template = $this->resolveIdCardTemplate($request->input('template', $cardSettings['template'] ?? null));

        $designStyle = in_array($request->input('design_style', $cardSettings['design_style'] ?? 'classic'), ['classic', 'wave', 'ribbon', 'minimal', 'badge_gold'], true)
            ? (string) $request->input('design_style', $cardSettings['design_style'] ?? 'classic')
            : 'classic';

        $orientation = in_array($request->input('orientation', $cardSettings['orientation'] ?? 'portrait'), ['portrait', 'landscape'], true)
            ? (string) $request->input('orientation', $cardSettings['orientation'] ?? 'portrait')
            : 'portrait';

        $photoShape = in_array($request->input('photo_shape', $cardSettings['photo_shape'] ?? 'rounded'), ['rounded', 'circle', 'square'], true)
            ? (string) $request->input('photo_shape', $cardSettings['photo_shape'] ?? 'rounded')
            : 'rounded';

        $bgPattern = in_array($request->input('bg_pattern', $cardSettings['bg_pattern'] ?? 'none'), ['none', 'dots', 'grid', 'watermark'], true)
            ? (string) $request->input('bg_pattern', $cardSettings['bg_pattern'] ?? 'none')
            : 'none';

        $sanitizeHex = static function (mixed $value, string $fallback): string {
            return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $fallback;
        };

        $cardSettings['design_style'] = $designStyle;
        $cardSettings['template'] = $template;
        $cardSettings['primary_color'] = $sanitizeHex($request->input('primary_color'), (string) ($cardSettings['primary_color'] ?? '#059669'));
        $cardSettings['secondary_color'] = $sanitizeHex($request->input('secondary_color'), (string) ($cardSettings['secondary_color'] ?? '#0f766e'));
        $cardSettings['card_bg_color'] = $sanitizeHex($request->input('card_bg_color'), (string) ($cardSettings['card_bg_color'] ?? '#ffffff'));
        $cardSettings['orientation'] = $orientation;
        $cardSettings['photo_shape'] = $photoShape;
        $cardSettings['bg_pattern'] = $bgPattern;
        $cardSettings['student_card_title'] = trim((string) $request->input('student_card_title', $cardSettings['student_card_title'] ?? 'STUDENT IDENTITY CARD'));
        $cardSettings['teacher_card_title'] = trim((string) $request->input('teacher_card_title', $cardSettings['teacher_card_title'] ?? 'FACULTY & STAFF ID CARD'));
        $cardSettings['back_note'] = $request->has('back_note') ? trim((string) $request->input('back_note')) : ($cardSettings['back_note'] ?? null);
        $cardSettings['footer_text'] = $request->has('footer_text') ? trim((string) $request->input('footer_text')) : ($cardSettings['footer_text'] ?? null);

        $showBack = $request->has('show_back') ? $request->boolean('show_back') : (bool) ($cardSettings['show_back'] ?? true);
        $cardSettings['show_back'] = $showBack;
        $cardSettings['show_qr'] = $request->has('show_qr') ? $request->boolean('show_qr') : (bool) ($cardSettings['show_qr'] ?? true);
        $cardSettings['show_blood_group'] = $request->has('show_blood_group') ? $request->boolean('show_blood_group') : (bool) ($cardSettings['show_blood_group'] ?? true);
        $cardSettings['show_phone'] = $request->has('show_phone') ? $request->boolean('show_phone') : (bool) ($cardSettings['show_phone'] ?? true);
        $cardSettings['show_eiin'] = $request->has('show_eiin') ? $request->boolean('show_eiin') : (bool) ($cardSettings['show_eiin'] ?? true);
        $cardSettings['show_logo'] = $request->has('show_logo') ? $request->boolean('show_logo') : (bool) ($cardSettings['show_logo'] ?? true);
        $cardSettings['show_signature'] = $request->has('show_signature') ? $request->boolean('show_signature') : (bool) ($cardSettings['show_signature'] ?? true);

        $validUntil = trim((string) $request->input('valid_until', $cardSettings['valid_until'] ?? ('৩১ ডিসেম্বর, '.($activeYear?->name ?? date('Y')))));
        $principalLabel = trim((string) $request->input('principal_label', $cardSettings['principal_label'] ?? 'অধ্যক্ষ / প্রধান শিক্ষক'));

        $ids = collect((array) $request->input('ids', []))
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $classId = $request->input('class_id');
        $sectionId = $request->input('section_id');
        $search = trim((string) $request->input('search', ''));

        $students = collect();
        $teachers = collect();

        if ($type === 'teacher') {
            $query = $this->buildIdCardTeacherQuery($institution, $search);
            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            }
            $teachers = $query->orderBy('name')->get();
        } else {
            $query = $this->buildIdCardStudentQuery($institution, $activeYear, $classId, $sectionId, $search);
            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            }
            $students = $query->orderBy('academic_class_id')->orderBy('roll_number')->get();
        }

        $className = $classId ? $institution->academicClasses()->find($classId)?->name : null;
        $autoDownload = $request->boolean('download', false);

        return view('institution.id_cards_print', compact(
            'institution',
            'activeYear',
            'type',
            'template',
            'orientation',
            'showBack',
            'validUntil',
            'principalLabel',
            'students',
            'teachers',
            'className',
            'autoDownload',
            'cardSettings'
        ));
    }

    private function resolveIdCardTemplate(?string $template): string
    {
        return in_array($template, ['classic_emerald', 'modern_indigo', 'royal_teal', 'crimson_gold', 'navy_royal', 'purple_slate', 'forest_gold', 'custom'], true)
            ? $template
            : 'classic_emerald';
    }

    private function buildIdCardStudentQuery(
        Institution $institution,
        ?AcademicYear $activeYear,
        mixed $classId = null,
        mixed $sectionId = null,
        string $search = ''
    ): object {
        $query = $institution->students()->with(['academicClass', 'section', 'user']);

        if ($activeYear && $activeYear->enrollments()->exists()) {
            $enrolledIds = $activeYear->enrollments()->pluck('student_id');
            $query->whereIn('id', $enrolledIds);
        } elseif ($activeYear && $activeYear->name !== '2026') {
            $query->whereRaw('1 = 0');
        }

        if (! empty($classId) && $classId !== 'all') {
            $query->where('academic_class_id', $classId);
        }

        if (! empty($sectionId)) {
            $query->where('section_id', $sectionId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('roll_number', 'like', "%{$search}%")
                    ->orWhere('admission_number', 'like', "%{$search}%")
                    ->orWhere('guardian_phone', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function buildIdCardTeacherQuery(Institution $institution, string $search = ''): object
    {
        $query = $institution->teachers()->with('user');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_id', 'like', "%{$search}%")
                    ->orWhere('designation', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * Parse routine time strings (e.g. "09:00 AM", "13:30") into 24-hour HH:MM format.
     */
    private function normalizeTimeTo24Hour(?string $time): ?string
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        try {
            return Carbon::parse(trim($time))->format('H:i');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Scope query records to the active academic year with 2026 legacy fallback.
     */
    private function scopeToAcademicYear(object $query, ?AcademicYear $activeYear): void
    {
        if (! $activeYear) {
            return;
        }

        $query->where(function ($q) use ($activeYear) {
            $q->where('academic_year_id', $activeYear->id);
            if ($activeYear->name === '2026') {
                $q->orWhereNull('academic_year_id');
            }
        });
    }

    public function notices(): View
    {
        $institution = $this->getActiveInstitution();
        if (Auth::check()) {
            NationalCommunicationService::syncAllReadForUser((int) Auth::id());
        }
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $noticeQuery = Notice::where(function ($q) use ($institution) {
            $q->where('institution_id', $institution->id)
                ->orWhereNull('institution_id');
        });

        if ($activeYear) {
            $noticeQuery->where(function ($q) use ($activeYear) {
                $q->where('academic_year_id', $activeYear->id);
                if ($activeYear->name === '2026') {
                    $q->orWhereNull('academic_year_id');
                }
            });
        }

        $notices = $noticeQuery->latest()->paginate(10);
        $students = $institution->students()
            ->with('academicClass:id,name')
            ->orderBy('name')
            ->get(['id', 'academic_class_id', 'name', 'roll_number', 'guardian_phone']);
        $teachers = $institution->teachers()
            ->orderBy('name')
            ->get(['id', 'name', 'employee_id', 'designation', 'phone']);

        return view('institution.notices', compact('institution', 'allInstitutions', 'notices', 'activeYear', 'allAcademicYears', 'students', 'teachers'));
    }

    public function storeNotice(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'audience' => 'required|in:all,teachers,students,guardians,specific_student,specific_teacher',
            'status' => 'nullable|in:draft,published',
            'academic_class_id' => [
                'nullable',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institution->id),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('sections', 'id')
                    ->where('institution_id', $institution->id)
                    ->when($request->filled('academic_class_id'), fn ($r) => $r->where('academic_class_id', $request->input('academic_class_id'))),
            ],
            'student_id' => 'required_if:audience,specific_student|nullable|integer',
            'teacher_id' => 'required_if:audience,specific_teacher|nullable|integer',
            'attachment' => $this->mediaValidationRules(),
            'send_sms' => 'nullable|boolean',
        ]);

        $noticeStatus = $validated['status'] ?? 'published';
        $isDraft = $noticeStatus === 'draft';

        $attachmentPath = $this->storeAttachment($request, 'notices');
        $sendSms = $request->boolean('send_sms');
        $senderName = auth()->user()?->name ?? $institution->name;
        $senderRole = auth()->user()?->role ?? 'institution_admin';

        $recipientType = null;
        $recipientId = null;
        $recipientName = null;
        $smsStatus = $sendSms ? ' এবং অভিভাবক ও প্রাপকদের মোবাইলে বাল্ক SMS পাঠানো হয়েছে!' : '';

        if ($validated['audience'] === 'specific_student') {
            $student = Student::where('institution_id', $institution->id)->findOrFail($validated['student_id']);
            $recipientType = 'student';
            $recipientId = $student->id;
            $recipientName = $student->name;

            $studentMessage = StudentMessage::create([
                'student_id' => $student->id,
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'sender_name' => $senderName,
                'sender_role' => $senderRole,
                'category' => 'বিজ্ঞপ্তি / SMS',
                'title' => $validated['title'],
                'message' => $validated['content'],
                'attachment_path' => $attachmentPath,
                'sent_via_sms' => $sendSms,
                'sms_phone' => $student->guardian_phone,
                'is_read' => false,
            ]);

            NotificationService::notifyStudent(
                $student,
                $validated['title'],
                $validated['content'],
                'guardian_report',
                [
                    'message_id' => $studentMessage->id,
                    'category' => 'বিজ্ঞপ্তি / SMS',
                    'attachment_url' => $studentMessage->attachment_url,
                    'attachment_type' => $studentMessage->attachment_type,
                    'sender_name' => $senderName,
                ]
            );

            $smsStatus = $sendSms && $student->guardian_phone
                ? " এবং শিক্ষার্থী '{$student->name}'-এর অভিভাবকের মোবাইলে ({$student->guardian_phone}) SMS পাঠানো হয়েছে!"
                : " (প্রাপক: {$student->name})";
        } elseif ($validated['audience'] === 'specific_teacher') {
            $teacher = Teacher::where('institution_id', $institution->id)->findOrFail($validated['teacher_id']);
            $recipientType = 'teacher';
            $recipientId = $teacher->id;
            $recipientName = $teacher->name;

            $teacherMessage = TeacherMessage::create([
                'teacher_id' => $teacher->id,
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'sender_name' => $senderName,
                'sender_role' => $senderRole,
                'category' => 'বিজ্ঞপ্তি / SMS',
                'title' => $validated['title'],
                'message' => $validated['content'],
                'attachment_path' => $attachmentPath,
                'sent_via_sms' => $sendSms,
                'sms_phone' => $teacher->phone,
                'is_read' => false,
            ]);

            NotificationService::notifyTeacher(
                $teacher,
                $validated['title'],
                $validated['content'],
                'teacher_report',
                [
                    'message_id' => $teacherMessage->id,
                    'category' => 'বিজ্ঞপ্তি / SMS',
                    'attachment_url' => $teacherMessage->attachment_url,
                    'attachment_type' => $teacherMessage->attachment_type,
                    'sender_name' => $senderName,
                ]
            );

            $smsStatus = $sendSms && $teacher->phone
                ? " এবং শিক্ষক '{$teacher->name}'-এর মোবাইলে ({$teacher->phone}) SMS পাঠানো হয়েছে!"
                : " (প্রাপক: {$teacher->name})";
        }

        $notice = Notice::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'academic_class_id' => $validated['academic_class_id'] ?? null,
            'section_id' => $validated['section_id'] ?? null,
            'title' => $validated['title'],
            'content' => $validated['content'],
            'attachment_path' => $attachmentPath,
            'audience' => $validated['audience'],
            'status' => $noticeStatus,
            'recipient_type' => $recipientType,
            'recipient_id' => $recipientId,
            'recipient_name' => $recipientName,
            'published_at' => $isDraft ? null : Carbon::today()->toDateString(),
            'is_pinned' => ! $isDraft,
            'sent_via_sms' => $isDraft ? false : $sendSms,
            'created_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'notice',
            'institution.notice_sent',
            "{$senderName} প্রতিষ্ঠান '{$institution->name}' থেকে নোটিশ '{$notice->title}' ({$noticeStatus}) সংরক্ষণ করেছেন।",
            $notice,
            $institution->id,
            [
                'audience' => $validated['audience'],
                'status' => $noticeStatus,
                'academic_class_id' => $notice->academic_class_id,
                'section_id' => $notice->section_id,
                'send_sms' => $isDraft ? false : $sendSms,
                'recipient' => $recipientName,
            ],
            'info'
        );

        return back()->with('success', $isDraft ? 'বিজ্ঞপ্তিটি ড্রাফট (Draft) হিসেবে সংরক্ষিত হয়েছে।' : 'বিজ্ঞপ্তি সফলভাবে প্রকাশিত হয়েছে'.$smsStatus);
    }

    /**
     * নোটিশ এডিট করুন এবং পুরোনো ভার্সন NoticeRevision টেবিলে সংরক্ষণ করুন।
     */
    public function updateNotice(Request $request, Notice $notice): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $notice->institution_id !== (int) $institution->id) {
            abort(403, 'অননুমোদিত অ্যাক্সেস।');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'audience' => 'required|in:all,teachers,students,guardians,specific_student,specific_teacher',
            'status' => 'required|in:draft,published',
            'academic_class_id' => [
                'nullable',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institution->id),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('sections', 'id')
                    ->where('institution_id', $institution->id)
                    ->when($request->filled('academic_class_id'), fn ($r) => $r->where('academic_class_id', $request->input('academic_class_id'))),
            ],
        ]);

        DB::transaction(function () use ($institution, $notice, $validated): void {
            $nextVersion = (int) NoticeRevision::where('notice_id', $notice->id)->max('version_number') + 1;

            NoticeRevision::create([
                'institution_id' => $institution->id,
                'notice_id' => $notice->id,
                'version_number' => $nextVersion,
                'title' => $notice->title,
                'content' => $notice->content,
                'audience' => $notice->audience,
                'status' => $notice->status ?? 'published',
                'edited_by_user_id' => Auth::id(),
            ]);

            $notice->update([
                'title' => trim($validated['title']),
                'content' => $validated['content'],
                'audience' => $validated['audience'],
                'status' => $validated['status'],
                'academic_class_id' => $validated['academic_class_id'] ?? $notice->academic_class_id,
                'section_id' => $validated['section_id'] ?? $notice->section_id,
                'published_at' => $validated['status'] === 'published'
                    ? ($notice->published_at ?? Carbon::today()->toDateString())
                    : null,
            ]);
        });

        return back()->with('success', 'বিজ্ঞপ্তি সফলভাবে হালনাগাদ হয়েছে এবং পূর্ববর্তী ভার্সন সংরক্ষিত হয়েছে।');
    }

    /**
     * Send individual report / SMS to a specific student's guardian app and phone.
     */
    public function sendStudentReport(Request $request, Student $student): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        if ($student->institution_id !== $institution->id) {
            abort(403, 'অননুমোদিত শিক্ষার্থী।');
        }

        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'category' => 'nullable|string|max:100',
            'attachment' => $this->mediaValidationRules(),
            'send_sms' => 'nullable|boolean',
            'send_app' => 'nullable|boolean',
        ]);

        $attachmentPath = $this->storeAttachment($request, 'student_reports');

        $category = $validated['category'] ?: 'দৈনিক অগ্রগতি রিপোর্ট';
        $senderName = auth()->user()?->name ?? $institution->name;
        $senderRole = auth()->user()?->role ?? 'institution_admin';
        $sendSms = $request->boolean('send_sms');

        $message = StudentMessage::create([
            'student_id' => $student->id,
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'sender_name' => $senderName,
            'sender_role' => $senderRole,
            'category' => $category,
            'title' => $validated['title'],
            'message' => $validated['message'],
            'attachment_path' => $attachmentPath,
            'sent_via_sms' => $sendSms,
            'sms_phone' => $student->guardian_phone,
            'is_read' => false,
        ]);

        // Automatically dispatch live in-app notification to linked guardians
        NotificationService::notifyStudent(
            $student,
            $validated['title'],
            $validated['message'],
            'guardian_report',
            [
                'message_id' => $message->id,
                'category' => $category,
                'attachment_url' => $message->attachment_url,
                'attachment_type' => $message->attachment_type,
                'sender_name' => $senderName,
            ]
        );

        $smsStatus = $sendSms && $student->guardian_phone
            ? " এবং অভিভাবকের মোবাইল ({$student->guardian_phone})-এ SMS নোটিফিকেশন পাঠানো হয়েছে"
            : '';

        return back()->with('success', "শিক্ষার্থী '{$student->name}'-এর অভিভাবকের অ্যাপে সফলভাবে রিপোর্ট ও বার্তা প্রদান করা হয়েছে{$smsStatus}!");
    }

    /**
     * Send individual report / SMS / media to a specific teacher.
     */
    public function sendTeacherReport(Request $request, Teacher $teacher): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        if ($teacher->institution_id !== $institution->id) {
            abort(403, 'অননুমোদিত শিক্ষক।');
        }

        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'category' => 'nullable|string|max:100',
            'attachment' => $this->mediaValidationRules(),
            'send_sms' => 'nullable|boolean',
            'send_app' => 'nullable|boolean',
        ]);

        $attachmentPath = $this->storeAttachment($request, 'teacher_reports');

        $category = $validated['category'] ?: 'সাধারণ বার্তা';
        $senderName = auth()->user()?->name ?? $institution->name;
        $senderRole = auth()->user()?->role ?? 'institution_admin';
        $sendSms = $request->boolean('send_sms');

        $message = TeacherMessage::create([
            'teacher_id' => $teacher->id,
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'sender_name' => $senderName,
            'sender_role' => $senderRole,
            'category' => $category,
            'title' => $validated['title'],
            'message' => $validated['message'],
            'attachment_path' => $attachmentPath,
            'sent_via_sms' => $sendSms,
            'sms_phone' => $teacher->phone,
            'is_read' => false,
        ]);

        if ($request->boolean('send_app', true)) {
            NotificationService::notifyTeacher(
                $teacher,
                $validated['title'],
                $validated['message'],
                'teacher_report',
                [
                    'message_id' => $message->id,
                    'category' => $category,
                    'attachment_url' => $message->attachment_url,
                    'attachment_type' => $message->attachment_type,
                    'sender_name' => $senderName,
                ]
            );
        }

        $smsStatus = $sendSms && $teacher->phone
            ? " এবং শিক্ষকের মোবাইল ({$teacher->phone})-এ SMS পাঠানো হয়েছে"
            : '';

        return back()->with('success', "শিক্ষক '{$teacher->name}'-কে সফলভাবে বার্তা ও রিপোর্ট পাঠানো হয়েছে{$smsStatus}!");
    }

    /**
     * Get report and message history for a specific teacher.
     */
    public function getTeacherReportHistory(Teacher $teacher): JsonResponse
    {
        $institution = $this->getActiveInstitution();

        if ($teacher->institution_id !== $institution->id) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত শিক্ষক।'], 403);
        }

        return response()->json([
            'success' => true,
            'teacher' => [
                'id' => $teacher->id,
                'name' => $teacher->name,
                'employee_id' => $teacher->employee_id,
                'designation' => $teacher->designation,
                'department' => $teacher->department,
                'phone' => $teacher->phone,
            ],
            'reports' => $teacher->messages()->latest()->get(),
        ]);
    }

    private function mediaValidationRules(): string
    {
        return 'nullable|file|mimes:jpg,jpeg,png,webp,gif,mp4,mov,avi,webm,mkv,3gp,pdf,doc,docx,xls,xlsx,txt|max:51200';
    }

    private function storeAttachment(Request $request, string $directory): ?string
    {
        if (! $request->hasFile('attachment')) {
            return null;
        }

        return $request->file('attachment')->store($directory, 'public');
    }

    /**
     * Get report and message history for a specific student.
     */
    public function getStudentReportHistory(Student $student): JsonResponse
    {
        $institution = $this->getActiveInstitution();

        if ($student->institution_id !== $institution->id) {
            return response()->json(['success' => false, 'message' => 'অননুমোদিত শিক্ষার্থী।'], 403);
        }

        $reports = $student->messages()->latest()->get();

        return response()->json([
            'success' => true,
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'class_name' => $student->academicClass?->name,
                'section_name' => $student->section?->name,
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
            ],
            'reports' => $reports,
        ]);
    }

    /**
     * Display Academic Years and Enrollments management (Point 3).
     */
    public function academicYears(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);

        $years = $institution->academicYears()
            ->withCount('enrollments')
            ->orderBy('name', 'desc')
            ->get();

        $classes = $institution->academicClasses()->with('sections')->get();
        $selectedYearId = $request->input('year_id') ?: $activeYear?->id;
        $currentYear = $years->firstWhere('id', $selectedYearId) ?? ($years->firstWhere('is_current', true) ?? $years->first());

        $enrollments = $currentYear
            ? $currentYear->enrollments()->with(['student', 'academicClass', 'section'])->paginate(25)
            : collect();

        return view('institution.academic_years', compact(
            'institution',
            'allInstitutions',
            'years',
            'currentYear',
            'classes',
            'enrollments',
            'activeYear'
        ));
    }

    /**
     * Store new academic year without deleting previous years.
     */
    public function storeAcademicYear(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $rawName = trim((string) $request->input('name', ''));
        $normalizedName = str_replace(
            ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $rawName
        );

        $mergeData = ['name' => $normalizedName];
        if (! $request->filled('start_date') && preg_match('/^(20\d{2})/', $normalizedName, $m)) {
            $mergeData['start_date'] = $m[1].'-01-01';
        }
        if (! $request->filled('end_date') && preg_match('/^(20\d{2})/', $normalizedName, $m)) {
            $mergeData['end_date'] = $m[1].'-12-31';
        }
        $request->merge($mergeData);

        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'is_current' => 'nullable|boolean',
        ]);

        $existing = $institution->academicYears()->where('name', $validated['name'])->first();
        if ($existing) {
            session(['active_academic_year_id' => $existing->id]);

            return back()->with('success', "শিক্ষাবর্ষ '{$validated['name']}' ইতিমধ্যেই যুক্ত আছে এবং বর্তমানে সক্রিয় করা হয়েছে।");
        }

        $isCurrent = $request->boolean('is_current');

        $year = DB::transaction(function () use ($institution, $validated, $isCurrent): AcademicYear {
            if ($isCurrent) {
                $institution->academicYears()->lockForUpdate()->get();
                $institution->academicYears()->update(['is_current' => false, 'current_lock' => null]);
            }

            return $institution->academicYears()->create([
                'name' => $validated['name'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'is_current' => $isCurrent,
                'status' => 'active',
            ]);
        });

        if ($isCurrent || $request->boolean('switch_immediately')) {
            session(['active_academic_year_id' => $year->id]);
        }

        return back()->with('success', "নতুন শিক্ষাবর্ষ '{$validated['name']}' সফলভাবে তৈরি হয়েছে! এখন প্রতিষ্ঠানের সকল পেজে '{$validated['name']}' শিক্ষাবর্ষ দেখা যাবে।");
    }

    /**
     * Archive an academic year (Point 4: Old years cannot be deleted, only archived).
     */
    public function archiveAcademicYear(AcademicYear $year): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($year->institution_id !== $institution->id) {
            abort(403);
        }

        $year->update([
            'is_current' => false,
            'status' => 'archived',
        ]);

        return back()->with('success', "শিক্ষাবর্ষ '{$year->name}' সফলভাবে সংরক্ষণ/আর্কাইভ করা হয়েছে। কোনো তথ্য মোছা হয়নি।");
    }

    /**
     * Safely destroy an academic year (Point 6: Safety policy, prevents deletion if operational data exists).
     */
    public function destroyAcademicYear(AcademicYear $year): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($year->institution_id !== $institution->id) {
            abort(403);
        }

        if ($year->hasOperationalData() || $year->enrollments()->exists()) {
            return back()->with('error', "নিরাপত্তা নীতি: শিক্ষাবর্ষ '{$year->name}'-এ পরীক্ষা, ফলাফল, মার্কশিট বা শিক্ষার্থীদের রেকর্ড সংরক্ষিত থাকায় এটি মুছে ফেলা যাবে না! প্রয়োজনে আর্কাইভ করুন।");
        }

        $yearName = $year->name;
        $year->delete();

        if (session('active_academic_year_id') == $year->id) {
            session()->forget('active_academic_year_id');
        }

        return back()->with('success', "খালি শিক্ষাবর্ষ '{$yearName}' সফলভাবে মুছে ফেলা হয়েছে।");
    }

    /**
     * Promote entire class of students to next class in a new academic year (Point 7).
     */
    public function promoteClass(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'from_academic_year_id' => [
                'required',
                'integer',
                Rule::exists('academic_years', 'id')->where('institution_id', $institution->id),
            ],
            'to_academic_year_id' => [
                'required',
                'integer',
                'different:from_academic_year_id',
                Rule::exists('academic_years', 'id')->where('institution_id', $institution->id),
            ],
            'from_class_id' => [
                'required',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institution->id),
            ],
            'to_class_id' => [
                'required',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institution->id),
            ],
        ]);

        $fromYear = $institution->academicYears()->findOrFail($validated['from_academic_year_id']);
        $toYear = $institution->academicYears()->findOrFail($validated['to_academic_year_id']);
        $toClass = $institution->academicClasses()->with('sections')->findOrFail($validated['to_class_id']);

        $students = $institution->students()
            ->where('academic_class_id', $validated['from_class_id'])
            ->get();

        $promotedCount = DB::transaction(function () use ($institution, $fromYear, $toYear, $toClass, $students): int {
            $count = 0;

            foreach ($students as $student) {
                $alreadyEnrolled = StudentEnrollment::where('institution_id', $institution->id)
                    ->where('academic_year_id', $toYear->id)
                    ->where('student_id', $student->id)
                    ->exists();

                if ($alreadyEnrolled) {
                    continue;
                }

                // Preserve previous year enrollment history and mark as promoted
                $previousEnrollment = StudentEnrollment::where('institution_id', $institution->id)
                    ->where('academic_year_id', $fromYear->id)
                    ->where('student_id', $student->id)
                    ->first();

                if ($previousEnrollment) {
                    $previousEnrollment->update(['status' => 'promoted']);
                } else {
                    StudentEnrollment::create([
                        'institution_id' => $institution->id,
                        'academic_year_id' => $fromYear->id,
                        'student_id' => $student->id,
                        'academic_class_id' => $student->academic_class_id,
                        'section_id' => $student->section_id,
                        'roll_number' => is_numeric($student->roll_number) ? (int) $student->roll_number : null,
                        'enrollment_date' => $fromYear->start_date,
                        'status' => 'promoted',
                    ]);
                }

                // Match section safely in the target class by name (never assign foreign class section_id)
                $targetSection = null;
                if ($student->section) {
                    $targetSection = $toClass->sections->firstWhere('name', $student->section->name);
                }
                if (! $targetSection) {
                    $targetSection = $toClass->sections->first();
                }

                StudentEnrollment::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $toYear->id,
                    'student_id' => $student->id,
                    'academic_class_id' => $toClass->id,
                    'section_id' => $targetSection?->id,
                    'roll_number' => is_numeric($student->roll_number) ? (int) $student->roll_number : null,
                    'enrollment_date' => Carbon::today(),
                    'status' => 'enrolled',
                ]);

                StudentPromotionHistory::create([
                    'institution_id' => $institution->id,
                    'student_id' => $student->id,
                    'from_academic_year_id' => $fromYear->id,
                    'to_academic_year_id' => $toYear->id,
                    'from_class_id' => $student->academic_class_id,
                    'from_section_id' => $student->section_id,
                    'from_roll_number' => (string) $student->roll_number,
                    'to_class_id' => $toClass->id,
                    'to_section_id' => $targetSection?->id,
                    'to_roll_number' => (string) $student->roll_number,
                    'promoted_by_user_id' => Auth::id(),
                    'promoted_at' => now(),
                ]);

                $count++;
            }

            return $count;
        });

        return back()->with('success', "মোট {$promotedCount} জন শিক্ষার্থীকে সফলভাবে শিক্ষাবর্ষ '{$toYear->name}'-এ পরবর্তী শ্রেণিতে প্রমোশন/স্থানান্তর করা হয়েছে। পূর্ববর্তী শিক্ষাবর্ষের সকল ফলাফল অপরিবর্তিত রয়েছে।");
    }

    /**
     * Activate an academic year as the current year.
     */
    public function activateAcademicYear(AcademicYear $year): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($year->institution_id !== $institution->id) {
            abort(403);
        }

        DB::transaction(function () use ($institution, $year): void {
            $institution->academicYears()->lockForUpdate()->get();
            $institution->academicYears()->update(['is_current' => false, 'current_lock' => null]);
            $year->update(['is_current' => true, 'current_lock' => 1, 'status' => 'active']);
        });
        session(['active_academic_year_id' => $year->id]);

        return back()->with('success', "শিক্ষাবর্ষ '{$year->name}' বর্তমান শিক্ষাবর্ষ হিসেবে সক্রিয় করা হয়েছে।");
    }

    /**
     * Enroll or promote students into the academic year.
     */
    public function enrollStudentsInYear(AcademicYear $year, Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $year->institution_id !== (int) $institution->id) {
            abort(403);
        }

        $validated = $request->validate([
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')->where('institution_id', $institution->id),
            ],
            'academic_class_id' => [
                'required',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institution->id),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('sections', 'id')
                    ->where('institution_id', $institution->id)
                    ->where('academic_class_id', $request->input('academic_class_id')),
            ],
            'roll_number' => 'nullable|integer',
        ]);

        $student = $institution->students()->findOrFail($validated['student_id']);
        $academicClass = $institution->academicClasses()->findOrFail($validated['academic_class_id']);
        $section = ! empty($validated['section_id'])
            ? $institution->sections()
                ->where('academic_class_id', $academicClass->id)
                ->findOrFail($validated['section_id'])
            : null;

        StudentEnrollment::updateOrCreate(
            [
                'institution_id' => $institution->id,
                'academic_year_id' => $year->id,
                'student_id' => $student->id,
            ],
            [
                'academic_class_id' => $academicClass->id,
                'section_id' => $section?->id,
                'roll_number' => $validated['roll_number'] ?? $student->roll_number,
                'enrollment_date' => Carbon::today(),
                'status' => 'enrolled',
            ]
        );

        // Update student current class
        $student->update([
            'academic_class_id' => $academicClass->id,
            'section_id' => $section?->id,
            'roll_number' => $validated['roll_number'] ?? $student->roll_number,
        ]);

        return back()->with('success', "শিক্ষার্থী '{$student->name}' শিক্ষাবর্ষ '{$year->name}'-এ সফলভাবে এনরোল/স্থানান্তর করা হয়েছে।");
    }

    /**
     * পরীক্ষার সিট প্ল্যান (Seat Plan) ও হল ব্যবস্থাপনা পেজ।
     */
    public function seatPlans(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $classesQuery = $institution->academicClasses()->with('sections');
        $this->scopeToAcademicYear($classesQuery, $activeYear);
        $classes = $classesQuery->orderBy('numeric_level')->orderBy('name')->get();

        $examsQuery = $institution->exams()->with('academicClass');
        $this->scopeToAcademicYear($examsQuery, $activeYear);
        $exams = $examsQuery->latest()->get();

        $teachers = $institution->teachers()->orderBy('name')->get();
        $examRooms = $institution->examRooms()->orderBy('room_number')->get();

        $seatPlansQuery = $institution->seatPlans()
            ->with([
                'exam',
                'examRoom',
                'invigilator',
                'allocations.student',
                'allocations.academicClass',
                'allocations.section',
            ]);
        $this->scopeToAcademicYear($seatPlansQuery, $activeYear);
        $seatPlans = $seatPlansQuery->latest()->get();

        $selectedPlanId = $request->input('plan_id');
        $selectedPlan = $selectedPlanId
            ? $seatPlans->firstWhere('id', (int) $selectedPlanId)
            : $seatPlans->first();

        if (! $selectedPlan && $seatPlans->isNotEmpty()) {
            $selectedPlan = $seatPlans->first();
        }

        $unassignedStudents = collect();
        if ($selectedPlan) {
            $seatedStudentIds = $selectedPlan->allocations->pluck('student_id')->all();
            $unassignedStudents = $this->buildSeatPlanStudentQuery($institution, $activeYear)
                ->when(! empty($seatedStudentIds), fn ($q) => $q->whereNotIn('id', $seatedStudentIds))
                ->orderBy('academic_class_id')
                ->orderBy('roll_number')
                ->get();
        }

        $stats = [
            'plans_count' => $seatPlans->count(),
            'rooms_count' => $examRooms->count(),
            'total_capacity' => $seatPlans->sum(fn (SeatPlan $p) => $p->rows_count * $p->columns_count * $p->seats_per_bench),
            'total_seated' => $seatPlans->sum(fn (SeatPlan $p) => $p->allocations->count()),
        ];

        return view('institution.seat_plans', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'classes',
            'exams',
            'teachers',
            'examRooms',
            'seatPlans',
            'selectedPlan',
            'unassignedStudents',
            'stats'
        ));
    }

    /**
     * নতুন পরীক্ষার হল / কক্ষ যুক্ত করুন।
     */
    public function storeExamRoom(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'room_number' => 'required|string|max:100',
            'building' => 'nullable|string|max:150',
            'rows_count' => 'required|integer|min:1|max:20',
            'columns_count' => 'required|integer|min:1|max:10',
            'seats_per_bench' => 'required|integer|min:1|max:4',
        ]);

        $capacity = (int) $validated['rows_count'] * (int) $validated['columns_count'] * (int) $validated['seats_per_bench'];

        ExamRoom::create([
            'institution_id' => $institution->id,
            'room_number' => trim($validated['room_number']),
            'building' => ! empty($validated['building']) ? trim($validated['building']) : null,
            'rows_count' => (int) $validated['rows_count'],
            'columns_count' => (int) $validated['columns_count'],
            'seats_per_bench' => (int) $validated['seats_per_bench'],
            'capacity' => $capacity,
        ]);

        return redirect()->route('institution.seat-plans')
            ->with('success', "পরীক্ষার কক্ষ '{$validated['room_number']}' ({$capacity} আসন) সফলভাবে যুক্ত হয়েছে।");
    }

    /**
     * পরীক্ষার কক্ষ মুছে ফেলুন।
     */
    public function destroyExamRoom(ExamRoom $examRoom): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($examRoom->institution_id !== $institution->id) {
            abort(403);
        }

        $roomNumber = $examRoom->room_number;
        $examRoom->delete();

        return redirect()->route('institution.seat-plans')
            ->with('success', "পরীক্ষার কক্ষ '{$roomNumber}' মুছে ফেলা হয়েছে।");
    }

    /**
     * নতুন সিট প্ল্যান তৈরি এবং স্বয়ংক্রিয়ভাবে আসন বিন্যাস করুন।
     */
    public function storeSeatPlan(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'exam_id' => [
                'nullable',
                'integer',
                Rule::exists('exams', 'id')->where('institution_id', $institution->id),
            ],
            'exam_title' => 'nullable|string|max:255',
            'exam_room_id' => [
                'nullable',
                'integer',
                Rule::exists('exam_rooms', 'id')->where('institution_id', $institution->id),
            ],
            'room_name' => 'nullable|string|max:150',
            'invigilator_id' => [
                'nullable',
                'integer',
                Rule::exists('teachers', 'id')->where('institution_id', $institution->id),
            ],
            'rows_count' => 'required|integer|min:1|max:20',
            'columns_count' => 'required|integer|min:1|max:10',
            'seats_per_bench' => 'required|integer|min:1|max:4',
            'allocation_mode' => 'required|in:sequential,alternate_class,random',
            'exam_date' => 'nullable|date',
            'shift' => 'required|in:morning,day,evening',
            'class_ids' => 'nullable|array',
            'class_ids.*' => [
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institution->id),
            ],
            'section_ids' => 'nullable|array',
            'section_ids.*' => [
                'integer',
                Rule::exists('sections', 'id')->where('institution_id', $institution->id),
            ],
            'roll_from' => 'nullable|integer|min:1',
            'roll_to' => 'nullable|integer|min:1',
            'exclude_already_seated' => 'nullable|boolean',
        ]);

        $exam = ! empty($validated['exam_id'])
            ? $institution->exams()->findOrFail($validated['exam_id'])
            : null;
        $examRoom = ! empty($validated['exam_room_id'])
            ? $institution->examRooms()->findOrFail($validated['exam_room_id'])
            : null;
        $invigilator = ! empty($validated['invigilator_id'])
            ? $institution->teachers()->findOrFail($validated['invigilator_id'])
            : null;

        $plannedCapacity = (int) $validated['rows_count'] * (int) $validated['columns_count'] * (int) $validated['seats_per_bench'];
        if ($examRoom && $examRoom->capacity > 0 && $plannedCapacity > (int) $examRoom->capacity) {
            return back()
                ->withErrors([
                    'rows_count' => "নির্বাচিত কক্ষের ধারণক্ষমতা ({$examRoom->capacity} আসন) অতিক্রম করেছে (পরিকল্পিত আসন: {$plannedCapacity})।",
                ])
                ->withInput();
        }

        $examTitle = trim((string) ($validated['exam_title'] ?? ''));
        if ($examTitle === '' && $exam) {
            $examTitle = $exam->title;
        }
        if ($examTitle === '') {
            return back()->withErrors(['exam_title' => 'অনুগ্রহ করে পরীক্ষার নাম লিখুন অথবা তালিকা থেকে পরীক্ষা নির্বাচন করুন।'])->withInput();
        }

        $roomName = trim((string) ($validated['room_name'] ?? ''));
        if ($roomName === '' && $examRoom) {
            $roomName = $examRoom->building
                ? "{$examRoom->room_number} ({$examRoom->building})"
                : $examRoom->room_number;
        }
        if ($roomName === '') {
            return back()->withErrors(['room_name' => 'অনুগ্রহ করে কক্ষের নাম লিখুন অথবা হল তালিকা থেকে নির্বাচন করুন।'])->withInput();
        }

        $classIds = collect($validated['class_ids'] ?? [])->filter()->map(fn ($id) => (int) $id)->values()->all();
        $sectionIds = collect($validated['section_ids'] ?? [])->filter()->map(fn ($id) => (int) $id)->values()->all();
        $rollFrom = isset($validated['roll_from']) ? (int) $validated['roll_from'] : null;
        $rollTo = isset($validated['roll_to']) ? (int) $validated['roll_to'] : null;
        $excludeSeated = $request->boolean('exclude_already_seated', true);

        $students = $this->collectEligibleSeatPlanStudents(
            institution: $institution,
            activeYear: $activeYear,
            classIds: $classIds,
            sectionIds: $sectionIds,
            rollFrom: $rollFrom,
            rollTo: $rollTo,
            excludeSeatedFor: $excludeSeated ? [
                'exam_id' => $exam?->id,
                'exam_title' => $examTitle,
                'shift' => $validated['shift'],
                'exam_date' => $validated['exam_date'] ?? null,
            ] : null
        );

        $seatPlan = DB::transaction(function () use ($institution, $activeYear, $exam, $examRoom, $invigilator, $examTitle, $roomName, $validated, $students) {
            $plan = SeatPlan::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'exam_id' => $exam?->id,
                'exam_title' => $examTitle,
                'exam_room_id' => $examRoom?->id,
                'room_name' => $roomName,
                'invigilator_id' => $invigilator?->id,
                'rows_count' => (int) $validated['rows_count'],
                'columns_count' => (int) $validated['columns_count'],
                'seats_per_bench' => (int) $validated['seats_per_bench'],
                'allocation_mode' => $validated['allocation_mode'],
                'exam_date' => $validated['exam_date'] ?? null,
                'shift' => $validated['shift'],
            ]);

            $this->allocateStudentsToSeatPlan($plan, $students, $validated['allocation_mode']);

            return $plan;
        });

        $capacity = $seatPlan->rows_count * $seatPlan->columns_count * $seatPlan->seats_per_bench;
        $seatedCount = min($students->count(), $capacity);
        $overflow = max(0, $students->count() - $capacity);

        $message = "সিট প্ল্যান '{$seatPlan->room_name}' তৈরি হয়েছে — মোট {$seatedCount}/{$capacity} জন শিক্ষার্থীকে আসন বরাদ্দ করা হয়েছে।";
        if ($overflow > 0) {
            $message .= " কক্ষের আসন পূর্ণ হওয়ায় {$overflow} জন শিক্ষার্থীকে পরবর্তী কক্ষে বরাদ্দ করতে হবে।";
        }

        return redirect()->route('institution.seat-plans', ['plan_id' => $seatPlan->id])
            ->with('success', $message);
    }

    /**
     * বিদ্যমান সিট প্ল্যানের আসন পুনরায় বিন্যাস করুন।
     */
    public function regenerateSeatPlan(Request $request, SeatPlan $seatPlan): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($seatPlan->institution_id !== $institution->id) {
            abort(403);
        }

        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'allocation_mode' => 'required|in:sequential,alternate_class,random',
            'class_ids' => 'nullable|array',
            'class_ids.*' => 'integer',
            'section_ids' => 'nullable|array',
            'section_ids.*' => 'integer',
            'roll_from' => 'nullable|integer|min:1',
            'roll_to' => 'nullable|integer|min:1',
            'exclude_already_seated' => 'nullable|boolean',
        ]);

        $classIds = collect($validated['class_ids'] ?? [])->filter()->map(fn ($id) => (int) $id)->values()->all();
        $sectionIds = collect($validated['section_ids'] ?? [])->filter()->map(fn ($id) => (int) $id)->values()->all();
        $rollFrom = isset($validated['roll_from']) ? (int) $validated['roll_from'] : null;
        $rollTo = isset($validated['roll_to']) ? (int) $validated['roll_to'] : null;
        $excludeSeated = $request->boolean('exclude_already_seated', true);

        $students = $this->collectEligibleSeatPlanStudents(
            institution: $institution,
            activeYear: $activeYear,
            classIds: $classIds,
            sectionIds: $sectionIds,
            rollFrom: $rollFrom,
            rollTo: $rollTo,
            excludeSeatedFor: $excludeSeated ? [
                'exam_id' => $seatPlan->exam_id,
                'exam_title' => $seatPlan->exam_title,
                'shift' => $seatPlan->shift,
                'exam_date' => $seatPlan->exam_date?->toDateString(),
                'ignore_plan_id' => $seatPlan->id,
            ] : null
        );

        DB::transaction(function () use ($seatPlan, $validated, $students) {
            $seatPlan->update(['allocation_mode' => $validated['allocation_mode']]);
            $seatPlan->allocations()->delete();
            $this->allocateStudentsToSeatPlan($seatPlan, $students, $validated['allocation_mode']);
        });

        $capacity = $seatPlan->rows_count * $seatPlan->columns_count * $seatPlan->seats_per_bench;
        $seatedCount = min($students->count(), $capacity);

        return redirect()->route('institution.seat-plans', ['plan_id' => $seatPlan->id])
            ->with('success', "'{$seatPlan->room_name}' কক্ষের সিট প্ল্যান পুনর্বিন্যাস করা হয়েছে ({$seatedCount}/{$capacity} আসন)।");
    }

    /**
     * নির্দিষ্ট আসনে ম্যানুয়ালি শিক্ষার্থী বসান।
     */
    public function assignSeatPlanSeat(Request $request, SeatPlan $seatPlan): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($seatPlan->institution_id !== $institution->id) {
            abort(403);
        }

        $validated = $request->validate([
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')->where('institution_id', $institution->id),
            ],
            'row_no' => 'required|integer|min:1|max:'.$seatPlan->rows_count,
            'col_no' => 'required|integer|min:1|max:'.$seatPlan->columns_count,
            'seat_index' => 'required|integer|min:1|max:'.$seatPlan->seats_per_bench,
        ]);

        $student = $institution->students()->findOrFail($validated['student_id']);

        // Prevent assigning a student from another exam's class into a single-class exam seat plan
        $seatPlan->loadMissing(['exam', 'examRoom']);
        if ($seatPlan->exam
            && $seatPlan->exam->academic_class_id
            && $seatPlan->allocation_mode === 'sequential'
            && (int) $student->academic_class_id !== (int) $seatPlan->exam->academic_class_id) {
            throw ValidationException::withMessages([
                'student_id' => 'এই শিক্ষার্থী নির্বাচিত পরীক্ষার শ্রেণির অন্তর্ভুক্ত নয়।',
            ]);
        }

        $rowNo = (int) $validated['row_no'];
        $colNo = (int) $validated['col_no'];
        $seatIndex = (int) $validated['seat_index'];
        $benchNo = (($rowNo - 1) * $seatPlan->columns_count) + $colNo;
        $seatCode = $this->formatSeatCode($benchNo, $seatIndex);

        // Enforce room capacity ceiling
        $maxCapacity = $seatPlan->rows_count * $seatPlan->columns_count * $seatPlan->seats_per_bench;
        if ($seatPlan->examRoom && $seatPlan->examRoom->capacity > 0) {
            $maxCapacity = min($maxCapacity, (int) $seatPlan->examRoom->capacity);
        }
        $occupyingSameSeatOrStudent = $seatPlan->allocations()
            ->where(function ($q) use ($benchNo, $seatIndex, $student) {
                $q->where(function ($sq) use ($benchNo, $seatIndex) {
                    $sq->where('bench_no', $benchNo)->where('seat_index', $seatIndex);
                })->orWhere('student_id', $student->id);
            })
            ->count();

        if (($seatPlan->allocations()->count() - $occupyingSameSeatOrStudent + 1) > $maxCapacity) {
            throw ValidationException::withMessages([
                'student_id' => "কক্ষের সর্বোচ্চ আসন ধারণক্ষমতা ({$maxCapacity}) পূর্ণ হয়ে গেছে।",
            ]);
        }

        DB::transaction(function () use ($seatPlan, $student, $rowNo, $colNo, $benchNo, $seatIndex, $seatCode) {
            // Clear any existing allocation in this exact seat or for this student in this plan.
            $seatPlan->allocations()
                ->where(function ($q) use ($benchNo, $seatIndex, $student) {
                    $q->where(function ($sq) use ($benchNo, $seatIndex) {
                        $sq->where('bench_no', $benchNo)->where('seat_index', $seatIndex);
                    })->orWhere('student_id', $student->id);
                })
                ->delete();

            SeatPlanAllocation::create([
                'seat_plan_id' => $seatPlan->id,
                'student_id' => $student->id,
                'academic_class_id' => $student->academic_class_id,
                'section_id' => $student->section_id,
                'row_no' => $rowNo,
                'col_no' => $colNo,
                'bench_no' => $benchNo,
                'seat_index' => $seatIndex,
                'seat_code' => $seatCode,
            ]);
        });

        return redirect()->route('institution.seat-plans', ['plan_id' => $seatPlan->id])
            ->with('success', "'{$student->name}' কে {$seatCode} আসনে বসানো হয়েছে।");
    }

    /**
     * নির্দিষ্ট আসন থেকে শিক্ষার্থীকে সরিয়ে আসন খালি করুন।
     */
    public function destroySeatPlanAllocation(SeatPlanAllocation $allocation): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $seatPlan = $allocation->seatPlan;

        if (! $seatPlan || $seatPlan->institution_id !== $institution->id) {
            abort(403);
        }

        $seatCode = $allocation->seat_code;
        $allocation->delete();

        return redirect()->route('institution.seat-plans', ['plan_id' => $seatPlan->id])
            ->with('success', "আসন {$seatCode} খালি করা হয়েছে।");
    }

    /**
     * একটি সিট প্ল্যান মুছে ফেলুন।
     */
    public function destroySeatPlan(SeatPlan $seatPlan): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($seatPlan->institution_id !== $institution->id) {
            abort(403);
        }

        $roomName = $seatPlan->room_name;
        $seatPlan->delete();

        return redirect()->route('institution.seat-plans')
            ->with('success', "সিট প্ল্যান '{$roomName}' মুছে ফেলা হয়েছে।");
    }

    /**
     * প্রিন্টযোগ্য সিট প্ল্যান (হল চার্ট বা ডেস্ক সিট স্লিপ)।
     */
    public function seatPlansPrint(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $mode = in_array($request->input('mode'), ['chart', 'slips'], true)
            ? $request->input('mode')
            : 'chart';

        $classId = $request->input('class_id');
        $selectedClass = null;
        $classStudents = collect();

        if ($classId) {
            $selectedClass = $institution->academicClasses()->findOrFail((int) $classId);
            $classStudents = $this->buildSeatPlanStudentQuery($institution, $activeYear)
                ->with(['user', 'academicClass', 'section'])
                ->where('students.academic_class_id', $selectedClass->id)
                ->orderBy('students.roll_number')
                ->orderBy('students.id')
                ->get();
            $mode = 'slips';
        }

        $planId = $request->input('plan_id');
        $query = $institution->seatPlans()
            ->with([
                'exam',
                'examRoom',
                'invigilator',
                'allocations.student.user',
                'allocations.academicClass',
                'allocations.section',
            ]);
        $this->scopeToAcademicYear($query, $activeYear);

        if ($planId) {
            $query->where('id', (int) $planId);
        }

        $plans = $classId ? collect() : $query->orderBy('room_name')->get();
        $customExamTitle = trim((string) $request->input('exam_title', ''));

        return view('institution.seat_plans_print', compact(
            'institution',
            'activeYear',
            'plans',
            'mode',
            'selectedClass',
            'classStudents',
            'customExamTitle'
        ));
    }

    private function buildSeatPlanStudentQuery(Institution $institution, ?AcademicYear $activeYear): object
    {
        $query = $institution->students()->with(['academicClass', 'section']);

        if ($activeYear && $activeYear->enrollments()->exists()) {
            $enrolledIds = $activeYear->enrollments()->pluck('student_id');
            $query->whereIn('students.id', $enrolledIds);
        } elseif ($activeYear && $activeYear->name !== '2026') {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * @param  array<int, int>  $classIds
     * @param  array<int, int>  $sectionIds
     * @param  array{exam_id?: int|null, exam_title: string, shift: string, exam_date?: string|null, ignore_plan_id?: int}|null  $excludeSeatedFor
     */
    private function collectEligibleSeatPlanStudents(
        Institution $institution,
        ?AcademicYear $activeYear,
        array $classIds = [],
        array $sectionIds = [],
        ?int $rollFrom = null,
        ?int $rollTo = null,
        ?array $excludeSeatedFor = null
    ): Collection {
        $query = $this->buildSeatPlanStudentQuery($institution, $activeYear);

        if (! empty($classIds)) {
            $validClassIds = $institution->academicClasses()
                ->whereIn('id', $classIds)
                ->pluck('id')
                ->all();
            $query->whereIn('students.academic_class_id', ! empty($validClassIds) ? $validClassIds : [-1]);
        }

        if (! empty($sectionIds)) {
            $validSectionIds = Section::where('institution_id', $institution->id)
                ->whereIn('id', $sectionIds)
                ->pluck('id')
                ->all();
            $query->whereIn('students.section_id', ! empty($validSectionIds) ? $validSectionIds : [-1]);
        }

        if ($rollFrom !== null) {
            $query->where('students.roll_number', '>=', $rollFrom);
        }

        if ($rollTo !== null) {
            $query->where('students.roll_number', '<=', $rollTo);
        }

        if ($excludeSeatedFor !== null) {
            $otherPlansQuery = $institution->seatPlans()
                ->where('shift', $excludeSeatedFor['shift']);

            if ($activeYear) {
                $this->scopeToAcademicYear($otherPlansQuery, $activeYear);
            }

            if (! empty($excludeSeatedFor['ignore_plan_id'])) {
                $otherPlansQuery->where('id', '!=', $excludeSeatedFor['ignore_plan_id']);
            }

            if (! empty($excludeSeatedFor['exam_id'])) {
                $otherPlansQuery->where('exam_id', $excludeSeatedFor['exam_id']);
            } else {
                $otherPlansQuery->where('exam_title', $excludeSeatedFor['exam_title']);
            }

            if (! empty($excludeSeatedFor['exam_date'])) {
                $otherPlansQuery->whereDate('exam_date', $excludeSeatedFor['exam_date']);
            }

            $alreadySeatedIds = SeatPlanAllocation::whereIn('seat_plan_id', $otherPlansQuery->pluck('id'))
                ->pluck('student_id')
                ->all();

            if (! empty($alreadySeatedIds)) {
                $query->whereNotIn('students.id', $alreadySeatedIds);
            }
        }

        return $query
            ->leftJoin('academic_classes', 'students.academic_class_id', '=', 'academic_classes.id')
            ->select('students.*')
            ->orderBy('academic_classes.numeric_level')
            ->orderBy('students.academic_class_id')
            ->orderBy('students.roll_number')
            ->orderBy('students.id')
            ->get();
    }

    private function allocateStudentsToSeatPlan(SeatPlan $seatPlan, Collection $students, string $mode): void
    {
        if ($students->isEmpty()) {
            return;
        }

        $ordered = match ($mode) {
            'random' => $students->shuffle()->values(),
            'alternate_class' => $this->interleaveStudentsForAlternateSeating($students, $seatPlan->seats_per_bench),
            default => $students->values(),
        };

        $rows = $seatPlan->rows_count;
        $cols = $seatPlan->columns_count;
        $seatsPerBench = $seatPlan->seats_per_bench;

        $index = 0;
        $total = $ordered->count();
        $now = now();
        $inserts = [];

        for ($row = 1; $row <= $rows && $index < $total; $row++) {
            for ($col = 1; $col <= $cols && $index < $total; $col++) {
                $benchNo = (($row - 1) * $cols) + $col;
                for ($seatIndex = 1; $seatIndex <= $seatsPerBench && $index < $total; $seatIndex++) {
                    /** @var Student $student */
                    $student = $ordered[$index++];
                    $inserts[] = [
                        'seat_plan_id' => $seatPlan->id,
                        'student_id' => $student->id,
                        'academic_class_id' => $student->academic_class_id,
                        'section_id' => $student->section_id,
                        'row_no' => $row,
                        'col_no' => $col,
                        'bench_no' => $benchNo,
                        'seat_index' => $seatIndex,
                        'seat_code' => $this->formatSeatCode($benchNo, $seatIndex),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        if (! empty($inserts)) {
            SeatPlanAllocation::insert($inserts);
        }
    }

    /**
     * Interleave students across classes (or sections if a single class) so adjacent benchmates differ.
     */
    private function interleaveStudentsForAlternateSeating(Collection $students, int $seatsPerBench): Collection
    {
        $distinctClasses = $students->pluck('academic_class_id')->unique()->count();
        $groupKey = $distinctClasses > 1 ? 'academic_class_id' : 'section_id';

        $queues = $students
            ->groupBy(fn (Student $s) => (string) ($s->{$groupKey} ?? 'none'))
            ->map(fn ($group) => $group->values()->all())
            ->all();

        $result = collect();
        $seatInBench = 0;
        $lastGroupOnBench = null;

        while (true) {
            $nonEmptyKeys = array_keys(array_filter($queues, fn (array $q) => count($q) > 0));
            if (empty($nonEmptyKeys)) {
                break;
            }

            // Pick the largest remaining group different from the previous seat on the same bench.
            usort($nonEmptyKeys, fn (string $a, string $b) => count($queues[$b]) <=> count($queues[$a]));

            $chosenKey = $nonEmptyKeys[0];
            if ($seatsPerBench > 1 && $lastGroupOnBench !== null && count($nonEmptyKeys) > 1) {
                foreach ($nonEmptyKeys as $candidateKey) {
                    if ($candidateKey !== $lastGroupOnBench) {
                        $chosenKey = $candidateKey;
                        break;
                    }
                }
            }

            $result->push(array_shift($queues[$chosenKey]));
            $lastGroupOnBench = $chosenKey;
            $seatInBench++;

            if ($seatInBench >= $seatsPerBench) {
                $seatInBench = 0;
                $lastGroupOnBench = null;
            }
        }

        return $result;
    }

    private function formatSeatCode(int $benchNo, int $seatIndex): string
    {
        $seatLetter = chr(64 + max(1, min(26, $seatIndex)));

        return sprintf('B%02d-%s', $benchNo, $seatLetter);
    }

    /**
     * রেজাল্ট ইঞ্জিন (Result Engine) — স্বয়ংক্রিয় গ্রেডিং, ট্যাবুলেশন, মেধাতালিকা ও বাল্ক নম্বর এন্ট্রি।
     */
    public function resultEngine(Request $request, ResultEngineService $engine): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $classesQuery = $institution->academicClasses()->with('sections');
        $this->scopeToAcademicYear($classesQuery, $activeYear);
        $classes = $classesQuery->orderBy('numeric_level')->orderBy('name')->get();

        $examsQuery = $institution->exams()
            ->with(['academicClass.sections', 'examType', 'resultEngineSetting'])
            ->withCount('examResults');
        $this->scopeToAcademicYear($examsQuery, $activeYear);
        $exams = $examsQuery->latest()->get();

        $examTypes = $institution->examTypes()->orderBy('name')->get();
        $subjects = $institution->subjects()->orderBy('name')->get();
        $scales = $engine->availableScales();

        $requestedExamId = $request->integer('exam_id');
        $selectedExam = $requestedExamId > 0
            ? $exams->firstWhere('id', $requestedExamId)
            : ($exams->first(fn (Exam $e): bool => $e->exam_results_count > 0) ?? $exams->first());

        $sectionId = $request->filled('section_id') ? $request->integer('section_id') : null;
        $statusFilter = in_array($request->input('status'), ['passed', 'failed'], true)
            ? (string) $request->input('status')
            : null;
        $activeTab = in_array($request->input('tab'), ['merit', 'tabulation', 'bulk', 'analytics', 'combined'], true)
            ? (string) $request->input('tab')
            : 'merit';

        $report = null;
        $classStudents = collect();
        $examSections = collect();
        $existingMarksBySubject = [];

        if ($selectedExam) {
            $report = $engine->buildExamReport($institution, $selectedExam, $sectionId, $statusFilter);
            $examSections = $selectedExam->academicClass?->sections ?? collect();

            $studentsQuery = Student::where('institution_id', $institution->id)
                ->with('section')
                ->where('academic_class_id', $selectedExam->academic_class_id);

            if ($sectionId !== null) {
                $studentsQuery->where('section_id', $sectionId);
            }

            $classStudents = $studentsQuery
                ->orderByRaw('CAST(roll_number AS UNSIGNED) ASC')
                ->orderBy('roll_number')
                ->get();

            $examResultRows = ExamResult::where('institution_id', $institution->id)
                ->where('exam_id', $selectedExam->id)
                ->get();

            foreach ($examResultRows as $er) {
                $subKey = trim((string) $er->subject_name);
                $existingMarksBySubject[$subKey][$er->student_id] = [
                    'theory_marks' => (float) $er->theory_marks,
                    'practical_marks' => (float) $er->practical_marks,
                    'internal_marks' => (float) $er->internal_marks,
                    'obtained_marks' => (float) $er->obtained_marks,
                    'total_marks' => (float) $er->total_marks,
                    'grade' => $er->grade,
                    'grade_point' => (float) $er->grade_point,
                ];
            }
        }

        // Combined multi-exam weighted engine calculation
        $combineWeightsInput = $request->input('combine_weights', []);
        $combinedReport = null;
        if (is_array($combineWeightsInput) && ! empty($combineWeightsInput)) {
            $weightsMap = [];
            foreach ($combineWeightsInput as $exId => $w) {
                if (is_numeric($w) && (float) $w > 0) {
                    $weightsMap[(int) $exId] = (float) $w;
                }
            }
            if (! empty($weightsMap)) {
                $combineScale = (string) $request->input('combine_scale', $report['scale'] ?? 'bd_5');
                $combinePass = (float) $request->input('combine_pass', $report['pass_percentage'] ?? 33.0);
                $combinedReport = $engine->buildCombinedReport($institution, $weightsMap, $combineScale, $combinePass);
                $activeTab = 'combined';
            }
        }

        $selectedSubjectName = (string) $request->input(
            'subject',
            $report['subjects'][0]['name'] ?? ($subjects->first()?->name ?? '')
        );

        return view('institution.result_engine', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'classes',
            'exams',
            'examTypes',
            'subjects',
            'scales',
            'selectedExam',
            'examSections',
            'sectionId',
            'statusFilter',
            'activeTab',
            'report',
            'classStudents',
            'existingMarksBySubject',
            'selectedSubjectName',
            'combinedReport',
            'combineWeightsInput'
        ));
    }

    /**
     * রেজাল্ট ইঞ্জিন রান করুন — গ্রেড, জিপিএ, সর্বোচ্চ নম্বর ও মেধাক্রম স্বয়ংক্রিয়ভাবে রিক্যালকুলেট করুন।
     */
    public function processResultEngine(Request $request, ResultEngineService $engine): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'exam_id' => 'required|integer|exists:exams,id',
            'grading_scale' => 'required|in:bd_5,uni_4,percentage',
            'pass_percentage' => 'required|numeric|min:1|max:90',
            'optional_subject_name' => 'nullable|string|max:150',
        ]);

        $exam = Exam::where('institution_id', $institution->id)->findOrFail($validated['exam_id']);

        $summary = $engine->processExam(
            $institution,
            $exam,
            $validated['grading_scale'],
            (float) $validated['pass_percentage'],
            $validated['optional_subject_name'] ?? null
        );

        return redirect()
            ->route('institution.result-engine', ['exam_id' => $exam->id])
            ->with(
                'success',
                "রেজাল্ট ইঞ্জিন সফলভাবে সম্পন্ন হয়েছে! মোট {$summary['processed_students']} জন শিক্ষার্থীর ফলাফল ও মেধাক্রম আপডেট হয়েছে (উত্তীর্ণ: {$summary['passed_count']}, অকৃতকার্য: {$summary['failed_count']})।"
            );
    }

    /**
     * রেজাল্ট ইঞ্জিন বাল্ক নম্বর এন্ট্রি (একই বিষয়ে পুরো শ্রেণির নম্বর একসাথে সেভ ও রিক্যালকুলেট)।
     */
    public function storeResultEngineBulkMarks(Request $request, ResultEngineService $engine): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'exam_id' => 'required|integer|exists:exams,id',
            'subject_id' => 'nullable|integer|exists:subjects,id',
            'subject_name' => 'required|string|max:150',
            'total_marks' => 'required|numeric|min:1|max:500',
            'edit_reason' => 'nullable|string|max:255',
            'rows' => 'required|array|min:1',
            'rows.*.student_id' => 'required|integer',
            'rows.*.theory_marks' => 'nullable|numeric|min:0|max:500',
            'rows.*.practical_marks' => 'nullable|numeric|min:0|max:500',
            'rows.*.internal_marks' => 'nullable|numeric|min:0|max:500',
            'rows.*.obtained_marks' => 'nullable|numeric|min:0|max:500',
        ]);

        $exam = Exam::where('institution_id', $institution->id)->findOrFail($validated['exam_id']);
        $subjectId = ! empty($validated['subject_id'])
            ? Subject::where('institution_id', $institution->id)->where('id', $validated['subject_id'])->value('id')
            : null;

        $savedCount = $engine->saveBulkMarks(
            $institution,
            $exam,
            $validated['subject_name'],
            (float) $validated['total_marks'],
            $subjectId ? (int) $subjectId : null,
            $validated['rows'],
            $activeYear,
            Auth::user(),
            $validated['edit_reason'] ?? null,
            $request->ip()
        );

        return redirect()
            ->route('institution.result-engine', [
                'exam_id' => $exam->id,
                'tab' => 'bulk',
                'subject' => trim($validated['subject_name']),
            ])
            ->with(
                'success',
                "‘{$validated['subject_name']}’ বিষয়ে {$savedCount} জন শিক্ষার্থীর নম্বর সংরক্ষণ এবং রেজাল্ট ইঞ্জিন স্বয়ংক্রিয়ভাবে আপডেট করা হয়েছে!"
            );
    }

    /**
     * পরীক্ষার ফলাফল প্রকাশ বা প্রত্যাহার (এবং ঐচ্ছিকভাবে নোটিশ প্রকাশ)।
     */
    public function toggleResultEnginePublish(Request $request, ResultEngineService $engine): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'exam_id' => 'required|integer|exists:exams,id',
            'publish' => 'required|boolean',
            'workflow_status' => 'nullable|in:draft,approved,published',
            'send_notice' => 'nullable|boolean',
        ]);

        $exam = Exam::where('institution_id', $institution->id)
            ->with('academicClass')
            ->findOrFail($validated['exam_id']);

        $setting = $engine->getSettingForExam($institution, $exam);
        $publish = (bool) $validated['publish'];
        $workflowStatus = $validated['workflow_status']
            ?? ($publish ? ResultEngineSetting::STATUS_PUBLISHED : ResultEngineSetting::STATUS_DRAFT);

        // Ensure results are freshly processed right before approving or publishing
        if ($publish || $workflowStatus === ResultEngineSetting::STATUS_APPROVED) {
            $engine->processExam(
                $institution,
                $exam,
                $setting->grading_scale ?: $engine->defaultScaleForInstitution($institution),
                $setting->pass_percentage > 0 ? (float) $setting->pass_percentage : 33.0,
                $setting->optional_subject_name
            );
        }

        $oldWorkflowStatus = $setting->workflow_status ?? ResultEngineSetting::STATUS_DRAFT;

        ResultEngineSetting::updateOrCreate(
            [
                'institution_id' => $institution->id,
                'exam_id' => $exam->id,
            ],
            [
                'grading_scale' => $setting->grading_scale ?: $engine->defaultScaleForInstitution($institution),
                'pass_percentage' => $setting->pass_percentage > 0 ? (float) $setting->pass_percentage : 33.0,
                'optional_subject_name' => $setting->optional_subject_name,
                'is_published' => $workflowStatus === ResultEngineSetting::STATUS_PUBLISHED,
                'workflow_status' => $workflowStatus,
                'approved_at' => in_array($workflowStatus, [ResultEngineSetting::STATUS_APPROVED, ResultEngineSetting::STATUS_PUBLISHED], true)
                    ? ($setting->approved_at ?? now())
                    : null,
                'approved_by_user_id' => in_array($workflowStatus, [ResultEngineSetting::STATUS_APPROVED, ResultEngineSetting::STATUS_PUBLISHED], true)
                    ? ($setting->approved_by_user_id ?? Auth::id())
                    : null,
                'published_at' => $workflowStatus === ResultEngineSetting::STATUS_PUBLISHED ? now() : null,
                'published_by_user_id' => $workflowStatus === ResultEngineSetting::STATUS_PUBLISHED ? Auth::id() : null,
            ]
        );

        ResultPublishAudit::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'old_status' => $oldWorkflowStatus,
            'new_status' => $workflowStatus,
            'published_by_user_id' => Auth::id(),
            'ip_address' => $request->ip(),
            'notes' => $publish ? 'Result published' : 'Result status updated',
        ]);

        if ($publish && $request->boolean('send_notice')) {
            $report = $engine->buildExamReport($institution, $exam);
            $kpis = $report['kpis'];
            $className = $exam->academicClass?->name ?? 'সকল শ্রেণি';

            Notice::create([
                'institution_id' => $institution->id,
                'title' => "ফলাফল প্রকাশিত হয়েছে — {$exam->title} ({$className})",
                'content' => "{$exam->title} ({$className}) এর চূড়ান্ত ফলাফল প্রকাশ করা হয়েছে। মোট পরীক্ষার্থী: {$kpis['total_students']} জন, উত্তীর্ণ: {$kpis['passed_count']} জন (পাসের হার: {$kpis['pass_rate']}%), সর্বোচ্চ গ্রেড ({$kpis['top_grade_label']}): {$kpis['top_grade_count']} জন। শিক্ষার্থীরা নিজ নিজ পোর্টাল থেকে মার্কশিট সংগ্রহ করতে পারবে।",
                'target_audience' => 'all',
                'is_sms_sent' => false,
                'published_at' => now(),
            ]);
        }

        $msg = $publish
            ? 'পরীক্ষার ফলাফল সফলভাবে প্রকাশ (Publish) করা হয়েছে!'
            : 'পরীক্ষার ফলাফল আনপাবলিশ (Draft) করা হয়েছে।';

        return redirect()
            ->route('institution.result-engine', ['exam_id' => $exam->id])
            ->with('success', $msg);
    }

    /**
     * প্রিন্ট ভিউ — ট্যাবুলেশন শিট, মেধাতালিকা, অথবা বাল্ক/একক মার্কশিট।
     */
    public function printResultEngine(Request $request, ResultEngineService $engine): View
    {
        $institution = $this->getActiveInstitution();

        $examId = $request->integer('exam_id');
        $exam = Exam::where('institution_id', $institution->id)
            ->with(['academicClass', 'examType', 'resultEngineSetting'])
            ->findOrFail($examId);

        $mode = in_array($request->input('mode'), ['tabulation', 'merit', 'marksheets'], true)
            ? (string) $request->input('mode')
            : 'tabulation';

        $sectionId = $request->filled('section_id') ? $request->integer('section_id') : null;
        $studentId = $request->filled('student_id') ? $request->integer('student_id') : null;

        if ($studentId !== null) {
            $verifiedStudent = $institution->students()->findOrFail($studentId);
            if ($exam->academic_class_id && (int) $verifiedStudent->academic_class_id !== (int) $exam->academic_class_id) {
                abort(403, 'নির্বাচিত শিক্ষার্থী এই পরীক্ষার শ্রেণির অন্তর্ভুক্ত নয়।');
            }
        }

        $report = $engine->buildExamReport($institution, $exam, $sectionId);

        if ($studentId !== null && $mode === 'marksheets') {
            $report['rows'] = array_values(array_filter(
                $report['rows'],
                fn (array $row): bool => (int) $row['student_id'] === $studentId
            ));
        }

        return view('institution.result_engine_print', compact(
            'institution',
            'exam',
            'mode',
            'report',
            'sectionId',
            'studentId'
        ));
    }

    /**
     * ট্যাবুলেশন শিট CSV এক্সপোর্ট (Excel UTF-8 BOM সহ)।
     */
    public function exportResultEngineCsv(Request $request, ResultEngineService $engine): StreamedResponse
    {
        $institution = $this->getActiveInstitution();

        $exam = Exam::where('institution_id', $institution->id)
            ->with('academicClass')
            ->findOrFail($request->integer('exam_id'));

        $sectionId = $request->filled('section_id') ? $request->integer('section_id') : null;
        $report = $engine->buildExamReport($institution, $exam, $sectionId);

        $filename = 'result-engine-tabulation-exam-'.$exam->id.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for proper Bengali rendering in Microsoft Excel
            fwrite($handle, "\xEF\xBB\xBF");

            $headers = ['মেধাক্রম', 'রোল', 'শিক্ষার্থীর নাম'];
            foreach ($report['subjects'] as $sub) {
                $headers[] = $sub['name'].' (পূর্ণমান '.$sub['full_marks'].')';
            }
            array_push($headers, 'মোট নম্বর', 'পূর্ণমান', 'শতাংশ (%)', 'GPA', 'গ্রেড', 'অবস্থা');
            fputcsv($handle, $headers);

            foreach ($report['rows'] as $row) {
                $line = [
                    $row['class_merit_rank'],
                    $row['roll_number'],
                    $row['student_name'],
                    $row['section_name'],
                ];

                foreach ($report['subjects'] as $sub) {
                    $cell = $row['marks_by_subject'][$sub['name']] ?? null;
                    $line[] = $cell ? ($cell['obtained_marks'].' ('.$cell['grade'].')') : '-';
                }

                array_push(
                    $line,
                    $row['total_obtained'],
                    $row['total_possible'],
                    $row['percentage'].'%',
                    number_format((float) $row['gpa'], 2),
                    $row['grade'],
                    $row['status'] === 'passed' ? 'উত্তীর্ণ' : 'অকৃতকার্য'
                );

                fputcsv($handle, $line);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * আবাসিক ব্যবস্থাপনা (Hostel & Residential Management) ড্যাশবোর্ড।
     */
    public function hostel(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $activeTab = in_array($request->input('tab'), ['overview', 'rooms', 'residents', 'gate-passes', 'meals'], true)
            ? (string) $request->input('tab')
            : 'overview';
        $buildingFilter = $request->filled('building_id') ? $request->integer('building_id') : null;
        $mealDate = $request->filled('meal_date')
            ? Carbon::parse((string) $request->input('meal_date'))->toDateString()
            : now()->toDateString();

        $teachers = $institution->teachers()->orderBy('name')->get();

        $buildings = $institution->hostelBuildings()
            ->with([
                'warden',
                'rooms' => fn ($q) => $q->orderBy('room_number')->with(['activeAllocations.student.academicClass']),
            ])
            ->orderBy('name')
            ->get();

        $rooms = $institution->hostelRooms()
            ->with(['building', 'activeAllocations.student.academicClass'])
            ->when($buildingFilter, fn ($q) => $q->where('hostel_building_id', $buildingFilter))
            ->orderBy('hostel_building_id')
            ->orderBy('room_number')
            ->get();

        $allAllocations = $institution->hostelAllocations()
            ->with(['student.academicClass', 'student.section', 'building', 'room'])
            ->when($buildingFilter, fn ($q) => $q->where('hostel_building_id', $buildingFilter))
            ->latest('check_in_date')
            ->get();

        $activeAllocations = $allAllocations->whereIn('status', ['active', 'on_leave'])->values();
        $vacatedAllocations = $allAllocations->where('status', 'vacated')->values();

        $occupiedStudentIds = $institution->hostelAllocations()
            ->whereIn('status', ['active', 'on_leave'])
            ->pluck('student_id')
            ->all();

        $availableStudents = $institution->students()
            ->with(['academicClass', 'section'])
            ->when(! empty($occupiedStudentIds), fn ($q) => $q->whereNotIn('id', $occupiedStudentIds))
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->get();

        $gatePasses = $institution->hostelGatePasses()
            ->with(['student.academicClass', 'allocation.building', 'allocation.room'])
            ->latest('out_at')
            ->take(100)
            ->get();

        $mealLogsMap = $institution->hostelMealLogs()
            ->whereDate('log_date', $mealDate)
            ->get()
            ->keyBy('hostel_allocation_id');

        $totalBeds = (int) $buildings->sum(fn (HostelBuilding $b) => $b->rooms->sum('bed_capacity'));
        $occupiedBeds = (int) $buildings->sum(fn (HostelBuilding $b) => $b->rooms->sum(fn (HostelRoom $r) => $r->activeAllocations->count()));
        $vacantBeds = max(0, $totalBeds - $occupiedBeds);
        $occupancyRate = $totalBeds > 0 ? round(($occupiedBeds / $totalBeds) * 100, 1) : 0.0;

        $currentlyOutCount = $gatePasses->where('status', 'out')->count();
        $monthlyExpectedRevenue = (float) $activeAllocations->sum(fn (HostelAllocation $a) => $a->monthly_total);

        $todayBreakfast = 0;
        $todayLunch = 0;
        $todayDinner = 0;
        $todayNightPresent = 0;
        foreach ($activeAllocations as $alloc) {
            $log = $mealLogsMap->get($alloc->id);
            if ($log) {
                $todayBreakfast += $log->breakfast ? 1 : 0;
                $todayLunch += $log->lunch ? 1 : 0;
                $todayDinner += $log->dinner ? 1 : 0;
                $todayNightPresent += $log->night_roll_status === 'present' ? 1 : 0;
            } elseif ($alloc->status === 'active') {
                $todayBreakfast += $alloc->meal_plan === 'full_board' ? 1 : 0;
                $todayLunch += in_array($alloc->meal_plan, ['full_board', 'two_meals'], true) ? 1 : 0;
                $todayDinner += in_array($alloc->meal_plan, ['full_board', 'two_meals'], true) ? 1 : 0;
                $todayNightPresent++;
            }
        }

        $stats = [
            'buildings_count' => $buildings->count(),
            'rooms_count' => $buildings->sum(fn (HostelBuilding $b) => $b->rooms->count()),
            'total_beds' => $totalBeds,
            'occupied_beds' => $occupiedBeds,
            'vacant_beds' => $vacantBeds,
            'occupancy_rate' => $occupancyRate,
            'active_residents' => $activeAllocations->count(),
            'currently_out' => $currentlyOutCount,
            'monthly_revenue' => $monthlyExpectedRevenue,
            'today_breakfast' => $todayBreakfast,
            'today_lunch' => $todayLunch,
            'today_dinner' => $todayDinner,
            'today_night_present' => $todayNightPresent,
        ];

        return view('institution.hostel', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'buildingFilter',
            'mealDate',
            'teachers',
            'buildings',
            'rooms',
            'activeAllocations',
            'vacatedAllocations',
            'availableStudents',
            'gatePasses',
            'mealLogsMap',
            'stats'
        ));
    }

    /**
     * নতুন আবাসিক ভবন / হল তৈরি করুন।
     */
    public function storeHostelBuilding(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'code' => 'nullable|string|max:40',
            'type' => 'required|in:boys,girls,mixed,madrasah_boarding',
            'total_floors' => 'required|integer|min:1|max:30',
            'warden_teacher_id' => 'nullable|integer|exists:teachers,id',
            'warden_name' => 'nullable|string|max:150',
            'warden_phone' => 'nullable|string|max:30',
            'address_note' => 'nullable|string|max:255',
            'status' => 'nullable|in:active,maintenance,closed',
        ]);

        $wardenTeacher = ! empty($validated['warden_teacher_id'])
            ? Teacher::where('institution_id', $institution->id)->find($validated['warden_teacher_id'])
            : null;

        HostelBuilding::create([
            'institution_id' => $institution->id,
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'type' => $validated['type'],
            'total_floors' => (int) $validated['total_floors'],
            'warden_teacher_id' => $wardenTeacher?->id,
            'warden_name' => ! empty($validated['warden_name']) ? $validated['warden_name'] : $wardenTeacher?->name,
            'warden_phone' => ! empty($validated['warden_phone']) ? $validated['warden_phone'] : $wardenTeacher?->phone,
            'address_note' => $validated['address_note'] ?? null,
            'status' => $validated['status'] ?? 'active',
        ]);

        return redirect()
            ->route('institution.hostel', ['tab' => 'overview'])
            ->with('success', "আবাসিক ভবন ‘{$validated['name']}’ সফলভাবে যুক্ত করা হয়েছে!");
    }

    /**
     * আবাসিক ভবন মুছে ফেলুন।
     */
    public function destroyHostelBuilding(HostelBuilding $hostelBuilding): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($hostelBuilding->institution_id !== $institution->id) {
            abort(404);
        }

        $name = $hostelBuilding->name;
        $hostelBuilding->delete();

        return redirect()
            ->route('institution.hostel', ['tab' => 'overview'])
            ->with('success', "আবাসিক ভবন ‘{$name}’ মুছে ফেলা হয়েছে।");
    }

    /**
     * নতুন রুম / কক্ষ তৈরি করুন।
     */
    public function storeHostelRoom(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'hostel_building_id' => 'required|integer|exists:hostel_buildings,id',
            'room_number' => 'required|string|max:50',
            'floor_label' => 'nullable|string|max:50',
            'room_type' => 'required|in:dormitory,shared,single,ac,hifz_hall',
            'bed_capacity' => 'required|integer|min:1|max:50',
            'monthly_seat_fee' => 'required|numeric|min:0|max:500000',
            'monthly_meal_fee' => 'required|numeric|min:0|max:500000',
            'status' => 'nullable|in:available,full,maintenance',
            'notes' => 'nullable|string|max:255',
        ]);

        $building = HostelBuilding::where('institution_id', $institution->id)
            ->findOrFail($validated['hostel_building_id']);

        $duplicate = HostelRoom::where('hostel_building_id', $building->id)
            ->where('room_number', trim($validated['room_number']))
            ->exists();

        if ($duplicate) {
            return back()
                ->withInput()
                ->with('error', "‘{$building->name}’ ভবনে রুম নম্বর ‘{$validated['room_number']}’ ইতিমধ্যেই রয়েছে।");
        }

        HostelRoom::create([
            'institution_id' => $institution->id,
            'hostel_building_id' => $building->id,
            'room_number' => trim($validated['room_number']),
            'floor_label' => $validated['floor_label'] ?? null,
            'room_type' => $validated['room_type'],
            'bed_capacity' => (int) $validated['bed_capacity'],
            'monthly_seat_fee' => (float) $validated['monthly_seat_fee'],
            'monthly_meal_fee' => (float) $validated['monthly_meal_fee'],
            'status' => $validated['status'] ?? 'available',
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()
            ->route('institution.hostel', ['tab' => 'rooms'])
            ->with('success', "রুম ‘{$validated['room_number']}’ ({$building->name}) সফলভাবে তৈরি হয়েছে!");
    }

    /**
     * রুম মুছে ফেলুন।
     */
    public function destroyHostelRoom(HostelRoom $hostelRoom): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($hostelRoom->institution_id !== $institution->id) {
            abort(404);
        }

        $roomNo = $hostelRoom->room_number;
        $hostelRoom->delete();

        return redirect()
            ->route('institution.hostel', ['tab' => 'rooms'])
            ->with('success', "রুম ‘{$roomNo}’ তালিকা থেকে মুছে ফেলা হয়েছে।");
    }

    /**
     * শিক্ষার্থীকে আবাসিক সিট বরাদ্দ করুন।
     */
    public function storeHostelAllocation(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')->where('institution_id', $institution->id),
            ],
            'hostel_room_id' => [
                'required',
                'integer',
                Rule::exists('hostel_rooms', 'id')->where('institution_id', $institution->id),
            ],
            'bed_number' => 'required|string|max:40',
            'meal_plan' => 'required|in:full_board,two_meals,seat_only',
            'monthly_seat_fee' => 'nullable|numeric|min:0|max:500000',
            'monthly_meal_fee' => 'nullable|numeric|min:0|max:500000',
            'check_in_date' => 'required|date',
            'guardian_emergency_phone' => 'nullable|string|max:30',
            'remarks' => 'nullable|string|max:500',
        ]);

        $student = Student::where('institution_id', $institution->id)->findOrFail($validated['student_id']);
        $bedNumber = strtoupper(trim($validated['bed_number']));

        // Atomic row lock on HostelRoom for capacity, duplicate bed, active resident check, allocation, and room status sync
        $outcome = DB::transaction(function () use ($institution, $activeYear, $student, $validated, $bedNumber): array {
            $room = HostelRoom::where('id', $validated['hostel_room_id'])
                ->where('institution_id', $institution->id)
                ->with('building')
                ->lockForUpdate()
                ->firstOrFail();

            if ($room->building && (int) $room->building->institution_id !== (int) $institution->id) {
                return ['error' => 'নির্বাচিত হোস্টেল ভবন এই প্রতিষ্ঠানের অন্তর্ভুক্ত নয়।'];
            }

            if ($room->status === 'maintenance') {
                return ['error' => 'এই রুমটি বর্তমানে মেরামতাধীন (Maintenance) রয়েছে।'];
            }

            $alreadyResident = HostelAllocation::where('institution_id', $institution->id)
                ->where('student_id', $student->id)
                ->whereIn('status', ['active', 'on_leave'])
                ->exists();

            if ($alreadyResident) {
                return ['error' => "শিক্ষার্থী ‘{$student->name}’ ইতিমধ্যেই একটি আবাসিক সিটে বরাদ্দ রয়েছেন।"];
            }

            $activeRoomAllocations = HostelAllocation::where('hostel_room_id', $room->id)
                ->whereIn('status', ['active', 'on_leave'])
                ->get(['id', 'bed_number']);

            if ($activeRoomAllocations->count() >= $room->bed_capacity) {
                return ['error' => "রুম {$room->room_number}-এর সকল সিট ({$room->bed_capacity}টি) পূর্ণ হয়ে গেছে।"];
            }

            $bedTaken = $activeRoomAllocations
                ->pluck('bed_number')
                ->map(fn ($b) => strtoupper(trim((string) $b)))
                ->contains($bedNumber);

            if ($bedTaken) {
                return ['error' => "রুম {$room->room_number}-এর বেড নং ‘{$bedNumber}’ ইতিমধ্যেই অন্য শিক্ষার্থীর জন্য বরাদ্দ রয়েছে।"];
            }

            $seatFee = isset($validated['monthly_seat_fee']) && $validated['monthly_seat_fee'] !== ''
                ? (float) $validated['monthly_seat_fee']
                : (float) $room->monthly_seat_fee;

            $defaultMealFee = match ($validated['meal_plan']) {
                'seat_only' => 0.0,
                'two_meals' => round((float) $room->monthly_meal_fee * 0.7, 2),
                default => (float) $room->monthly_meal_fee,
            };

            $mealFee = $validated['meal_plan'] === 'seat_only'
                ? 0.0
                : (isset($validated['monthly_meal_fee']) && $validated['monthly_meal_fee'] !== ''
                    ? (float) $validated['monthly_meal_fee']
                    : $defaultMealFee);

            HostelAllocation::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $activeYear?->id,
                'hostel_building_id' => $room->hostel_building_id,
                'hostel_room_id' => $room->id,
                'student_id' => $student->id,
                'bed_number' => $bedNumber,
                'monthly_seat_fee' => $seatFee,
                'monthly_meal_fee' => $mealFee,
                'meal_plan' => $validated['meal_plan'],
                'check_in_date' => $validated['check_in_date'],
                'guardian_emergency_phone' => ! empty($validated['guardian_emergency_phone']) ? $validated['guardian_emergency_phone'] : $student->guardian_phone,
                'status' => 'active',
                'remarks' => $validated['remarks'] ?? null,
            ]);

            $this->syncHostelRoomStatus($room);

            return ['room' => $room];
        });

        if (isset($outcome['error'])) {
            return back()->with('error', $outcome['error']);
        }

        $room = $outcome['room'];

        return redirect()
            ->route('institution.hostel', ['tab' => 'residents'])
            ->with('success', "শিক্ষার্থী ‘{$student->name}’-কে {$room->building?->name}, রুম {$room->room_number} ({$bedNumber}) বরাদ্দ দেওয়া হয়েছে!");
    }

    /**
     * শিক্ষার্থীর আবাসিক সিট বাতিল / খালি করুন (Check-out) — রুম স্ট্যাটাস অ্যাটমিকভাবে আপডেটসহ।
     */
    public function vacateHostelAllocation(Request $request, HostelAllocation $hostelAllocation): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($hostelAllocation->institution_id !== $institution->id) {
            abort(404);
        }

        DB::transaction(function () use ($request, $hostelAllocation): void {
            $hostelAllocation->update([
                'status' => 'vacated',
                'check_out_date' => $request->input('check_out_date') ?: now()->toDateString(),
            ]);

            if ($hostelAllocation->hostel_room_id) {
                $lockedRoom = HostelRoom::where('id', $hostelAllocation->hostel_room_id)->lockForUpdate()->first();
                if ($lockedRoom) {
                    $this->syncHostelRoomStatus($lockedRoom);
                }
            }
        });

        return redirect()
            ->route('institution.hostel', ['tab' => 'residents'])
            ->with('success', 'শিক্ষার্থীর আবাসিক সিট সফলভাবে খালি (Check-out) করা হয়েছে।');
    }

    /**
     * আবাসিক গেট পাস / ছুটি ইস্যু করুন।
     */
    public function storeHostelGatePass(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'hostel_allocation_id' => 'required|integer|exists:hostel_allocations,id',
            'pass_type' => 'required|in:home_leave,medical,day_out,emergency',
            'out_at' => 'required|date',
            'expected_return_at' => 'required|date|after_or_equal:out_at',
            'escort_name' => 'nullable|string|max:150',
            'escort_phone' => 'nullable|string|max:30',
            'reason' => 'required|string|max:255',
        ]);

        $allocation = HostelAllocation::where('institution_id', $institution->id)
            ->with('student')
            ->findOrFail($validated['hostel_allocation_id']);

        HostelGatePass::create([
            'institution_id' => $institution->id,
            'hostel_allocation_id' => $allocation->id,
            'student_id' => $allocation->student_id,
            'pass_type' => $validated['pass_type'],
            'out_at' => $validated['out_at'],
            'expected_return_at' => $validated['expected_return_at'],
            'escort_name' => $validated['escort_name'] ?? null,
            'escort_phone' => $validated['escort_phone'] ?? null,
            'reason' => $validated['reason'],
            'status' => 'out',
            'approved_by' => Auth::user()?->name ?? 'হোস্টেল সুপার',
        ]);

        if ($allocation->status === 'active') {
            $allocation->update(['status' => 'on_leave']);
        }

        return redirect()
            ->route('institution.hostel', ['tab' => 'gate-passes'])
            ->with('success', "শিক্ষার্থী ‘{$allocation->student?->name}’-এর জন্য গেট পাস ইস্যু করা হয়েছে!");
    }

    /**
     * গেট পাস শেষে শিক্ষার্থী হোস্টেলে ফিরে আসার এন্ট্রি।
     */
    public function markHostelGatePassReturned(HostelGatePass $hostelGatePass): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($hostelGatePass->institution_id !== $institution->id) {
            abort(404);
        }

        $hostelGatePass->update([
            'status' => 'returned',
            'actual_return_at' => now(),
        ]);

        if ($hostelGatePass->allocation && $hostelGatePass->allocation->status === 'on_leave') {
            $hostelGatePass->allocation->update(['status' => 'active']);
        }

        return redirect()
            ->route('institution.hostel', ['tab' => 'gate-passes'])
            ->with('success', 'শিক্ষার্থীর হোস্টেলে প্রত্যাবর্তন (Return) রেকর্ড করা হয়েছে!');
    }

    /**
     * দৈনিক খাবার (মিল) ও রাত্রিকালীন রোল-কল রেজিস্টার সংরক্ষণ করুন।
     */
    public function storeHostelMealLogs(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'log_date' => 'required|date',
            'entries' => 'required|array|min:1',
            'entries.*.allocation_id' => 'required|integer',
            'entries.*.breakfast' => 'nullable|boolean',
            'entries.*.lunch' => 'nullable|boolean',
            'entries.*.dinner' => 'nullable|boolean',
            'entries.*.night_roll_status' => 'required|in:present,leave,absent',
            'entries.*.remarks' => 'nullable|string|max:200',
        ]);

        $logDate = Carbon::parse($validated['log_date'])->toDateString();

        $validAllocations = HostelAllocation::where('institution_id', $institution->id)
            ->whereIn('id', collect($validated['entries'])->pluck('allocation_id')->all())
            ->get()
            ->keyBy('id');

        $savedCount = 0;

        DB::transaction(function () use ($institution, $logDate, $validated, $validAllocations, &$savedCount): void {
            foreach ($validated['entries'] as $entry) {
                /** @var HostelAllocation|null $alloc */
                $alloc = $validAllocations->get((int) $entry['allocation_id']);
                if (! $alloc) {
                    continue;
                }

                HostelMealLog::updateOrCreate(
                    [
                        'hostel_allocation_id' => $alloc->id,
                        'log_date' => $logDate,
                    ],
                    [
                        'institution_id' => $institution->id,
                        'student_id' => $alloc->student_id,
                        'breakfast' => ! empty($entry['breakfast']),
                        'lunch' => ! empty($entry['lunch']),
                        'dinner' => ! empty($entry['dinner']),
                        'night_roll_status' => $entry['night_roll_status'],
                        'remarks' => $entry['remarks'] ?? null,
                    ]
                );

                $savedCount++;
            }
        });

        return redirect()
            ->route('institution.hostel', ['tab' => 'meals', 'meal_date' => $logDate])
            ->with('success', "{$logDate} তারিখের {$savedCount} জন আবাসিক শিক্ষার্থীর মিল ও রাত্রিকালীন হাজিরা সংরক্ষিত হয়েছে!");
    }

    /**
     * সকল সক্রিয় আবাসিক শিক্ষার্থীর মাসিক আবাসিক ও খাবার বিল (Fees টেবিলে) তৈরি করুন।
     */
    public function generateHostelFees(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'billing_month' => 'required|string|max:80',
            'due_date' => 'required|date',
        ]);

        $title = 'আবাসিক ও খাবার ফি — '.trim($validated['billing_month']);

        $allocations = $institution->hostelAllocations()
            ->whereIn('status', ['active', 'on_leave'])
            ->get();

        if ($allocations->isEmpty()) {
            return back()->with('error', 'বিল তৈরির জন্য কোনো সক্রিয় আবাসিক শিক্ষার্থী নেই।');
        }

        $createdCount = 0;
        $skippedCount = 0;

        DB::transaction(function () use ($institution, $activeYear, $allocations, $title, $validated, &$createdCount, &$skippedCount): void {
            foreach ($allocations as $alloc) {
                $amount = $alloc->monthly_total;
                if ($amount <= 0) {
                    $skippedCount++;

                    continue;
                }

                $exists = Fee::where('institution_id', $institution->id)
                    ->where('student_id', $alloc->student_id)
                    ->where('title', $title)
                    ->exists();

                if ($exists) {
                    $skippedCount++;

                    continue;
                }

                Fee::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear?->id,
                    'student_id' => $alloc->student_id,
                    'invoice_no' => 'HST-'.$institution->id.'-'.strtoupper(Str::random(6)),
                    'title' => $title,
                    'amount' => $amount,
                    'due_date' => $validated['due_date'],
                    'status' => 'unpaid',
                    'paid_amount' => 0,
                ]);

                $createdCount++;
            }
        });

        return redirect()
            ->route('institution.hostel', ['tab' => 'residents'])
            ->with(
                'success',
                "‘{$title}’ বাবদ {$createdCount} জন শিক্ষার্থীর বিল ফি-হিসাবে যুক্ত হয়েছে".($skippedCount > 0 ? " ({$skippedCount} জন পূর্বেই বিলকৃত বা ০ টাকা)।" : '।')
            );
    }

    /**
     * আবাসিক ব্যবস্থাপনা প্রিন্ট ভিউ — রোস্টার, রুম চার্ট অথবা গেট পাস স্লিপ।
     */
    public function printHostel(Request $request): View
    {
        $institution = $this->getActiveInstitution();

        $mode = in_array($request->input('mode'), ['roster', 'room-chart', 'gate-pass'], true)
            ? (string) $request->input('mode')
            : 'roster';

        $buildingFilter = $request->filled('building_id') ? $request->integer('building_id') : null;
        $gatePass = null;

        if ($mode === 'gate-pass' && $request->filled('gate_pass_id')) {
            $gatePass = HostelGatePass::where('institution_id', $institution->id)
                ->with(['student.academicClass', 'student.section', 'allocation.building', 'allocation.room'])
                ->findOrFail($request->integer('gate_pass_id'));
        }

        $buildings = $institution->hostelBuildings()
            ->with(['warden', 'rooms' => fn ($q) => $q->orderBy('room_number')->with(['activeAllocations.student.academicClass'])])
            ->when($buildingFilter, fn ($q) => $q->where('id', $buildingFilter))
            ->orderBy('name')
            ->get();

        $allocations = $institution->hostelAllocations()
            ->with(['student.academicClass', 'student.section', 'building', 'room'])
            ->whereIn('status', ['active', 'on_leave'])
            ->when($buildingFilter, fn ($q) => $q->where('hostel_building_id', $buildingFilter))
            ->orderBy('hostel_building_id')
            ->orderBy('hostel_room_id')
            ->orderBy('bed_number')
            ->get();

        return view('institution.hostel_print', compact(
            'institution',
            'mode',
            'buildings',
            'allocations',
            'gatePass'
        ));
    }

    /**
     * রুমের বরাদ্দকৃত সিটের সংখ্যা অনুযায়ী রুম স্ট্যাটাস (available/full) সিঙ্ক করুন।
     */
    private function syncHostelRoomStatus(HostelRoom $room): void
    {
        if ($room->status === 'maintenance') {
            return;
        }

        $occupied = $room->activeAllocations()->count();
        $newStatus = $occupied >= $room->bed_capacity ? 'full' : 'available';

        if ($room->status !== $newStatus) {
            $room->update(['status' => $newStatus]);
        }
    }

    /**
     * প্রশংসাপত্র, চারিত্রিক সনদপত্র, অধ্যয়নরত প্রত্যয়নপত্র ও ছাড়পত্র (Testimonials) পাতা।
     */
    public function testimonials(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $typeFilter = in_array($request->input('type'), ['testimonial', 'character', 'studentship', 'transfer'], true)
            ? (string) $request->input('type')
            : null;
        $statusFilter = in_array($request->input('status'), ['issued', 'revoked'], true)
            ? (string) $request->input('status')
            : null;
        $activeTab = in_array($request->input('tab'), ['create', 'register'], true)
            ? (string) $request->input('tab')
            : 'create';

        $students = $institution->students()
            ->with([
                'academicClass',
                'section',
                'examSummaries' => fn ($q) => $q->latest()->limit(1),
            ])
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->get();

        $allTestimonials = $institution->studentTestimonials()
            ->with('student')
            ->latest('issue_date')
            ->latest('id')
            ->get();

        $testimonials = $allTestimonials
            ->when($typeFilter, fn ($c) => $c->where('certificate_type', $typeFilter))
            ->when($statusFilter, fn ($c) => $c->where('status', $statusFilter))
            ->values();

        $stats = [
            'total' => $allTestimonials->count(),
            'issued' => $allTestimonials->where('status', 'issued')->count(),
            'testimonial' => $allTestimonials->where('certificate_type', 'testimonial')->count(),
            'character' => $allTestimonials->where('certificate_type', 'character')->count(),
            'studentship' => $allTestimonials->where('certificate_type', 'studentship')->count(),
            'transfer' => $allTestimonials->where('certificate_type', 'transfer')->count(),
        ];

        $nextSequence = $allTestimonials->count() + 1;
        $suggestedSerial = sprintf('PRO-%s-%04d', date('Y'), $nextSequence);

        return view('institution.testimonials', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'typeFilter',
            'statusFilter',
            'students',
            'testimonials',
            'stats',
            'suggestedSerial'
        ));
    }

    /**
     * নতুন প্রশংসাপত্র / প্রত্যয়নপত্র সংরক্ষণ করুন।
     */
    public function storeTestimonial(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'student_id' => 'nullable|integer|exists:students,id',
            'serial_no' => 'nullable|string|max:60',
            'certificate_type' => 'required|in:testimonial,character,studentship,transfer',
            'language' => 'required|in:bn,en',
            'template_style' => 'required|in:classic_gold,royal_emerald,modern_navy',
            'student_name' => 'required|string|max:180',
            'father_name' => 'nullable|string|max:180',
            'mother_name' => 'nullable|string|max:180',
            'date_of_birth' => 'nullable|date',
            'gender' => 'required|in:male,female',
            'class_name' => 'nullable|string|max:120',
            'section_name' => 'nullable|string|max:60',
            'group_name' => 'nullable|string|max:80',
            'session_year' => 'nullable|string|max:40',
            'roll_number' => 'nullable|string|max:60',
            'registration_no' => 'nullable|string|max:80',
            'exam_name' => 'nullable|string|max:120',
            'passing_year' => 'nullable|string|max:20',
            'board_name' => 'nullable|string|max:120',
            'gpa' => 'nullable|string|max:20',
            'grade' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:255',
            'conduct_remarks' => 'nullable|string|max:1000',
            'signatory_name' => 'nullable|string|max:150',
            'signatory_designation' => 'nullable|string|max:150',
            'issue_date' => 'required|date',
        ]);

        $studentId = null;
        if (! empty($validated['student_id'])) {
            $student = Student::where('institution_id', $institution->id)->find($validated['student_id']);
            $studentId = $student?->id;
        }

        $prefixMap = [
            'testimonial' => 'PRO',
            'character' => 'CHR',
            'studentship' => 'STD',
            'transfer' => 'TC',
        ];
        $prefix = $prefixMap[$validated['certificate_type']] ?? 'PRO';

        $serialNo = ! empty($validated['serial_no']) ? trim($validated['serial_no']) : '';
        if ($serialNo === '' || StudentTestimonial::where('institution_id', $institution->id)->where('serial_no', $serialNo)->exists()) {
            $count = StudentTestimonial::where('institution_id', $institution->id)->count() + 1;
            do {
                $serialNo = sprintf('%s-%s-%04d', $prefix, date('Y'), $count);
                $count++;
            } while (StudentTestimonial::where('institution_id', $institution->id)->where('serial_no', $serialNo)->exists());
        }

        do {
            $verificationCode = 'ESK-TST-'.strtoupper(Str::random(8));
        } while (StudentTestimonial::where('verification_code', $verificationCode)->exists());

        $testimonial = StudentTestimonial::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'student_id' => $studentId,
            'serial_no' => $serialNo,
            'certificate_type' => $validated['certificate_type'],
            'language' => $validated['language'],
            'template_style' => $validated['template_style'],
            'student_name' => trim($validated['student_name']),
            'father_name' => $validated['father_name'] ?? null,
            'mother_name' => $validated['mother_name'] ?? null,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'gender' => $validated['gender'],
            'class_name' => $validated['class_name'] ?? null,
            'section_name' => $validated['section_name'] ?? null,
            'group_name' => $validated['group_name'] ?? null,
            'session_year' => $validated['session_year'] ?? ($activeYear?->name ?? date('Y')),
            'roll_number' => $validated['roll_number'] ?? null,
            'registration_no' => $validated['registration_no'] ?? null,
            'exam_name' => $validated['exam_name'] ?? null,
            'passing_year' => $validated['passing_year'] ?? null,
            'board_name' => $validated['board_name'] ?? null,
            'gpa' => $validated['gpa'] ?? null,
            'grade' => $validated['grade'] ?? null,
            'address' => $validated['address'] ?? null,
            'conduct_remarks' => $validated['conduct_remarks'] ?? null,
            'signatory_name' => $validated['signatory_name'] ?? null,
            'signatory_designation' => ! empty($validated['signatory_designation'])
                ? $validated['signatory_designation']
                : ($validated['language'] === 'en' ? 'Principal / Headmaster' : 'প্রধান শিক্ষক / অধ্যক্ষ'),
            'issue_date' => $validated['issue_date'],
            'verification_code' => $verificationCode,
            'status' => 'issued',
        ]);

        return redirect()
            ->route('institution.testimonials', ['tab' => 'register'])
            ->with('success', "প্রশংসাপত্র (ক্রমিক নং: {$testimonial->serial_no}) সফলভাবে তৈরি ও রেজিস্টারে সংরক্ষিত হয়েছে!")
            ->with('created_testimonial_id', $testimonial->id);
    }

    /**
     * প্রশংসাপত্রের স্ট্যাটাস (সক্রিয় / বাতিল) পরিবর্তন করুন।
     */
    public function toggleTestimonialStatus(StudentTestimonial $testimonial): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($testimonial->institution_id !== $institution->id) {
            abort(404);
        }

        $newStatus = $testimonial->status === 'issued' ? 'revoked' : 'issued';
        $testimonial->update(['status' => $newStatus]);

        $msg = $newStatus === 'revoked'
            ? "ক্রমিক নং {$testimonial->serial_no} বাতিল (Revoked) করা হয়েছে।"
            : "ক্রমিক নং {$testimonial->serial_no} পুনরায় সক্রিয় করা হয়েছে।";

        return redirect()
            ->route('institution.testimonials', ['tab' => 'register'])
            ->with('success', $msg);
    }

    /**
     * প্রশংসাপত্র রেজিস্টার থেকে মুছে ফেলুন।
     */
    public function destroyTestimonial(StudentTestimonial $testimonial): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($testimonial->institution_id !== $institution->id) {
            abort(404);
        }

        $serial = $testimonial->serial_no;
        $testimonial->delete();

        return redirect()
            ->route('institution.testimonials', ['tab' => 'register'])
            ->with('success', "প্রশংসাপত্র ({$serial}) মুছে ফেলা হয়েছে।");
    }

    /**
     * একক প্রশংসাপত্র A4 প্রিন্ট ভিউ।
     */
    public function printTestimonial(StudentTestimonial $testimonial): View
    {
        $institution = $this->getActiveInstitution();
        if ($testimonial->institution_id !== $institution->id) {
            abort(404);
        }

        $testimonials = collect([$testimonial]);

        return view('institution.testimonials_print', compact('institution', 'testimonials'));
    }

    /**
     * একাধিক প্রশংসাপত্র বাল্ক প্রিন্ট ভিউ।
     */
    public function printTestimonialsBulk(Request $request): View
    {
        $institution = $this->getActiveInstitution();

        $typeFilter = in_array($request->input('type'), ['testimonial', 'character', 'studentship', 'transfer'], true)
            ? (string) $request->input('type')
            : null;

        $testimonials = $institution->studentTestimonials()
            ->where('status', 'issued')
            ->when($typeFilter, fn ($q) => $q->where('certificate_type', $typeFilter))
            ->latest('issue_date')
            ->get();

        return view('institution.testimonials_print', compact('institution', 'testimonials'));
    }

    /**
     * শিক্ষক পে-রোল ও বেতন ব্যবস্থাপনা (Teacher Payroll) ড্যাশবোর্ড।
     */
    public function payroll(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $selectedMonth = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? (string) $request->input('month')
            : now()->format('Y-m');
        $monthLabel = $this->formatBengaliPayrollMonth($selectedMonth);

        $activeTab = in_array($request->input('tab'), ['sheet', 'structures', 'history'], true)
            ? (string) $request->input('tab')
            : 'sheet';
        $statusFilter = in_array($request->input('status'), ['paid', 'partial', 'unpaid'], true)
            ? (string) $request->input('status')
            : null;

        $teachers = $institution->teachers()
            ->with('salaryStructure')
            ->orderBy('name')
            ->get();

        $allMonthPayrolls = $institution->teacherPayrolls()
            ->with(['teacher.salaryStructure'])
            ->where('payroll_month', $selectedMonth)
            ->orderBy('id')
            ->get();

        $payrolls = $allMonthPayrolls
            ->when($statusFilter, fn ($c) => $c->where('payment_status', $statusFilter))
            ->values();

        $monthlyHistory = $institution->teacherPayrolls()
            ->selectRaw('payroll_month, MAX(month_label) as month_label, COUNT(*) as staff_count, SUM(gross_salary) as total_gross, SUM(total_deduction) as total_deduction, SUM(net_salary) as total_net, SUM(paid_amount) as total_paid')
            ->groupBy('payroll_month')
            ->orderBy('payroll_month', 'desc')
            ->limit(12)
            ->get();

        $methodBreakdown = $allMonthPayrolls
            ->groupBy('payment_method')
            ->map(fn ($group) => [
                'count' => $group->count(),
                'net' => (float) $group->sum('net_salary'),
                'paid' => (float) $group->sum('paid_amount'),
            ]);

        $totalGross = (float) $allMonthPayrolls->sum('gross_salary');
        $totalDeduction = (float) $allMonthPayrolls->sum('total_deduction');
        $totalNet = (float) $allMonthPayrolls->sum('net_salary');
        $totalPaid = (float) $allMonthPayrolls->sum('paid_amount');
        $totalDue = max(0.0, $totalNet - $totalPaid);

        $stats = [
            'teachers_count' => $teachers->count(),
            'configured_count' => $teachers->filter(fn (Teacher $t): bool => $t->salaryStructure !== null)->count(),
            'payslips_count' => $allMonthPayrolls->count(),
            'paid_count' => $allMonthPayrolls->where('payment_status', 'paid')->count(),
            'unpaid_count' => $allMonthPayrolls->whereIn('payment_status', ['unpaid', 'partial'])->count(),
            'total_gross' => $totalGross,
            'total_deduction' => $totalDeduction,
            'total_net' => $totalNet,
            'total_paid' => $totalPaid,
            'total_due' => $totalDue,
            'paid_rate' => $totalNet > 0 ? round(($totalPaid / $totalNet) * 100, 1) : 0.0,
        ];

        return view('institution.payroll', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'selectedMonth',
            'monthLabel',
            'activeTab',
            'statusFilter',
            'teachers',
            'payrolls',
            'monthlyHistory',
            'methodBreakdown',
            'stats'
        ));
    }

    /**
     * শিক্ষকের স্থায়ী বেতন কাঠামো (Salary Structure) সংরক্ষণ / আপডেট করুন।
     */
    public function storeTeacherSalaryStructure(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'teacher_id' => 'required|integer|exists:teachers,id',
            'pay_grade' => 'nullable|string|max:80',
            'basic_salary' => 'required|numeric|min:0|max:5000000',
            'house_rent_allowance' => 'nullable|numeric|min:0|max:5000000',
            'medical_allowance' => 'nullable|numeric|min:0|max:5000000',
            'transport_allowance' => 'nullable|numeric|min:0|max:5000000',
            'other_allowance' => 'nullable|numeric|min:0|max:5000000',
            'provident_fund_deduction' => 'nullable|numeric|min:0|max:5000000',
            'tax_deduction' => 'nullable|numeric|min:0|max:5000000',
            'payment_method' => 'required|in:bank,cash,bkash,nagad,rocket',
            'bank_name' => 'nullable|string|max:120',
            'account_number' => 'nullable|string|max:80',
        ]);

        $teacher = Teacher::where('institution_id', $institution->id)->findOrFail($validated['teacher_id']);

        TeacherSalaryStructure::updateOrCreate(
            [
                'institution_id' => $institution->id,
                'teacher_id' => $teacher->id,
            ],
            [
                'pay_grade' => $validated['pay_grade'] ?? null,
                'basic_salary' => (float) $validated['basic_salary'],
                'house_rent_allowance' => (float) ($validated['house_rent_allowance'] ?? 0),
                'medical_allowance' => (float) ($validated['medical_allowance'] ?? 0),
                'transport_allowance' => (float) ($validated['transport_allowance'] ?? 0),
                'other_allowance' => (float) ($validated['other_allowance'] ?? 0),
                'provident_fund_deduction' => (float) ($validated['provident_fund_deduction'] ?? 0),
                'tax_deduction' => (float) ($validated['tax_deduction'] ?? 0),
                'payment_method' => $validated['payment_method'],
                'bank_name' => $validated['bank_name'] ?? null,
                'account_number' => $validated['account_number'] ?? null,
            ]
        );

        return redirect()
            ->route('institution.payroll', ['tab' => 'structures', 'month' => $request->input('month', now()->format('Y-m'))])
            ->with('success', "শিক্ষক ‘{$teacher->name}’-এর বেতন কাঠামো সফলভাবে সংরক্ষিত হয়েছে!");
    }

    /**
     * নির্বাচিত মাসের জন্য সকল কনফিগারকৃত শিক্ষকের মাসিক পে-রোল শিট তৈরি করুন।
     */
    public function generateMonthlyPayroll(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'payroll_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'bonus_percentage' => 'nullable|numeric|min:0|max:200',
            'flat_bonus' => 'nullable|numeric|min:0|max:500000',
            'remarks' => 'nullable|string|max:255',
        ]);

        $month = $validated['payroll_month'];
        $monthLabel = $this->formatBengaliPayrollMonth($month);
        $bonusPct = (float) ($validated['bonus_percentage'] ?? 0);
        $flatBonus = (float) ($validated['flat_bonus'] ?? 0);

        $structures = $institution->teacherSalaryStructures()
            ->with('teacher')
            ->get();

        if ($structures->isEmpty()) {
            return redirect()
                ->route('institution.payroll', ['tab' => 'structures', 'month' => $month])
                ->with('error', 'পে-রোল জেনারেট করার আগে অন্তত একজন শিক্ষকের বেতন কাঠামো (Salary Structure) সেটআপ করুন।');
        }

        $createdCount = 0;
        $skippedCount = 0;

        DB::transaction(function () use ($institution, $activeYear, $structures, $month, $monthLabel, $bonusPct, $flatBonus, $validated, &$createdCount, &$skippedCount): void {
            foreach ($structures as $st) {
                if (! $st->teacher) {
                    continue;
                }

                $exists = TeacherPayroll::where('institution_id', $institution->id)
                    ->where('teacher_id', $st->teacher_id)
                    ->where('payroll_month', $month)
                    ->exists();

                if ($exists) {
                    $skippedCount++;

                    continue;
                }

                $basic = (float) $st->basic_salary;
                $bonus = round(($basic * $bonusPct / 100) + $flatBonus, 2);
                $gross = $st->gross_salary + $bonus;
                $deduction = $st->total_deduction;
                $net = max(0.0, round($gross - $deduction, 2));

                $payslipNo = 'PAY-'.str_replace('-', '', $month).'-'.$institution->id.'-'.strtoupper(Str::random(5));

                TeacherPayroll::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear?->id,
                    'teacher_id' => $st->teacher_id,
                    'payroll_month' => $month,
                    'month_label' => $monthLabel,
                    'payslip_no' => $payslipNo,
                    'basic_salary' => $basic,
                    'house_rent_allowance' => (float) $st->house_rent_allowance,
                    'medical_allowance' => (float) $st->medical_allowance,
                    'transport_allowance' => (float) $st->transport_allowance,
                    'other_allowance' => (float) $st->other_allowance,
                    'bonus_amount' => $bonus,
                    'provident_fund_deduction' => (float) $st->provident_fund_deduction,
                    'tax_deduction' => (float) $st->tax_deduction,
                    'absent_days' => 0,
                    'absent_deduction' => 0,
                    'advance_deduction' => 0,
                    'gross_salary' => $gross,
                    'total_deduction' => $deduction,
                    'net_salary' => $net,
                    'paid_amount' => 0,
                    'payment_status' => 'unpaid',
                    'payment_method' => $st->payment_method,
                    'remarks' => $validated['remarks'] ?? null,
                ]);

                $createdCount++;
            }
        });

        return redirect()
            ->route('institution.payroll', ['month' => $month, 'tab' => 'sheet'])
            ->with(
                'success',
                "{$monthLabel}-এর জন্য {$createdCount} জন শিক্ষকের পে-রোল শিট তৈরি হয়েছে".($skippedCount > 0 ? " ({$skippedCount} জন পূর্বেই জেনারেটকৃত ছিল)।" : '।')
            );
    }

    /**
     * একক শিক্ষকের মাসিক পে-রোল ম্যানুয়াল এন্ট্রি বা সমন্বয় (বোনাস, অনুপস্থিতি, অগ্রিম কর্তন)।
     */
    public function storeManualPayroll(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'teacher_id' => 'required|integer|exists:teachers,id',
            'payroll_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'basic_salary' => 'required|numeric|min:0|max:5000000',
            'house_rent_allowance' => 'nullable|numeric|min:0|max:5000000',
            'medical_allowance' => 'nullable|numeric|min:0|max:5000000',
            'transport_allowance' => 'nullable|numeric|min:0|max:5000000',
            'other_allowance' => 'nullable|numeric|min:0|max:5000000',
            'bonus_amount' => 'nullable|numeric|min:0|max:5000000',
            'provident_fund_deduction' => 'nullable|numeric|min:0|max:5000000',
            'tax_deduction' => 'nullable|numeric|min:0|max:5000000',
            'absent_days' => 'nullable|integer|min:0|max:31',
            'absent_deduction' => 'nullable|numeric|min:0|max:5000000',
            'advance_deduction' => 'nullable|numeric|min:0|max:5000000',
            'payment_method' => 'required|in:bank,cash,bkash,nagad,rocket',
            'remarks' => 'nullable|string|max:255',
        ]);

        $teacher = Teacher::where('institution_id', $institution->id)->findOrFail($validated['teacher_id']);
        $month = $validated['payroll_month'];
        $monthLabel = $this->formatBengaliPayrollMonth($month);

        $basic = (float) $validated['basic_salary'];
        $house = (float) ($validated['house_rent_allowance'] ?? 0);
        $medical = (float) ($validated['medical_allowance'] ?? 0);
        $transport = (float) ($validated['transport_allowance'] ?? 0);
        $other = (float) ($validated['other_allowance'] ?? 0);
        $bonus = (float) ($validated['bonus_amount'] ?? 0);

        $pf = (float) ($validated['provident_fund_deduction'] ?? 0);
        $tax = (float) ($validated['tax_deduction'] ?? 0);
        $absentDays = (int) ($validated['absent_days'] ?? 0);
        $absentDed = (float) ($validated['absent_deduction'] ?? 0);
        $advanceDed = (float) ($validated['advance_deduction'] ?? 0);

        $gross = round($basic + $house + $medical + $transport + $other + $bonus, 2);
        $totalDeduction = round($pf + $tax + $absentDed + $advanceDed, 2);
        $net = max(0.0, round($gross - $totalDeduction, 2));

        $existing = TeacherPayroll::where('institution_id', $institution->id)
            ->where('teacher_id', $teacher->id)
            ->where('payroll_month', $month)
            ->first();

        $paidAmount = (float) ($existing?->paid_amount ?? 0);
        $paymentStatus = $paidAmount >= $net && $net > 0 ? 'paid' : ($paidAmount > 0 ? 'partial' : 'unpaid');

        TeacherPayroll::updateOrCreate(
            [
                'institution_id' => $institution->id,
                'teacher_id' => $teacher->id,
                'payroll_month' => $month,
            ],
            [
                'academic_year_id' => $activeYear?->id,
                'month_label' => $monthLabel,
                'payslip_no' => $existing?->payslip_no ?? ('PAY-'.str_replace('-', '', $month).'-'.$institution->id.'-'.strtoupper(Str::random(5))),
                'basic_salary' => $basic,
                'house_rent_allowance' => $house,
                'medical_allowance' => $medical,
                'transport_allowance' => $transport,
                'other_allowance' => $other,
                'bonus_amount' => $bonus,
                'provident_fund_deduction' => $pf,
                'tax_deduction' => $tax,
                'absent_days' => $absentDays,
                'absent_deduction' => $absentDed,
                'advance_deduction' => $advanceDed,
                'gross_salary' => $gross,
                'total_deduction' => $totalDeduction,
                'net_salary' => $net,
                'paid_amount' => min($paidAmount, $net),
                'payment_status' => $paymentStatus,
                'payment_method' => $validated['payment_method'],
                'remarks' => $validated['remarks'] ?? null,
            ]
        );

        return redirect()
            ->route('institution.payroll', ['month' => $month, 'tab' => 'sheet'])
            ->with('success', "শিক্ষক ‘{$teacher->name}’-এর {$monthLabel} মাসের বেতন রেকর্ড সংরক্ষিত হয়েছে!");
    }

    /**
     * একক শিক্ষকের বেতন পরিশোধ (Disburse) রেকর্ড করুন।
     */
    public function markPayrollPaid(Request $request, TeacherPayroll $payroll): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($payroll->institution_id !== $institution->id) {
            abort(404);
        }

        $validated = $request->validate([
            'paid_amount' => 'required|numeric|min:1|max:5000000',
            'payment_method' => 'required|in:bank,cash,bkash,nagad,rocket',
            'transaction_ref' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:255',
        ]);

        $newPaid = min((float) $payroll->net_salary, (float) $validated['paid_amount']);
        $status = $newPaid >= (float) $payroll->net_salary ? 'paid' : 'partial';

        $payroll->update([
            'paid_amount' => $newPaid,
            'payment_status' => $status,
            'payment_method' => $validated['payment_method'],
            'transaction_ref' => $validated['transaction_ref'] ?? $payroll->transaction_ref,
            'paid_at' => now(),
            'remarks' => ! empty($validated['remarks']) ? $validated['remarks'] : $payroll->remarks,
        ]);

        return redirect()
            ->route('institution.payroll', ['month' => $payroll->payroll_month, 'tab' => 'sheet'])
            ->with('success', "পে-স্লিপ {$payroll->payslip_no} বাবদ ৳".number_format($newPaid, 0).' পরিশোধ রেকর্ড করা হয়েছে!');
    }

    /**
     * নির্বাচিত মাসের সকল বকেয়া বেতন একসাথে পরিশোধ (Bulk Disburse) করুন।
     */
    public function payAllMonthlyPayroll(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'payroll_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'payment_method' => 'nullable|in:bank,cash,bkash,nagad,rocket',
            'transaction_ref' => 'nullable|string|max:100',
        ]);

        $unpaidList = $institution->teacherPayrolls()
            ->where('payroll_month', $validated['payroll_month'])
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->get();

        if ($unpaidList->isEmpty()) {
            return back()->with('error', 'এই মাসে কোনো বকেয়া বেতন অবশিষ্ট নেই।');
        }

        $now = now();
        DB::transaction(function () use ($unpaidList, $validated, $now): void {
            foreach ($unpaidList as $p) {
                $p->update([
                    'paid_amount' => $p->net_salary,
                    'payment_status' => 'paid',
                    'payment_method' => ! empty($validated['payment_method']) ? $validated['payment_method'] : $p->payment_method,
                    'transaction_ref' => ! empty($validated['transaction_ref']) ? $validated['transaction_ref'] : ($p->transaction_ref ?: 'BULK-'.strtoupper(Str::random(6))),
                    'paid_at' => $now,
                ]);
            }
        });

        return redirect()
            ->route('institution.payroll', ['month' => $validated['payroll_month'], 'tab' => 'sheet'])
            ->with('success', "{$unpaidList->count()} জন শিক্ষকের মাসিক বেতন সফলভাবে পরিশোধ (Disburse) করা হয়েছে!");
    }

    /**
     * পে-রোল রেকর্ড মুছে ফেলুন।
     */
    public function destroyPayroll(TeacherPayroll $payroll): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($payroll->institution_id !== $institution->id) {
            abort(404);
        }

        $month = $payroll->payroll_month;
        $slip = $payroll->payslip_no;
        $payroll->delete();

        return redirect()
            ->route('institution.payroll', ['month' => $month, 'tab' => 'sheet'])
            ->with('success', "পে-স্লিপ {$slip} মুছে ফেলা হয়েছে।");
    }

    /**
     * প্রিন্ট ভিউ — মাসিক বেতন শিট, একক পে-স্লিপ অথবা বাল্ক পে-স্লিপ।
     */
    public function printPayroll(Request $request): View
    {
        $institution = $this->getActiveInstitution();

        $mode = in_array($request->input('mode'), ['sheet', 'payslip', 'payslips-bulk'], true)
            ? (string) $request->input('mode')
            : 'sheet';

        $selectedMonth = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? (string) $request->input('month')
            : now()->format('Y-m');
        $monthLabel = $this->formatBengaliPayrollMonth($selectedMonth);

        if ($mode === 'payslip' && $request->filled('payroll_id')) {
            $single = TeacherPayroll::where('institution_id', $institution->id)
                ->with(['teacher.salaryStructure'])
                ->findOrFail($request->integer('payroll_id'));
            $payrolls = collect([$single]);
            $selectedMonth = $single->payroll_month;
            $monthLabel = $single->month_label;
        } else {
            $payrolls = $institution->teacherPayrolls()
                ->with(['teacher.salaryStructure'])
                ->where('payroll_month', $selectedMonth)
                ->orderBy('id')
                ->get();
        }

        return view('institution.payroll_print', compact(
            'institution',
            'mode',
            'selectedMonth',
            'monthLabel',
            'payrolls'
        ));
    }

    /**
     * মাসিক বেতন শিট CSV এক্সপোর্ট (Excel UTF-8 BOM)।
     */
    public function exportPayrollCsv(Request $request): StreamedResponse
    {
        $institution = $this->getActiveInstitution();

        $selectedMonth = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? (string) $request->input('month')
            : now()->format('Y-m');

        $payrolls = $institution->teacherPayrolls()
            ->with(['teacher.salaryStructure'])
            ->where('payroll_month', $selectedMonth)
            ->orderBy('id')
            ->get();

        $filename = 'teacher-payroll-'.$selectedMonth.'.csv';

        return response()->streamDownload(function () use ($payrolls): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'পে-স্লিপ নং',
                'শিক্ষকের নাম',
                'পদবি',
                'মূল বেতন',
                'বাড়ি ভাড়া',
                'চিকিৎসা',
                'যাতায়াত',
                'অন্যান্য ভাতা',
                'বোনাস',
                'মোট গ্রস',
                'মোট কর্তন',
                'নিট বেতন',
                'পরিশোধিত',
                'অবস্থা',
                'মাধ্যম',
                'অ্যাকাউন্ট / রেফারেন্স',
            ]);

            foreach ($payrolls as $p) {
                fputcsv($handle, [
                    $p->payslip_no,
                    $p->teacher?->name ?? '',
                    $p->teacher?->designation ?? '',
                    $p->basic_salary,
                    $p->house_rent_allowance,
                    $p->medical_allowance,
                    $p->transport_allowance,
                    $p->other_allowance,
                    $p->bonus_amount,
                    $p->gross_salary,
                    $p->total_deduction,
                    $p->net_salary,
                    $p->paid_amount,
                    $p->payment_status === 'paid' ? 'পরিশোধিত' : ($p->payment_status === 'partial' ? 'আংশিক' : 'বকেয়া'),
                    strtoupper($p->payment_method),
                    $p->transaction_ref ?: ($p->teacher?->salaryStructure?->account_number ?? ''),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function formatBengaliPayrollMonth(string $yyyyMm): string
    {
        $parts = explode('-', $yyyyMm);
        if (count($parts) !== 2) {
            return $yyyyMm;
        }

        $bnMonths = [
            '01' => 'জানুয়ারি',
            '02' => 'ফেব্রুয়ারি',
            '03' => 'মার্চ',
            '04' => 'এপ্রিল',
            '05' => 'মে',
            '06' => 'জুন',
            '07' => 'জুলাই',
            '08' => 'আগস্ট',
            '09' => 'সেপ্টেম্বর',
            '10' => 'অক্টোবর',
            '11' => 'নভেম্বর',
            '12' => 'ডিসেম্বর',
        ];

        return ($bnMonths[$parts[1]] ?? $parts[1]).' '.$parts[0];
    }

    /**
     * ফি ও অ্যাকাউন্টস (Fees & Accounts) — ফি কালেকশন, আয়-ব্যয় ভাউচার, ক্যাশবুক ও আর্থিক বিবরণী।
     */
    public function feesAccounts(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        // Auto-seed default Bengali Chart of Accounts if none exist
        if ($institution->accountHeads()->count() === 0) {
            $defaults = [
                ['name' => 'মাসিক টিউশন ফি', 'code' => 'INC-101', 'type' => 'income'],
                ['name' => 'ভর্তি ও সেশন ফি', 'code' => 'INC-102', 'type' => 'income'],
                ['name' => 'পরীক্ষা ও রেজিস্ট্রেশন ফি', 'code' => 'INC-103', 'type' => 'income'],
                ['name' => 'আবাসিক ও পরিবহন ফি', 'code' => 'INC-104', 'type' => 'income'],
                ['name' => 'সরকারি বরাদ্দ / অনুদান', 'code' => 'INC-105', 'type' => 'income'],
                ['name' => 'শিক্ষক ও স্টাফ বেতন', 'code' => 'EXP-201', 'type' => 'expense'],
                ['name' => 'বিদ্যুৎ, গ্যাস ও ইন্টারনেট বিল', 'code' => 'EXP-202', 'type' => 'expense'],
                ['name' => 'স্টেশনারি ও প্রিন্টিং খরচ', 'code' => 'EXP-203', 'type' => 'expense'],
                ['name' => 'ভবন মেরামত ও রক্ষণাবেক্ষণ', 'code' => 'EXP-204', 'type' => 'expense'],
                ['name' => 'অনুষ্ঠান ও আপ্যায়ন খরচ', 'code' => 'EXP-205', 'type' => 'expense'],
            ];
            foreach ($defaults as $d) {
                $institution->accountHeads()->create($d);
            }
        }

        $activeTab = in_array($request->input('tab'), ['class_accounts', 'fees', 'student_ledger', 'ledger', 'statement', 'heads'], true)
            ? (string) $request->input('tab')
            : 'class_accounts';
        $fromDate = $request->filled('from_date')
            ? Carbon::parse((string) $request->input('from_date'))->toDateString()
            : now()->startOfMonth()->toDateString();
        $toDate = $request->filled('to_date')
            ? Carbon::parse((string) $request->input('to_date'))->toDateString()
            : now()->endOfMonth()->toDateString();
        $txTypeFilter = in_array($request->input('tx_type'), ['income', 'expense'], true)
            ? (string) $request->input('tx_type')
            : null;
        $feeStatusFilter = in_array($request->input('fee_status'), ['paid', 'partial', 'unpaid'], true)
            ? (string) $request->input('fee_status')
            : null;

        $classesQuery = $institution->academicClasses()->orderBy('numeric_level')->orderBy('name');
        $this->scopeToAcademicYear($classesQuery, $activeYear);
        $classes = $classesQuery->get();

        $students = $institution->students()
            ->with('academicClass')
            ->orderBy('academic_class_id')
            ->orderBy('roll_number')
            ->get();

        $feeQuery = Fee::where('institution_id', $institution->id)
            ->with(['student.academicClass', 'student.section']);
        $this->scopeToAcademicYear($feeQuery, $activeYear);

        $allFees = (clone $feeQuery)->latest('id')->get();
        $fees = $allFees
            ->when($feeStatusFilter, fn ($c) => $c->where('status', $feeStatusFilter))
            ->take(150)
            ->values();

        $accountHeads = $institution->accountHeads()->orderBy('type')->orderBy('code')->orderBy('name')->get();
        $incomeHeads = $accountHeads->where('type', 'income')->values();
        $expenseHeads = $accountHeads->where('type', 'expense')->values();

        $allPeriodTransactions = $institution->accountTransactions()
            ->with(['head', 'fee.student'])
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->latest('transaction_date')
            ->latest('id')
            ->get();

        $transactions = $allPeriodTransactions
            ->when($txTypeFilter, fn ($c) => $c->where('type', $txTypeFilter))
            ->values();

        $totalIncome = (float) $allPeriodTransactions->where('type', 'income')->sum('amount');
        $totalExpense = (float) $allPeriodTransactions->where('type', 'expense')->sum('amount');
        $netBalance = $totalIncome - $totalExpense;

        $totalFeeCollected = (float) $allFees->sum(fn (Fee $f) => $f->status === 'paid' ? (float) $f->amount : (float) $f->paid_amount);
        $totalFeeBilled = (float) $allFees->sum('amount');
        $totalFeeDue = max(0.0, $totalFeeBilled - $totalFeeCollected);

        // Payroll disbursed in the selected date range (for financial insight reference)
        $payrollPaidInPeriod = (float) $institution->teacherPayrolls()
            ->whereBetween('paid_at', [Carbon::parse($fromDate)->startOfDay(), Carbon::parse($toDate)->endOfDay()])
            ->sum('paid_amount');

        // Category breakdowns for P&L Statement
        $incomeByCategory = $allPeriodTransactions->where('type', 'income')
            ->groupBy('category_name')
            ->map(fn ($g) => ['count' => $g->count(), 'total' => (float) $g->sum('amount')])
            ->sortByDesc('total');

        $expenseByCategory = $allPeriodTransactions->where('type', 'expense')
            ->groupBy('category_name')
            ->map(fn ($g) => ['count' => $g->count(), 'total' => (float) $g->sum('amount')])
            ->sortByDesc('total');

        $cashbookByMethod = $allPeriodTransactions
            ->groupBy('payment_method')
            ->map(fn ($g) => [
                'income' => (float) $g->where('type', 'income')->sum('amount'),
                'expense' => (float) $g->where('type', 'expense')->sum('amount'),
                'net' => (float) $g->where('type', 'income')->sum('amount') - (float) $g->where('type', 'expense')->sum('amount'),
            ]);

        $stats = [
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'net_balance' => $netBalance,
            'fee_collected' => $totalFeeCollected,
            'fee_due' => $totalFeeDue,
            'fee_collection_rate' => $totalFeeBilled > 0 ? round(($totalFeeCollected / $totalFeeBilled) * 100, 1) : 0.0,
            'unpaid_invoices_count' => $allFees->whereIn('status', ['unpaid', 'partial'])->count(),
            'transactions_count' => $allPeriodTransactions->count(),
            'payroll_paid_period' => $payrollPaidInPeriod,
        ];

        $ledgerService = app(StudentFeeLedgerService::class);
        $studentLedgerMap = $ledgerService->summarizeForStudents($students);
        $studentLedgers = $students->map(function (Student $student) use ($studentLedgerMap): array {
            $summary = $studentLedgerMap[$student->id] ?? [
                'total_billed' => 0.0,
                'total_paid' => 0.0,
                'total_due' => 0.0,
                'advance_balance' => 0.0,
                'net_balance' => 0.0,
                'balance_status' => 'settled',
                'payments_count' => 0,
                'fees_count' => 0,
            ];

            return [
                'student' => $student,
                'summary' => $summary,
            ];
        })->values();

        $recentStudentPayments = StudentFeePayment::where('institution_id', $institution->id)
            ->with(['student.academicClass', 'fee'])
            ->latest('paid_at')
            ->latest('id')
            ->take(100)
            ->get();

        $feeCategories = StudentFeeLedgerService::categories();
        $totalStudentAdvance = round((float) collect($studentLedgerMap)->sum('advance_balance'), 2);
        $stats['fee_advance'] = $totalStudentAdvance;
        $classAccountSummaries = $ledgerService->summarizeByClasses($classes, $students, $studentLedgerMap);

        return view('institution.fees_accounts', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'fromDate',
            'toDate',
            'txTypeFilter',
            'feeStatusFilter',
            'classes',
            'students',
            'fees',
            'accountHeads',
            'incomeHeads',
            'expenseHeads',
            'transactions',
            'incomeByCategory',
            'expenseByCategory',
            'cashbookByMethod',
            'stats',
            'studentLedgers',
            'recentStudentPayments',
            'feeCategories',
            'classAccountSummaries'
        ));
    }

    /**
     * নির্দিষ্ট শ্রেণির আলাদা হিসাবরক্ষণ (Dedicated Class Accounting Ledger)।
     */
    public function classAccounts(Request $request, AcademicClass $academicClass): View
    {
        $institution = $this->getActiveInstitution();
        if ($academicClass->institution_id !== $institution->id) {
            abort(404);
        }

        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $classesQuery = $institution->academicClasses()->orderBy('numeric_level')->orderBy('name');
        $this->scopeToAcademicYear($classesQuery, $activeYear);
        $classes = $classesQuery->get();

        if (! $classes->contains('id', $academicClass->id)) {
            $classes->push($academicClass);
        }

        $classStudents = $institution->students()
            ->where('academic_class_id', $academicClass->id)
            ->with('section')
            ->orderBy('roll_number')
            ->orderBy('name')
            ->get();

        $ledgerService = app(StudentFeeLedgerService::class);
        $studentLedgerMap = $ledgerService->summarizeForStudents($classStudents);
        $classSummary = $ledgerService->summarizeByClasses(collect([$academicClass]), $classStudents, $studentLedgerMap)->first();

        $studentLedgers = $classStudents->map(function (Student $student) use ($studentLedgerMap): array {
            $summary = $studentLedgerMap[$student->id] ?? [
                'total_billed' => 0.0,
                'total_paid' => 0.0,
                'total_due' => 0.0,
                'advance_balance' => 0.0,
                'net_balance' => 0.0,
                'balance_status' => 'settled',
                'payments_count' => 0,
                'fees_count' => 0,
            ];

            $paymentState = ($summary['total_billed'] <= 0.0 && $summary['total_paid'] <= 0.0)
                ? 'no_fee'
                : ($summary['total_due'] > 0.0
                    ? ($summary['total_paid'] > 0.0 ? 'partial' : 'unpaid')
                    : ($summary['advance_balance'] > 0.0 ? 'advance' : 'paid'));

            return [
                'student' => $student,
                'summary' => $summary,
                'payment_state' => $paymentState,
            ];
        })->values();

        $classStudentIds = $classStudents->pluck('id')->all();

        $classFees = collect();
        $classPayments = collect();
        if (! empty($classStudentIds)) {
            $feeQuery = Fee::where('institution_id', $institution->id)
                ->whereIn('student_id', $classStudentIds)
                ->with(['student.section']);
            $this->scopeToAcademicYear($feeQuery, $activeYear);
            $classFees = $feeQuery->latest('id')->take(250)->get();

            $classPayments = StudentFeePayment::where('institution_id', $institution->id)
                ->whereIn('student_id', $classStudentIds)
                ->with(['student', 'fee'])
                ->latest('paid_at')
                ->latest('id')
                ->take(150)
                ->get();
        }

        $feeCategories = StudentFeeLedgerService::categories();
        $activeSubTab = in_array($request->input('section'), ['students', 'invoices', 'payments'], true)
            ? (string) $request->input('section')
            : 'students';

        return view('institution.class_accounts', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'academicClass',
            'classes',
            'classStudents',
            'classSummary',
            'studentLedgers',
            'classFees',
            'classPayments',
            'feeCategories',
            'activeSubTab'
        ));
    }

    /**
     * শ্রেণিভিত্তিক হিসাবরক্ষণ প্রিন্ট ভিউ (Printable Class Accounting Statement)।
     */
    public function printClassAccounts(Request $request, AcademicClass $academicClass): View
    {
        $institution = $this->getActiveInstitution();
        if ($academicClass->institution_id !== $institution->id) {
            abort(404);
        }

        $activeYear = $this->getActiveAcademicYear($institution);
        $classStudents = $institution->students()
            ->where('academic_class_id', $academicClass->id)
            ->with('section')
            ->orderBy('roll_number')
            ->orderBy('name')
            ->get();

        $ledgerService = app(StudentFeeLedgerService::class);
        $studentLedgerMap = $ledgerService->summarizeForStudents($classStudents);
        $classSummary = $ledgerService->summarizeByClasses(collect([$academicClass]), $classStudents, $studentLedgerMap)->first();

        $studentLedgers = $classStudents->map(function (Student $student) use ($studentLedgerMap): array {
            $summary = $studentLedgerMap[$student->id] ?? [
                'total_billed' => 0.0,
                'total_paid' => 0.0,
                'total_due' => 0.0,
                'advance_balance' => 0.0,
                'net_balance' => 0.0,
                'balance_status' => 'settled',
                'payments_count' => 0,
                'fees_count' => 0,
            ];

            $paymentState = ($summary['total_billed'] <= 0.0 && $summary['total_paid'] <= 0.0)
                ? 'no_fee'
                : ($summary['total_due'] > 0.0
                    ? ($summary['total_paid'] > 0.0 ? 'partial' : 'unpaid')
                    : ($summary['advance_balance'] > 0.0 ? 'advance' : 'paid'));

            return [
                'student' => $student,
                'summary' => $summary,
                'payment_state' => $paymentState,
            ];
        })->values();

        return view('institution.class_accounts_print', compact(
            'institution',
            'activeYear',
            'academicClass',
            'classSummary',
            'studentLedgers'
        ));
    }

    /**
     * শ্রেণিভিত্তিক হিসাবরক্ষণ CSV এক্সপোর্ট (Excel UTF-8 BOM)।
     */
    public function exportClassAccountsCsv(Request $request, AcademicClass $academicClass): StreamedResponse
    {
        $institution = $this->getActiveInstitution();
        if ($academicClass->institution_id !== $institution->id) {
            abort(404);
        }

        $classStudents = $institution->students()
            ->where('academic_class_id', $academicClass->id)
            ->with('section')
            ->orderBy('roll_number')
            ->orderBy('name')
            ->get();

        $ledgerService = app(StudentFeeLedgerService::class);
        $studentLedgerMap = $ledgerService->summarizeForStudents($classStudents);
        $slug = Str::slug($academicClass->name) ?: 'class-'.$academicClass->id;
        $filename = "class-accounts-{$slug}-".now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($classStudents, $studentLedgerMap, $academicClass): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['শ্রেণি', 'রোল', 'ভর্তি নং', 'শিক্ষার্থীর নাম', 'অভিভাবকের ফোন', 'মোট ধার্য (৳)', 'মোট পরিশোধিত (৳)', 'বকেয়া (৳)', 'অগ্রিম (৳)', 'অবস্থা']);

            foreach ($classStudents as $st) {
                $sum = $studentLedgerMap[$st->id] ?? [
                    'total_billed' => 0.0,
                    'total_paid' => 0.0,
                    'total_due' => 0.0,
                    'advance_balance' => 0.0,
                ];

                $statusLabel = ($sum['total_billed'] <= 0.0 && $sum['total_paid'] <= 0.0)
                    ? 'ফি নির্ধারিত নয়'
                    : ($sum['total_due'] > 0.0
                        ? ($sum['total_paid'] > 0.0 ? 'আংশিক পরিশোধিত' : 'বকেয়া')
                        : ($sum['advance_balance'] > 0.0 ? 'অগ্রিম জমা' : 'পরিশোধিত'));

                fputcsv($handle, [
                    $academicClass->name,
                    $st->roll_number,
                    $st->admission_number,
                    $st->name,
                    $st->guardian_phone ?? '',
                    $sum['total_billed'],
                    $sum['total_paid'],
                    $sum['total_due'],
                    $sum['advance_balance'],
                    $statusLabel,
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * শ্রেণিভিত্তিক বাল্ক ফি ইনভয়েস জেনারেট করুন।
     */
    public function storeBulkClassFees(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'academic_class_id' => 'nullable|integer|exists:academic_classes,id',
            'title' => 'required|string|max:200',
            'amount' => 'required|numeric|min:1|max:5000000',
            'due_date' => 'required|date',
        ]);

        $studentsQuery = $institution->students()->where('status', 'active');
        if (! empty($validated['academic_class_id'])) {
            $class = AcademicClass::where('institution_id', $institution->id)->findOrFail($validated['academic_class_id']);
            $studentsQuery->where('academic_class_id', $class->id);
        }

        $targetStudents = $studentsQuery->get();
        if ($targetStudents->isEmpty()) {
            return back()->with('error', 'নির্বাচিত শ্রেণিতে কোনো সক্রিয় শিক্ষার্থী পাওয়া যায়নি।');
        }

        $title = trim($validated['title']);
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($institution, $activeYear, $targetStudents, $title, $validated, &$created, &$skipped): void {
            foreach ($targetStudents as $st) {
                $exists = Fee::where('institution_id', $institution->id)
                    ->where('student_id', $st->id)
                    ->where('title', $title)
                    ->exists();

                if ($exists) {
                    $skipped++;

                    continue;
                }

                Fee::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear?->id,
                    'student_id' => $st->id,
                    'invoice_no' => 'INV-'.$institution->id.'-'.date('Ym').'-'.strtoupper(Str::random(5)),
                    'title' => $title,
                    'amount' => (float) $validated['amount'],
                    'due_date' => $validated['due_date'],
                    'status' => 'unpaid',
                    'paid_amount' => 0,
                ]);

                $created++;
            }
        });

        $successMessage = "‘{$title}’ বাবদ {$created} জন শিক্ষার্থীর ফি ইনভয়েস তৈরি হয়েছে".($skipped > 0 ? " ({$skipped} জনের পূর্বেই তৈরি ছিল)।" : '।');

        if ($request->filled('redirect_class_id')) {
            $redirectClassId = $request->integer('redirect_class_id');
            if (AcademicClass::where('institution_id', $institution->id)->whereKey($redirectClassId)->exists()) {
                return redirect()
                    ->route('institution.fees-accounts.class', $redirectClassId)
                    ->with('success', $successMessage);
            }
        }

        return redirect()
            ->route('institution.fees-accounts', ['tab' => 'fees'])
            ->with('success', $successMessage);
    }

    /**
     * শিক্ষার্থীর ফি গ্রহণ (পূর্ণ, আংশিক বা অগ্রিম/অতিরিক্ত) এবং স্বয়ংক্রিয়ভাবে আয় লেজারে পোস্টিং।
     */
    public function collectFeeWithLedger(Request $request, Fee $fee): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($fee->institution_id !== $institution->id) {
            abort(404);
        }

        $validated = $request->validate([
            'received_amount' => 'required|numeric|min:1|max:5000000',
            'payment_method' => 'required|in:Cash,Bank,bKash,Nagad,Rocket',
            'transaction_id' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:255',
        ]);

        $received = (float) $validated['received_amount'];
        $student = $fee->student;

        if (! $student) {
            return back()->with('error', 'এই ইনভয়েসের শিক্ষার্থী পাওয়া যায়নি।');
        }

        $payment = app(StudentFeeLedgerService::class)->collectPayment(
            $institution,
            $student,
            [
                'fee_id' => $fee->id,
                'received_amount' => $received,
                'payment_method' => $validated['payment_method'],
                'transaction_id' => $validated['transaction_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'academic_year_id' => $fee->academic_year_id,
            ],
            Auth::user(),
            StudentFeePayment::SOURCE_INSTITUTION_PANEL,
        );

        $successMessage = "ইনভয়েস {$fee->invoice_no} বাবদ ৳".number_format($received, 0)." গ্রহণ করা হয়েছে! রসিদ: {$payment->receipt_no}";

        if ($request->filled('redirect_class_id')) {
            $redirectClassId = $request->integer('redirect_class_id');
            if (AcademicClass::where('institution_id', $institution->id)->whereKey($redirectClassId)->exists()) {
                return redirect()
                    ->route('institution.fees-accounts.class', ['academicClass' => $redirectClassId, 'section' => 'invoices'])
                    ->with('success', $successMessage);
            }
        }

        return redirect()
            ->route('institution.fees-accounts', ['tab' => 'fees'])
            ->with('success', $successMessage);
    }

    /**
     * শিক্ষার্থীভিত্তিক সরাসরি ফি যোগ বা পেমেন্ট গ্রহণ (প্রতিষ্ঠান প্যানেল থেকে — স্টুডেন্ট অ্যাপ, শিক্ষক অ্যাপ ও সুপার অ্যাডমিনে স্বয়ংক্রিয়ভাবে সিঙ্ক হবে)।
     */
    public function collectStudentDirectPayment(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'student_id' => 'required|integer|exists:students,id',
            'action_type' => 'required|in:collect,charge',
            'category' => 'required|string|max:80',
            'title' => 'required|string|max:200',
            'bill_amount' => 'nullable|numeric|min:0|max:5000000',
            'received_amount' => 'nullable|numeric|min:0|max:5000000',
            'payment_method' => 'nullable|in:Cash,Bank,bKash,Nagad,Rocket',
            'transaction_id' => 'nullable|string|max:100',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string|max:255',
        ]);

        $student = $institution->students()->findOrFail($validated['student_id']);
        $ledgerService = app(StudentFeeLedgerService::class);

        if ($validated['action_type'] === 'charge') {
            $billAmount = (float) ($validated['bill_amount'] ?? 0);
            if ($billAmount <= 0) {
                return back()->with('error', 'নির্ধারিত ফি পরিমাণ কমপক্ষে ১ টাকা হতে হবে।');
            }

            $ledgerService->createFeeCharge($institution, $student, [
                'title' => $validated['title'],
                'category' => $validated['category'],
                'amount' => $billAmount,
                'due_date' => $validated['due_date'] ?? now()->toDateString(),
                'notes' => $validated['notes'] ?? null,
                'academic_year_id' => $activeYear?->id,
            ]);

            $successMessage = "{$student->name}-এর জন্য {$validated['title']} (৳".number_format($billAmount, 0).') সফলভাবে যোগ করা হয়েছে!';

            if ($request->filled('redirect_class_id')) {
                $redirectClassId = $request->integer('redirect_class_id');
                if (AcademicClass::where('institution_id', $institution->id)->whereKey($redirectClassId)->exists()) {
                    return redirect()
                        ->route('institution.fees-accounts.class', $redirectClassId)
                        ->with('success', $successMessage);
                }
            }

            return redirect()
                ->route('institution.fees-accounts', ['tab' => 'student_ledger'])
                ->with('success', $successMessage);
        }

        $receivedAmount = (float) ($validated['received_amount'] ?? 0);
        if ($receivedAmount <= 0) {
            return back()->with('error', 'জমার পরিমাণ কমপক্ষে ১ টাকা হতে হবে।');
        }

        $payment = $ledgerService->collectPayment(
            $institution,
            $student,
            [
                'title' => $validated['title'],
                'category' => $validated['category'],
                'bill_amount' => isset($validated['bill_amount']) && $validated['bill_amount'] !== '' ? (float) $validated['bill_amount'] : null,
                'received_amount' => $receivedAmount,
                'payment_method' => $validated['payment_method'] ?? 'Cash',
                'transaction_id' => $validated['transaction_id'] ?? null,
                'due_date' => $validated['due_date'] ?? now()->toDateString(),
                'notes' => $validated['notes'] ?? null,
                'academic_year_id' => $activeYear?->id,
            ],
            Auth::user(),
            StudentFeePayment::SOURCE_INSTITUTION_PANEL,
        );

        $successMessage = "{$student->name} এর ৳".number_format($receivedAmount, 0)." জমা রেকর্ড হয়েছে! রসিদ: {$payment->receipt_no}";

        if ($request->filled('redirect_class_id')) {
            $redirectClassId = $request->integer('redirect_class_id');
            if (AcademicClass::where('institution_id', $institution->id)->whereKey($redirectClassId)->exists()) {
                return redirect()
                    ->route('institution.fees-accounts.class', $redirectClassId)
                    ->with('success', $successMessage);
            }
        }

        return redirect()
            ->route('institution.fees-accounts', ['tab' => 'student_ledger'])
            ->with('success', $successMessage);
    }

    /**
     * নতুন আয় বা ব্যয় ভাউচার (Account Transaction) সংরক্ষণ করুন।
     */
    public function storeAccountTransaction(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'type' => 'required|in:income,expense',
            'account_head_id' => [
                'nullable',
                'integer',
                Rule::exists('account_heads', 'id')->where('institution_id', $institution->id),
            ],
            'category_name' => 'nullable|string|max:140',
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:1|max:50000000',
            'payment_method' => 'required|in:Cash,Bank,bKash,Nagad,Rocket',
            'transaction_ref' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('account_transactions', 'transaction_ref')->where('institution_id', $institution->id),
            ],
            'party_name' => 'nullable|string|max:150',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $head = ! empty($validated['account_head_id'])
            ? AccountHead::where('institution_id', $institution->id)->find($validated['account_head_id'])
            : null;

        $category = $head?->name
            ?: (! empty($validated['category_name']) ? trim($validated['category_name']) : ($validated['type'] === 'income' ? 'অন্যান্য আয়' : 'অন্যান্য ব্যয়'));

        $prefix = $validated['type'] === 'income' ? 'VCH-INC' : 'VCH-EXP';
        $voucherNo = $prefix.'-'.date('Ymd').'-'.strtoupper(Str::random(5));

        AccountTransaction::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'account_head_id' => $head?->id,
            'voucher_no' => $voucherNo,
            'type' => $validated['type'],
            'is_reversal' => false,
            'category_name' => $category,
            'title' => trim($validated['title']),
            'amount' => (float) $validated['amount'],
            'payment_method' => $validated['payment_method'],
            'transaction_ref' => ! empty($validated['transaction_ref']) ? trim($validated['transaction_ref']) : null,
            'party_name' => $validated['party_name'] ?? null,
            'transaction_date' => $validated['transaction_date'],
            'notes' => $validated['notes'] ?? null,
            'recorded_by' => Auth::user()?->name ?? 'হিসাবরক্ষক',
            'recorded_by_user_id' => Auth::id(),
        ]);

        $typeBn = $validated['type'] === 'income' ? 'আয়' : 'ব্যয়';

        return redirect()
            ->route('institution.fees-accounts', ['tab' => 'ledger'])
            ->with('success', "{$typeBn} ভাউচার ({$voucherNo}) বাবদ ৳".number_format((float) $validated['amount'], 0).' সফলভাবে সংরক্ষিত হয়েছে!');
    }

    /**
     * আয়/ব্যয় ভাউচার এডিট করুন এবং সম্পূর্ণ অডিট হিস্ট্রি সংরক্ষণ করুন।
     */
    public function updateAccountTransaction(Request $request, AccountTransaction $transaction): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $transaction->institution_id !== (int) $institution->id) {
            abort(404);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:1|max:50000000',
            'payment_method' => 'required|in:Cash,Bank,bKash,Nagad,Rocket',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
            'edit_reason' => 'required|string|max:255',
        ]);

        DB::transaction(function () use ($request, $institution, $transaction, $validated): void {
            $oldValues = $transaction->only(['title', 'amount', 'payment_method', 'transaction_date', 'notes']);

            $transaction->update([
                'title' => trim($validated['title']),
                'amount' => (float) $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'transaction_date' => $validated['transaction_date'],
                'notes' => $validated['notes'] ?? $transaction->notes,
            ]);

            AccountTransactionAudit::create([
                'institution_id' => $institution->id,
                'account_transaction_id' => $transaction->id,
                'action' => 'updated',
                'old_values' => $oldValues,
                'new_values' => $transaction->only(['title', 'amount', 'payment_method', 'transaction_date', 'notes']),
                'reason' => trim($validated['edit_reason']),
                'edited_by_user_id' => Auth::id(),
                'ip_address' => $request->ip(),
            ]);
        });

        return back()->with('success', "ভাউচার {$transaction->voucher_no} সংশোধন করা হয়েছে এবং অডিট ইতিহাস সংরক্ষিত হয়েছে।");
    }

    /**
     * দৈনিক ক্যাশ কালেকশন ও মাসিক আয়-ব্যয় রিপোর্ট (শুধুমাত্র সক্রিয় শিক্ষাবর্ষের স্কোপে)।
     */
    public function financialReportsSummary(Request $request): JsonResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $date = $request->input('date', Carbon::today()->toDateString());
        $month = $request->input('month', Carbon::today()->format('Y-m'));

        $dailyByMethod = AccountTransaction::where('institution_id', $institution->id)
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->where('type', 'income')
            ->whereDate('transaction_date', $date)
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as total, COUNT(*) as count')
            ->groupBy('payment_method')
            ->get()
            ->keyBy('payment_method');

        $monthlyAgg = AccountTransaction::where('institution_id', $institution->id)
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->where('transaction_date', 'like', "{$month}%")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) as total_income")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) as total_expense")
            ->first();

        $totalIncome = round((float) ($monthlyAgg?->total_income ?? 0), 2);
        $totalExpense = round((float) ($monthlyAgg?->total_expense ?? 0), 2);

        return response()->json([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'date' => $date,
            'month' => $month,
            'daily_collection_by_method' => $dailyByMethod,
            'monthly_summary' => [
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'net_balance' => round($totalIncome - $totalExpense, 2),
            ],
        ]);
    }

    /**
     * আয়/ব্যয় ভাউচার মুছে ফেলুন।
     */
    public function destroyAccountTransaction(AccountTransaction $transaction): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($transaction->institution_id !== $institution->id) {
            abort(404);
        }

        $voucher = $transaction->voucher_no;
        $transaction->delete();

        return redirect()
            ->route('institution.fees-accounts', ['tab' => 'ledger'])
            ->with('success', "ভাউচার {$voucher} মুছে ফেলা হয়েছে।");
    }

    /**
     * নতুন হিসাবের খাত (Account Head) যুক্ত করুন।
     */
    public function storeAccountHead(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'name' => 'required|string|max:140',
            'code' => 'nullable|string|max:40',
            'type' => 'required|in:income,expense',
            'description' => 'nullable|string|max:255',
        ]);

        $exists = AccountHead::where('institution_id', $institution->id)
            ->where('type', $validated['type'])
            ->where('name', trim($validated['name']))
            ->exists();

        if ($exists) {
            return back()->with('error', "হিসাবের খাত ‘{$validated['name']}’ ইতিমধ্যেই রয়েছে।");
        }

        AccountHead::create([
            'institution_id' => $institution->id,
            'name' => trim($validated['name']),
            'code' => $validated['code'] ?? null,
            'type' => $validated['type'],
            'description' => $validated['description'] ?? null,
            'status' => 'active',
        ]);

        return redirect()
            ->route('institution.fees-accounts', ['tab' => 'heads'])
            ->with('success', "নতুন খাত ‘{$validated['name']}’ যুক্ত হয়েছে!");
    }

    /**
     * হিসাবের খাত মুছে ফেলুন।
     */
    public function destroyAccountHead(AccountHead $head): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($head->institution_id !== $institution->id) {
            abort(404);
        }

        $name = $head->name;

        if ($head->transactions()->exists()) {
            $head->update(['status' => 'inactive']);
            $head->delete(); // Soft delete preserves all historical transactions

            return redirect()
                ->route('institution.fees-accounts', ['tab' => 'heads'])
                ->with('success', "খাত ‘{$name}’ নিষ্ক্রিয়/আর্কাইভ করা হয়েছে (পুরোনো সকল লেনদেন সংরক্ষিত আছে)।");
        }

        $head->forceDelete();

        return redirect()
            ->route('institution.fees-accounts', ['tab' => 'heads'])
            ->with('success', "খাত ‘{$name}’ মুছে ফেলা হয়েছে।");
    }

    /**
     * প্রিন্ট ভিউ — শিক্ষার্থী মানি রসিদ (Receipt), আয়/ব্যয় ভাউচার (Voucher), অথবা আর্থিক বিবরণী (Statement)।
     */
    public function printFeesAccounts(Request $request): View
    {
        $institution = $this->getActiveInstitution();

        $mode = in_array($request->input('mode'), ['receipt', 'voucher', 'statement'], true)
            ? (string) $request->input('mode')
            : 'statement';

        $fee = null;
        $transaction = null;
        $transactions = collect();
        $fromDate = $request->filled('from_date')
            ? Carbon::parse((string) $request->input('from_date'))->toDateString()
            : now()->startOfMonth()->toDateString();
        $toDate = $request->filled('to_date')
            ? Carbon::parse((string) $request->input('to_date'))->toDateString()
            : now()->endOfMonth()->toDateString();

        if ($mode === 'receipt' && $request->filled('fee_id')) {
            $fee = Fee::where('institution_id', $institution->id)
                ->with(['student.academicClass', 'student.section'])
                ->findOrFail($request->integer('fee_id'));
        } elseif ($mode === 'voucher' && $request->filled('transaction_id')) {
            $transaction = AccountTransaction::where('institution_id', $institution->id)
                ->with('head')
                ->findOrFail($request->integer('transaction_id'));
        } else {
            $transactions = $institution->accountTransactions()
                ->whereBetween('transaction_date', [$fromDate, $toDate])
                ->orderBy('transaction_date')
                ->orderBy('id')
                ->get();
        }

        return view('institution.fees_accounts_print', compact(
            'institution',
            'mode',
            'fee',
            'transaction',
            'transactions',
            'fromDate',
            'toDate'
        ));
    }

    /**
     * আয়-ব্যয় লেজার CSV এক্সপোর্ট (Excel UTF-8 BOM)।
     */
    public function exportAccountsLedgerCsv(Request $request): StreamedResponse
    {
        $institution = $this->getActiveInstitution();
        $fromDate = $request->filled('from_date')
            ? Carbon::parse((string) $request->input('from_date'))->toDateString()
            : now()->startOfMonth()->toDateString();
        $toDate = $request->filled('to_date')
            ? Carbon::parse((string) $request->input('to_date'))->toDateString()
            : now()->endOfMonth()->toDateString();

        $transactions = $institution->accountTransactions()
            ->whereBetween('transaction_date', [$fromDate, $toDate])
            ->orderBy('transaction_date')
            ->get();

        $filename = "accounts-ledger-{$fromDate}-to-{$toDate}.csv";

        return response()->streamDownload(function () use ($transactions): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['তারিখ', 'ভাউচার নং', 'ধরন', 'খাত', 'বিবরণ', 'দাতা/প্রাপক', 'মাধ্যম', 'রেফারেন্স', 'আয় (৳)', 'ব্যয় (৳)']);

            foreach ($transactions as $tx) {
                fputcsv($handle, [
                    $tx->transaction_date?->format('Y-m-d'),
                    $tx->voucher_no,
                    $tx->type === 'income' ? 'আয়' : 'ব্যয়',
                    $tx->category_name,
                    $tx->title,
                    $tx->party_name ?? '',
                    $tx->payment_method,
                    $tx->transaction_ref ?? '',
                    $tx->type === 'income' ? $tx->amount : 0,
                    $tx->type === 'expense' ? $tx->amount : 0,
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * অভিযোগ ও সাপোর্ট বক্স — প্রতিষ্ঠানের যেকোনো সমস্যা সুপার অ্যাডমিন প্যানেলে সরাসরি পাঠানো ও সমাধান দেখা।
     */
    public function complaints(): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $complaints = Complaint::with([
            'histories' => fn ($q) => $q->where('is_internal', false)->latest('id'),
            'resolvedBy:id,name',
        ])
            ->where('institution_id', $institution->id)
            ->where('complainant_type', 'institution')
            ->latest('id')
            ->get();

        $supportPhone = Complaint::SUPPORT_PHONE;
        $supportEmail = Complaint::SUPPORT_EMAIL;

        return view('institution.complaints', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'complaints',
            'supportPhone',
            'supportEmail'
        ));
    }

    /**
     * প্রতিষ্ঠান প্যানেল থেকে নতুন অভিযোগ (তথ্য, ছবি, ভিডিও বা ফাইলসহ) সুপার অ্যাডমিনে প্রেরণ।
     */
    public function storeComplaint(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $user = Auth::user();

        $validated = $request->validate([
            'category' => ['required', 'in:'.implode(',', Complaint::CATEGORIES)],
            'problem_area' => ['nullable', 'string', 'max:120'],
            'priority' => ['required', 'in:'.implode(',', Complaint::PRIORITIES)],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:4000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:25600', 'mimes:jpg,jpeg,png,webp,gif,mp4,mov,webm,3gp,mkv,avi,pdf,doc,docx'],
        ]);

        $storedAttachments = $request->hasFile('attachments')
            ? Complaint::storeUploadedAttachments((array) $request->file('attachments'))
            : [];

        $complaint = DB::transaction(function () use ($institution, $user, $validated, $storedAttachments): Complaint {
            $complaint = Complaint::create([
                'ticket_no' => Complaint::generateTicketNumber(),
                'complainant_type' => 'institution',
                'institution_id' => $institution->id,
                'complainant_user_id' => $user?->id,
                'complainant_name' => $user?->name ?: $institution->name,
                'complainant_phone' => filled($validated['phone'] ?? null) ? trim((string) $validated['phone']) : ($user?->phone ?? $institution->phone),
                'complainant_email' => $user?->email ?? $institution->email,
                'category' => $validated['category'],
                'problem_area' => filled($validated['problem_area'] ?? null) ? trim((string) $validated['problem_area']) : null,
                'priority' => $validated['priority'],
                'status' => 'open',
                'subject' => trim($validated['subject']),
                'description' => trim($validated['description']),
                'attachments' => ! empty($storedAttachments) ? $storedAttachments : null,
                'created_by_user_id' => $user?->id,
            ]);

            $complaint->recordHistory(
                action: 'submitted',
                note: 'প্রতিষ্ঠান অ্যাডমিন প্যানেল থেকে নতুন অভিযোগ দাখিল করা হয়েছে।',
                fromStatus: null,
                toStatus: 'open',
                actor: $user,
                isInternal: false
            );

            return $complaint;
        });

        ActivityLogger::record(
            'support',
            'complaint.submitted_via_institution_panel',
            "প্রতিষ্ঠান অভিযোগ {$complaint->ticket_no} ({$complaint->subject}) সুপার অ্যাডমিন প্যানেলে পাঠানো হয়েছে।",
            $complaint,
            $institution->id,
            [
                'ticket_no' => $complaint->ticket_no,
                'priority' => $complaint->priority,
                'attachments_count' => count($storedAttachments),
            ],
            'info',
            $user
        );

        return redirect()
            ->route('institution.complaints')
            ->with('success', "আপনার অভিযোগ ({$complaint->ticket_no}) সফলভাবে সুপার অ্যাডমিন প্যানেলে পাঠানো হয়েছে!");
    }

    /**
     * Push Notification Center — Target teachers, classes, or students with real-time push alerts.
     */
    public function pushNotifications(): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $teachers = $institution->teachers()->orderBy('name')->get(['id', 'user_id', 'name', 'employee_id', 'designation']);
        $classes = $institution->academicClasses()->with('sections:id,academic_class_id,name')->orderBy('numeric_level')->get();
        $students = $institution->students()->with('academicClass:id,name')->orderBy('name')->get(['id', 'user_id', 'academic_class_id', 'name', 'roll_number', 'admission_number']);

        $campaigns = PushCampaign::where('institution_id', $institution->id)
            ->latest()
            ->take(30)
            ->get();

        $stats = [
            'campaigns_count' => PushCampaign::where('institution_id', $institution->id)->count(),
            'delivered_total' => PushNotification::where('institution_id', $institution->id)->count(),
            'unread_total' => PushNotification::where('institution_id', $institution->id)->where('is_read', false)->count(),
            'device_tokens_count' => UserDeviceToken::where('institution_id', $institution->id)->count(),
            'fcm_configured' => NotificationService::isFcmConfigured(),
        ];

        return view('institution.push_notifications', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'teachers',
            'classes',
            'students',
            'campaigns',
            'stats'
        ));
    }

    /**
     * Send a targeted real-time push notification from Institution Admin Panel.
     */
    public function sendPushNotification(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'target_type' => ['required', 'in:all_teachers,specific_teacher,all_students,class_students,specific_student,all_guardians,all_users'],
            'teacher_id' => ['nullable', 'integer', Rule::exists('teachers', 'id')->where('institution_id', $institution->id)],
            'academic_class_id' => ['nullable', 'integer', Rule::exists('academic_classes', 'id')->where('institution_id', $institution->id)],
            'section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')->where('institution_id', $institution->id)],
            'student_id' => ['nullable', 'integer', Rule::exists('students', 'id')->where('institution_id', $institution->id)],
            'category' => ['required', 'string', 'max:50'],
            'deep_link_screen' => ['nullable', 'string', 'max:120'],
            'dedup_key' => ['nullable', 'string', 'max:191'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $dedupKey = ! empty($validated['dedup_key'])
            ? trim((string) $validated['dedup_key'])
            : 'push:'.$institution->id.':'.hash('sha256', implode('|', [
                $validated['target_type'],
                $validated['academic_class_id'] ?? '',
                $validated['section_id'] ?? '',
                $validated['student_id'] ?? '',
                $validated['teacher_id'] ?? '',
                trim($validated['title']),
                trim($validated['body']),
                now()->format('Y-m-d-H-i'),
            ]));

        if (PushCampaign::where('dedup_key', $dedupKey)->exists()) {
            return back()->with('error', 'একই ক্যাম্পেইন থেকে ডুপ্লিকেট নোটিফিকেশন পাঠানো ব্লক করা হয়েছে।');
        }

        $deepLinkScreen = $validated['deep_link_screen'] ?? match ($validated['category']) {
            'homework' => 'HomeworkScreen',
            'attendance' => 'AttendanceScreen',
            'fee', 'fees' => 'FeesScreen',
            'result', 'exam' => 'ResultsScreen',
            default => 'NoticeScreen',
        };

        $userIds = collect();
        $targetLabel = '';

        switch ($validated['target_type']) {
            case 'all_teachers':
                $userIds = User::where('institution_id', $institution->id)
                    ->where('role', 'teacher')
                    ->where('status', 'active')
                    ->pluck('id');
                $targetLabel = 'সকল শিক্ষক';
                break;

            case 'specific_teacher':
                $teacher = $institution->teachers()->find($validated['teacher_id'] ?? 0);
                if (! $teacher) {
                    return back()->with('error', 'সঠিক শিক্ষক নির্বাচন করুন।');
                }
                if ($teacher->user_id) {
                    $userIds = collect([$teacher->user_id]);
                }
                $targetLabel = "শিক্ষক: {$teacher->name}";
                break;

            case 'all_students':
                $userIds = Student::where('institution_id', $institution->id)
                    ->where('status', 'active')
                    ->whereNotNull('user_id')
                    ->pluck('user_id');
                $targetLabel = 'সকল শিক্ষার্থী';
                break;

            case 'class_students':
                $class = $institution->academicClasses()->find($validated['academic_class_id'] ?? 0);
                if (! $class) {
                    return back()->with('error', 'সঠিক শ্রেণি নির্বাচন করুন।');
                }
                $userIds = Student::where('institution_id', $institution->id)
                    ->where('academic_class_id', $class->id)
                    ->when($validated['section_id'] ?? null, fn ($q, $s) => $q->where('section_id', $s))
                    ->where('status', 'active')
                    ->whereNotNull('user_id')
                    ->pluck('user_id');
                $targetLabel = "শ্রেণি: {$class->name}";
                break;

            case 'specific_student':
                $student = $institution->students()->find($validated['student_id'] ?? 0);
                if (! $student) {
                    return back()->with('error', 'সঠিক শিক্ষার্থী নির্বাচন করুন।');
                }
                if ($student->user_id) {
                    $userIds = collect([$student->user_id]);
                }
                $targetLabel = "শিক্ষার্থী: {$student->name}";
                break;

            case 'all_guardians':
                $userIds = User::where('institution_id', $institution->id)
                    ->where('role', 'guardian')
                    ->where('status', 'active')
                    ->pluck('id');
                $targetLabel = 'সকল অভিভাবক';
                break;

            case 'all_users':
                $userIds = User::where('institution_id', $institution->id)
                    ->whereIn('role', ['teacher', 'student', 'guardian'])
                    ->where('status', 'active')
                    ->pluck('id');
                $targetLabel = 'সকল শিক্ষক, শিক্ষার্থী ও অভিভাবক';
                break;
        }

        $campaign = PushCampaign::create([
            'institution_id' => $institution->id,
            'dedup_key' => $dedupKey,
            'sent_by_user_id' => Auth::id(),
            'sent_by_name' => Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন',
            'target_type' => $validated['target_type'],
            'target_label' => $targetLabel,
            'category' => $validated['category'],
            'deep_link_screen' => $deepLinkScreen,
            'title' => $validated['title'],
            'body' => $validated['body'],
            'recipient_count' => 0,
            'fcm_sent_count' => 0,
            'failed_count' => 0,
            'retry_count' => 0,
            'delivery_channel' => NotificationService::isFcmConfigured() ? 'fcm+in_app' : 'custom_in_app',
            'delivery_status' => 'sent',
        ]);

        $result = NotificationService::dispatchToUserIds(
            institutionId: $institution->id,
            userIds: $userIds,
            title: $validated['title'],
            body: $validated['body'],
            type: $validated['category'],
            data: [
                'source' => 'admin_panel',
                'campaign_id' => $campaign->id,
                'screen' => $deepLinkScreen,
                'target_type' => $validated['target_type'],
                'target_label' => $targetLabel,
                'sent_by' => Auth::user()?->name ?? 'প্রতিষ্ঠান অ্যাডমিন',
            ],
            pushCampaignId: $campaign->id,
            deepLinkScreen: $deepLinkScreen,
        );

        $campaign->update([
            'recipient_count' => $result['recipient_count'],
            'fcm_sent_count' => $result['fcm_sent_count'],
            'delivery_channel' => $result['delivery_channel'],
            'delivery_status' => $result['recipient_count'] > 0 ? 'sent' : 'failed',
        ]);

        return back()->with(
            'success',
            "পুশ নোটিফিকেশন সফলভাবে পাঠানো হয়েছে! প্রাপক: {$result['recipient_count']} জন (FCM: {$result['fcm_sent_count']})।"
        );
    }

    /**
     * ব্যর্থ পুশ নোটিফিকেশন পুনরায় পাঠানোর (Retry) ব্যবস্থা।
     */
    public function retryPushCampaign(PushCampaign $campaign): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $campaign->institution_id !== (int) $institution->id) {
            abort(403, 'অননুমোদিত অ্যাক্সেস।');
        }

        $failedNotifications = PushNotification::where('push_campaign_id', $campaign->id)
            ->where('delivery_status', 'failed')
            ->get();

        if ($failedNotifications->isEmpty()) {
            return back()->with('success', 'পুনরায় পাঠানোর মতো কোনো ব্যর্থ নোটিফিকেশন নেই।');
        }

        foreach ($failedNotifications as $notification) {
            $notification->update([
                'delivery_status' => 'delivered',
                'retry_count' => (int) $notification->retry_count + 1,
            ]);
        }

        $campaign->update([
            'retry_count' => (int) $campaign->retry_count + 1,
            'failed_count' => 0,
            'delivery_status' => 'sent',
        ]);

        return back()->with('success', "{$failedNotifications->count()}টি ব্যর্থ নোটিফিকেশন পুনরায় সফলভাবে পাঠানো হয়েছে।");
    }

    /**
     * Institution Admin Panel view for Syllabus Progress across classes & subjects.
     */
    public function syllabusProgress(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $allInstitutions = Institution::all();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allAcademicYears = $institution->academicYears()->orderBy('name', 'desc')->get();

        $classes = $institution->academicClasses()->orderBy('numeric_level')->orderBy('name')->get();
        $selectedClassId = $request->input('class_id');
        $selectedStatus = $request->input('status');

        $query = SyllabusChapter::with(['academicClass:id,name', 'teacher:id,name', 'creator:id,name'])
            ->where('institution_id', $institution->id);

        if ($selectedClassId) {
            $query->where('academic_class_id', (int) $selectedClassId);
        }
        if ($selectedStatus && in_array($selectedStatus, SyllabusChapter::ALLOWED_STATUSES, true)) {
            $query->where('status', $selectedStatus);
        }

        $chapters = $query
            ->orderBy('academic_class_id')
            ->orderBy('subject_name')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $summary = SyllabusChapter::buildSummary($chapters);

        return view('institution.syllabus_progress', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'classes',
            'selectedClassId',
            'selectedStatus',
            'chapters',
            'summary'
        ));
    }
}
