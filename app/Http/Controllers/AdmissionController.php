<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AccountTransaction;
use App\Models\AdmissionApplication;
use App\Models\AdmissionSession;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\InstitutionSequenceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdmissionController extends Controller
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

    protected function generateApplicationNo(Institution $institution): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $institution->code) ?: 'INST');
        $year = date('Y');
        $sequence = $institution->admissionApplications()->count() + 1;

        do {
            $candidate = "{$prefix}-ADM-{$year}-".str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $sequence++;
        } while (AdmissionApplication::where('application_no', $candidate)->exists());

        return $candidate;
    }

    protected function generateExamRoll(Institution $institution, ?AdmissionSession $session = null): string
    {
        $base = $session ? ($session->id * 1000) : 1000;
        $count = $institution->admissionApplications()
            ->when($session, fn ($q) => $q->where('admission_session_id', $session->id))
            ->count() + 1;

        return (string) ($base + $count);
    }

    protected function generateReceiptNo(Institution $institution): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $institution->code) ?: 'INST');

        return "{$prefix}-ADMR-".date('Ymd').'-'.strtoupper(Str::random(4));
    }

    protected function reindexWaitlist(Institution $institution, ?int $sessionId = null, ?int $classId = null): void
    {
        $waitlisted = $institution->admissionApplications()
            ->where('status', AdmissionApplication::STATUS_WAITLISTED)
            ->when($sessionId, fn ($q) => $q->where('admission_session_id', $sessionId))
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->orderByRaw('CASE WHEN final_score IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('final_score')
            ->orderBy('waitlisted_at')
            ->orderBy('id')
            ->get();

        foreach ($waitlisted as $index => $item) {
            $item->update(['waitlist_position' => $index + 1]);
        }
    }

    /**
     * Institution Panel: Admission Management Dashboard.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_current')->orderByDesc('id')->get();

        $activeTab = $request->query('tab', 'applications');
        if (! in_array($activeTab, ['applications', 'verification', 'results', 'fees', 'waitlist', 'sessions'], true)) {
            $activeTab = 'applications';
        }

        $filterClassId = $request->query('class_id');
        $filterSessionId = $request->query('session_id');
        $filterStatus = $request->query('status');

        $classes = $institution->academicClasses()
            ->with('sections')
            ->orderBy('numeric_level')
            ->orderBy('name')
            ->get();

        $sessions = $institution->admissionSessions()
            ->with(['academicClass', 'academicYear'])
            ->withCount([
                'applications',
                'applications as admitted_count' => fn ($q) => $q->where('status', AdmissionApplication::STATUS_ADMITTED),
                'applications as approved_count' => fn ($q) => $q->whereIn('status', [AdmissionApplication::STATUS_APPROVED, AdmissionApplication::STATUS_ADMITTED]),
                'applications as waitlisted_count' => fn ($q) => $q->where('status', AdmissionApplication::STATUS_WAITLISTED),
            ])
            ->latest('id')
            ->get();

        $applicationsQuery = $institution->admissionApplications()
            ->with(['academicClass', 'section', 'session', 'student'])
            ->when($filterClassId, fn ($q) => $q->where('academic_class_id', $filterClassId))
            ->when($filterSessionId, fn ($q) => $q->where('admission_session_id', $filterSessionId))
            ->when($filterStatus, fn ($q) => $q->where('status', $filterStatus))
            ->latest('id');

        $applications = $applicationsQuery->get();

        $allApplications = $institution->admissionApplications()->get();

        $stats = [
            'total_applications' => $allApplications->count(),
            'online_applications' => $allApplications->where('application_source', 'online')->count(),
            'pending_verification' => $allApplications->whereIn('status', [
                AdmissionApplication::STATUS_SUBMITTED,
                AdmissionApplication::STATUS_UNDER_REVIEW,
            ])->count(),
            'verified_or_approved' => $allApplications->whereIn('status', [
                AdmissionApplication::STATUS_VERIFIED,
                AdmissionApplication::STATUS_APPROVED,
            ])->count(),
            'exam_passed' => $allApplications->where('exam_status', 'passed')->count(),
            'admitted_count' => $allApplications->where('status', AdmissionApplication::STATUS_ADMITTED)->count(),
            'waitlisted_count' => $allApplications->where('status', AdmissionApplication::STATUS_WAITLISTED)->count(),
            'cancelled_count' => $allApplications->whereIn('status', [
                AdmissionApplication::STATUS_CANCELLED,
                AdmissionApplication::STATUS_REJECTED,
            ])->count(),
            'total_fee_collected' => (float) $allApplications->sum('paid_amount'),
            'total_fee_due' => (float) $allApplications
                ->whereNotIn('status', [AdmissionApplication::STATUS_CANCELLED, AdmissionApplication::STATUS_REJECTED])
                ->sum(fn (AdmissionApplication $app) => $app->dueFeeAmount()),
            'open_sessions' => $sessions->where('status', 'open')->where('is_online_open', true)->count(),
        ];

        $verificationQueue = $applications->whereIn('status', [
            AdmissionApplication::STATUS_SUBMITTED,
            AdmissionApplication::STATUS_UNDER_REVIEW,
            AdmissionApplication::STATUS_VERIFIED,
        ])->values();

        $examApplications = $applications->whereNotIn('status', [
            AdmissionApplication::STATUS_REJECTED,
            AdmissionApplication::STATUS_CANCELLED,
        ])->sortBy(fn (AdmissionApplication $app) => $app->merit_position ?? 999999)->values();

        $feeApplications = $applications->whereIn('status', [
            AdmissionApplication::STATUS_APPROVED,
            AdmissionApplication::STATUS_ADMITTED,
            AdmissionApplication::STATUS_VERIFIED,
        ])->values();

        $waitlistApplications = $applications->where('status', AdmissionApplication::STATUS_WAITLISTED)
            ->sortBy(fn (AdmissionApplication $app) => $app->waitlist_position ?? 999999)
            ->values();

        $cancelledApplications = $applications->whereIn('status', [
            AdmissionApplication::STATUS_CANCELLED,
            AdmissionApplication::STATUS_REJECTED,
        ])->values();

        $publicAdmissionUrl = route('public.admission.form', ['institutionCode' => $institution->code]);

        return view('institution.admissions', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'classes',
            'sessions',
            'applications',
            'stats',
            'verificationQueue',
            'examApplications',
            'feeApplications',
            'waitlistApplications',
            'cancelledApplications',
            'publicAdmissionUrl',
            'filterClassId',
            'filterSessionId',
            'filterStatus'
        ));
    }

    /**
     * Store a new Admission Session / Circular.
     */
    public function storeSession(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'academic_class_id' => 'nullable|integer|exists:academic_classes,id',
            'application_start_date' => 'required|date',
            'application_end_date' => 'required|date|after_or_equal:application_start_date',
            'exam_date' => 'nullable|date',
            'exam_total_marks' => 'required|numeric|min:10|max:1000',
            'exam_pass_marks' => 'required|numeric|min:0|lte:exam_total_marks',
            'seat_limit' => 'required|integer|min:1|max:5000',
            'application_fee' => 'required|numeric|min:0|max:100000',
            'admission_fee' => 'required|numeric|min:0|max:500000',
            'is_online_open' => 'nullable|boolean',
            'instructions' => 'nullable|string|max:2000',
        ]);

        if (! empty($validated['academic_class_id'])) {
            $classBelongs = $institution->academicClasses()->where('id', $validated['academic_class_id'])->exists();
            if (! $classBelongs) {
                abort(404);
            }
        }

        $session = AdmissionSession::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'academic_class_id' => $validated['academic_class_id'] ?? null,
            'title' => trim($validated['title']),
            'code' => 'SES-'.date('Y').'-'.strtoupper(Str::random(4)),
            'application_start_date' => $validated['application_start_date'],
            'application_end_date' => $validated['application_end_date'],
            'exam_date' => $validated['exam_date'] ?? null,
            'exam_total_marks' => $validated['exam_total_marks'],
            'exam_pass_marks' => $validated['exam_pass_marks'],
            'seat_limit' => $validated['seat_limit'],
            'application_fee' => $validated['application_fee'],
            'admission_fee' => $validated['admission_fee'],
            'is_online_open' => $request->boolean('is_online_open', true),
            'status' => 'open',
            'instructions' => $validated['instructions'] ?? null,
        ]);

        ActivityLogger::record(
            'admission',
            'admission.session.created',
            "'{$institution->name}' প্রতিষ্ঠানে নতুন ভর্তি সেশন '{$session->title}' তৈরি করা হয়েছে।",
            $session,
            $institution->id,
            ['seat_limit' => $session->seat_limit, 'admission_fee' => (float) $session->admission_fee],
            'success'
        );

        return redirect()
            ->route('institution.admissions', ['tab' => 'sessions'])
            ->with('success', "ভর্তি সেশন '{$session->title}' সফলভাবে তৈরি করা হয়েছে।");
    }

    /**
     * Toggle online status of an Admission Session.
     */
    public function toggleSession(AdmissionSession $admissionSession): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($admissionSession->institution_id !== $institution->id) {
            abort(404);
        }

        $nextOpen = ! $admissionSession->is_online_open;
        $admissionSession->update([
            'is_online_open' => $nextOpen,
            'status' => $nextOpen ? 'open' : 'closed',
        ]);

        return redirect()
            ->route('institution.admissions', ['tab' => 'sessions'])
            ->with('success', $nextOpen ? 'অনলাইন ভর্তি আবেদন চালু করা হয়েছে।' : 'অনলাইন ভর্তি আবেদন বন্ধ করা হয়েছে।');
    }

    /**
     * Delete an Admission Session.
     */
    public function destroySession(AdmissionSession $admissionSession): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($admissionSession->institution_id !== $institution->id) {
            abort(404);
        }

        $title = $admissionSession->title;
        $admissionSession->delete();

        return redirect()
            ->route('institution.admissions', ['tab' => 'sessions'])
            ->with('success', "ভর্তি সেশন '{$title}' মুছে ফেলা হয়েছে।");
    }

    /**
     * Store a new Admission Application from the Institution Panel.
     */
    public function storeApplication(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);

        $validated = $request->validate([
            'admission_session_id' => 'nullable|integer|exists:admission_sessions,id',
            'academic_class_id' => 'required|integer|exists:academic_classes,id',
            'application_source' => 'nullable|in:online,offline',
            'applicant_name' => 'required|string|max:255',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'gender' => 'required|in:male,female,other',
            'dob' => 'nullable|date',
            'blood_group' => 'nullable|string|max:10',
            'birth_certificate_no' => 'nullable|string|max:60',
            'father_name' => 'nullable|string|max:255',
            'mother_name' => 'nullable|string|max:255',
            'guardian_name' => 'nullable|string|max:255',
            'guardian_phone' => 'required|string|max:30',
            'guardian_email' => 'nullable|email|max:150',
            'present_address' => 'nullable|string|max:500',
            'permanent_address' => 'nullable|string|max:500',
            'previous_institution' => 'nullable|string|max:255',
            'previous_class' => 'nullable|string|max:100',
            'previous_gpa' => 'nullable|string|max:30',
            'group' => 'nullable|string|max:50',
            'quota' => 'nullable|in:general,freedom_fighter,sibling,merit,orphan',
            'fee_amount' => 'nullable|numeric|min:0|max:500000',
        ]);

        $academicClass = $institution->academicClasses()->findOrFail($validated['academic_class_id']);

        $session = null;
        if (! empty($validated['admission_session_id'])) {
            $session = $institution->admissionSessions()->findOrFail($validated['admission_session_id']);
        }

        // Duplicate applicant check by birth_certificate_no within the institution
        $birthCertNo = isset($validated['birth_certificate_no']) && trim((string) $validated['birth_certificate_no']) !== ''
            ? trim((string) $validated['birth_certificate_no'])
            : null;

        if ($birthCertNo !== null) {
            $duplicateApplication = AdmissionApplication::where('institution_id', $institution->id)
                ->where('birth_certificate_no', $birthCertNo)
                ->whereNotIn('status', [AdmissionApplication::STATUS_CANCELLED, AdmissionApplication::STATUS_REJECTED])
                ->exists();

            $duplicateStudent = Student::where('institution_id', $institution->id)
                ->where('birth_certificate_no', $birthCertNo)
                ->exists();

            if ($duplicateApplication || $duplicateStudent) {
                throw ValidationException::withMessages([
                    'birth_certificate_no' => 'এই জন্ম নিবন্ধন নম্বর দিয়ে ইতিমধ্যে আবেদন বা ভর্তি সম্পন্ন রয়েছে।',
                ]);
            }
        }

        $feeAmount = isset($validated['fee_amount']) && $validated['fee_amount'] !== null
            ? (float) $validated['fee_amount']
            : (float) ($session?->admission_fee ?? 0);

        $photoPath = $request->hasFile('photo')
            ? $request->file('photo')->store('photos/students', 'public')
            : null;

        $application = AdmissionApplication::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'admission_session_id' => $session?->id,
            'academic_class_id' => $academicClass->id,
            'application_no' => $this->generateApplicationNo($institution),
            'tracking_code' => strtoupper(Str::random(8)),
            'application_source' => $validated['application_source'] ?? 'offline',
            'applicant_name' => trim($validated['applicant_name']),
            'photo' => $photoPath,
            'gender' => $validated['gender'],
            'dob' => $validated['dob'] ?? null,
            'blood_group' => $validated['blood_group'] ?? null,
            'birth_certificate_no' => $validated['birth_certificate_no'] ?? null,
            'father_name' => $validated['father_name'] ?? null,
            'mother_name' => $validated['mother_name'] ?? null,
            'guardian_name' => $validated['guardian_name'] ?? $validated['father_name'] ?? $validated['mother_name'] ?? $validated['applicant_name'],
            'guardian_phone' => trim($validated['guardian_phone']),
            'guardian_email' => $validated['guardian_email'] ?? null,
            'present_address' => $validated['present_address'] ?? null,
            'permanent_address' => $validated['permanent_address'] ?? ($validated['present_address'] ?? null),
            'previous_institution' => $validated['previous_institution'] ?? null,
            'previous_class' => $validated['previous_class'] ?? null,
            'previous_gpa' => $validated['previous_gpa'] ?? null,
            'group' => $academicClass->supportsGroups()
                ? (in_array($validated['group'] ?? null, ['science', 'humanities', 'business'], true) ? $validated['group'] : 'science')
                : null,
            'quota' => $validated['quota'] ?? 'general',
            'status' => AdmissionApplication::STATUS_SUBMITTED,
            'exam_roll' => $this->generateExamRoll($institution, $session),
            'exam_total_marks' => $session?->exam_total_marks ?? 100,
            'fee_amount' => $feeAmount,
            'fee_status' => 'unpaid',
        ]);

        ActivityLogger::record(
            'admission',
            'admission.application.created',
            "নতুন ভর্তি আবেদন '{$application->applicant_name}' ({$application->application_no}) নথিভুক্ত হয়েছে।",
            $application,
            $institution->id,
            ['application_no' => $application->application_no, 'class' => $academicClass->name],
            'info'
        );

        return redirect()
            ->route('institution.admissions', ['tab' => 'applications'])
            ->with('success', "ভর্তি আবেদন ({$application->application_no}) সফলভাবে জমা হয়েছে। পরীক্ষার রোল: {$application->exam_roll}");
    }

    /**
     * Verify, Approve, Waitlist, or Reject an Admission Application.
     */
    public function verifyApplication(Request $request, AdmissionApplication $application): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($application->institution_id !== $institution->id) {
            abort(404);
        }

        $validated = $request->validate([
            'action' => 'required|in:under_review,verify,approve,waitlist,reject',
            'documents_verified' => 'nullable|boolean',
            'verification_notes' => 'nullable|string|max:1000',
            'fee_amount' => 'nullable|numeric|min:0|max:500000',
        ]);

        $actorName = Auth::user()?->name ?? 'অ্যাডমিন';
        $action = $validated['action'];

        $updates = [
            'verification_notes' => $validated['verification_notes'] ?? $application->verification_notes,
        ];

        if ($request->has('documents_verified')) {
            $updates['documents_verified'] = $request->boolean('documents_verified');
        }

        if (isset($validated['fee_amount']) && $validated['fee_amount'] !== null) {
            $updates['fee_amount'] = (float) $validated['fee_amount'];
        }

        if ($action === 'under_review') {
            $updates['status'] = AdmissionApplication::STATUS_UNDER_REVIEW;
            $message = "আবেদন {$application->application_no} যাচাইধীন তালিকায় রাখা হয়েছে।";
        } elseif ($action === 'verify') {
            $updates['status'] = AdmissionApplication::STATUS_VERIFIED;
            $updates['documents_verified'] = true;
            $updates['verified_by'] = $actorName;
            $updates['verified_at'] = now();
            $message = "আবেদন {$application->application_no} সফলভাবে যাচাই সম্পন্ন হয়েছে।";
        } elseif ($action === 'approve') {
            $updates['status'] = AdmissionApplication::STATUS_APPROVED;
            $updates['documents_verified'] = true;
            $updates['verified_by'] = $application->verified_by ?? $actorName;
            $updates['verified_at'] = $application->verified_at ?? now();
            $updates['approved_by'] = $actorName;
            $updates['approved_at'] = now();
            $updates['waitlist_position'] = null;
            $message = "আবেদন {$application->application_no} ভর্তির জন্য অনুমোদিত হয়েছে!";
        } elseif ($action === 'waitlist') {
            $updates['status'] = AdmissionApplication::STATUS_WAITLISTED;
            $updates['waitlisted_at'] = $application->waitlisted_at ?? now();
            $message = "আবেদন {$application->application_no} অপেক্ষমাণ তালিকায় (Waiting List) যুক্ত করা হয়েছে।";
        } else {
            $updates['status'] = AdmissionApplication::STATUS_REJECTED;
            $updates['cancelled_at'] = now();
            $updates['cancelled_by'] = $actorName;
            $updates['cancellation_reason'] = $validated['verification_notes'] ?? 'যাচাই শেষে প্রত্যাখ্যাত';
            $message = "আবেদন {$application->application_no} প্রত্যাখ্যান করা হয়েছে।";
        }

        $application->update($updates);

        if ($action === 'waitlist') {
            $this->reindexWaitlist($institution, $application->admission_session_id, $application->academic_class_id);
        }

        ActivityLogger::record(
            'admission',
            "admission.application.{$action}",
            $message,
            $application,
            $institution->id,
            ['application_no' => $application->application_no, 'status' => $application->status],
            $action === 'reject' ? 'warning' : 'success'
        );

        $redirectTab = $request->input('redirect_tab', 'verification');

        return redirect()
            ->route('institution.admissions', ['tab' => $redirectTab])
            ->with('success', $message);
    }

    /**
     * Store Admission Exam Result for a single applicant.
     */
    public function storeExamResult(Request $request, AdmissionApplication $application): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($application->institution_id !== $institution->id) {
            abort(404);
        }

        $session = $application->session;
        $defaultTotal = (float) ($session?->exam_total_marks ?? $application->exam_total_marks ?? 100);
        $passMarks = (float) ($session?->exam_pass_marks ?? 40);

        $validated = $request->validate([
            'exam_roll' => 'nullable|string|max:40',
            'exam_total_marks' => 'nullable|numeric|min:10|max:1000',
            'exam_obtained_marks' => 'nullable|numeric|min:0|max:1000',
            'viva_marks' => 'nullable|numeric|min:0|max:500',
            'exam_status' => 'nullable|in:pending,passed,failed,absent',
            'exam_remarks' => 'nullable|string|max:255',
        ]);

        $totalMarks = (float) ($validated['exam_total_marks'] ?? $defaultTotal);
        $written = isset($validated['exam_obtained_marks']) && $validated['exam_obtained_marks'] !== ''
            ? (float) $validated['exam_obtained_marks']
            : null;
        $viva = (float) ($validated['viva_marks'] ?? 0);

        $examStatus = $validated['exam_status'] ?? 'pending';
        $finalScore = null;

        if ($examStatus === 'absent') {
            $written = null;
            $viva = 0;
            $finalScore = 0;
        } elseif ($written !== null) {
            if ($written > $totalMarks) {
                throw ValidationException::withMessages([
                    'exam_obtained_marks' => "লিখিত পরীক্ষায় প্রাপ্ত নম্বর ({$written}) মোট নম্বর ({$totalMarks}) অতিক্রম করতে পারবে না।",
                ]);
            }

            $finalScore = round($written + $viva, 2);
            if (! in_array($examStatus, ['passed', 'failed'], true)) {
                $examStatus = $finalScore >= $passMarks ? 'passed' : 'failed';
            }
        }

        $application->update([
            'exam_roll' => ($validated['exam_roll'] ?? null) ?: $application->exam_roll,
            'exam_total_marks' => $totalMarks,
            'exam_obtained_marks' => $written,
            'viva_marks' => $viva,
            'final_score' => $finalScore,
            'exam_status' => $examStatus,
            'exam_remarks' => $validated['exam_remarks'] ?? null,
        ]);

        return redirect()
            ->route('institution.admissions', ['tab' => 'results'])
            ->with('success', "আবেদন {$application->application_no} এর ভর্তি পরীক্ষার নম্বর সংরক্ষণ করা হয়েছে।");
    }

    /**
     * Bulk save admission exam marks.
     */
    public function storeBulkExamResults(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'results' => 'required|array|min:1',
            'results.*.application_id' => 'required|integer|exists:admission_applications,id',
            'results.*.exam_obtained_marks' => 'nullable|numeric|min:0|max:1000',
            'results.*.viva_marks' => 'nullable|numeric|min:0|max:500',
            'results.*.is_absent' => 'nullable|boolean',
            'results.*.exam_remarks' => 'nullable|string|max:255',
        ]);

        $updatedCount = 0;

        DB::transaction(function () use ($institution, $validated, &$updatedCount): void {
            foreach ($validated['results'] as $row) {
                $application = $institution->admissionApplications()
                    ->with('session')
                    ->find($row['application_id']);

                if (! $application) {
                    continue;
                }

                $isAbsent = ! empty($row['is_absent']);
                $passMarks = (float) ($application->session?->exam_pass_marks ?? 40);

                if ($isAbsent) {
                    $application->update([
                        'exam_obtained_marks' => null,
                        'viva_marks' => 0,
                        'final_score' => 0,
                        'exam_status' => 'absent',
                        'exam_remarks' => $row['exam_remarks'] ?? 'অনুপস্থিত',
                    ]);
                    $updatedCount++;

                    continue;
                }

                if ($row['exam_obtained_marks'] === null || $row['exam_obtained_marks'] === '') {
                    continue;
                }

                $written = (float) $row['exam_obtained_marks'];
                $viva = (float) ($row['viva_marks'] ?? 0);
                $finalScore = $written + $viva;

                $application->update([
                    'exam_obtained_marks' => $written,
                    'viva_marks' => $viva,
                    'final_score' => $finalScore,
                    'exam_status' => $finalScore >= $passMarks ? 'passed' : 'failed',
                    'exam_remarks' => $row['exam_remarks'] ?? null,
                ]);
                $updatedCount++;
            }
        });

        return redirect()
            ->route('institution.admissions', ['tab' => 'results'])
            ->with('success', "{$updatedCount} জন পরীক্ষার্থীর ভর্তি পরীক্ষার ফলাফল সংরক্ষণ করা হয়েছে।");
    }

    /**
     * Publish Merit List and optionally auto-allocate Approved vs Waitlisted based on seat limit.
     */
    public function publishMeritList(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'admission_session_id' => 'nullable|integer|exists:admission_sessions,id',
            'academic_class_id' => 'nullable|integer|exists:academic_classes,id',
            'seat_limit' => 'nullable|integer|min:1|max:5000',
            'auto_allocate' => 'nullable|boolean',
        ]);

        $session = null;
        if (! empty($validated['admission_session_id'])) {
            $session = $institution->admissionSessions()->findOrFail($validated['admission_session_id']);

            if ($session->merit_locked && ! Auth::user()?->hasInstitutionPermission('edit_published_results')) {
                abort(403, 'মেধা তালিকা ইতিমধ্যে প্রকাশিত ও লক করা হয়েছে। পরিবর্তনের জন্য বিশেষ অনুমোদন প্রয়োজন।');
            }
        }

        $seatLimit = (int) ($validated['seat_limit'] ?? $session?->seat_limit ?? 60);
        $autoAllocate = $request->boolean('auto_allocate', true);
        $actorName = Auth::user()?->name ?? 'অ্যাডমিন';

        // Deterministic tie-breaking rule: final_score -> exam_obtained_marks -> previous_gpa -> dob (older first) -> id
        $passedApplications = $institution->admissionApplications()
            ->where('exam_status', 'passed')
            ->whereNotIn('status', [AdmissionApplication::STATUS_CANCELLED, AdmissionApplication::STATUS_REJECTED])
            ->when($session, fn ($q) => $q->where('admission_session_id', $session->id))
            ->when(! empty($validated['academic_class_id']), fn ($q) => $q->where('academic_class_id', $validated['academic_class_id']))
            ->orderByDesc('final_score')
            ->orderByDesc('exam_obtained_marks')
            ->orderByDesc('previous_gpa')
            ->orderBy('dob')
            ->orderBy('id')
            ->get();

        if ($passedApplications->isEmpty()) {
            return redirect()
                ->route('institution.admissions', ['tab' => 'results'])
                ->with('error', 'মেধা তালিকা প্রকাশের জন্য কোনো উত্তীর্ণ পরীক্ষার্থী পাওয়া যায়নি।');
        }

        $approvedCount = 0;
        $waitlistedCount = 0;

        DB::transaction(function () use ($passedApplications, $session, $seatLimit, $autoAllocate, $actorName, &$approvedCount, &$waitlistedCount): void {
            $waitlistCounter = 1;

            foreach ($passedApplications as $index => $application) {
                $position = $index + 1;
                $updates = [
                    'merit_position' => $position,
                    'result_published_at' => now(),
                ];

                if ($autoAllocate && $application->status !== AdmissionApplication::STATUS_ADMITTED) {
                    if ($position <= $seatLimit) {
                        $updates['status'] = AdmissionApplication::STATUS_APPROVED;
                        $updates['approved_by'] = $application->approved_by ?? $actorName;
                        $updates['approved_at'] = $application->approved_at ?? now();
                        $updates['waitlist_position'] = null;
                        $approvedCount++;
                    } else {
                        $updates['status'] = AdmissionApplication::STATUS_WAITLISTED;
                        $updates['waitlist_position'] = $waitlistCounter++;
                        $updates['waitlisted_at'] = $application->waitlisted_at ?? now();
                        $waitlistedCount++;
                    }
                }

                $application->update($updates);
            }

            if ($session) {
                $session->update([
                    'merit_published_at' => now(),
                    'merit_locked' => true,
                ]);
            }
        });

        ActivityLogger::record(
            'admission',
            'admission.merit_list.published',
            "ভর্তি পরীক্ষার মেধা তালিকা প্রকাশ করা হয়েছে (মোট উত্তীর্ণ: {$passedApplications->count()}, নির্বাচিত: {$approvedCount}, অপেক্ষমাণ: {$waitlistedCount})।",
            $session,
            $institution->id,
            ['passed' => $passedApplications->count(), 'approved' => $approvedCount, 'waitlisted' => $waitlistedCount],
            'success'
        );

        return redirect()
            ->route('institution.admissions', ['tab' => 'results'])
            ->with('success', "মেধা তালিকা প্রকাশিত হয়েছে! মোট উত্তীর্ণ: {$passedApplications->count()} জন (নির্বাচিত: {$approvedCount}, অপেক্ষমাণ: {$waitlistedCount})।");
    }

    /**
     * Collect Admission Fee, generate Receipt, and post to Institution Account Ledger.
     */
    public function collectFee(Request $request, AdmissionApplication $application): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($application->institution_id !== $institution->id) {
            abort(404);
        }

        if (in_array($application->status, [AdmissionApplication::STATUS_CANCELLED, AdmissionApplication::STATUS_REJECTED], true)) {
            return back()->with('error', 'বাতিল বা প্রত্যাখ্যাত আবেদনের ভর্তি ফি গ্রহণ করা যাবে না।');
        }

        $validated = $request->validate([
            'fee_amount' => 'nullable|numeric|min:0|max:500000',
            'discount_amount' => 'nullable|numeric|min:0|max:500000',
            'received_amount' => 'required|numeric|min:1|max:500000',
            'payment_method' => 'required|in:Cash,Bank,bKash,Nagad,Rocket',
            'transaction_id' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:255',
        ]);

        $feeAmount = isset($validated['fee_amount']) && $validated['fee_amount'] !== null
            ? (float) $validated['fee_amount']
            : (float) $application->fee_amount;
        $discountAmount = isset($validated['discount_amount']) && $validated['discount_amount'] !== null
            ? (float) $validated['discount_amount']
            : (float) $application->discount_amount;

        $netPayable = max(0.0, $feeAmount - $discountAmount);
        $remaining = max(0.0, $netPayable - (float) $application->paid_amount);
        $received = (float) $validated['received_amount'];
        $applied = $remaining > 0 ? min($received, $remaining) : $received;

        if ($applied <= 0) {
            return back()->with('error', 'এই আবেদনটির কোনো বকেয়া ভর্তি ফি অবশিষ্ট নেই।');
        }

        $trxId = ! empty($validated['transaction_id'])
            ? trim($validated['transaction_id'])
            : 'ADMTX-'.strtoupper(Str::random(7));

        if (! empty($validated['transaction_id'])) {
            $dupTx = AccountTransaction::where('institution_id', $institution->id)
                ->where('transaction_ref', $trxId)
                ->exists();
            if ($dupTx) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'এই ট্রানজ্যাকশন আইডি ইতিমধ্যে ব্যবহৃত হয়েছে।',
                ]);
            }
        }

        $receiptNo = $application->receipt_no ?: $this->generateReceiptNo($institution);
        $actorName = Auth::user()?->name ?? 'হিসাবরক্ষক';

        DB::transaction(function () use (
            $institution,
            $application,
            $feeAmount,
            $discountAmount,
            $netPayable,
            $received,
            $validated,
            $trxId,
            $receiptNo,
            $actorName,
            &$applied
        ): void {
            $lockedApp = AdmissionApplication::where('id', $application->id)->lockForUpdate()->firstOrFail();

            if ($lockedApp->fee_status === 'paid' && $netPayable > 0 && (float) $lockedApp->paid_amount >= $netPayable) {
                throw ValidationException::withMessages([
                    'received_amount' => 'এই আবেদনের ভর্তি ফি ইতিমধ্যে সম্পূর্ণ পরিশোধিত হয়েছে (ডাবল পেমেন্ট অনুমোদিত নয়)।',
                ]);
            }

            $remaining = max(0.0, $netPayable - (float) $lockedApp->paid_amount);
            $applied = $remaining > 0 ? min($received, $remaining) : 0.0;

            if ($applied <= 0) {
                throw ValidationException::withMessages([
                    'received_amount' => 'এই আবেদনটির কোনো বকেয়া ভর্তি ফি অবশিষ্ট নেই।',
                ]);
            }

            $newPaidTotal = (float) $lockedApp->paid_amount + $applied;
            $feeStatus = ($netPayable > 0 && $newPaidTotal < $netPayable) ? 'partial' : 'paid';

            $feeHead = $institution->accountHeads()
                ->where('type', 'income')
                ->where(function ($q) {
                    $q->where('name', 'like', '%ভর্তি%')
                        ->orWhere('name', 'like', '%ফি%');
                })
                ->first();

            $accountTx = AccountTransaction::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $lockedApp->academic_year_id,
                'account_head_id' => $feeHead?->id,
                'voucher_no' => 'VCH-ADM-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                'type' => 'income',
                'is_reversal' => false,
                'category_name' => $feeHead?->name ?? 'ভর্তি ফি আদায়',
                'title' => "ভর্তি ফি — {$lockedApp->applicant_name} ({$lockedApp->application_no})",
                'amount' => $applied,
                'payment_method' => $validated['payment_method'],
                'transaction_ref' => $trxId,
                'party_name' => $lockedApp->applicant_name,
                'transaction_date' => now()->toDateString(),
                'notes' => $validated['notes'] ?? "ভর্তি রসিদ নং: {$receiptNo}",
                'recorded_by' => $actorName,
                'recorded_by_user_id' => Auth::id(),
            ]);

            $lockedApp->update([
                'fee_amount' => $feeAmount,
                'discount_amount' => $discountAmount,
                'paid_amount' => $newPaidTotal,
                'fee_status' => $feeStatus,
                'payment_method' => $validated['payment_method'],
                'transaction_id' => $trxId,
                'receipt_no' => $receiptNo,
                'paid_at' => now(),
                'collected_by' => $actorName,
                'account_transaction_id' => $accountTx->id,
            ]);
        });

        ActivityLogger::record(
            'admission',
            'admission.fee.collected',
            "ভর্তি আবেদন {$application->application_no} বাবদ ৳".number_format($applied, 0)." গ্রহণ করা হয়েছে (রসিদ: {$receiptNo})।",
            $application,
            $institution->id,
            ['receipt_no' => $receiptNo, 'amount' => $applied, 'method' => $validated['payment_method']],
            'success'
        );

        return redirect()
            ->route('institution.admissions', ['tab' => 'fees'])
            ->with('success', 'ভর্তি ফি ৳'.number_format($applied, 0)." সফলভাবে গ্রহণ ও লেজারে পোস্ট করা হয়েছে! রসিদ নং: {$receiptNo}");
    }

    /**
     * Confirm Final Admission and Enroll Applicant as an Active Student.
     */
    public function confirmAdmission(Request $request, AdmissionApplication $application): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($application->institution_id !== $institution->id) {
            abort(404);
        }

        if ($application->status === AdmissionApplication::STATUS_ADMITTED && $application->student_id) {
            return redirect()
                ->route('institution.admissions', ['tab' => 'fees'])
                ->with('error', 'এই আবেদনকারী ইতিমধ্যেই শিক্ষার্থী হিসেবে ভর্তি সম্পন্ন করেছেন।');
        }

        if (in_array($application->status, [AdmissionApplication::STATUS_CANCELLED, AdmissionApplication::STATUS_REJECTED], true)) {
            return redirect()
                ->route('institution.admissions', ['tab' => 'fees'])
                ->with('error', 'বাতিল বা প্রত্যাখ্যাত আবেদন ভর্তি সম্পন্ন করা যাবে না।');
        }

        $validated = $request->validate([
            'section_id' => 'nullable|integer|exists:sections,id',
            'roll_number' => 'nullable|integer|min:1|max:99999',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        $classId = $application->academic_class_id;
        if (! $classId) {
            return back()->with('error', 'ভর্তি সম্পন্ন করার জন্য আবেদনকারীর শ্রেণি নির্ধারিত থাকতে হবে।');
        }

        $section = null;
        if (! empty($validated['section_id'])) {
            $section = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $classId)
                ->findOrFail($validated['section_id']);
        } else {
            $section = Section::where('institution_id', $institution->id)
                ->where('academic_class_id', $classId)
                ->first();

            if (! $section) {
                $section = Section::create([
                    'institution_id' => $institution->id,
                    'academic_class_id' => $classId,
                    'name' => 'শাখা - ক (Section A)',
                    'shift' => 'morning',
                    'room_number' => 'Room 101',
                ]);
            }
        }

        $activeYear = $application->academicYear ?? $this->getActiveAcademicYear($institution);

        // Duplicate student check by birth_certificate_no before admitting
        if (! empty($application->birth_certificate_no)) {
            $duplicateStudent = Student::where('institution_id', $institution->id)
                ->where('birth_certificate_no', trim((string) $application->birth_certificate_no))
                ->exists();

            if ($duplicateStudent) {
                throw ValidationException::withMessages([
                    'birth_certificate_no' => 'এই জন্ম নিবন্ধন নম্বর দিয়ে ইতিমধ্যে একজন শিক্ষার্থী ভর্তি রয়েছে।',
                ]);
            }
        }

        $rollNumber = $validated['roll_number'] ?? (
            (int) Student::where('institution_id', $institution->id)
                ->where('academic_class_id', $classId)
                ->where('section_id', $section->id)
                ->max('roll_number') + 1
        );

        // Ensure roll_number is unique for Academic Year + Class + Section
        $rollExists = $activeYear
            ? StudentEnrollment::where('institution_id', $institution->id)
                ->where('academic_year_id', $activeYear->id)
                ->where('academic_class_id', $classId)
                ->where('section_id', $section->id)
                ->where('roll_number', $rollNumber)
                ->exists()
            : Student::where('institution_id', $institution->id)
                ->where('academic_class_id', $classId)
                ->where('section_id', $section->id)
                ->where('roll_number', $rollNumber)
                ->where('status', 'active')
                ->exists();

        if ($rollExists) {
            throw ValidationException::withMessages([
                'roll_number' => "নির্বাচিত শ্রেণি ও শাখায় রোল নম্বর {$rollNumber} ইতিমধ্যে ব্যবহৃত হয়েছে।",
            ]);
        }

        // Enforce admission session seat limit before confirming admission
        if ($application->admission_session_id && $application->session && (int) $application->session->seat_limit > 0) {
            $admittedInSession = $institution->admissionApplications()
                ->where('admission_session_id', $application->admission_session_id)
                ->where('status', AdmissionApplication::STATUS_ADMITTED)
                ->count();

            if ($admittedInSession >= (int) $application->session->seat_limit) {
                return back()->with('error', "এই ভর্তি সেশনের আসন সীমা ({$application->session->seat_limit}টি) ইতিমধ্যে পূর্ণ হয়ে গেছে।");
            }
        }

        $isNewUpload = $request->hasFile('photo');
        $uploadedPhotoPath = $isNewUpload
            ? $request->file('photo')->store('photos/students', 'public')
            : $application->photo;

        try {
            $student = DB::transaction(function () use ($institution, $application, $classId, $section, $activeYear, $rollNumber, $uploadedPhotoPath): Student {
                $studentSequence = InstitutionSequenceService::nextNumber(
                    $institution->id,
                    'student_admission_'.date('Y'),
                    $institution->students()->count()
                );
                $admissionNo = $institution->code.'-ADM-'.date('Y').'-'.str_pad((string) $studentSequence, 3, '0', STR_PAD_LEFT);
                $idCardNo = 'IDC-'.$institution->code.'-'.date('Y').'-'.str_pad((string) $studentSequence, 4, '0', STR_PAD_LEFT);

                // Create student User login account atomically inside the same DB transaction
                $candidateEmail = ! empty($application->guardian_email)
                    ? strtolower(trim((string) $application->guardian_email))
                    : strtolower($admissionNo).'@student.eshikkha.local';

                if (User::where('email', $candidateEmail)->exists()) {
                    $candidateEmail = strtolower($admissionNo).'-'.strtolower(Str::random(4)).'@student.eshikkha.local';
                }

                $studentUser = User::create([
                    'institution_id' => $institution->id,
                    'name' => $application->applicant_name,
                    'email' => $candidateEmail,
                    'phone' => $application->guardian_phone,
                    'password' => Hash::make(User::generateTemporaryPassword(10)),
                    'must_change_password' => true,
                    'role' => 'student',
                    'status' => 'active',
                    'created_by_user_id' => Auth::id(),
                ]);

                $resolvedClass = $institution->academicClasses()->find($classId);
                $resolvedStudentGroup = ($resolvedClass && $resolvedClass->supportsGroups())
                    ? (in_array($application->group, ['science', 'humanities', 'business'], true) ? $application->group : 'science')
                    : null;

                $student = Student::create([
                    'institution_id' => $institution->id,
                    'user_id' => $studentUser->id,
                    'academic_class_id' => $classId,
                    'section_id' => $section->id,
                    'group' => $resolvedStudentGroup,
                    'admission_number' => $admissionNo,
                    'id_card_number' => $idCardNo,
                    'id_card_generated_at' => now(),
                    'roll_number' => $rollNumber,
                    'name' => $application->applicant_name,
                    'photo' => $uploadedPhotoPath,
                    'gender' => $application->gender,
                    'dob' => $application->dob,
                    'birth_certificate_no' => $application->birth_certificate_no ? trim((string) $application->birth_certificate_no) : null,
                    'blood_group' => $application->blood_group,
                    'guardian_name' => $application->guardian_name ?? $application->father_name ?? $application->applicant_name,
                    'father_name' => $application->father_name,
                    'mother_name' => $application->mother_name,
                    'guardian_phone' => $application->guardian_phone,
                    'guardian_relation' => 'guardian',
                    'address' => $application->present_address,
                    'permanent_address' => $application->permanent_address ?? $application->present_address,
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
                            'section_id' => $section->id,
                            'roll_number' => $rollNumber,
                            'enrollment_date' => Carbon::today(),
                            'status' => 'enrolled',
                        ]
                    );
                }

                $application->update([
                    'section_id' => $section->id,
                    'student_id' => $student->id,
                    'status' => AdmissionApplication::STATUS_ADMITTED,
                    'admitted_at' => now(),
                    'waitlist_position' => null,
                ]);

                return $student;
            });
        } catch (\Throwable $e) {
            if ($isNewUpload && $uploadedPhotoPath) {
                Storage::disk('public')->delete($uploadedPhotoPath);
            }

            throw $e;
        }

        ActivityLogger::record(
            'admission',
            'admission.confirmed',
            "'{$student->name}' এর চূড়ান্ত ভর্তি সম্পন্ন হয়েছে (ভর্তি নং: {$student->admission_number}, রোল: {$student->roll_number})।",
            $application,
            $institution->id,
            ['student_id' => $student->id, 'admission_number' => $student->admission_number, 'roll_number' => $student->roll_number],
            'success'
        );

        return redirect()
            ->route('institution.admissions', ['tab' => 'fees'])
            ->with('success', "অভিনন্দন! '{$student->name}' চূড়ান্তভাবে শিক্ষার্থী হিসেবে ভর্তি হয়েছেন (রোল: {$student->roll_number}) এবং তার স্টুডেন্ট আইডি কার্ড অটোমেটিক তৈরি হয়েছে!")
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
    }

    /**
     * Cancel an Admission Application (and deactivate enrolled Student if already admitted).
     */
    public function cancelApplication(Request $request, AdmissionApplication $application): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($application->institution_id !== $institution->id) {
            abort(404);
        }

        $validated = $request->validate([
            'cancellation_reason' => 'required|string|max:1000',
            'refund_amount' => 'nullable|numeric|min:0|max:500000',
            'auto_promote_waitlist' => 'nullable|boolean',
        ]);

        $requestedRefund = (float) ($validated['refund_amount'] ?? 0);
        if ($requestedRefund > (float) $application->paid_amount) {
            throw ValidationException::withMessages([
                'refund_amount' => "রিফান্ডের পরিমাণ (৳{$requestedRefund}) প্রকৃত পরিশোধিত পরিমাণ (৳{$application->paid_amount}) অতিক্রম করতে পারবে না।",
            ]);
        }

        $refundAmount = $requestedRefund;
        $actorName = Auth::user()?->name ?? 'অ্যাডমিন';
        $promotedApplicant = null;

        DB::transaction(function () use ($institution, $application, $validated, $refundAmount, $actorName, $request, &$promotedApplicant): void {
            if ($application->student_id) {
                $student = Student::where('institution_id', $institution->id)->find($application->student_id);
                if ($student) {
                    $student->update(['status' => 'inactive']);
                    StudentEnrollment::where('institution_id', $institution->id)
                        ->where('student_id', $student->id)
                        ->update(['status' => 'cancelled']);
                }
            }

            if ($refundAmount > 0) {
                AccountTransaction::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $application->academic_year_id,
                    'voucher_no' => 'VCH-REF-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                    'type' => 'expense',
                    'is_reversal' => true,
                    'reversed_transaction_id' => $application->account_transaction_id,
                    'category_name' => 'ভর্তি ফি রিফান্ড',
                    'title' => "ভর্তি ফি রিফান্ড — {$application->applicant_name} ({$application->application_no})",
                    'amount' => $refundAmount,
                    'payment_method' => $application->payment_method ?: 'Cash',
                    'transaction_ref' => 'REF-'.strtoupper(Str::random(8)),
                    'party_name' => $application->applicant_name,
                    'transaction_date' => now()->toDateString(),
                    'notes' => trim($validated['cancellation_reason']),
                    'recorded_by' => $actorName,
                    'recorded_by_user_id' => Auth::id(),
                ]);
            }

            $application->update([
                'status' => AdmissionApplication::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $actorName,
                'cancellation_reason' => trim($validated['cancellation_reason']),
                'refund_amount' => $refundAmount,
                'refund_status' => $refundAmount > 0 ? 'pending' : 'none',
                'waitlist_position' => null,
            ]);

            if ($request->boolean('auto_promote_waitlist')) {
                $nextWaitlisted = $institution->admissionApplications()
                    ->where('status', AdmissionApplication::STATUS_WAITLISTED)
                    ->when($application->admission_session_id, fn ($q) => $q->where('admission_session_id', $application->admission_session_id))
                    ->when($application->academic_class_id, fn ($q) => $q->where('academic_class_id', $application->academic_class_id))
                    ->orderBy('waitlist_position')
                    ->orderByDesc('final_score')
                    ->orderBy('id')
                    ->first();

                if ($nextWaitlisted) {
                    $nextWaitlisted->update([
                        'status' => AdmissionApplication::STATUS_APPROVED,
                        'approved_by' => $actorName,
                        'approved_at' => now(),
                        'promoted_from_waitlist_at' => now(),
                        'waitlist_position' => null,
                    ]);
                    $promotedApplicant = $nextWaitlisted;
                    $this->reindexWaitlist($institution, $application->admission_session_id, $application->academic_class_id);
                }
            }
        });

        $msg = "আবেদন {$application->application_no} এর ভর্তি বাতিল করা হয়েছে।";
        if ($promotedApplicant) {
            $msg .= " শূন্য আসনে অপেক্ষমাণ তালিকা থেকে '{$promotedApplicant->applicant_name}' ({$promotedApplicant->application_no}) অনুমোদিত হয়েছেন।";
        }

        ActivityLogger::record(
            'admission',
            'admission.cancelled',
            $msg,
            $application,
            $institution->id,
            ['reason' => $validated['cancellation_reason'], 'refund_amount' => $refundAmount],
            'warning'
        );

        return redirect()
            ->route('institution.admissions', ['tab' => 'waitlist'])
            ->with('success', $msg);
    }

    /**
     * Promote a waitlisted applicant to Approved status.
     */
    public function promoteFromWaitlist(AdmissionApplication $application): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($application->institution_id !== $institution->id) {
            abort(404);
        }

        if ($application->status !== AdmissionApplication::STATUS_WAITLISTED) {
            return back()->with('error', 'শুধুমাত্র অপেক্ষমাণ তালিকার আবেদনকারীকে প্রমোট করা যাবে।');
        }

        // Re-verify seat limit before promoting from waitlist
        if ($application->admission_session_id && $application->session && (int) $application->session->seat_limit > 0) {
            $occupiedSeats = $institution->admissionApplications()
                ->where('admission_session_id', $application->admission_session_id)
                ->whereIn('status', [AdmissionApplication::STATUS_APPROVED, AdmissionApplication::STATUS_ADMITTED])
                ->count();

            if ($occupiedSeats >= (int) $application->session->seat_limit) {
                return back()->with('error', "আসন সীমা ({$application->session->seat_limit}টি) পূর্ণ থাকায় অপেক্ষমাণ তালিকা থেকে প্রমোট করা যাচ্ছে না।");
            }
        }

        $actorName = Auth::user()?->name ?? 'অ্যাডমিন';

        $application->update([
            'status' => AdmissionApplication::STATUS_APPROVED,
            'approved_by' => $actorName,
            'approved_at' => now(),
            'promoted_from_waitlist_at' => now(),
            'waitlist_position' => null,
        ]);

        $this->reindexWaitlist($institution, $application->admission_session_id, $application->academic_class_id);

        ActivityLogger::record(
            'admission',
            'admission.waitlist.promoted',
            "অপেক্ষমাণ তালিকা থেকে '{$application->applicant_name}' ({$application->application_no}) ভর্তির জন্য অনুমোদিত হয়েছেন।",
            $application,
            $institution->id,
            ['application_no' => $application->application_no],
            'success'
        );

        return redirect()
            ->route('institution.admissions', ['tab' => 'waitlist'])
            ->with('success', "'{$application->applicant_name}' অপেক্ষমাণ তালিকা থেকে ভর্তির জন্য অনুমোদিত হয়েছেন!");
    }

    /**
     * Mark a cancelled application's refund as completed.
     */
    public function markRefundCompleted(AdmissionApplication $application): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($application->institution_id !== $institution->id) {
            abort(404);
        }

        if ($application->status !== AdmissionApplication::STATUS_CANCELLED || (float) $application->refund_amount <= 0) {
            return back()->with('error', 'এই আবেদনে কোনো বকেয়া রিফান্ড নেই।');
        }

        $application->update([
            'refund_status' => 'refunded',
            'fee_status' => 'refunded',
        ]);

        return redirect()
            ->route('institution.admissions', ['tab' => 'waitlist'])
            ->with('success', "আবেদন {$application->application_no} এর ৳".number_format((float) $application->refund_amount, 0).' রিফান্ড সম্পন্ন হিসেবে চিহ্নিত হয়েছে।');
    }

    /**
     * Printable Documents: Fee Receipt, Admit Card, Merit List, Admission Register.
     */
    public function print(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $mode = $request->query('mode', 'register');
        $applicationId = $request->query('application_id');
        $sessionId = $request->query('session_id');
        $classId = $request->query('class_id');

        $application = null;
        if ($applicationId) {
            $application = $institution->admissionApplications()
                ->with(['academicClass', 'section', 'session', 'student'])
                ->findOrFail($applicationId);
        }

        $applications = $institution->admissionApplications()
            ->with(['academicClass', 'section', 'session'])
            ->when($sessionId, fn ($q) => $q->where('admission_session_id', $sessionId))
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->when($mode === 'merit-list', function ($q) {
                $q->where('exam_status', 'passed')
                    ->orderByRaw('CASE WHEN merit_position IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('merit_position')
                    ->orderByDesc('final_score');
            }, fn ($q) => $q->latest('id'))
            ->get();

        $waitlist = $institution->admissionApplications()
            ->with(['academicClass', 'session'])
            ->where('status', AdmissionApplication::STATUS_WAITLISTED)
            ->when($sessionId, fn ($q) => $q->where('admission_session_id', $sessionId))
            ->when($classId, fn ($q) => $q->where('academic_class_id', $classId))
            ->orderBy('waitlist_position')
            ->orderByDesc('final_score')
            ->get();

        return view('institution.admissions_print', compact(
            'institution',
            'activeYear',
            'mode',
            'application',
            'applications',
            'waitlist'
        ));
    }

    /**
     * Public Online Admission Application & Status Tracker Page.
     */
    public function publicForm(Request $request, string $institutionCode): View
    {
        $institution = $this->resolvePublicInstitution($institutionCode);

        $openSessions = $institution->admissionSessions()
            ->with('academicClass')
            ->where('status', 'open')
            ->where('is_online_open', true)
            ->latest('id')
            ->get();

        $classes = $institution->academicClasses()
            ->orderBy('numeric_level')
            ->orderBy('name')
            ->get();

        $trackedApplication = null;
        $trackQuery = trim((string) $request->query('application_no', ''));
        $trackPhone = trim((string) $request->query('guardian_phone', ''));

        if ($trackQuery !== '') {
            $trackedApplication = $institution->admissionApplications()
                ->with(['academicClass', 'section', 'session'])
                ->where(function ($q) use ($trackQuery) {
                    $q->where('application_no', $trackQuery)
                        ->orWhere('tracking_code', $trackQuery);
                })
                ->when($trackPhone !== '', fn ($q) => $q->where('guardian_phone', $trackPhone))
                ->first();
        }

        return view('admission.online', compact(
            'institution',
            'openSessions',
            'classes',
            'trackedApplication',
            'trackQuery',
            'trackPhone'
        ));
    }

    /**
     * Public Online Admission Submission.
     */
    public function publicSubmit(Request $request, string $institutionCode): RedirectResponse
    {
        $institution = $this->resolvePublicInstitution($institutionCode);

        $validated = $request->validate([
            'admission_session_id' => 'nullable|integer|exists:admission_sessions,id',
            'academic_class_id' => 'required|integer|exists:academic_classes,id',
            'applicant_name' => 'required|string|max:255',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'gender' => 'required|in:male,female,other',
            'dob' => 'nullable|date',
            'blood_group' => 'nullable|string|max:10',
            'birth_certificate_no' => 'nullable|string|max:60',
            'father_name' => 'required|string|max:255',
            'mother_name' => 'required|string|max:255',
            'guardian_name' => 'nullable|string|max:255',
            'guardian_phone' => 'required|string|max:30',
            'guardian_email' => 'nullable|email|max:150',
            'present_address' => 'required|string|max:500',
            'permanent_address' => 'nullable|string|max:500',
            'previous_institution' => 'nullable|string|max:255',
            'previous_class' => 'nullable|string|max:100',
            'previous_gpa' => 'nullable|string|max:30',
            'group' => 'nullable|string|max:50',
            'quota' => 'nullable|in:general,freedom_fighter,sibling,merit,orphan',
        ]);

        $academicClass = $institution->academicClasses()->findOrFail($validated['academic_class_id']);

        $session = null;
        if (! empty($validated['admission_session_id'])) {
            $session = $institution->admissionSessions()
                ->where('status', 'open')
                ->where('is_online_open', true)
                ->findOrFail($validated['admission_session_id']);
        } else {
            $session = $institution->admissionSessions()
                ->where('status', 'open')
                ->where('is_online_open', true)
                ->latest('id')
                ->first();
        }

        $activeYear = $institution->academicYears()->where('is_current', true)->first()
            ?? $institution->academicYears()->latest('id')->first();

        $application = AdmissionApplication::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $activeYear?->id,
            'admission_session_id' => $session?->id,
            'academic_class_id' => $academicClass->id,
            'application_no' => $this->generateApplicationNo($institution),
            'tracking_code' => strtoupper(Str::random(8)),
            'application_source' => 'online',
            'applicant_name' => trim($validated['applicant_name']),
            'gender' => $validated['gender'],
            'dob' => $validated['dob'] ?? null,
            'blood_group' => $validated['blood_group'] ?? null,
            'birth_certificate_no' => $validated['birth_certificate_no'] ?? null,
            'father_name' => trim($validated['father_name']),
            'mother_name' => trim($validated['mother_name']),
            'guardian_name' => ($validated['guardian_name'] ?? null) ?: trim($validated['father_name']),
            'guardian_phone' => trim($validated['guardian_phone']),
            'guardian_email' => $validated['guardian_email'] ?? null,
            'present_address' => trim($validated['present_address']),
            'permanent_address' => ($validated['permanent_address'] ?? null) ?: trim($validated['present_address']),
            'previous_institution' => $validated['previous_institution'] ?? null,
            'previous_class' => $validated['previous_class'] ?? null,
            'previous_gpa' => $validated['previous_gpa'] ?? null,
            'group' => $academicClass->supportsGroups()
                ? (in_array($validated['group'] ?? null, ['science', 'humanities', 'business'], true) ? $validated['group'] : 'science')
                : null,
            'quota' => $validated['quota'] ?? 'general',
            'status' => AdmissionApplication::STATUS_SUBMITTED,
            'exam_roll' => $this->generateExamRoll($institution, $session),
            'exam_total_marks' => $session?->exam_total_marks ?? 100,
            'fee_amount' => (float) ($session?->admission_fee ?? 0),
            'fee_status' => 'unpaid',
        ]);

        return redirect()
            ->route('public.admission.form', [
                'institutionCode' => $institution->code,
                'application_no' => $application->application_no,
                'guardian_phone' => $application->guardian_phone,
            ])
            ->with('success', "আপনার অনলাইন ভর্তি আবেদন সফলভাবে জমা হয়েছে! আবেদন নং: {$application->application_no}, ট্র্যাকিং কোড: {$application->tracking_code}, ভর্তি পরীক্ষার রোল: {$application->exam_roll}");
    }
}
