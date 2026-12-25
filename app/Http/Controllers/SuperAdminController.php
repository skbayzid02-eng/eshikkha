<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AppVersion;
use App\Models\Attendance;
use App\Models\BackupSetting;
use App\Models\ClassReport;
use App\Models\ClassRoutine;
use App\Models\Complaint;
use App\Models\ComplaintHistory;
use App\Models\DatabaseBackup;
use App\Models\ExamResult;
use App\Models\Fee;
use App\Models\GateAttendance;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\InstitutionAccessSession;
use App\Models\Notice;
use App\Models\NoticeDelivery;
use App\Models\PlatformSetting;
use App\Models\PlatformTransaction;
use App\Models\Student;
use App\Models\StudentAppDevice;
use App\Models\StudentAppSubscription;
use App\Models\StudentFeePayment;
use App\Models\StudentLeave;
use App\Models\StudentMessage;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\TeacherMessage;
use App\Models\TeacherPayroll;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\DatabaseBackupService;
use App\Services\NationalCommunicationService;
use App\Services\NationalStatisticsService;
use App\Services\StudentFeeLedgerService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuperAdminController extends Controller
{
    public function dashboard(): View
    {
        $totalInstitutions = Institution::count();
        $activeInstitutions = Institution::where('status', 'active')->count();
        $pendingInstitutions = Institution::where('status', 'pending')->count();
        $suspendedInstitutions = Institution::where('status', 'suspended')->count();

        $byType = [
            'school' => Institution::where('type', 'school')->count(),
            'college' => Institution::where('type', 'college')->count(),
            'madrasah' => Institution::where('type', 'madrasah')->count(),
            'university' => Institution::where('type', 'university')->count(),
        ];

        $divisions = [
            'Dhaka' => Institution::where('division', 'Dhaka')->count(),
            'Chittagong' => Institution::where('division', 'Chittagong')->count(),
            'Rajshahi' => Institution::where('division', 'Rajshahi')->count(),
            'Khulna' => Institution::where('division', 'Khulna')->count(),
            'Barishal' => Institution::where('division', 'Barishal')->count(),
            'Sylhet' => Institution::where('division', 'Sylhet')->count(),
            'Rangpur' => Institution::where('division', 'Rangpur')->count(),
            'Mymensingh' => Institution::where('division', 'Mymensingh')->count(),
        ];

        $totalStudents = Student::count();
        $totalTeachers = Teacher::count();
        $totalGuardians = User::where('role', 'guardian')->count();
        $coveredDistricts = Institution::whereNotNull('district')
            ->where('district', '!=', '')
            ->distinct('district')
            ->count('district');
        $governmentInstitutions = Institution::where('ownership_type', 'government')->count();
        $privateInstitutions = Institution::where('ownership_type', '!=', 'government')->count();
        $monthlyRevenue = (int) StudentAppSubscription::where('status', 'active')->sum('total_amount');
        $activeStudentDevices = (int) StudentAppSubscription::where('status', 'active')->sum('allowed_devices');
        $studentAppEnabledCount = Institution::where('student_app_enabled', true)->count();

        $recentInstitutions = Institution::latest()->take(6)->get();
        $notices = Notice::whereNull('institution_id')->latest()->take(5)->get();

        return view('superadmin.dashboard', compact(
            'totalInstitutions',
            'activeInstitutions',
            'pendingInstitutions',
            'suspendedInstitutions',
            'governmentInstitutions',
            'privateInstitutions',
            'coveredDistricts',
            'byType',
            'divisions',
            'totalStudents',
            'totalTeachers',
            'totalGuardians',
            'monthlyRevenue',
            'activeStudentDevices',
            'studentAppEnabledCount',
            'recentInstitutions',
            'notices'
        ));
    }

    public function institutions(Request $request): View
    {
        $query = Institution::withCount(['academicClasses', 'students', 'teachers']);

        if ($request->filled('type') && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('division') && $request->division !== 'all') {
            $query->where('division', $request->division);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('eiin', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%");
            });
        }

        $institutions = $query->latest()->paginate(10)->withQueryString();
        $supportedTypes = Institution::supportedTypes();

        return view('superadmin.institutions', compact('institutions', 'supportedTypes'));
    }

    public function showInstitution(Institution $institution): View
    {
        if ($institution->status === 'active' && ! $institution->portal_token) {
            $institution->ensurePortalToken();
        }

        $institution->load([
            'academicClasses.sections',
            'teachers',
            'students.academicClass',
            'students.studentAppSubscription',
            'students.studentAppDevices',
            'users',
        ]);
        $adminUser = $institution->primaryAdmin();
        $portalUrl = $institution->portalLoginUrl();
        $activeSubscriptionsCount = $institution->studentAppSubscriptions()->where('status', 'active')->count();
        $activeDevicesTotal = (int) $institution->studentAppSubscriptions()->where('status', 'active')->sum('allowed_devices');
        $studentAppRevenue = (int) $institution->studentAppSubscriptions()->where('status', 'active')->sum('total_amount');

        return view('superadmin.institution_show', compact(
            'institution',
            'adminUser',
            'portalUrl',
            'activeSubscriptionsCount',
            'activeDevicesTotal',
            'studentAppRevenue'
        ));
    }

    public function storeInstitution(Request $request): RedirectResponse
    {
        $validTypes = implode(',', Institution::validTypes());
        $rawEiin = trim((string) $request->input('eiin', ''));
        $request->merge([
            'eiin' => $rawEiin !== '' ? $rawEiin : null,
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:'.$validTypes],
            'division' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email', 'unique:institutions,email'],
            'eiin' => ['nullable', 'string', 'max:50', Rule::unique('institutions', 'eiin')],
            'subscription_plan' => ['nullable', 'in:free,starter,standard,premium,enterprise'],
            'student_app_enabled' => ['nullable', 'boolean'],
            'student_app_price_per_device' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'admin_password' => ['nullable', 'string', 'min:6', 'max:64'],
            'address' => ['nullable', 'string', 'max:500'],
        ], [
            'email.unique' => 'এই ইমেইল ঠিকানা দিয়ে ইতিমধ্যে একটি অ্যাকাউন্ট তৈরি আছে। অনুগ্রহ করে ভিন্ন ইমেইল ব্যবহার করুন।',
            'eiin.unique' => 'এই EIIN নম্বর দিয়ে ইতিমধ্যে একটি প্রতিষ্ঠান নিবন্ধিত রয়েছে।',
        ]);

        $schoolCode = $this->generateUniqueSchoolCode();
        $slugBase = Str::slug($validated['name']) ?: 'institution';
        $slug = $slugBase.'-'.$schoolCode;
        $portalToken = Str::random(32);
        $plainPassword = filled($validated['admin_password'] ?? null)
            ? (string) $validated['admin_password']
            : $this->generateReadablePassword();

        $institution = DB::transaction(function () use ($request, $validated, $schoolCode, $slug, $portalToken, $plainPassword): Institution {
            $institution = Institution::create([
                'name' => $validated['name'],
                'slug' => $slug,
                'code' => $schoolCode,
                'portal_token' => $portalToken,
                'admin_initial_password' => $plainPassword,
                'eiin' => $validated['eiin'] ?? null,
                'type' => $validated['type'],
                'division' => $validated['division'],
                'district' => $validated['district'],
                'address' => $validated['address'] ?? null,
                'phone' => $validated['phone'],
                'email' => $validated['email'],
                'status' => 'active',
                'student_app_enabled' => $request->boolean('student_app_enabled'),
                'student_app_price_per_device' => (int) ($validated['student_app_price_per_device'] ?? StudentAppSubscription::DEFAULT_PRICE_PER_DEVICE),
                'subscription_plan' => 'free',
                'student_capacity' => 10000,
            ]);

            User::create([
                'institution_id' => $institution->id,
                'name' => $institution->name.' Admin',
                'email' => $validated['email'],
                'password' => $plainPassword,
                'role' => 'institution_admin',
                'phone' => $validated['phone'],
                'status' => 'active',
            ]);

            return $institution;
        });

        ActivityLogger::record(
            'institution',
            'institution.created',
            "নতুন শিক্ষা প্রতিষ্ঠান '{$institution->name}' (কোড: {$institution->code}) তৈরি ও সক্রিয় করা হয়েছে।",
            $institution,
            $institution->id,
            [
                'code' => $institution->code,
                'eiin' => $institution->eiin,
                'status' => 'active',
                'student_app_enabled' => $institution->student_app_enabled,
            ],
            'success'
        );

        return redirect()->route('super-admin.institutions.show', $institution->id)
            ->with('success', 'নতুন শিক্ষা প্রতিষ্ঠান এবং প্যানেল অ্যাক্সেস লিংক সফলভাবে তৈরি হয়েছে!')
            ->with('portal_credentials', [
                'url' => $institution->portalLoginUrl(),
                'school_code' => $institution->code,
                'username' => $validated['email'],
                'password' => $plainPassword,
            ]);
    }

    /**
     * Institution Registration Approval Center: view pending/approved/rejected
     * applications, verify documents, EIIN, and Institution Code, approve or reject.
     */
    public function approvals(Request $request): View
    {
        $statusFilter = (string) $request->query('status', 'pending');
        if (! in_array($statusFilter, ['pending', 'active', 'rejected', 'all'], true)) {
            $statusFilter = 'pending';
        }
        $search = trim((string) $request->query('search', ''));

        $applications = Institution::query()
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('name', 'like', $like)
                        ->orWhere('eiin', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('district', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        // Compute live EIIN & Institution Code conflict checks for each displayed application
        $verificationChecks = [];
        foreach ($applications as $app) {
            $eiin = trim((string) ($app->eiin ?? ''));
            $eiinDuplicate = $eiin !== '' && Institution::where('eiin', $eiin)->where('id', '!=', $app->id)->exists();
            $eiinValidFormat = $eiin !== '' && preg_match('/^\d{6}$/', $eiin) === 1;

            $code = trim((string) $app->code);
            $codeDuplicate = $code !== '' && Institution::where('code', $code)->where('id', '!=', $app->id)->exists();

            $verificationChecks[$app->id] = [
                'has_eiin' => $eiin !== '',
                'eiin_valid_format' => $eiinValidFormat,
                'eiin_duplicate' => $eiinDuplicate,
                'code_duplicate' => $codeDuplicate,
                'has_document' => ! empty($app->documents_path),
            ];
        }

        $counts = [
            'pending' => Institution::where('status', 'pending')->count(),
            'active' => Institution::where('status', 'active')->count(),
            'rejected' => Institution::where('status', 'rejected')->count(),
            'verified' => Institution::where('documents_verified', true)
                ->where('eiin_verified', true)
                ->where('code_verified', true)
                ->count(),
        ];

        return view('superadmin.approvals', compact(
            'applications',
            'statusFilter',
            'search',
            'verificationChecks',
            'counts'
        ));
    }

    /**
     * Save document, EIIN, and Institution Code verification checklist for an application.
     */
    public function verifyInstitutionApplication(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'eiin' => ['nullable', 'string', 'max:50'],
            'code' => ['required', 'string', 'max:50', Rule::unique('institutions', 'code')->ignore($institution->id)],
            'documents_verified' => ['nullable', 'boolean'],
            'eiin_verified' => ['nullable', 'boolean'],
            'code_verified' => ['nullable', 'boolean'],
            'verification_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'code.unique' => 'এই Institution Code ইতিমধ্যে অন্য একটি প্রতিষ্ঠানে ব্যবহৃত হচ্ছে। ভিন্ন কোড দিন।',
        ]);

        $eiin = isset($validated['eiin']) && trim($validated['eiin']) !== ''
            ? trim($validated['eiin'])
            : null;

        if ($eiin !== null && Institution::where('eiin', $eiin)->where('id', '!=', $institution->id)->exists()) {
            return back()
                ->withErrors(['eiin' => "EIIN নম্বর '{$eiin}' ইতিমধ্যে অন্য প্রতিষ্ঠানে নিবন্ধিত রয়েছে।"])
                ->withInput();
        }

        $institution->update([
            'eiin' => $eiin,
            'code' => trim($validated['code']),
            'documents_verified' => $request->boolean('documents_verified'),
            'eiin_verified' => $request->boolean('eiin_verified'),
            'code_verified' => $request->boolean('code_verified'),
            'verification_notes' => $validated['verification_notes'] ?? null,
            'reviewed_at' => now(),
            'reviewed_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'approval',
            'institution.verified',
            "'{$institution->name}' এর কাগজপত্র, EIIN ও কোড যাচাইকরণ হালনাগাদ করা হয়েছে।",
            $institution,
            $institution->id,
            [
                'eiin' => $institution->eiin,
                'code' => $institution->code,
                'documents_verified' => $institution->documents_verified,
                'eiin_verified' => $institution->eiin_verified,
                'code_verified' => $institution->code_verified,
            ],
            'info'
        );

        return back()->with('success', "'{$institution->name}' এর কাগজপত্র, EIIN ও Institution Code যাচাইকরণ সংরক্ষিত হয়েছে!");
    }

    /**
     * Approve a pending institution application: activate institution, ensure unique code & portal access,
     * provision institution_admin credentials, and show the shareable login card.
     */
    public function approveInstitutionApplication(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'eiin' => ['nullable', 'string', 'max:50'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('institutions', 'code')->ignore($institution->id)],
            'admin_password' => ['nullable', 'string', 'min:6', 'max:64'],
            'student_app_enabled' => ['nullable', 'boolean'],
            'verification_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'code.unique' => 'এই Institution Code ইতিমধ্যে ব্যবহৃত হচ্ছে।',
        ]);

        $eiin = array_key_exists('eiin', $validated) && filled($validated['eiin'])
            ? trim((string) $validated['eiin'])
            : $institution->eiin;

        if ($eiin !== null && $eiin !== '' && Institution::where('eiin', $eiin)->where('id', '!=', $institution->id)->exists()) {
            return back()
                ->withErrors(['eiin' => "EIIN নম্বর '{$eiin}' ইতিমধ্যে অন্য প্রতিষ্ঠানে নিবন্ধিত রয়েছে। অনুমোদনের আগে সঠিক EIIN দিন।"])
                ->withInput();
        }

        $code = filled($validated['code'] ?? null)
            ? trim((string) $validated['code'])
            : $institution->code;
        $plainPassword = filled($validated['admin_password'] ?? null)
            ? (string) $validated['admin_password']
            : $this->generateReadablePassword();
        $portalToken = $institution->portal_token ?: Str::random(32);

        $adminUser = DB::transaction(function () use ($request, $institution, $eiin, $code, $plainPassword, $portalToken, $validated): User {
            $institution->update([
                'eiin' => $eiin,
                'code' => $code,
                'portal_token' => $portalToken,
                'admin_initial_password' => $plainPassword,
                'status' => 'active',
                'activated_at' => $institution->activated_at ?? now(),
                'subscription_plan' => 'free',
                'student_app_enabled' => $request->boolean('student_app_enabled'),
                'documents_verified' => true,
                'eiin_verified' => true,
                'code_verified' => true,
                'rejection_reason' => null,
                'verification_notes' => $validated['verification_notes'] ?? $institution->verification_notes,
                'reviewed_at' => now(),
                'reviewed_by_user_id' => Auth::id(),
            ]);

            $existingAdmin = $institution->primaryAdmin();
            if ($existingAdmin) {
                $existingAdmin->update([
                    'password' => $plainPassword,
                    'status' => 'active',
                ]);

                return $existingAdmin;
            }

            $email = $institution->email;
            if (User::where('email', $email)->exists()) {
                $email = 'admin.'.$code.'@eshikkha.local';
            }

            return User::create([
                'institution_id' => $institution->id,
                'name' => $institution->name.' Admin',
                'email' => $email,
                'password' => $plainPassword,
                'role' => 'institution_admin',
                'phone' => $institution->phone,
                'status' => 'active',
            ]);
        });

        ActivityLogger::record(
            'approval',
            'institution.approved',
            "'{$institution->name}' (কোড: {$institution->code}) অনুমোদিত ও সক্রিয় করা হয়েছে এবং প্যানেল অ্যাক্সেস তৈরি হয়েছে।",
            $institution,
            $institution->id,
            [
                'status' => ['from' => 'pending', 'to' => 'active'],
                'code' => $institution->code,
                'eiin' => $institution->eiin,
                'student_app_enabled' => $institution->student_app_enabled,
            ],
            'success'
        );

        return redirect()->route('super-admin.institutions.show', $institution->id)
            ->with('success', "'{$institution->name}' সফলভাবে অনুমোদিত হয়েছে এবং প্যানেল অ্যাক্সেস তৈরি হয়েছে!")
            ->with('portal_credentials', [
                'url' => $institution->portalLoginUrl(),
                'school_code' => $institution->code,
                'username' => $adminUser->email,
                'password' => $plainPassword,
            ]);
    }

    /**
     * Reject an institution registration application with a clear reason.
     */
    public function rejectInstitutionApplication(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ], [
            'rejection_reason.required' => 'আবেদন বাতিলের সুনির্দিষ্ট কারণ লিখুন।',
        ]);

        $previousStatus = $institution->status;
        $institution->update([
            'status' => 'rejected',
            'portal_token' => null,
            'student_app_enabled' => false,
            'rejection_reason' => trim($validated['rejection_reason']),
            'reviewed_at' => now(),
            'reviewed_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'approval',
            'institution.rejected',
            "'{$institution->name}' এর নিবন্ধন আবেদন বাতিল করা হয়েছে।",
            $institution,
            $institution->id,
            [
                'status' => ['from' => $previousStatus, 'to' => 'rejected'],
                'rejection_reason' => $institution->rejection_reason,
            ],
            'warning'
        );

        return back()->with('success', "'{$institution->name}' এর নিবন্ধন আবেদন বাতিল করা হয়েছে।");
    }

    /**
     * Secure Super-Admin-only download/preview of uploaded institution verification documents.
     */
    public function downloadInstitutionDocument(Institution $institution): StreamedResponse
    {
        if (! $institution->documents_path || ! Storage::disk('local')->exists($institution->documents_path)) {
            abort(404, 'এই প্রতিষ্ঠানের কোনো আপলোডকৃত কাগজপত্র পাওয়া যায়নি।');
        }

        return Storage::disk('local')->response(
            $institution->documents_path,
            $institution->documents_original_name ?? basename($institution->documents_path)
        );
    }

    public function updateStatus(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,pending,suspended'],
        ]);

        $previousStatus = $institution->status;
        $updates = ['status' => $validated['status']];
        if ($validated['status'] === 'active') {
            if (! $institution->portal_token) {
                $updates['portal_token'] = Str::random(32);
            }
            if (! $institution->activated_at) {
                $updates['activated_at'] = now();
            }
        }

        $institution->update($updates);

        $isSuspended = $validated['status'] === 'suspended';

        if ($isSuspended) {
            $institutionUserIds = User::where('institution_id', $institution->id)->pluck('id');

            foreach ($institutionUserIds as $institutionUserId) {
                Cache::forget("institution_user_permissions:{$institutionUserId}");
            }

            if ($institutionUserIds->isNotEmpty() && Schema::hasTable('sessions')) {
                DB::table('sessions')->whereIn('user_id', $institutionUserIds)->delete();
            }
        }

        $actorName = Auth::user()?->name ?? 'Super Admin';

        ActivityLogger::record(
            'institution',
            $isSuspended ? 'institution.suspended' : 'institution.status_changed',
            $isSuspended
                ? "{$actorName} প্রতিষ্ঠান '{$institution->name}' ({$institution->code}) বন্ধ/স্থগিত (Suspended) করেছেন।"
                : "{$actorName} '{$institution->name}' এর স্ট্যাটাস '{$previousStatus}' থেকে '{$validated['status']}' করেছেন।",
            $institution,
            $institution->id,
            [
                'status' => ['from' => $previousStatus, 'to' => $validated['status']],
                'institution_code' => $institution->code,
            ],
            $isSuspended ? 'danger' : 'success'
        );

        $msg = match ($validated['status']) {
            'active' => 'প্রতিষ্ঠানটি সক্রিয় করা হয়েছে!',
            'suspended' => 'প্রতিষ্ঠানটি সাময়িক স্থগিত করা হয়েছে!',
            'pending' => 'প্রতিষ্ঠানটি মুলতুবি করা হয়েছে!',
        };

        return back()->with('success', $msg);
    }

    /**
     * Safely suspend & soft-archive an institution instead of hard-deleting (prevents cascade loss of student/teacher data).
     */
    public function archiveInstitution(Request $request, Institution $institution): RedirectResponse
    {
        DB::transaction(function () use ($institution): void {
            $institution->update(['status' => 'suspended']);
            $institution->delete(); // Soft delete preserves all student, teacher & financial data

            $userIds = User::where('institution_id', $institution->id)->pluck('id');
            foreach ($userIds as $uid) {
                Cache::forget("institution_user_permissions:{$uid}");
            }
            if ($userIds->isNotEmpty() && Schema::hasTable('sessions')) {
                DB::table('sessions')->whereIn('user_id', $userIds)->delete();
            }
        });

        ActivityLogger::record(
            'institution',
            'institution.archived',
            "প্রতিষ্ঠান '{$institution->name}' ({$institution->code}) আর্কাইভ ও স্থগিত করা হয়েছে।",
            $institution,
            $institution->id,
            ['code' => $institution->code],
            'danger'
        );

        return back()->with('success', "প্রতিষ্ঠান '{$institution->name}' নিরাপদে আর্কাইভ করা হয়েছে এবং সংশ্লিষ্ট সকল সেশন বন্ধ করা হয়েছে।");
    }

    public function updatePlan(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'subscription_plan' => ['required', 'in:starter,standard,premium,enterprise'],
            'student_capacity' => ['nullable', 'integer', 'min:50'],
        ]);

        $previousPlan = $institution->subscription_plan;
        $institution->update(array_filter($validated, fn ($value) => $value !== null));

        ActivityLogger::record(
            'institution',
            'institution.plan_updated',
            "'{$institution->name}' এর প্যাকেজ তথ্য আপডেট করা হয়েছে।",
            $institution,
            $institution->id,
            [
                'subscription_plan' => ['from' => $previousPlan, 'to' => $institution->subscription_plan],
            ],
            'info'
        );

        return back()->with('success', 'সাবস্ক্রিপশন প্যাকেজ আপডেট সম্পন্ন হয়েছে!');
    }

    public function regeneratePortalAccess(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'admin_password' => ['nullable', 'string', 'min:6', 'max:64'],
        ]);

        $plainPassword = filled($validated['admin_password'] ?? null)
            ? (string) $validated['admin_password']
            : $this->generateReadablePassword();
        $portalToken = Str::random(32);

        $adminUser = DB::transaction(function () use ($institution, $portalToken, $plainPassword): User {
            $institution->update([
                'portal_token' => $portalToken,
                'admin_initial_password' => $plainPassword,
                'status' => 'active',
            ]);

            $admin = $institution->primaryAdmin();
            if ($admin) {
                $admin->update([
                    'password' => $plainPassword,
                    'status' => 'active',
                ]);

                return $admin;
            }

            $email = $institution->email;
            if (User::where('email', $email)->exists()) {
                $email = 'admin.'.$institution->code.'@eshikkha.local';
            }

            return User::create([
                'institution_id' => $institution->id,
                'name' => $institution->name.' Admin',
                'email' => $email,
                'password' => $plainPassword,
                'role' => 'institution_admin',
                'phone' => $institution->phone,
                'status' => 'active',
            ]);
        });

        ActivityLogger::record(
            'security',
            'institution.access_regenerated',
            "'{$institution->name}' এর প্যানেল অ্যাক্সেস লিংক ও পাসওয়ার্ড পুনরায় তৈরি করা হয়েছে।",
            $institution,
            $institution->id,
            [
                'admin_email' => $adminUser->email,
                'status' => 'active',
            ],
            'warning'
        );

        return back()
            ->with('success', 'নতুন শিক্ষা প্রতিষ্ঠান প্যানেল লিংক ও পাসওয়ার্ড তৈরি হয়েছে!')
            ->with('portal_credentials', [
                'url' => $institution->portalLoginUrl(),
                'school_code' => $institution->code,
                'username' => $adminUser->email,
                'password' => $plainPassword,
            ]);
    }

    protected function generateUniqueSchoolCode(): string
    {
        do {
            $code = (string) random_int(1000, 9999);
        } while (Institution::where('code', $code)->exists());

        return $code;
    }

    protected function generateReadablePassword(int $length = 8): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $password = '';
        $maxIndex = strlen($alphabet) - 1;

        for ($i = 0; $i < $length; $i++) {
            $password .= $alphabet[random_int(0, $maxIndex)];
        }

        return $password;
    }

    public function impersonate(Request $request, Institution $institution): RedirectResponse
    {
        $this->ensureSuperAdminAuthenticated();
        $reason = trim((string) $request->query('reason', 'সাধারণ পোর্টাল পর্যবেক্ষণ ও অডিট'));

        $accessSession = $this->startInstitutionAccessSession(
            $request,
            $institution,
            'read_only',
            $reason !== '' ? $reason : 'সাধারণ পোর্টাল পর্যবেক্ষণ ও অডিট',
            null
        );

        return redirect()->route('institution.dashboard')
            ->with('success', "পর্যবেক্ষণ মোড (Read-Only): আপনি '{$institution->name}' এর প্যানেলে প্রবেশ করেছেন। প্রবেশের কারণ ও সময় সংরক্ষিত হয়েছে (#{$accessSession->id})।");
    }

    /**
     * Explicit Institution Panel Access with mandatory reason and controlled access mode
     * (Read-Only Observation vs. time-limited Special Write Access).
     */
    public function enterInstitutionWithReason(Request $request, Institution $institution): RedirectResponse
    {
        $this->ensureSuperAdminAuthenticated();

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'access_mode' => ['required', Rule::in(InstitutionAccessSession::MODES)],
            'duration_minutes' => ['nullable', 'integer', 'in:15,30,60'],
        ], [
            'reason.required' => 'প্রতিষ্ঠান প্যানেলে প্রবেশের সুনির্দিষ্ট কারণ লিখুন।',
            'reason.min' => 'প্রবেশের কারণ কমপক্ষে ৫ অক্ষরের হতে হবে।',
        ]);

        $actor = Auth::user();
        $mode = $validated['access_mode'];
        $durationMinutes = null;

        if ($mode === 'special_write') {
            if (! $actor || ! $actor->hasAdminPermission('special_institution_access')) {
                ActivityLogger::record(
                    'security',
                    'institution.special_access_denied',
                    ($actor?->name ?? 'Unknown')." অনুমতি ছাড়া প্রতিষ্ঠান '{$institution->name}'-এ বিশেষ পরিবর্তন অ্যাক্সেস নেওয়ার চেষ্টা করেছেন।",
                    $institution,
                    $institution->id,
                    ['requested_mode' => 'special_write', 'reason' => $validated['reason']],
                    'danger',
                    $actor
                );

                abort(403, 'প্রতিষ্ঠান প্যানেলে বিশেষ পরিবর্তন অ্যাক্সেস (Special Write Access) নেওয়ার অনুমতি আপনার অ্যাকাউন্টে নেই।');
            }

            $durationMinutes = (int) ($validated['duration_minutes'] ?? 30);
        }

        $accessSession = $this->startInstitutionAccessSession(
            $request,
            $institution,
            $mode,
            trim($validated['reason']),
            $durationMinutes
        );

        $modeText = $mode === 'special_write'
            ? "বিশেষ পরিবর্তন অ্যাক্সেস ({$durationMinutes} মিনিট মেয়াদ)"
            : 'পর্যবেক্ষণ মোড (Read-Only — কোনো পরিবর্তন অনুমোদিত নয়)';

        return redirect()->route('institution.dashboard')
            ->with('success', "{$modeText}: আপনি '{$institution->name}' এর প্যানেলে প্রবেশ করেছেন (সেশন #{$accessSession->id})।");
    }

    public function enterInstitutionPanel(Request $request): RedirectResponse
    {
        $this->ensureSuperAdminAuthenticated();
        $institution = Institution::where('status', 'active')->first() ?? Institution::firstOrFail();

        $this->startInstitutionAccessSession(
            $request,
            $institution,
            'read_only',
            'দ্রুত পোর্টাল পর্যবেক্ষণ (Read-Only)',
            null
        );

        return redirect()->route('institution.dashboard')
            ->with('success', "পর্যবেক্ষণ মোড (Read-Only): '{$institution->name}' এর প্যানেলে প্রবেশ করেছেন।");
    }

    /**
     * End the active institution panel inspection / special access session and record exit time.
     */
    public function exitInstitutionPanel(Request $request): RedirectResponse
    {
        $sessionId = session('super_admin_access_session_id');

        if ($sessionId) {
            $accessSession = InstitutionAccessSession::find($sessionId);
            if ($accessSession && $accessSession->status === 'active') {
                $accessSession->update([
                    'status' => 'ended',
                    'exited_at' => now(),
                ]);

                ActivityLogger::record(
                    'institution',
                    'institution.panel_exited',
                    "{$accessSession->actor_name} প্রতিষ্ঠান '{$accessSession->institution?->name}' প্যানেল পর্যবেক্ষণ শেষ করেছেন।",
                    $accessSession->institution,
                    $accessSession->institution_id,
                    [
                        'access_session_id' => $accessSession->id,
                        'access_mode' => $accessSession->access_mode,
                        'exited_at' => now()->toDateTimeString(),
                    ],
                    'info'
                );
            }
        }

        session()->forget(['super_admin_access_session_id', 'super_admin_inspecting', 'active_institution_id']);

        return redirect()->route('super-admin.portals')
            ->with('success', 'প্রতিষ্ঠান প্যানেল পর্যবেক্ষণ সেশন নিরাপদে সমাপ্ত হয়েছে।');
    }

    /**
     * Immediately revoke an active institution access session (Special Access Control).
     */
    public function revokeInstitutionAccessSession(Request $request, InstitutionAccessSession $accessSession): RedirectResponse
    {
        if ($accessSession->status === 'active') {
            $accessSession->update([
                'status' => 'revoked',
                'exited_at' => now(),
                'revoked_by_user_id' => Auth::id(),
            ]);

            if ((int) session('super_admin_access_session_id') === (int) $accessSession->id) {
                session()->forget(['super_admin_access_session_id', 'super_admin_inspecting', 'active_institution_id']);
            }

            ActivityLogger::record(
                'security',
                'institution.access_revoked',
                (Auth::user()?->name ?? 'Super Admin')." প্রতিষ্ঠান '{$accessSession->institution?->name}' এর অ্যাক্সেস সেশন #{$accessSession->id} ({$accessSession->actor_name}) বাতিল করেছেন।",
                $accessSession->institution,
                $accessSession->institution_id,
                [
                    'access_session_id' => $accessSession->id,
                    'access_mode' => $accessSession->access_mode,
                    'status' => ['from' => 'active', 'to' => 'revoked'],
                ],
                'warning'
            );
        }

        return back()->with('success', "অ্যাক্সেস সেশন #{$accessSession->id} সফলভাবে বাতিল (Revoked) করা হয়েছে।");
    }

    private function startInstitutionAccessSession(
        Request $request,
        Institution $institution,
        string $mode,
        string $reason,
        ?int $durationMinutes
    ): InstitutionAccessSession {
        $actor = Auth::user();
        $enteredAt = now();
        $expiresAt = $durationMinutes !== null ? $enteredAt->copy()->addMinutes($durationMinutes) : null;

        // Close any previous active session for this actor in this browser session
        if ($prevId = session('super_admin_access_session_id')) {
            InstitutionAccessSession::where('id', $prevId)
                ->where('status', 'active')
                ->update(['status' => 'ended', 'exited_at' => $enteredAt]);
        }

        $accessSession = InstitutionAccessSession::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Super Admin',
            'actor_role' => $actor?->role ?? 'super_admin',
            'institution_id' => $institution->id,
            'access_mode' => $mode,
            'reason' => $reason,
            'entered_at' => $enteredAt,
            'expires_at' => $expiresAt,
            'status' => 'active',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 250),
        ]);

        session([
            'active_institution_id' => $institution->id,
            'super_admin_inspecting' => true,
            'super_admin_access_session_id' => $accessSession->id,
        ]);

        ActivityLogger::record(
            $mode === 'special_write' ? 'security' : 'institution',
            $mode === 'special_write' ? 'institution.special_access_entered' : 'institution.panel_observed',
            "{$accessSession->actor_name} প্রতিষ্ঠান '{$institution->name}' প্যানেলে ".($mode === 'special_write' ? 'বিশেষ পরিবর্তন অ্যাক্সেস (Special Write)' : 'পর্যবেক্ষণ মোড (Read-Only)')." হিসেবে প্রবেশ করেছেন। কারণ: {$reason}",
            $institution,
            $institution->id,
            [
                'access_session_id' => $accessSession->id,
                'access_mode' => $mode,
                'reason' => $reason,
                'entered_at' => $enteredAt->toDateTimeString(),
                'expires_at' => $expiresAt?->toDateTimeString(),
            ],
            $mode === 'special_write' ? 'warning' : 'info',
            $actor
        );

        return $accessSession;
    }

    /**
     * Super Admin Global Search page across Institutions, Teachers, Students, Guardians,
     * EIIN, Institution Code, and User ID.
     */
    public function globalSearch(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $scope = (string) $request->query('scope', 'all');
        if (! in_array($scope, ['all', 'institutions', 'teachers', 'students', 'guardians'], true)) {
            $scope = 'all';
        }

        $results = $query !== ''
            ? $this->executeGlobalSearch($query, $scope, 25)
            : [
                'institutions' => collect(),
                'teachers' => collect(),
                'students' => collect(),
                'guardians' => collect(),
                'matched_users' => collect(),
                'counts' => [
                    'institutions' => 0,
                    'teachers' => 0,
                    'students' => 0,
                    'guardians' => 0,
                    'total' => 0,
                ],
            ];

        return view('superadmin.global_search', [
            'query' => $query,
            'scope' => $scope,
            'institutions' => $results['institutions'],
            'teachers' => $results['teachers'],
            'students' => $results['students'],
            'guardians' => $results['guardians'],
            'matchedUsers' => $results['matched_users'],
            'counts' => $results['counts'],
        ]);
    }

    /**
     * Fast JSON suggestion endpoint for live topbar global search dropdown.
     */
    public function globalSearchSuggest(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        if ($query === '') {
            return response()->json([
                'success' => true,
                'query' => '',
                'counts' => ['institutions' => 0, 'teachers' => 0, 'students' => 0, 'guardians' => 0, 'total' => 0],
                'institutions' => [],
                'teachers' => [],
                'students' => [],
                'guardians' => [],
            ]);
        }

        $results = $this->executeGlobalSearch($query, 'all', 5);

        return response()->json([
            'success' => true,
            'query' => $query,
            'counts' => $results['counts'],
            'institutions' => $results['institutions']->map(fn (Institution $inst) => [
                'id' => $inst->id,
                'name' => $inst->name,
                'code' => $inst->code,
                'eiin' => $inst->eiin,
                'district' => $inst->district,
                'url' => route('super-admin.institutions.show', $inst->id),
                'panel_url' => route('super-admin.institutions.impersonate', $inst->id),
            ])->values(),
            'teachers' => $results['teachers']->map(fn (Teacher $teacher) => [
                'id' => $teacher->id,
                'user_id' => $teacher->user_id,
                'name' => $teacher->name,
                'employee_id' => $teacher->employee_id,
                'institution_name' => $teacher->institution?->name,
                'institution_code' => $teacher->institution?->code,
                'url' => route('super-admin.teachers.inspect', $teacher->id),
            ])->values(),
            'students' => $results['students']->map(fn (Student $student) => [
                'id' => $student->id,
                'user_id' => $student->user_id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
                'admission_number' => $student->admission_number,
                'class_name' => $student->academicClass?->name,
                'institution_name' => $student->institution?->name,
                'institution_code' => $student->institution?->code,
                'url' => route('super-admin.students.inspect', $student->id),
            ])->values(),
            'guardians' => $results['guardians']->map(fn (User $guardian) => [
                'id' => $guardian->id,
                'name' => $guardian->name,
                'email' => $guardian->email,
                'phone' => $guardian->phone,
                'children_count' => $guardian->children->count(),
                'url' => route('super-admin.search', ['q' => (string) $guardian->id, 'scope' => 'guardians']),
            ])->values(),
        ]);
    }

    /**
     * Execute parameterized multi-entity global search across institutions, teachers,
     * students, guardians, EIIN, institution code, and user ID.
     *
     * @return array{
     *     institutions: Collection<int, Institution>,
     *     teachers: Collection<int, Teacher>,
     *     students: Collection<int, Student>,
     *     guardians: Collection<int, User>,
     *     matched_users: Collection<int, User>,
     *     counts: array{institutions: int, teachers: int, students: int, guardians: int, total: int}
     * }
     */
    protected function executeGlobalSearch(string $query, string $scope, int $limit): array
    {
        $like = '%'.$query.'%';
        $numericId = $this->extractSearchNumericId($query);

        $institutionsQuery = Institution::withCount(['students', 'teachers'])
            ->where(function ($q) use ($like, $query, $numericId) {
                $q->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('eiin', 'like', $like)
                    ->orWhere('district', 'like', $like)
                    ->orWhere('division', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('slug', 'like', $like);

                if ($numericId !== null) {
                    $q->orWhere('id', $numericId)
                        ->orWhereHas('users', fn ($uq) => $uq->where('id', $numericId));
                }

                if ($query !== '') {
                    $q->orWhere('code', $query)->orWhere('eiin', $query);
                }
            })
            ->latest('id');

        $teachersQuery = Teacher::with(['institution:id,name,code,eiin', 'user:id,email,role'])
            ->where(function ($q) use ($like, $numericId) {
                $q->where('name', 'like', $like)
                    ->orWhere('employee_id', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('designation', 'like', $like)
                    ->orWhere('department', 'like', $like)
                    ->orWhereHas('institution', function ($iq) use ($like) {
                        $iq->where('code', 'like', $like)
                            ->orWhere('eiin', 'like', $like)
                            ->orWhere('name', 'like', $like);
                    });

                if ($numericId !== null) {
                    $q->orWhere('user_id', $numericId)
                        ->orWhere('id', $numericId);
                }
            })
            ->latest('id');

        $studentsQuery = Student::with([
            'institution:id,name,code,eiin',
            'academicClass:id,name',
            'section:id,name',
            'user:id,email',
        ])
            ->where(function ($q) use ($like, $numericId) {
                $q->where('name', 'like', $like)
                    ->orWhere('admission_number', 'like', $like)
                    ->orWhere('guardian_name', 'like', $like)
                    ->orWhere('guardian_phone', 'like', $like)
                    ->orWhereHas('user', fn ($uq) => $uq->where('email', 'like', $like))
                    ->orWhereHas('institution', function ($iq) use ($like) {
                        $iq->where('code', 'like', $like)
                            ->orWhere('eiin', 'like', $like)
                            ->orWhere('name', 'like', $like);
                    });

                if ($numericId !== null) {
                    $q->orWhere('user_id', $numericId)
                        ->orWhere('id', $numericId)
                        ->orWhere('roll_number', $numericId);
                }
            })
            ->latest('id');

        $guardiansQuery = User::where('role', 'guardian')
            ->with([
                'institution:id,name,code,eiin',
                'children' => fn ($cq) => $cq->with(['institution:id,name,code,eiin', 'academicClass:id,name']),
            ])
            ->where(function ($q) use ($like, $numericId) {
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhereHas('children', function ($cq) use ($like) {
                        $cq->where('name', 'like', $like)
                            ->orWhere('admission_number', 'like', $like)
                            ->orWhereHas('institution', function ($iq) use ($like) {
                                $iq->where('code', 'like', $like)
                                    ->orWhere('eiin', 'like', $like)
                                    ->orWhere('name', 'like', $like);
                            });
                    });

                if ($numericId !== null) {
                    $q->orWhere('id', $numericId);
                }
            })
            ->latest('id');

        $counts = [
            'institutions' => (clone $institutionsQuery)->count(),
            'teachers' => (clone $teachersQuery)->count(),
            'students' => (clone $studentsQuery)->count(),
            'guardians' => (clone $guardiansQuery)->count(),
        ];
        $counts['total'] = $counts['institutions'] + $counts['teachers'] + $counts['students'] + $counts['guardians'];

        $institutions = in_array($scope, ['all', 'institutions'], true)
            ? $institutionsQuery->take($limit)->get()
            : collect();
        $teachers = in_array($scope, ['all', 'teachers'], true)
            ? $teachersQuery->take($limit)->get()
            : collect();
        $students = in_array($scope, ['all', 'students'], true)
            ? $studentsQuery->take($limit)->get()
            : collect();
        $guardians = in_array($scope, ['all', 'guardians'], true)
            ? $guardiansQuery->take($limit)->get()
            : collect();

        $matchedUsers = $numericId !== null
            ? User::with(['institution:id,name,code,eiin', 'teacher:id,user_id', 'student:id,user_id'])
                ->where('id', $numericId)
                ->get()
            : collect();

        return [
            'institutions' => $institutions,
            'teachers' => $teachers,
            'students' => $students,
            'guardians' => $guardians,
            'matched_users' => $matchedUsers,
            'counts' => $counts,
        ];
    }

    protected function extractSearchNumericId(string $query): ?int
    {
        $normalized = preg_replace('/^(?:uid|user|id|#|-|\s)+/i', '', trim($query));
        if ($normalized !== null && ctype_digit($normalized) && (int) $normalized > 0) {
            return (int) $normalized;
        }

        return null;
    }

    /**
     * Unified Super Admin Portal Inspector: 1-click zero-password access to any
     * Institution Panel, Teacher App view, or Student App view.
     */
    public function portalInspector(Request $request): View
    {
        $this->ensureSuperAdminAuthenticated();

        $institutionId = $request->filled('institution_id') ? (int) $request->query('institution_id') : null;
        $search = trim((string) $request->query('search', ''));

        $institutions = Institution::withCount(['teachers', 'students', 'academicClasses'])
            ->orderBy('name')
            ->get();

        $teachers = Teacher::with(['institution:id,name,code'])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('employee_id', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->take(40)
            ->get();

        $students = Student::with(['institution:id,name,code', 'academicClass:id,name', 'section:id,name'])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('admission_number', 'like', "%{$search}%")
                        ->orWhere('roll_number', 'like', "%{$search}%")
                        ->orWhere('guardian_phone', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->take(40)
            ->get();

        $recentAccessSessions = InstitutionAccessSession::with([
            'institution:id,name,code',
            'actor:id,name,role',
            'revokedBy:id,name',
        ])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->latest('id')
            ->limit(25)
            ->get();

        $activeSpecialSessionsCount = InstitutionAccessSession::where('access_mode', 'special_write')
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();

        $canUseSpecialAccess = Auth::user()?->hasAdminPermission('special_institution_access') ?? false;

        return view('superadmin.portals', compact(
            'institutions',
            'teachers',
            'students',
            'institutionId',
            'search',
            'recentAccessSessions',
            'activeSpecialSessionsCount',
            'canUseSpecialAccess'
        ));
    }

    /**
     * Zero-password Super Admin full live mirror of a Teacher's App/Portal.
     */
    public function inspectTeacher(Teacher $teacher): View
    {
        $this->ensureSuperAdminAuthenticated();

        $teacher->load(['institution', 'user', 'salaryStructure']);

        $routines = ClassRoutine::where('institution_id', $teacher->institution_id)
            ->where('teacher_id', $teacher->id)
            ->with(['academicClass:id,name', 'section:id,name'])
            ->orderBy('day_of_week')
            ->orderBy('period_number')
            ->get();

        $classReports = ClassReport::where('institution_id', $teacher->institution_id)
            ->where('teacher_id', $teacher->id)
            ->with(['academicClass:id,name', 'section:id,name'])
            ->latest('date')
            ->take(15)
            ->get();

        $homeworks = Homework::where('institution_id', $teacher->institution_id)
            ->where('teacher_id', $teacher->id)
            ->with(['academicClass:id,name'])
            ->latest('due_date')
            ->take(15)
            ->get();

        $payrolls = TeacherPayroll::where('institution_id', $teacher->institution_id)
            ->where('teacher_id', $teacher->id)
            ->latest('payroll_month')
            ->take(12)
            ->get();

        $leaves = TeacherLeave::where('institution_id', $teacher->institution_id)
            ->where('teacher_id', $teacher->id)
            ->latest()
            ->take(10)
            ->get();

        $messages = TeacherMessage::where('institution_id', $teacher->institution_id)
            ->where('teacher_id', $teacher->id)
            ->latest()
            ->take(10)
            ->get();

        $myAttendances = Attendance::where('institution_id', $teacher->institution_id)
            ->where('teacher_id', $teacher->id)
            ->whereNull('student_id')
            ->latest('date')
            ->take(15)
            ->get();

        return view('superadmin.inspect_teacher', compact(
            'teacher',
            'routines',
            'classReports',
            'homeworks',
            'payrolls',
            'leaves',
            'messages',
            'myAttendances'
        ));
    }

    /**
     * Zero-password Super Admin full live mirror of a Student's App/Portal.
     */
    public function inspectStudent(Student $student): View
    {
        $this->ensureSuperAdminAuthenticated();

        $student->load(['institution', 'academicClass', 'section', 'user']);

        $today = Carbon::today()->toDateString();
        $todayAttendance = Attendance::where('student_id', $student->id)
            ->whereDate('date', $today)
            ->latest('updated_at')
            ->first();
        $todayGate = GateAttendance::where('student_id', $student->id)
            ->whereDate('date', $today)
            ->first();

        $attendances = Attendance::where('student_id', $student->id)
            ->latest('date')
            ->take(20)
            ->get();

        $totalAtt = $attendances->count();
        $presentAtt = $attendances->whereIn('status', ['present', 'late'])->count();
        $attendanceRate = $totalAtt > 0 ? round(($presentAtt / $totalAtt) * 100, 1) : 0.0;

        $examResults = ExamResult::where('student_id', $student->id)
            ->with('exam')
            ->latest('id')
            ->take(20)
            ->get();

        $fees = Fee::where('student_id', $student->id)
            ->latest('due_date')
            ->take(25)
            ->get();

        $feeLedger = app(StudentFeeLedgerService::class)->buildStudentLedger($student);

        $homeworks = $student->academic_class_id
            ? Homework::where('institution_id', $student->institution_id)
                ->where('academic_class_id', $student->academic_class_id)
                ->latest('due_date')
                ->take(10)
                ->get()
            : collect();

        $routines = $student->academic_class_id
            ? ClassRoutine::where('institution_id', $student->institution_id)
                ->where('academic_class_id', $student->academic_class_id)
                ->when($student->section_id, fn ($q) => $q->where(function ($sub) use ($student) {
                    $sub->where('section_id', $student->section_id)->orWhereNull('section_id');
                }))
                ->orderBy('day_of_week')
                ->orderBy('period_number')
                ->get()
            : collect();

        $leaves = StudentLeave::where('student_id', $student->id)->latest()->take(10)->get();
        $messages = StudentMessage::where('student_id', $student->id)->latest()->take(10)->get();

        return view('superadmin.inspect_student', compact(
            'student',
            'todayAttendance',
            'todayGate',
            'attendances',
            'attendanceRate',
            'examResults',
            'fees',
            'feeLedger',
            'homeworks',
            'routines',
            'leaves',
            'messages'
        ));
    }

    protected function ensureSuperAdminAuthenticated(): void
    {
        if (Auth::check() && Auth::user()?->isPlatformAdmin()) {
            return;
        }

        $superAdmin = User::where('role', 'super_admin')->first();
        if ($superAdmin) {
            Auth::login($superAdmin);
        }
    }

    public function notices(): View
    {
        $notices = Notice::with('institution:id,name,code')
            ->withCount([
                'deliveries',
                'deliveries as delivered_count' => fn ($q) => $q->whereNotNull('delivered_at'),
                'deliveries as read_count' => fn ($q) => $q->whereNotNull('read_at'),
            ])
            ->where(function ($q) {
                $q->whereNull('institution_id')
                    ->orWhereHas('deliveries');
            })
            ->latest('id')
            ->paginate(10);

        $institutions = Institution::orderBy('name')->get(['id', 'name', 'code', 'division', 'district']);
        $divisions = ['Dhaka', 'Chittagong', 'Rajshahi', 'Khulna', 'Barishal', 'Sylhet', 'Rangpur', 'Mymensingh'];
        $districts = Institution::whereNotNull('district')
            ->distinct()
            ->orderBy('district')
            ->pluck('district');

        $totalDelivered = NoticeDelivery::whereNotNull('delivered_at')->count();
        $totalRead = NoticeDelivery::whereNotNull('read_at')->count();
        $readRate = $totalDelivered > 0 ? round(($totalRead / $totalDelivered) * 100, 1) : 0.0;
        $totalCampaigns = Notice::where(function ($q) {
            $q->whereNull('institution_id')->orWhereHas('deliveries');
        })->count();

        return view('superadmin.notices', compact(
            'notices',
            'institutions',
            'divisions',
            'districts',
            'totalCampaigns',
            'totalDelivered',
            'totalRead',
            'readRate'
        ));
    }

    public function storeNotice(Request $request, NationalCommunicationService $communication): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'scope_type' => ['nullable', 'in:all_institutions,institution,division,district'],
            'institution_id' => ['nullable', 'integer', 'exists:institutions,id', 'required_if:scope_type,institution'],
            'target_division' => ['nullable', 'string', 'max:100', 'required_if:scope_type,division'],
            'target_district' => ['nullable', 'string', 'max:100', 'required_if:scope_type,district'],
            'audience' => ['required', 'in:all,institutions,teachers,students,guardians'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['in:push,sms,email'],
            'is_pinned' => ['nullable', 'boolean'],
        ]);

        $scopeType = $validated['scope_type'] ?? 'all_institutions';
        $channels = ! empty($validated['channels']) ? array_values(array_unique($validated['channels'])) : ['push'];
        $institutionId = $scopeType === 'institution' ? (int) ($validated['institution_id'] ?? 0) : null;
        $targetDivision = in_array($scopeType, ['division', 'district'], true) ? ($validated['target_division'] ?? null) : null;
        $targetDistrict = $scopeType === 'district' ? trim((string) ($validated['target_district'] ?? '')) : null;

        $targetInstitutions = $communication->resolveTargetInstitutions(
            $scopeType,
            $institutionId,
            $targetDivision,
            $targetDistrict
        );

        $notice = Notice::create([
            'institution_id' => $scopeType === 'institution' ? $institutionId : null,
            'title' => $validated['title'],
            'content' => $validated['content'],
            'audience' => $validated['audience'],
            'scope_type' => $scopeType,
            'target_division' => $targetDivision,
            'target_district' => $targetDistrict ?: null,
            'published_at' => Carbon::today()->toDateString(),
            'is_pinned' => $request->boolean('is_pinned'),
            'channels' => $channels,
            'sent_via_push' => in_array('push', $channels, true),
            'sent_via_sms' => in_array('sms', $channels, true),
            'sent_via_email' => in_array('email', $channels, true),
            'created_by_user_id' => Auth::id(),
        ]);

        $stats = $communication->dispatchNotice(
            $notice,
            $targetInstitutions,
            $validated['audience'],
            $channels
        );

        ActivityLogger::record(
            'notice',
            'notice.sent',
            "ন্যাশনাল নোটিশ '{$notice->title}' পাঠানো হয়েছে (প্রাপক: {$stats['total_recipients']} জন)।",
            $notice,
            $notice->institution_id,
            [
                'scope_type' => $scopeType,
                'audience' => $validated['audience'],
                'channels' => $channels,
                'total_recipients' => $stats['total_recipients'],
            ],
            'info'
        );

        return redirect()->route('super-admin.notices.report', $notice->id)->with(
            'success',
            "নোটিশ সফলভাবে পাঠানো হয়েছে! মোট প্রাপক: {$stats['total_recipients']} জন (Push: {$stats['push_delivered']}, SMS: {$stats['sms_delivered']}, Email: {$stats['email_delivered']})।"
        );
    }

    public function noticeReport(Request $request, Notice $notice): View
    {
        $statusFilter = (string) $request->query('status', 'all');
        $roleFilter = (string) $request->query('role', 'all');

        $notice->load('institution:id,name,code');

        $baseQuery = NoticeDelivery::where('notice_id', $notice->id);
        $totalRecipients = (clone $baseQuery)->count();
        $deliveredCount = (clone $baseQuery)->whereNotNull('delivered_at')->count();
        $readCount = (clone $baseQuery)->whereNotNull('read_at')->count();
        $unreadCount = max($totalRecipients - $readCount, 0);
        $readRate = $totalRecipients > 0 ? round(($readCount / $totalRecipients) * 100, 1) : 0.0;

        $deliveries = NoticeDelivery::with('institution:id,name,code')
            ->where('notice_id', $notice->id)
            ->when($statusFilter === 'read', fn ($q) => $q->whereNotNull('read_at'))
            ->when($statusFilter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when(
                in_array($roleFilter, ['institution_admin', 'teacher', 'student', 'guardian'], true),
                fn ($q) => $q->where('recipient_role', $roleFilter)
            )
            ->orderByDesc('read_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('superadmin.notice_report', compact(
            'notice',
            'deliveries',
            'statusFilter',
            'roleFilter',
            'totalRecipients',
            'deliveredCount',
            'readCount',
            'unreadCount',
            'readRate'
        ));
    }

    public function updateStudentAppAccess(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'student_app_enabled' => ['required', 'boolean'],
            'student_app_price_per_device' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        $enabled = (bool) $validated['student_app_enabled'];
        $price = (int) ($validated['student_app_price_per_device'] ?? $institution->student_app_price_per_device ?? StudentAppSubscription::DEFAULT_PRICE_PER_DEVICE);

        $previousEnabled = (bool) $institution->student_app_enabled;
        $institution->update([
            'student_app_enabled' => $enabled,
            'student_app_price_per_device' => $price,
        ]);

        ActivityLogger::record(
            'subscription',
            'student_app.toggled',
            "'{$institution->name}' এর স্টুডেন্ট অ্যাপ ".($enabled ? "চালু (৳{$price}/মোবাইল)" : 'বন্ধ').' করা হয়েছে।',
            $institution,
            $institution->id,
            [
                'student_app_enabled' => ['from' => $previousEnabled, 'to' => $enabled],
                'price_per_device' => $price,
            ],
            $enabled ? 'success' : 'warning'
        );

        $msg = $enabled
            ? "'{$institution->name}' এর জন্য স্টুডেন্ট অ্যাপ অনুমোদিত ও চালু করা হয়েছে (৳{$price}/মোবাইল)!"
            : "'{$institution->name}' এর স্টুডেন্ট অ্যাপ বন্ধ করা হয়েছে।";

        return back()->with('success', $msg);
    }

    public function updateStudentSubscription(Request $request, Student $student): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,pending,suspended,expired'],
            'allowed_devices' => ['required', 'integer', 'min:1', 'max:10'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $institution = $student->institution;
        $pricePerDevice = (int) ($institution?->student_app_price_per_device ?? StudentAppSubscription::DEFAULT_PRICE_PER_DEVICE);
        $allowedDevices = (int) $validated['allowed_devices'];
        $totalAmount = StudentAppSubscription::calculateTotalAmount($allowedDevices, $pricePerDevice);

        $subscription = StudentAppSubscription::updateOrCreate(
            ['student_id' => $student->id],
            [
                'institution_id' => $student->institution_id,
                'status' => $validated['status'],
                'allowed_devices' => $allowedDevices,
                'price_per_device' => $pricePerDevice,
                'total_amount' => $totalAmount,
                'payment_method' => $validated['payment_method'] ?? 'bKash',
                'payment_reference' => $validated['payment_reference'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'approved_at' => $validated['status'] === 'active' ? now() : null,
            ]
        );

        $isSubActive = $validated['status'] === 'active';
        PlatformTransaction::create([
            'invoice_no' => PlatformTransaction::generateInvoiceNumber(),
            'institution_id' => $student->institution_id,
            'student_id' => $student->id,
            'student_app_subscription_id' => $subscription->id,
            'transaction_type' => 'student_subscription',
            'billing_period' => now()->format('Y-m'),
            'devices_count' => $allowedDevices,
            'amount' => $totalAmount,
            'refunded_amount' => 0,
            'payment_method' => $validated['payment_method'] ?? 'bKash',
            'payment_reference' => $validated['payment_reference'] ?? null,
            'status' => $isSubActive ? 'verified' : 'pending',
            'paid_at' => $isSubActive ? now() : null,
            'verified_at' => $isSubActive ? now() : null,
            'verified_by_user_id' => $isSubActive ? Auth::id() : null,
            'verification_notes' => $validated['notes'] ?? null,
            'created_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'subscription',
            'subscription.updated',
            "শিক্ষার্থী '{$student->name}' এর স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন আপডেট করা হয়েছে ({$allowedDevices}টি মোবাইল = ৳{$totalAmount}, স্ট্যাটাস: {$validated['status']})।",
            $subscription,
            $student->institution_id,
            [
                'student_id' => $student->id,
                'status' => $validated['status'],
                'allowed_devices' => $allowedDevices,
                'total_amount' => $totalAmount,
            ],
            'success'
        );

        return back()->with(
            'success',
            "{$student->name} এর স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন আপডেট হয়েছে ({$allowedDevices}টি মোবাইল = ৳{$totalAmount})।"
        );
    }

    public function resetStudentDevices(Student $student): RedirectResponse
    {
        $removedCount = StudentAppDevice::where('student_id', $student->id)->delete();

        ActivityLogger::record(
            'subscription',
            'subscription.devices_reset',
            "শিক্ষার্থী '{$student->name}' এর নিবন্ধিত মোবাইল ডিভাইস রিসেট করা হয়েছে (মুছে ফেলা ডিভাইস: {$removedCount}টি)।",
            $student,
            $student->institution_id,
            ['removed_devices' => $removedCount],
            'warning'
        );

        return back()->with('success', "{$student->name} এর নিবন্ধিত মোবাইল ডিভাইস তালিকা রিসেট করা হয়েছে।");
    }

    public function subscriptions(Request $request): View
    {
        $institutionId = $request->filled('institution_id') ? (int) $request->query('institution_id') : null;
        $search = trim((string) $request->query('search', ''));

        $institutions = Institution::withCount([
            'students',
            'studentAppSubscriptions as active_subscriptions_count' => fn ($q) => $q->where('status', 'active'),
        ])
            ->withSum(['studentAppSubscriptions as active_devices_sum' => fn ($q) => $q->where('status', 'active')], 'allowed_devices')
            ->withSum(['studentAppSubscriptions as active_revenue_sum' => fn ($q) => $q->where('status', 'active')], 'total_amount')
            ->orderBy('name')
            ->get();

        $students = Student::with([
            'institution:id,name,code,student_app_enabled,student_app_price_per_device',
            'academicClass:id,name',
            'studentAppSubscription',
            'studentAppDevices' => fn ($q) => $q->where('is_active', true),
        ])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('admission_number', 'like', "%{$search}%")
                        ->orWhere('roll_number', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->take(60)
            ->get();

        $totalRevenue = (int) StudentAppSubscription::where('status', 'active')->sum('total_amount');
        $totalActiveDevices = (int) StudentAppSubscription::where('status', 'active')->sum('allowed_devices');
        $totalActiveStudents = StudentAppSubscription::where('status', 'active')->count();
        $enabledInstitutionsCount = $institutions->where('student_app_enabled', true)->count();

        return view('superadmin.subscriptions', compact(
            'institutions',
            'students',
            'institutionId',
            'search',
            'totalRevenue',
            'totalActiveDevices',
            'totalActiveStudents',
            'enabledInstitutionsCount'
        ));
    }

    /**
     * Admin & Employee Management: manage separate Admin accounts, Super Admin staff,
     * assign Roles & Permissions, control access, and enable/disable accounts.
     */
    public function admins(Request $request): View
    {
        $roleFilter = (string) $request->query('role', 'all');
        $statusFilter = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));

        $accounts = User::with('createdBy:id,name,email')
            ->whereIn('role', User::PLATFORM_ADMIN_ROLES)
            ->when(
                in_array($roleFilter, User::PLATFORM_ADMIN_ROLES, true),
                fn ($q) => $q->where('role', $roleFilter)
            )
            ->when(
                in_array($statusFilter, ['active', 'suspended'], true),
                fn ($q) => $q->where('status', $statusFilter)
            )
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('employee_code', 'like', $like)
                        ->orWhere('admin_role_title', 'like', $like)
                        ->orWhere('department', 'like', $like);
                });
            })
            ->orderByRaw("CASE role WHEN 'super_admin' THEN 0 WHEN 'platform_admin' THEN 1 ELSE 2 END")
            ->latest('id')
            ->get();

        $allPlatformUsers = User::whereIn('role', User::PLATFORM_ADMIN_ROLES);
        $counts = [
            'total' => (clone $allPlatformUsers)->count(),
            'active' => (clone $allPlatformUsers)->where('status', 'active')->count(),
            'suspended' => (clone $allPlatformUsers)->where('status', 'suspended')->count(),
            'platform_admins' => (clone $allPlatformUsers)->where('role', 'platform_admin')->count(),
            'staff' => (clone $allPlatformUsers)->where('role', 'super_admin_staff')->count(),
        ];

        $permissionCatalog = User::adminPermissionCatalog();
        $rolePresets = User::adminRolePresets();

        return view('superadmin.admins', compact(
            'accounts',
            'counts',
            'roleFilter',
            'statusFilter',
            'search',
            'permissionCatalog',
            'rolePresets'
        ));
    }

    /**
     * Create a new separate Admin Account (platform_admin) or Super Admin Staff (super_admin_staff).
     */
    public function storeAdmin(Request $request): RedirectResponse
    {
        $validPermissions = array_keys(User::adminPermissionCatalog());

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:6', 'max:64'],
            'role' => ['required', 'in:platform_admin,super_admin_staff'],
            'admin_role_title' => ['required', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,suspended'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::in($validPermissions)],
        ], [
            'email.unique' => 'এই ইমেইল ঠিকানাটি ইতিমধ্যে অন্য একটি অ্যাকাউন্টে ব্যবহৃত হয়েছে।',
            'permissions.required' => 'কমপক্ষে ১টি কাজের অনুমতি (Permission) নির্বাচন করুন।',
            'permissions.min' => 'কমপক্ষে ১টি কাজের অনুমতি (Permission) নির্বাচন করুন।',
        ]);

        $prefix = $validated['role'] === 'platform_admin' ? 'ADM' : 'EMP';
        do {
            $employeeCode = $prefix.'-'.random_int(1000, 9999);
        } while (User::where('employee_code', $employeeCode)->exists());

        $permissions = array_values(array_unique($validated['permissions']));

        $newAccount = User::create([
            'institution_id' => null,
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => $validated['phone'] ? trim($validated['phone']) : null,
            'password' => $validated['password'],
            'role' => $validated['role'],
            'employee_code' => $employeeCode,
            'admin_role_title' => trim($validated['admin_role_title']),
            'department' => $validated['department'] ? trim($validated['department']) : 'General Administration',
            'admin_permissions' => $permissions,
            'status' => $validated['status'] ?? 'active',
            'created_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'admin',
            'admin.created',
            "নতুন {$newAccount->adminRoleBadgeLabel()} '{$newAccount->name}' ({$newAccount->employee_code}) তৈরি করা হয়েছে।",
            $newAccount,
            null,
            [
                'role' => $newAccount->role,
                'admin_role_title' => $newAccount->admin_role_title,
                'permissions' => $permissions,
                'status' => $newAccount->status,
            ],
            'success'
        );

        return redirect()->route('super-admin.admins')
            ->with('success', "'{$newAccount->name}' ({$newAccount->employee_code}) অ্যাকাউন্ট সফলভাবে তৈরি হয়েছে!")
            ->with('created_admin_credentials', [
                'name' => $newAccount->name,
                'employee_code' => $newAccount->employee_code,
                'role_label' => $newAccount->adminRoleBadgeLabel(),
                'title' => $newAccount->admin_role_title,
                'email' => $newAccount->email,
                'password' => $validated['password'],
                'login_url' => route('login'),
            ]);
    }

    /**
     * Update an Admin Account or Super Admin Employee's role, title, department, and permissions.
     */
    public function updateAdmin(Request $request, User $user): RedirectResponse
    {
        if (! $user->isPlatformAdmin()) {
            abort(404);
        }

        if ($user->isSuperAdmin()) {
            return back()->withErrors([
                'admin_account' => 'প্রধান Root Super Admin অ্যাকাউন্টের Role বা Permission সীমিত করা যাবে না।',
            ]);
        }

        $validPermissions = array_keys(User::adminPermissionCatalog());

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:platform_admin,super_admin_staff'],
            'admin_role_title' => ['required', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::in($validPermissions)],
        ], [
            'permissions.required' => 'কমপক্ষে ১টি কাজের অনুমতি (Permission) নির্বাচন করুন।',
            'permissions.min' => 'কমপক্ষে ১টি কাজের অনুমতি (Permission) নির্বাচন করুন।',
        ]);

        $previousRole = $user->role;
        $previousPermissions = $user->grantedAdminPermissions();
        $newPermissions = array_values(array_unique($validated['permissions']));

        $user->update([
            'name' => trim($validated['name']),
            'phone' => $validated['phone'] ? trim($validated['phone']) : null,
            'role' => $validated['role'],
            'admin_role_title' => trim($validated['admin_role_title']),
            'department' => $validated['department'] ? trim($validated['department']) : null,
            'admin_permissions' => $newPermissions,
        ]);

        ActivityLogger::record(
            'admin',
            'admin.updated',
            "'{$user->name}' ({$user->employee_code}) এর Role ও Permission পরিবর্তন করা হয়েছে।",
            $user,
            null,
            [
                'role' => ['from' => $previousRole, 'to' => $user->role],
                'permissions' => ['from' => $previousPermissions, 'to' => $newPermissions],
            ],
            'info'
        );

        return back()->with('success', "'{$user->name}' এর Role ও Permission সফলভাবে আপডেট হয়েছে!");
    }

    /**
     * Enable (active) or Disable (suspended) an Admin or Super Admin Staff account.
     */
    public function toggleAdminStatus(Request $request, User $user): RedirectResponse
    {
        if (! $user->isPlatformAdmin()) {
            abort(404);
        }

        if ($user->isSuperAdmin()) {
            return back()->withErrors([
                'admin_account' => 'প্রধান Root Super Admin অ্যাকাউন্ট বন্ধ করা যাবে না।',
            ]);
        }

        if (Auth::id() === $user->id) {
            return back()->withErrors([
                'admin_account' => 'আপনি নিজের অ্যাকাউন্ট নিজে বন্ধ করতে পারবেন না।',
            ]);
        }

        $targetStatus = $request->input('status');
        if (! in_array($targetStatus, ['active', 'suspended'], true)) {
            $targetStatus = $user->status === 'active' ? 'suspended' : 'active';
        }

        $previousStatus = $user->status;
        $user->update(['status' => $targetStatus]);

        ActivityLogger::record(
            'admin',
            'admin.status_toggled',
            "'{$user->name}' এর অ্যাডমিন অ্যাকাউন্ট ".($targetStatus === 'active' ? 'চালু (Active)' : 'বন্ধ (Disabled)').' করা হয়েছে।',
            $user,
            null,
            [
                'status' => ['from' => $previousStatus, 'to' => $targetStatus],
            ],
            $targetStatus === 'active' ? 'success' : 'warning'
        );

        $msg = $targetStatus === 'active'
            ? "'{$user->name}' এর অ্যাডমিন অ্যাকাউন্ট পুনরায় চালু (Active) করা হয়েছে!"
            : "'{$user->name}' এর অ্যাডমিন অ্যাকাউন্ট বন্ধ (Disabled) করা হয়েছে।";

        return back()->with('success', $msg);
    }

    /**
     * Reset password for an Admin or Super Admin Staff account.
     */
    public function resetAdminPassword(Request $request, User $user): RedirectResponse
    {
        if (! $user->isPlatformAdmin()) {
            abort(404);
        }

        if ($user->isSuperAdmin() && Auth::id() !== $user->id) {
            return back()->withErrors([
                'admin_account' => 'অন্য কেউ Root Super Admin এর পাসওয়ার্ড পরিবর্তন করতে পারবেন না।',
            ]);
        }

        $validated = $request->validate([
            'new_password' => ['required', 'string', 'min:6', 'max:64'],
        ]);

        $user->update([
            'password' => $validated['new_password'],
        ]);

        ActivityLogger::record(
            'security',
            'admin.password_reset',
            "'{$user->name}' ({$user->email}) এর অ্যাডমিন পাসওয়ার্ড পরিবর্তন করা হয়েছে।",
            $user,
            null,
            ['email' => $user->email],
            'warning'
        );

        return back()->with('success', "'{$user->name}' এর পাসওয়ার্ড সফলভাবে পরিবর্তন করা হয়েছে!");
    }

    /**
     * Activity & Monitoring Center:
     * - Track when each institution became active
     * - Monitor new teacher & student growth across institutions
     * - Observe live institution operational activities
     * - Audit which Admin made what changes and preserve full action history
     */
    public function monitoring(Request $request): View
    {
        $tab = (string) $request->query('tab', 'overview');
        if (! in_array($tab, ['overview', 'audit', 'institutions', 'growth'], true)) {
            $tab = 'overview';
        }

        $category = (string) $request->query('category', 'all');
        $auditFocus = (string) $request->query('audit_focus', 'all');
        if (! in_array($auditFocus, ['all', 'logins', 'institution_closed', 'data_changes', 'notices'], true)) {
            $auditFocus = 'all';
        }
        $actorId = $request->filled('actor_id') ? (int) $request->query('actor_id') : null;
        $institutionId = $request->filled('institution_id') ? (int) $request->query('institution_id') : null;
        $days = (string) $request->query('days', '30');
        $fromDate = $request->filled('from_date') ? (string) $request->query('from_date') : null;
        $toDate = $request->filled('to_date') ? (string) $request->query('to_date') : null;
        $search = trim((string) $request->query('search', ''));

        $sinceDate = ($fromDate === null && $toDate === null) ? match ($days) {
            '1' => now()->startOfDay(),
            '7' => now()->subDays(7),
            '30' => now()->subDays(30),
            '90' => now()->subDays(90),
            default => null,
        } : null;

        $loginActions = [
            'auth.login_success',
            'auth.login_failed',
            'auth.disabled_login_blocked',
            'auth.institution_login_success',
            'auth.institution_login_failed',
            'auth.logout',
            'security.super_admin_login_success',
            'security.super_admin_login_failed',
            'security.disabled_account_login_blocked',
            'security.super_admin_logout',
        ];

        $auditHighlights = [
            'logins' => ActivityLog::whereIn('action', $loginActions)->count(),
            'institution_closed' => ActivityLog::where(function ($q): void {
                $q->where('action', 'institution.suspended')
                    ->orWhere('action', 'institution.rejected')
                    ->orWhere(function ($sub): void {
                        $sub->where('action', 'institution.status_changed')
                            ->where('description', 'like', '%suspended%');
                    });
            })->count(),
            'data_changes' => ActivityLog::whereNotNull('changes')->count(),
            'notices' => ActivityLog::where('category', 'notice')->count(),
        ];

        $todayStart = now()->startOfDay();
        $weekAgo = now()->subDays(7);
        $monthAgo = now()->subDays(30);

        // 1. Growth Metrics: New Students & Teachers
        $growthStats = [
            'students_today' => Student::where('created_at', '>=', $todayStart)->count(),
            'students_7d' => Student::where('created_at', '>=', $weekAgo)->count(),
            'students_30d' => Student::where('created_at', '>=', $monthAgo)->count(),
            'students_total' => Student::count(),
            'teachers_today' => Teacher::where('created_at', '>=', $todayStart)->count(),
            'teachers_7d' => Teacher::where('created_at', '>=', $weekAgo)->count(),
            'teachers_30d' => Teacher::where('created_at', '>=', $monthAgo)->count(),
            'teachers_total' => Teacher::count(),
        ];

        $summaryStats = [
            'active_institutions' => Institution::where('status', 'active')->count(),
            'recently_activated_30d' => Institution::where('status', 'active')
                ->where(fn ($q) => $q->where('activated_at', '>=', $monthAgo)->orWhere(fn ($sub) => $sub->whereNull('activated_at')->where('created_at', '>=', $monthAgo)))
                ->count(),
            'total_logs' => ActivityLog::count(),
            'admin_changes_count' => ActivityLog::whereIn('actor_role', User::PLATFORM_ADMIN_ROLES)->count(),
            'logs_today' => ActivityLog::where('created_at', '>=', $todayStart)->count(),
        ];

        // 2. Institution Activation & Live Operations Telemetry (No N+1)
        $institutionActivities = Institution::with('reviewedBy:id,name,role')
            ->withCount([
                'students',
                'teachers',
                'students as new_students_period_count' => fn ($q) => $sinceDate ? $q->where('created_at', '>=', $sinceDate) : $q,
                'teachers as new_teachers_period_count' => fn ($q) => $sinceDate ? $q->where('created_at', '>=', $sinceDate) : $q,
                'attendances as recent_attendances_count' => fn ($q) => $sinceDate ? $q->where('created_at', '>=', $sinceDate) : $q,
                'classReports as recent_reports_count' => fn ($q) => $sinceDate ? $q->where('created_at', '>=', $sinceDate) : $q,
                'fees as recent_fees_count' => fn ($q) => $sinceDate ? $q->where('created_at', '>=', $sinceDate) : $q,
                'notices as recent_notices_count' => fn ($q) => $sinceDate ? $q->where('created_at', '>=', $sinceDate) : $q,
                'activityLogs as recent_logs_count' => fn ($q) => $sinceDate ? $q->where('created_at', '>=', $sinceDate) : $q,
            ])
            ->withMax('activityLogs', 'created_at')
            ->when($institutionId, fn ($q) => $q->where('id', $institutionId))
            ->orderByDesc('activated_at')
            ->orderByDesc('id')
            ->get();

        // 3. Recent Newly Added Students & Teachers Feed
        $recentStudents = Student::with(['institution:id,name,code', 'academicClass:id,name'])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($sinceDate, fn ($q) => $q->where('created_at', '>=', $sinceDate))
            ->latest('id')
            ->take(15)
            ->get();

        $recentTeachers = Teacher::with('institution:id,name,code')
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($sinceDate, fn ($q) => $q->where('created_at', '>=', $sinceDate))
            ->latest('id')
            ->take(15)
            ->get();

        // 4. Audit Log & Full Action History (Admin changes + logins + suspensions + notices)
        $activityLogs = $this->buildAuditLogQuery($request, $sinceDate)
            ->paginate(15)
            ->withQueryString();

        $adminActors = User::whereIn('role', User::PLATFORM_ADMIN_ROLES)
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'employee_code']);

        $institutionsList = Institution::orderBy('name')->get(['id', 'name', 'code']);
        $categoryCatalog = ActivityLog::categoryCatalog();

        return view('superadmin.monitoring', compact(
            'tab',
            'category',
            'auditFocus',
            'actorId',
            'institutionId',
            'days',
            'fromDate',
            'toDate',
            'search',
            'growthStats',
            'summaryStats',
            'auditHighlights',
            'institutionActivities',
            'recentStudents',
            'recentTeachers',
            'activityLogs',
            'adminActors',
            'institutionsList',
            'categoryCatalog'
        ));
    }

    /**
     * Export filtered Activity & Audit Logs as UTF-8 CSV with exact date and time.
     */
    public function exportActivityLogs(Request $request): StreamedResponse
    {
        $days = (string) $request->query('days', 'all');
        $fromDate = $request->filled('from_date') ? (string) $request->query('from_date') : null;
        $toDate = $request->filled('to_date') ? (string) $request->query('to_date') : null;

        $sinceDate = ($fromDate === null && $toDate === null) ? match ($days) {
            '1' => now()->startOfDay(),
            '7' => now()->subDays(7),
            '30' => now()->subDays(30),
            '90' => now()->subDays(90),
            default => null,
        } : null;

        $logs = $this->buildAuditLogQuery($request, $sinceDate)->limit(2000)->get();
        $filename = 'eshikkha-audit-log-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($logs): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'তারিখ (Date)',
                'সময় (Time)',
                'ব্যবহারকারী (Actor)',
                'রোল (Role)',
                'ক্যাটাগরি',
                'অ্যাকশন',
                'প্রতিষ্ঠান',
                'বিবরণ',
                'পরিবর্তনের তথ্য (Changes)',
                'IP ঠিকানা',
            ]);

            foreach ($logs as $log) {
                fputcsv($handle, [
                    $log->created_at?->format('Y-m-d') ?? '',
                    $log->created_at?->format('H:i:s') ?? '',
                    $log->actor_name,
                    $log->actorRoleLabel(),
                    $log->categoryLabel(),
                    $log->action,
                    $log->institution ? "{$log->institution->name} ({$log->institution->code})" : '',
                    $log->description,
                    is_array($log->changes) ? json_encode($log->changes, JSON_UNESCAPED_UNICODE) : '',
                    $log->ip_address ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Build the filtered ActivityLog query shared by Monitoring view and CSV export.
     */
    private function buildAuditLogQuery(Request $request, ?Carbon $sinceDate)
    {
        $category = (string) $request->query('category', 'all');
        $auditFocus = (string) $request->query('audit_focus', 'all');
        $actorId = $request->filled('actor_id') ? (int) $request->query('actor_id') : null;
        $institutionId = $request->filled('institution_id') ? (int) $request->query('institution_id') : null;
        $fromDate = $request->filled('from_date') ? (string) $request->query('from_date') : null;
        $toDate = $request->filled('to_date') ? (string) $request->query('to_date') : null;
        $search = trim((string) $request->query('search', ''));

        $loginActions = [
            'auth.login_success',
            'auth.login_failed',
            'auth.disabled_login_blocked',
            'auth.institution_login_success',
            'auth.institution_login_failed',
            'auth.logout',
            'security.super_admin_login_success',
            'security.super_admin_login_failed',
            'security.disabled_account_login_blocked',
            'security.super_admin_logout',
        ];

        return ActivityLog::with(['actor:id,name,email,role,employee_code', 'institution:id,name,code'])
            ->when($category !== 'all', fn ($q) => $q->where('category', $category))
            ->when($auditFocus === 'logins', fn ($q) => $q->whereIn('action', $loginActions))
            ->when($auditFocus === 'institution_closed', fn ($q) => $q->where(function ($sub): void {
                $sub->where('action', 'institution.suspended')
                    ->orWhere('action', 'institution.rejected')
                    ->orWhere(function ($inner): void {
                        $inner->where('action', 'institution.status_changed')
                            ->where('description', 'like', '%suspended%');
                    });
            }))
            ->when($auditFocus === 'data_changes', fn ($q) => $q->whereNotNull('changes'))
            ->when($auditFocus === 'notices', fn ($q) => $q->where('category', 'notice'))
            ->when($actorId, fn ($q) => $q->where('actor_id', $actorId))
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($sinceDate, fn ($q) => $q->where('created_at', '>=', $sinceDate))
            ->when($fromDate, fn ($q) => $q->whereDate('created_at', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('created_at', '<=', $toDate))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('description', 'like', $like)
                        ->orWhere('actor_name', 'like', $like)
                        ->orWhere('action', 'like', $like)
                        ->orWhere('ip_address', 'like', $like)
                        ->orWhereHas('institution', fn ($iq) => $iq->where('name', 'like', $like)->orWhere('code', 'like', $like));
                });
            })
            ->latest('id');
    }

    /**
     * ন্যাশনাল শিক্ষার্থী ফি, বকেয়া, অগ্রিম জমা ও সকল লেনদেন (প্রতিষ্ঠান প্যানেল, শিক্ষক অ্যাপ ও স্টুডেন্ট অ্যাপ থেকে সিঙ্ককৃত)।
     */
    public function studentFees(Request $request): View
    {
        $this->ensureSuperAdminAuthenticated();

        $institutionId = $request->filled('institution_id') ? (int) $request->query('institution_id') : null;
        $sourceFilter = in_array($request->query('source'), ['teacher_app', 'institution_panel', 'student_app', 'guardian_app'], true)
            ? (string) $request->query('source')
            : '';
        $balanceStatus = in_array($request->query('balance_status'), ['due', 'advance', 'settled'], true)
            ? (string) $request->query('balance_status')
            : '';
        $search = trim((string) $request->query('search', ''));

        $institutions = Institution::orderBy('name')->get(['id', 'name', 'code']);

        $studentsQuery = Student::with(['institution:id,name,code', 'academicClass:id,name'])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('admission_number', 'like', "%{$search}%")
                        ->orWhere('roll_number', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id');

        $students = $studentsQuery->take(250)->get();
        $ledgerService = app(StudentFeeLedgerService::class);
        $summaryMap = $ledgerService->summarizeForStudents($students);

        $studentRows = $students->map(function (Student $student) use ($summaryMap): array {
            $summary = $summaryMap[$student->id] ?? [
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
        })->filter(function (array $row) use ($balanceStatus): bool {
            if ($balanceStatus !== '' && $row['summary']['balance_status'] !== $balanceStatus) {
                return false;
            }

            return ($row['summary']['fees_count'] > 0 || $row['summary']['payments_count'] > 0) || $balanceStatus !== '';
        })->values();

        $paymentsQuery = StudentFeePayment::with(['institution:id,name,code', 'student:id,name,roll_number,admission_number', 'fee:id,invoice_no'])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($sourceFilter !== '', fn ($q) => $q->where('source', $sourceFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('receipt_no', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('collected_by_name', 'like', "%{$search}%")
                        ->orWhereHas('student', fn ($sq) => $sq->where('name', 'like', "%{$search}%")->orWhere('admission_number', 'like', "%{$search}%"));
                });
            })
            ->latest('paid_at')
            ->latest('id');

        $payments = (clone $paymentsQuery)->take(120)->get();

        $teacherAppBase = StudentFeePayment::where('source', StudentFeePayment::SOURCE_TEACHER_APP)
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId));

        $kpi = [
            'students_count' => $studentRows->count(),
            'total_billed' => round((float) $studentRows->sum(fn ($r) => $r['summary']['total_billed']), 2),
            'total_paid' => round((float) $studentRows->sum(fn ($r) => $r['summary']['total_paid']), 2),
            'total_due' => round((float) $studentRows->sum(fn ($r) => $r['summary']['total_due']), 2),
            'total_advance' => round((float) $studentRows->sum(fn ($r) => $r['summary']['advance_balance']), 2),
            'due_students_count' => $studentRows->filter(fn ($r) => $r['summary']['total_due'] > 0)->count(),
            'advance_students_count' => $studentRows->filter(fn ($r) => $r['summary']['advance_balance'] > 0)->count(),
            'payments_count' => $payments->count(),
            'teacher_app_collected' => round((float) (clone $teacherAppBase)->sum('amount'), 2),
            'teacher_app_count' => (clone $teacherAppBase)->count(),
        ];

        return view('superadmin.student_fees', compact(
            'institutions',
            'institutionId',
            'sourceFilter',
            'balanceStatus',
            'search',
            'studentRows',
            'payments',
            'kpi'
        ));
    }

    /**
     * Financial Management System:
     * - All institutions subscription accounting
     * - Student subscription accounting (৳100/device)
     * - Payment verification queue
     * - Monthly & Yearly revenue reports
     * - Due payments tracking
     * - Refund Management
     * - Complete transaction ledger history
     */
    public function finance(Request $request): View
    {
        $tab = (string) $request->query('tab', 'overview');
        if (! in_array($tab, ['overview', 'institutions', 'students', 'dues', 'reports', 'refunds', 'ledger'], true)) {
            $tab = 'overview';
        }

        $selectedYear = (int) $request->query('year', (int) date('Y'));
        if ($selectedYear < 2020 || $selectedYear > 2050) {
            $selectedYear = (int) date('Y');
        }

        $statusFilter = (string) $request->query('status', 'all');
        $typeFilter = (string) $request->query('type', 'all');
        $methodFilter = (string) $request->query('method', 'all');
        $institutionId = $request->filled('institution_id') ? (int) $request->query('institution_id') : null;
        $search = trim((string) $request->query('search', ''));

        // 1. Revenue Aggregations (SQLite + MySQL portable)
        $settledStatuses = ['verified', 'partially_refunded', 'refunded'];
        $settledTransactions = PlatformTransaction::whereIn('status', $settledStatuses)
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->get(['id', 'amount', 'refunded_amount', 'status', 'verified_at', 'paid_at', 'created_at']);

        $totalGrossVerified = (int) $settledTransactions->sum('amount');
        $totalRefunded = (int) $settledTransactions->sum('refunded_amount');
        $totalNetRevenue = max($totalGrossVerified - $totalRefunded, 0);

        $currentYear = (int) date('Y');
        $currentMonth = (int) date('n');

        $monthlyReport = [];
        $banglaMonths = [
            1 => 'জানুয়ারি', 2 => 'ফেব্রুয়ারি', 3 => 'মার্চ', 4 => 'এপ্রিল',
            5 => 'মে', 6 => 'জুন', 7 => 'জুলাই', 8 => 'আগস্ট',
            9 => 'সেপ্টেম্বর', 10 => 'অক্টোবর', 11 => 'নভেম্বর', 12 => 'ডিসেম্বর',
        ];

        for ($m = 1; $m <= 12; $m++) {
            $monthlyReport[$m] = [
                'month' => $m,
                'label' => $banglaMonths[$m],
                'gross' => 0,
                'refunded' => 0,
                'net' => 0,
                'count' => 0,
            ];
        }

        $yearlyMap = [];
        $thisMonthNet = 0;
        $selectedYearGross = 0;
        $selectedYearRefunded = 0;

        foreach ($settledTransactions as $tx) {
            $ts = $tx->verified_at ?? $tx->paid_at ?? $tx->created_at ?? now();
            $yr = (int) $ts->format('Y');
            $mo = (int) $ts->format('n');
            $net = max((int) $tx->amount - (int) $tx->refunded_amount, 0);

            if (! isset($yearlyMap[$yr])) {
                $yearlyMap[$yr] = ['year' => $yr, 'gross' => 0, 'refunded' => 0, 'net' => 0, 'count' => 0];
            }
            $yearlyMap[$yr]['gross'] += (int) $tx->amount;
            $yearlyMap[$yr]['refunded'] += (int) $tx->refunded_amount;
            $yearlyMap[$yr]['net'] += $net;
            $yearlyMap[$yr]['count']++;

            if ($yr === $selectedYear) {
                $monthlyReport[$mo]['gross'] += (int) $tx->amount;
                $monthlyReport[$mo]['refunded'] += (int) $tx->refunded_amount;
                $monthlyReport[$mo]['net'] += $net;
                $monthlyReport[$mo]['count']++;
                $selectedYearGross += (int) $tx->amount;
                $selectedYearRefunded += (int) $tx->refunded_amount;
            }

            if ($yr === $currentYear && $mo === $currentMonth) {
                $thisMonthNet += $net;
            }
        }

        if (! isset($yearlyMap[$selectedYear])) {
            $yearlyMap[$selectedYear] = ['year' => $selectedYear, 'gross' => 0, 'refunded' => 0, 'net' => 0, 'count' => 0];
        }
        krsort($yearlyMap);
        $yearlyReport = array_values($yearlyMap);
        $availableYears = array_unique(array_merge([$currentYear, $selectedYear], array_keys($yearlyMap)));
        rsort($availableYears);

        $maxMonthlyNet = max(array_column($monthlyReport, 'net') ?: [1]);
        $selectedYearNet = max($selectedYearGross - $selectedYearRefunded, 0);

        // 2. Pending Verification & Due Amounts
        $pendingTransactions = PlatformTransaction::with(['institution:id,name,code', 'student:id,name,roll_number,admission_number'])
            ->where('status', 'pending')
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->latest('id')
            ->get();

        $pendingVerificationAmount = (int) $pendingTransactions->sum('amount');
        $pendingVerificationCount = $pendingTransactions->count();

        $dueSubscriptions = StudentAppSubscription::with(['institution:id,name,code,student_app_price_per_device', 'student:id,name,roll_number,admission_number,guardian_phone'])
            ->whereIn('status', ['pending', 'expired', 'suspended'])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->latest('id')
            ->get();

        $dueSubscriptionsAmount = (int) $dueSubscriptions->sum('total_amount');

        $kpis = [
            'net_revenue' => $totalNetRevenue,
            'gross_verified' => $totalGrossVerified,
            'this_month_net' => $thisMonthNet,
            'selected_year_net' => $selectedYearNet,
            'pending_amount' => $pendingVerificationAmount,
            'pending_count' => $pendingVerificationCount,
            'due_subscriptions_amount' => $dueSubscriptionsAmount,
            'due_subscriptions_count' => $dueSubscriptions->count(),
            'refunded_total' => $totalRefunded,
            'refunded_count' => PlatformTransaction::whereIn('status', ['refunded', 'partially_refunded'])->count(),
        ];

        // 3. Institution Subscription Accounting (No N+1)
        $institutionAccounts = Institution::withCount([
            'students',
            'studentAppSubscriptions as active_subs_count' => fn ($q) => $q->where('status', 'active'),
            'studentAppSubscriptions as due_subs_count' => fn ($q) => $q->whereIn('status', ['pending', 'expired', 'suspended']),
        ])
            ->withSum(['studentAppSubscriptions as active_devices_sum' => fn ($q) => $q->where('status', 'active')], 'allowed_devices')
            ->withSum(['platformTransactions as verified_gross_sum' => fn ($q) => $q->whereIn('status', $settledStatuses)], 'amount')
            ->withSum(['platformTransactions as refunded_sum' => fn ($q) => $q->whereIn('status', $settledStatuses)], 'refunded_amount')
            ->withSum(['platformTransactions as pending_sum' => fn ($q) => $q->where('status', 'pending')], 'amount')
            ->when($institutionId, fn ($q) => $q->where('id', $institutionId))
            ->orderByDesc('verified_gross_sum')
            ->orderBy('name')
            ->get();

        // 4. Student Subscription Accounting
        $studentAccounts = StudentAppSubscription::with([
            'institution:id,name,code,student_app_enabled,student_app_price_per_device',
            'student:id,name,roll_number,admission_number,guardian_phone',
        ])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('payment_reference', 'like', $like)
                        ->orWhereHas('student', fn ($sq) => $sq->where('name', 'like', $like)->orWhere('admission_number', 'like', $like))
                        ->orWhereHas('institution', fn ($iq) => $iq->where('name', 'like', $like)->orWhere('code', 'like', $like));
                });
            })
            ->latest('id')
            ->take(60)
            ->get();

        // 5. Refund Management Data
        $refundableTransactions = PlatformTransaction::with(['institution:id,name,code', 'student:id,name,roll_number'])
            ->whereIn('status', ['verified', 'partially_refunded'])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->latest('verified_at')
            ->take(40)
            ->get();

        $refundedTransactions = PlatformTransaction::with(['institution:id,name,code', 'student:id,name,roll_number', 'refundedBy:id,name'])
            ->whereIn('status', ['refunded', 'partially_refunded'])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->latest('refunded_at')
            ->take(40)
            ->get();

        // 6. Complete Filterable Transaction Ledger
        $transactions = PlatformTransaction::with([
            'institution:id,name,code',
            'student:id,name,roll_number,admission_number',
            'verifiedBy:id,name',
            'refundedBy:id,name',
        ])
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($typeFilter !== 'all', fn ($q) => $q->where('transaction_type', $typeFilter))
            ->when($methodFilter !== 'all', fn ($q) => $q->where('payment_method', $methodFilter))
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('invoice_no', 'like', $like)
                        ->orWhere('payment_reference', 'like', $like)
                        ->orWhere('payer_phone', 'like', $like)
                        ->orWhere('refund_reference', 'like', $like)
                        ->orWhereHas('student', fn ($sq) => $sq->where('name', 'like', $like)->orWhere('admission_number', 'like', $like))
                        ->orWhereHas('institution', fn ($iq) => $iq->where('name', 'like', $like)->orWhere('code', 'like', $like));
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $institutionsList = Institution::orderBy('name')->get(['id', 'name', 'code', 'student_app_price_per_device']);
        $studentsForSelect = Student::with('institution:id,name,code,student_app_price_per_device')
            ->latest('id')
            ->take(100)
            ->get(['id', 'institution_id', 'name', 'roll_number', 'admission_number']);

        return view('superadmin.finance', compact(
            'tab',
            'selectedYear',
            'availableYears',
            'statusFilter',
            'typeFilter',
            'methodFilter',
            'institutionId',
            'search',
            'kpis',
            'monthlyReport',
            'maxMonthlyNet',
            'yearlyReport',
            'pendingTransactions',
            'dueSubscriptions',
            'institutionAccounts',
            'studentAccounts',
            'refundableTransactions',
            'refundedTransactions',
            'transactions',
            'institutionsList',
            'studentsForSelect'
        ));
    }

    /**
     * Record a new Student Subscription or Institution Billing transaction (pending verification or immediately verified).
     */
    public function storeFinanceTransaction(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'transaction_type' => ['required', 'in:student_subscription,institution_billing'],
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'student_id' => ['nullable', 'integer', 'exists:students,id', 'required_if:transaction_type,student_subscription'],
            'devices_count' => ['nullable', 'integer', 'min:1', 'max:10'],
            'amount' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'payment_method' => ['required', Rule::in(PlatformTransaction::PAYMENT_METHODS)],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
            'billing_period' => ['nullable', 'string', 'max:20'],
            'due_date' => ['nullable', 'date'],
            'status' => ['required', 'in:pending,verified'],
            'verification_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $institution = Institution::findOrFail((int) $validated['institution_id']);
        $student = ! empty($validated['student_id']) ? Student::findOrFail((int) $validated['student_id']) : null;

        if ($student && $student->institution_id !== $institution->id) {
            $institution = $student->institution;
        }

        $devicesCount = (int) ($validated['devices_count'] ?? 1);
        $pricePerDevice = (int) ($institution->student_app_price_per_device ?: StudentAppSubscription::DEFAULT_PRICE_PER_DEVICE);
        $amount = ! empty($validated['amount'])
            ? (int) $validated['amount']
            : StudentAppSubscription::calculateTotalAmount($devicesCount, $pricePerDevice);

        $isVerified = $validated['status'] === 'verified';

        $transaction = DB::transaction(function () use ($validated, $institution, $student, $devicesCount, $pricePerDevice, $amount, $isVerified): PlatformTransaction {
            $subscriptionId = null;

            if ($validated['transaction_type'] === 'student_subscription' && $student) {
                $subscription = StudentAppSubscription::updateOrCreate(
                    ['student_id' => $student->id],
                    [
                        'institution_id' => $institution->id,
                        'status' => $isVerified ? 'active' : 'pending',
                        'allowed_devices' => $devicesCount,
                        'price_per_device' => $pricePerDevice,
                        'total_amount' => $amount,
                        'payment_method' => $validated['payment_method'],
                        'payment_reference' => $validated['payment_reference'] ?? null,
                        'approved_at' => $isVerified ? now() : null,
                        'notes' => $validated['verification_notes'] ?? null,
                    ]
                );
                $subscriptionId = $subscription->id;
            }

            return PlatformTransaction::create([
                'invoice_no' => PlatformTransaction::generateInvoiceNumber(),
                'institution_id' => $institution->id,
                'student_id' => $student?->id,
                'student_app_subscription_id' => $subscriptionId,
                'transaction_type' => $validated['transaction_type'],
                'billing_period' => filled($validated['billing_period'] ?? null) ? trim((string) $validated['billing_period']) : now()->format('Y-m'),
                'devices_count' => $devicesCount,
                'amount' => $amount,
                'refunded_amount' => 0,
                'payment_method' => $validated['payment_method'],
                'payment_reference' => filled($validated['payment_reference'] ?? null) ? trim((string) $validated['payment_reference']) : null,
                'payer_phone' => filled($validated['payer_phone'] ?? null) ? trim((string) $validated['payer_phone']) : null,
                'status' => $validated['status'],
                'due_date' => $validated['due_date'] ?? now()->addDays(7)->toDateString(),
                'paid_at' => $isVerified ? now() : null,
                'verified_at' => $isVerified ? now() : null,
                'verified_by_user_id' => $isVerified ? Auth::id() : null,
                'verification_notes' => $validated['verification_notes'] ?? null,
                'created_by_user_id' => Auth::id(),
            ]);
        });

        ActivityLogger::record(
            'finance',
            'finance.transaction_created',
            "নতুন লেনদেন {$transaction->invoice_no} (৳{$transaction->amount}, {$transaction->payment_method}, স্ট্যাটাস: {$transaction->status}) রেকর্ড করা হয়েছে।",
            $transaction,
            $transaction->institution_id,
            [
                'invoice_no' => $transaction->invoice_no,
                'amount' => $transaction->amount,
                'payment_method' => $transaction->payment_method,
                'status' => $transaction->status,
            ],
            $isVerified ? 'success' : 'info'
        );

        return back()->with('success', "লেনদেন {$transaction->invoice_no} (৳{$transaction->amount}) সফলভাবে সংরক্ষিত হয়েছে!");
    }

    /**
     * Verify & approve a pending payment and automatically activate the linked student subscription.
     */
    public function verifyFinancePayment(Request $request, PlatformTransaction $transaction): RedirectResponse
    {
        if ($transaction->status !== 'pending') {
            return back()->withErrors([
                'finance' => "লেনদেন {$transaction->invoice_no} ইতিমধ্যে '{$transaction->status}' অবস্থায় রয়েছে।",
            ]);
        }

        $validated = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'verification_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($transaction, $validated): void {
            $ref = filled($validated['payment_reference'] ?? null)
                ? trim((string) $validated['payment_reference'])
                : $transaction->payment_reference;

            $transaction->update([
                'status' => 'verified',
                'payment_reference' => $ref,
                'verification_notes' => $validated['verification_notes'] ?? $transaction->verification_notes,
                'paid_at' => $transaction->paid_at ?? now(),
                'verified_at' => now(),
                'verified_by_user_id' => Auth::id(),
                'rejection_reason' => null,
            ]);

            if ($transaction->student_id) {
                $pricePerDevice = (int) ($transaction->institution?->student_app_price_per_device ?: StudentAppSubscription::DEFAULT_PRICE_PER_DEVICE);
                $sub = StudentAppSubscription::updateOrCreate(
                    ['student_id' => $transaction->student_id],
                    [
                        'institution_id' => $transaction->institution_id,
                        'status' => 'active',
                        'allowed_devices' => max((int) $transaction->devices_count, 1),
                        'price_per_device' => $pricePerDevice,
                        'total_amount' => $transaction->amount,
                        'payment_method' => $transaction->payment_method,
                        'payment_reference' => $ref,
                        'approved_at' => now(),
                    ]
                );

                if (! $transaction->student_app_subscription_id) {
                    $transaction->update(['student_app_subscription_id' => $sub->id]);
                }
            }
        });

        ActivityLogger::record(
            'finance',
            'finance.payment_verified',
            "পেমেন্ট {$transaction->invoice_no} (৳{$transaction->amount}, {$transaction->payment_method}) যাচাই ও অনুমোদিত হয়েছে।",
            $transaction,
            $transaction->institution_id,
            [
                'status' => ['from' => 'pending', 'to' => 'verified'],
                'amount' => $transaction->amount,
                'payment_reference' => $transaction->payment_reference,
            ],
            'success'
        );

        return back()->with('success', "পেমেন্ট {$transaction->invoice_no} সফলভাবে যাচাই ও অনুমোদিত হয়েছে!");
    }

    /**
     * Reject a pending payment with a required reason.
     */
    public function rejectFinancePayment(Request $request, PlatformTransaction $transaction): RedirectResponse
    {
        if ($transaction->status !== 'pending') {
            return back()->withErrors([
                'finance' => 'শুধুমাত্র অপেক্ষমান (Pending) পেমেন্ট বাতিল করা যায়।',
            ]);
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ], [
            'rejection_reason.required' => 'পেমেন্ট বাতিলের কারণ উল্লেখ করুন।',
        ]);

        $transaction->update([
            'status' => 'rejected',
            'rejection_reason' => trim($validated['rejection_reason']),
            'verified_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'finance',
            'finance.payment_rejected',
            "পেমেন্ট {$transaction->invoice_no} (৳{$transaction->amount}) বাতিল করা হয়েছে।",
            $transaction,
            $transaction->institution_id,
            [
                'status' => ['from' => 'pending', 'to' => 'rejected'],
                'rejection_reason' => $transaction->rejection_reason,
            ],
            'warning'
        );

        return back()->with('success', "পেমেন্ট {$transaction->invoice_no} বাতিল করা হয়েছে।");
    }

    /**
     * Process a full or partial refund for a verified payment.
     */
    public function refundFinancePayment(Request $request, PlatformTransaction $transaction): RedirectResponse
    {
        $refundable = $transaction->refundableAmount();
        if ($refundable <= 0) {
            return back()->withErrors([
                'refund' => "লেনদেন {$transaction->invoice_no} রিফান্ড করার উপযোগী নয়।",
            ]);
        }

        $validated = $request->validate([
            'refund_amount' => ['required', 'integer', 'min:1', 'max:'.$refundable],
            'refund_reason' => ['required', 'string', 'max:1000'],
            'refund_reference' => ['nullable', 'string', 'max:120'],
            'suspend_subscription' => ['nullable', 'boolean'],
        ], [
            'refund_amount.max' => "সর্বোচ্চ ৳{$refundable} পর্যন্ত রিফান্ড করা যাবে।",
            'refund_reason.required' => 'রিফান্ডের সুনির্দিষ্ট কারণ লিখুন।',
        ]);

        $refundAmount = (int) $validated['refund_amount'];
        $previousStatus = $transaction->status;
        $newRefundedTotal = $transaction->refunded_amount + $refundAmount;
        $newStatus = $newRefundedTotal >= $transaction->amount ? 'refunded' : 'partially_refunded';

        DB::transaction(function () use ($request, $transaction, $validated, $newRefundedTotal, $newStatus): void {
            $transaction->update([
                'refunded_amount' => $newRefundedTotal,
                'status' => $newStatus,
                'refund_reason' => trim($validated['refund_reason']),
                'refund_reference' => filled($validated['refund_reference'] ?? null)
                    ? trim((string) $validated['refund_reference'])
                    : 'RFND-'.strtoupper(Str::random(8)),
                'refunded_at' => now(),
                'refunded_by_user_id' => Auth::id(),
            ]);

            if ($request->boolean('suspend_subscription') && $transaction->student_id) {
                StudentAppSubscription::where('student_id', $transaction->student_id)
                    ->update(['status' => 'suspended']);
            }
        });

        ActivityLogger::record(
            'finance',
            'finance.payment_refunded',
            "লেনদেন {$transaction->invoice_no} থেকে ৳{$refundAmount} রিফান্ড করা হয়েছে ({$newStatus})।",
            $transaction,
            $transaction->institution_id,
            [
                'status' => ['from' => $previousStatus, 'to' => $newStatus],
                'refund_amount' => $refundAmount,
                'total_refunded' => $newRefundedTotal,
                'refund_reason' => $transaction->refund_reason,
            ],
            'warning'
        );

        return back()->with('success', "লেনদেন {$transaction->invoice_no} থেকে ৳{$refundAmount} সফলভাবে রিফান্ড করা হয়েছে!");
    }

    /**
     * Complaint & Support Center: manage institution, teacher, student & guardian complaints,
     * track live status, resolve tickets, and preserve full resolution history.
     */
    public function complaints(Request $request): View
    {
        $tab = (string) $request->query('tab', 'all');
        $allowedTabs = ['all', 'institution', 'teacher', 'student', 'guardian', 'resolved'];
        if (! in_array($tab, $allowedTabs, true)) {
            $tab = 'all';
        }

        $statusFilter = $request->query('status');
        $priorityFilter = $request->query('priority');
        $categoryFilter = $request->query('category');
        $institutionId = $request->filled('institution_id') ? (int) $request->query('institution_id') : null;
        $search = trim((string) $request->query('search', ''));

        $kpis = [
            'total' => Complaint::count(),
            'open' => Complaint::whereIn('status', ['open', 'in_review'])->count(),
            'in_progress' => Complaint::where('status', 'in_progress')->count(),
            'resolved' => Complaint::whereIn('status', ['resolved', 'closed'])->count(),
            'urgent_open' => Complaint::where('priority', 'urgent')->whereIn('status', Complaint::OPEN_STATUSES)->count(),
            'by_type' => [
                'institution' => Complaint::where('complainant_type', 'institution')->count(),
                'teacher' => Complaint::where('complainant_type', 'teacher')->count(),
                'student' => Complaint::where('complainant_type', 'student')->count(),
                'guardian' => Complaint::where('complainant_type', 'guardian')->count(),
            ],
        ];

        $query = Complaint::with([
            'institution:id,name,code,district',
            'teacher:id,name,employee_id,phone,institution_id',
            'student:id,name,roll_number,admission_number,guardian_name,guardian_phone,institution_id',
            'complainantUser:id,name,email,phone,role',
            'assignedTo:id,name,role',
            'resolvedBy:id,name,role',
        ])->withCount('histories');

        if (in_array($tab, Complaint::COMPLAINANT_TYPES, true)) {
            $query->where('complainant_type', $tab);
        } elseif ($tab === 'resolved') {
            $query->whereIn('status', ['resolved', 'closed', 'rejected']);
        }

        if ($statusFilter && in_array($statusFilter, Complaint::STATUSES, true)) {
            $query->where('status', $statusFilter);
        }

        if ($priorityFilter && in_array($priorityFilter, Complaint::PRIORITIES, true)) {
            $query->where('priority', $priorityFilter);
        }

        if ($categoryFilter && in_array($categoryFilter, Complaint::CATEGORIES, true)) {
            $query->where('category', $categoryFilter);
        }

        if ($institutionId) {
            $query->where('institution_id', $institutionId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('ticket_no', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('complainant_name', 'like', "%{$search}%")
                    ->orWhere('complainant_phone', 'like', "%{$search}%")
                    ->orWhere('complainant_email', 'like', "%{$search}%");
            });
        }

        $complaints = $query->latest('id')->paginate(15)->withQueryString();

        $institutions = Institution::select('id', 'name', 'code', 'district', 'phone', 'email')
            ->orderBy('name')
            ->get();

        $teachers = Teacher::with('institution:id,name,code')
            ->select('id', 'institution_id', 'user_id', 'name', 'employee_id', 'phone', 'email')
            ->orderBy('name')
            ->limit(250)
            ->get();

        $students = Student::with('institution:id,name,code')
            ->select('id', 'institution_id', 'user_id', 'name', 'roll_number', 'admission_number', 'guardian_name', 'guardian_phone')
            ->orderBy('name')
            ->limit(250)
            ->get();

        $guardians = User::where('role', 'guardian')
            ->select('id', 'institution_id', 'name', 'phone', 'email')
            ->orderBy('name')
            ->limit(250)
            ->get();

        $supportStaff = User::whereIn('role', User::PLATFORM_ADMIN_ROLES)
            ->where('status', 'active')
            ->select('id', 'name', 'role', 'admin_role_title')
            ->orderBy('name')
            ->get();

        $recentHistoriesQuery = ComplaintHistory::with([
            'complaint:id,ticket_no,subject,complainant_type,status',
        ]);

        if (in_array($tab, Complaint::COMPLAINANT_TYPES, true)) {
            $recentHistoriesQuery->whereHas('complaint', fn ($q) => $q->where('complainant_type', $tab));
        } elseif ($tab === 'resolved') {
            $recentHistoriesQuery->whereHas('complaint', fn ($q) => $q->whereIn('status', ['resolved', 'closed', 'rejected']));
        }

        $recentHistories = $recentHistoriesQuery->latest('id')->limit(12)->get();

        return view('superadmin.complaints', compact(
            'tab',
            'statusFilter',
            'priorityFilter',
            'categoryFilter',
            'institutionId',
            'search',
            'kpis',
            'complaints',
            'institutions',
            'teachers',
            'students',
            'guardians',
            'supportStaff',
            'recentHistories'
        ));
    }

    /**
     * Receive & record a new complaint from Institution, Teacher, Student, or Guardian.
     */
    public function storeComplaint(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'complainant_type' => ['required', Rule::in(Complaint::COMPLAINANT_TYPES)],
            'institution_id' => ['nullable', 'integer', 'exists:institutions,id'],
            'teacher_id' => ['nullable', 'integer', 'exists:teachers,id'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'complainant_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'complainant_name' => ['nullable', 'string', 'max:255'],
            'complainant_phone' => ['nullable', 'string', 'max:40'],
            'complainant_email' => ['nullable', 'email', 'max:255'],
            'category' => ['required', Rule::in(Complaint::CATEGORIES)],
            'priority' => ['required', Rule::in(Complaint::PRIORITIES)],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:4000'],
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ], [
            'complainant_type.required' => 'অভিযোগকারীর ধরন নির্বাচন করুন।',
            'subject.required' => 'অভিযোগের বিষয় লিখুন।',
            'description.required' => 'অভিযোগের বিস্তারিত বিবরণ লিখুন।',
        ]);

        $type = $validated['complainant_type'];
        $institutionId = $validated['institution_id'] ?? null;
        $teacherId = null;
        $studentId = null;
        $complainantUserId = $validated['complainant_user_id'] ?? null;
        $complainantName = trim((string) ($validated['complainant_name'] ?? ''));
        $complainantPhone = filled($validated['complainant_phone'] ?? null) ? trim((string) $validated['complainant_phone']) : null;
        $complainantEmail = filled($validated['complainant_email'] ?? null) ? trim((string) $validated['complainant_email']) : null;

        if ($type === 'institution') {
            if (! $institutionId) {
                return back()->withInput()->withErrors([
                    'institution_id' => 'প্রতিষ্ঠানের অভিযোগের জন্য একটি প্রতিষ্ঠান নির্বাচন করুন।',
                ]);
            }
            $institution = Institution::findOrFail($institutionId);
            $complainantName = $complainantName !== '' ? $complainantName : $institution->name;
            $complainantPhone = $complainantPhone ?? $institution->phone;
            $complainantEmail = $complainantEmail ?? $institution->email;
        } elseif ($type === 'teacher') {
            if (! empty($validated['teacher_id'])) {
                $teacher = Teacher::findOrFail($validated['teacher_id']);
                $teacherId = $teacher->id;
                $institutionId = $institutionId ?? $teacher->institution_id;
                $complainantUserId = $complainantUserId ?? $teacher->user_id;
                $complainantName = $complainantName !== '' ? $complainantName : $teacher->name;
                $complainantPhone = $complainantPhone ?? $teacher->phone;
                $complainantEmail = $complainantEmail ?? $teacher->email;
            }
        } elseif ($type === 'student') {
            if (! empty($validated['student_id'])) {
                $student = Student::with('user:id,email,phone')->findOrFail($validated['student_id']);
                $studentId = $student->id;
                $institutionId = $institutionId ?? $student->institution_id;
                $complainantUserId = $complainantUserId ?? $student->user_id;
                $complainantName = $complainantName !== '' ? $complainantName : $student->name;
                $complainantPhone = $complainantPhone ?? $student->user?->phone ?? $student->guardian_phone;
                $complainantEmail = $complainantEmail ?? $student->user?->email;
            }
        } elseif ($type === 'guardian') {
            if ($complainantUserId) {
                $guardianUser = User::findOrFail($complainantUserId);
                $institutionId = $institutionId ?? $guardianUser->institution_id;
                $complainantName = $complainantName !== '' ? $complainantName : $guardianUser->name;
                $complainantPhone = $complainantPhone ?? $guardianUser->phone;
                $complainantEmail = $complainantEmail ?? $guardianUser->email;
            }
            if (! empty($validated['student_id'])) {
                $student = Student::findOrFail($validated['student_id']);
                $studentId = $student->id;
                $institutionId = $institutionId ?? $student->institution_id;
                $complainantName = $complainantName !== '' ? $complainantName : ($student->guardian_name ?: $student->name.'-এর অভিভাবক');
                $complainantPhone = $complainantPhone ?? $student->guardian_phone;
            }
        }

        if ($complainantName === '') {
            return back()->withInput()->withErrors([
                'complainant_name' => 'অভিযোগকারীর নাম লিখুন অথবা তালিকা থেকে নির্বাচন করুন।',
            ]);
        }

        $actor = Auth::user();
        $assignedToUserId = $validated['assigned_to_user_id'] ?? null;

        $complaint = DB::transaction(function () use (
            $type,
            $institutionId,
            $teacherId,
            $studentId,
            $complainantUserId,
            $complainantName,
            $complainantPhone,
            $complainantEmail,
            $validated,
            $assignedToUserId,
            $actor
        ): Complaint {
            $complaint = Complaint::create([
                'ticket_no' => Complaint::generateTicketNumber(),
                'complainant_type' => $type,
                'institution_id' => $institutionId,
                'teacher_id' => $teacherId,
                'student_id' => $studentId,
                'complainant_user_id' => $complainantUserId,
                'complainant_name' => $complainantName,
                'complainant_phone' => $complainantPhone,
                'complainant_email' => $complainantEmail,
                'category' => $validated['category'],
                'priority' => $validated['priority'],
                'status' => 'open',
                'subject' => trim($validated['subject']),
                'description' => trim($validated['description']),
                'assigned_to_user_id' => $assignedToUserId,
                'created_by_user_id' => $actor?->id,
            ]);

            $complaint->recordHistory(
                action: 'submitted',
                note: "{$complaint->complainantTypeLabel()} ({$complaint->complainant_name}) থেকে নতুন অভিযোগ গ্রহণ করা হয়েছে।",
                fromStatus: null,
                toStatus: 'open',
                actor: $actor,
                isInternal: false
            );

            if ($assignedToUserId) {
                $assignee = User::find($assignedToUserId);
                $complaint->recordHistory(
                    action: 'assigned',
                    note: 'অভিযোগটি '.($assignee?->name ?? 'সাপোর্ট কর্মী').'-কে দায়িত্ব দেওয়া হয়েছে।',
                    fromStatus: 'open',
                    toStatus: 'open',
                    actor: $actor,
                    isInternal: true
                );
            }

            return $complaint;
        });

        ActivityLogger::record(
            'support',
            'complaint.created',
            "নতুন {$complaint->complainantTypeLabel()} অভিযোগ {$complaint->ticket_no} ({$complaint->subject}) গ্রহণ করা হয়েছে।",
            $complaint,
            $complaint->institution_id,
            [
                'ticket_no' => $complaint->ticket_no,
                'complainant_type' => $complaint->complainant_type,
                'priority' => $complaint->priority,
                'status' => $complaint->status,
            ],
            $complaint->priority === 'urgent' ? 'warning' : 'info'
        );

        return redirect()
            ->route('super-admin.complaints.show', $complaint->id)
            ->with('success', "অভিযোগ {$complaint->ticket_no} সফলভাবে গৃহীত ও তালিকাভুক্ত হয়েছে!");
    }

    /**
     * Show full complaint details, status controls, resolution form & chronological history timeline.
     */
    public function showComplaint(Complaint $complaint): View
    {
        $complaint->load([
            'institution:id,name,code,district,division,phone,email',
            'teacher:id,name,employee_id,designation,phone,email',
            'student:id,name,roll_number,admission_number,guardian_name,guardian_phone',
            'complainantUser:id,name,email,phone,role',
            'assignedTo:id,name,email,role,admin_role_title',
            'resolvedBy:id,name,role',
            'createdBy:id,name,role',
            'histories.actor:id,name,role',
        ]);

        $supportStaff = User::whereIn('role', User::PLATFORM_ADMIN_ROLES)
            ->where('status', 'active')
            ->select('id', 'name', 'role', 'admin_role_title')
            ->orderBy('name')
            ->get();

        return view('superadmin.complaint_show', compact('complaint', 'supportStaff'));
    }

    /**
     * Update complaint status, priority, or assigned support officer and record full history.
     */
    public function updateComplaintStatus(Request $request, Complaint $complaint): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Complaint::STATUSES)],
            'priority' => ['nullable', Rule::in(Complaint::PRIORITIES)],
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'note' => ['nullable', 'string', 'max:2000'],
            'is_internal' => ['nullable', 'boolean'],
        ]);

        $previousStatus = $complaint->status;
        $newStatus = $validated['status'];
        $previousAssigneeId = $complaint->assigned_to_user_id;
        $newAssigneeId = array_key_exists('assigned_to_user_id', $validated)
            ? ($validated['assigned_to_user_id'] ?: null)
            : $previousAssigneeId;
        $newPriority = $validated['priority'] ?? $complaint->priority;
        $note = filled($validated['note'] ?? null) ? trim((string) $validated['note']) : null;
        $isInternal = $request->boolean('is_internal');
        $actor = Auth::user();

        if ($newStatus === 'resolved' && $note === null && blank($complaint->resolution_summary)) {
            return back()->withErrors([
                'note' => 'অভিযোগ সমাধানকৃত (Resolved) করতে হলে সমাধানের বিবরণ লিখুন।',
            ]);
        }

        DB::transaction(function () use (
            $complaint,
            $previousStatus,
            $newStatus,
            $previousAssigneeId,
            $newAssigneeId,
            $newPriority,
            $note,
            $isInternal,
            $actor
        ): void {
            $updateData = [
                'status' => $newStatus,
                'priority' => $newPriority,
                'assigned_to_user_id' => $newAssigneeId,
            ];

            if ($newStatus === 'resolved') {
                $updateData['resolved_at'] = $complaint->resolved_at ?? now();
                $updateData['resolved_by_user_id'] = $actor?->id ?? $complaint->resolved_by_user_id;
                if ($note !== null) {
                    $updateData['resolution_summary'] = $note;
                }
            } elseif ($newStatus === 'closed') {
                $updateData['closed_at'] = now();
            } elseif (in_array($newStatus, Complaint::OPEN_STATUSES, true) && in_array($previousStatus, ['resolved', 'closed', 'rejected'], true)) {
                $updateData['closed_at'] = null;
            }

            $complaint->update($updateData);

            if ($previousAssigneeId !== $newAssigneeId) {
                $assigneeName = $newAssigneeId ? (User::find($newAssigneeId)?->name ?? 'সাপোর্ট কর্মী') : 'অনির্ধারিত';
                $complaint->recordHistory(
                    action: 'assigned',
                    note: "দায়িত্বপ্রাপ্ত কর্মকর্তা পরিবর্তন করে '{$assigneeName}' নির্ধারণ করা হয়েছে।",
                    fromStatus: $previousStatus,
                    toStatus: $newStatus,
                    actor: $actor,
                    isInternal: true
                );
            }

            $action = match (true) {
                $newStatus === 'resolved' && $previousStatus !== 'resolved' => 'resolved',
                $newStatus === 'closed' && $previousStatus !== 'closed' => 'closed',
                $newStatus === 'rejected' && $previousStatus !== 'rejected' => 'rejected',
                in_array($newStatus, Complaint::OPEN_STATUSES, true) && in_array($previousStatus, ['resolved', 'closed', 'rejected'], true) => 'reopened',
                $previousStatus !== $newStatus => 'status_changed',
                default => 'note_added',
            };

            if ($previousStatus !== $newStatus || $note !== null) {
                $complaint->recordHistory(
                    action: $action,
                    note: $note ?? ('স্ট্যাটাস '.Complaint::statusLabelFor($previousStatus).' থেকে '.Complaint::statusLabelFor($newStatus).' করা হয়েছে।'),
                    fromStatus: $previousStatus,
                    toStatus: $newStatus,
                    actor: $actor,
                    isInternal: $isInternal
                );
            }
        });

        ActivityLogger::record(
            'support',
            'complaint.status_updated',
            "অভিযোগ {$complaint->ticket_no}-এর স্ট্যাটাস {$previousStatus} থেকে {$newStatus} করা হয়েছে।",
            $complaint,
            $complaint->institution_id,
            [
                'ticket_no' => $complaint->ticket_no,
                'status' => ['from' => $previousStatus, 'to' => $newStatus],
                'priority' => $newPriority,
                'assigned_to_user_id' => $newAssigneeId,
            ],
            $newStatus === 'resolved' ? 'success' : 'info'
        );

        return back()->with('success', "অভিযোগ {$complaint->ticket_no}-এর স্ট্যাটাস ও তথ্য সফলভাবে আপডেট হয়েছে!");
    }

    /**
     * Resolve a complaint with a mandatory resolution summary and preserve history.
     */
    public function resolveComplaint(Request $request, Complaint $complaint): RedirectResponse
    {
        $validated = $request->validate([
            'resolution_summary' => ['required', 'string', 'max:3000'],
            'close_ticket' => ['nullable', 'boolean'],
        ], [
            'resolution_summary.required' => 'অভিযোগ সমাধানের বিস্তারিত বিবরণ লিখুন।',
        ]);

        $previousStatus = $complaint->status;
        $closeTicket = $request->boolean('close_ticket');
        $newStatus = $closeTicket ? 'closed' : 'resolved';
        $summary = trim($validated['resolution_summary']);
        $actor = Auth::user();

        DB::transaction(function () use ($complaint, $previousStatus, $newStatus, $summary, $closeTicket, $actor): void {
            $complaint->update([
                'status' => $newStatus,
                'resolution_summary' => $summary,
                'resolved_at' => $complaint->resolved_at ?? now(),
                'resolved_by_user_id' => $actor?->id,
                'closed_at' => $closeTicket ? now() : $complaint->closed_at,
            ]);

            $complaint->recordHistory(
                action: 'resolved',
                note: $summary,
                fromStatus: $previousStatus,
                toStatus: 'resolved',
                actor: $actor,
                isInternal: false
            );

            if ($closeTicket) {
                $complaint->recordHistory(
                    action: 'closed',
                    note: 'সমাধান নিশ্চিত করে টিকিটটি চূড়ান্তভাবে বন্ধ (Closed) করা হয়েছে।',
                    fromStatus: 'resolved',
                    toStatus: 'closed',
                    actor: $actor,
                    isInternal: false
                );
            }
        });

        ActivityLogger::record(
            'support',
            'complaint.resolved',
            "অভিযোগ {$complaint->ticket_no} সমাধান করা হয়েছে ({$newStatus})।",
            $complaint,
            $complaint->institution_id,
            [
                'ticket_no' => $complaint->ticket_no,
                'status' => ['from' => $previousStatus, 'to' => $newStatus],
                'resolution_summary' => $summary,
            ],
            'success'
        );

        return back()->with('success', "অভিযোগ {$complaint->ticket_no} সফলভাবে সমাধান ও ইতিহাসে সংরক্ষিত হয়েছে!");
    }

    /**
     * Append a follow-up note or reply to the complaint history log.
     */
    public function addComplaintNote(Request $request, Complaint $complaint): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
            'is_internal' => ['nullable', 'boolean'],
        ], [
            'note.required' => 'মন্তব্য বা ফলো-আপ বিবরণ লিখুন।',
        ]);

        $actor = Auth::user();
        $isInternal = $request->boolean('is_internal');

        $complaint->recordHistory(
            action: 'note_added',
            note: trim($validated['note']),
            fromStatus: $complaint->status,
            toStatus: $complaint->status,
            actor: $actor,
            isInternal: $isInternal
        );

        ActivityLogger::record(
            'support',
            'complaint.note_added',
            "অভিযোগ {$complaint->ticket_no}-এ নতুন ".($isInternal ? 'অভ্যন্তরীণ' : 'পাবলিক').' ফলো-আপ মন্তব্য যুক্ত হয়েছে।',
            $complaint,
            $complaint->institution_id,
            [
                'ticket_no' => $complaint->ticket_no,
                'is_internal' => $isInternal,
            ],
            'info'
        );

        return back()->with('success', "অভিযোগ {$complaint->ticket_no}-এর ইতিহাসে মন্তব্য সংরক্ষিত হয়েছে।");
    }

    /**
     * National Statistics & Reports Center: totals, division/district breakdowns,
     * government vs private statistics, monthly & annual reports, and Excel/PDF exports.
     */
    public function reports(Request $request, NationalStatisticsService $statistics): View
    {
        $report = $statistics->compile([
            'year' => $request->filled('year') ? (int) $request->query('year') : null,
            'month' => $request->filled('month') ? (int) $request->query('month') : null,
            'division' => $request->query('division'),
            'ownership_type' => $request->query('ownership_type'),
            'type' => $request->query('type'),
        ]);

        return view('superadmin.reports', compact('report'));
    }

    /**
     * Download the National Statistics & Reports as a multi-sheet UTF-8 Excel (.xls) workbook.
     */
    public function exportReportsExcel(Request $request, NationalStatisticsService $statistics): StreamedResponse
    {
        $report = $statistics->compile([
            'year' => $request->filled('year') ? (int) $request->query('year') : null,
            'month' => $request->filled('month') ? (int) $request->query('month') : null,
            'division' => $request->query('division'),
            'ownership_type' => $request->query('ownership_type'),
            'type' => $request->query('type'),
        ]);

        $xml = $statistics->buildExcelXml($report);
        $year = $report['filters']['year'];
        $filename = "eshikkha-national-report-{$year}-".now()->format('Ymd-His').'.xls';

        return response()->streamDownload(function () use ($xml): void {
            echo $xml;
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }

    /**
     * Render a print/PDF-ready official National Statistics & Reports document.
     */
    public function exportReportsPdf(Request $request, NationalStatisticsService $statistics): View
    {
        $report = $statistics->compile([
            'year' => $request->filled('year') ? (int) $request->query('year') : null,
            'month' => $request->filled('month') ? (int) $request->query('month') : null,
            'division' => $request->query('division'),
            'ownership_type' => $request->query('ownership_type'),
            'type' => $request->query('type'),
        ]);

        $autoPrint = $request->boolean('autoprint');

        return view('superadmin.reports_pdf', compact('report', 'autoPrint'));
    }

    /**
     * Backup & Restore System: manual backups, automatic schedule, restore, and history.
     */
    public function backups(Request $request): View
    {
        $setting = BackupSetting::current();
        $triggerFilter = (string) $request->query('trigger', 'all');

        $backups = DatabaseBackup::with(['createdBy:id,name,role', 'restoredBy:id,name,role'])
            ->when(in_array($triggerFilter, ['manual', 'scheduled', 'pre_restore'], true), fn ($q) => $q->where('trigger_type', $triggerFilter))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $totalBackups = DatabaseBackup::where('status', 'completed')->count();
        $totalSizeBytes = (int) DatabaseBackup::where('status', 'completed')->sum('size_bytes');
        $totalRestores = (int) DatabaseBackup::sum('restored_count');
        $latestBackup = DatabaseBackup::where('status', 'completed')->latest('id')->first();

        return view('superadmin.backups', compact(
            'setting',
            'triggerFilter',
            'backups',
            'totalBackups',
            'totalSizeBytes',
            'totalRestores',
            'latestBackup'
        ));
    }

    /**
     * Trigger a manual Database Backup immediately.
     */
    public function storeBackup(Request $request, DatabaseBackupService $backupService): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $backup = $backupService->createBackup('manual', $validated['notes'] ?? null, Auth::user());

            return back()->with('success', "Database Backup সফলভাবে সম্পন্ন হয়েছে: {$backup->filename} ({$backup->humanSize()})");
        } catch (\Throwable $e) {
            return back()->withErrors([
                'backup' => 'ব্যাকআপ তৈরি করতে সমস্যা হয়েছে: '.$e->getMessage(),
            ]);
        }
    }

    /**
     * Update the automatic scheduled backup configuration.
     */
    public function updateBackupSchedule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'auto_backup_enabled' => ['nullable', 'boolean'],
            'frequency' => ['required', Rule::in(BackupSetting::FREQUENCIES)],
            'scheduled_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'scheduled_day' => ['required', Rule::in(array_keys(BackupSetting::DAYS_OF_WEEK))],
            'retention_count' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $setting = BackupSetting::current();
        $previous = [
            'auto_backup_enabled' => $setting->auto_backup_enabled,
            'frequency' => $setting->frequency,
            'scheduled_time' => $setting->scheduled_time,
            'retention_count' => $setting->retention_count,
        ];

        $setting->update([
            'auto_backup_enabled' => $request->boolean('auto_backup_enabled'),
            'frequency' => $validated['frequency'],
            'scheduled_time' => $validated['scheduled_time'],
            'scheduled_day' => $validated['scheduled_day'],
            'retention_count' => (int) $validated['retention_count'],
            'updated_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'backup',
            'backup.schedule_updated',
            (Auth::user()?->name ?? 'Super Admin')." স্বয়ংক্রিয় ব্যাকআপ সিডিউল আপডেট করেছেন ({$setting->frequencyLabel()}, সময়: {$setting->scheduled_time})।",
            $setting,
            null,
            [
                'auto_backup_enabled' => ['from' => $previous['auto_backup_enabled'], 'to' => $setting->auto_backup_enabled],
                'frequency' => ['from' => $previous['frequency'], 'to' => $setting->frequency],
                'scheduled_time' => ['from' => $previous['scheduled_time'], 'to' => $setting->scheduled_time],
                'retention_count' => ['from' => $previous['retention_count'], 'to' => $setting->retention_count],
            ],
            'info'
        );

        return back()->with('success', 'স্বয়ংক্রিয় ব্যাকআপ সময়সূচি সফলভাবে সংরক্ষিত হয়েছে!');
    }

    /**
     * Download a stored backup file.
     */
    public function downloadBackup(DatabaseBackup $backup): StreamedResponse
    {
        $disk = Storage::disk($backup->disk ?: DatabaseBackupService::BACKUP_DISK);

        if (! $disk->exists($backup->file_path)) {
            abort(404, 'ব্যাকআপ ফাইলটি স্টোরেজে পাওয়া যায়নি।');
        }

        return $disk->download($backup->file_path, $backup->filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    /**
     * Restore the database from a selected backup (after automatic pre-restore safety snapshot).
     */
    public function restoreBackup(Request $request, DatabaseBackup $backup, DatabaseBackupService $backupService): RedirectResponse
    {
        $request->validate([
            'confirm_restore' => ['required', 'accepted'],
        ], [
            'confirm_restore.required' => 'রিস্টোর নিশ্চিত করতে চেকবক্সটি টিক দিন।',
            'confirm_restore.accepted' => 'রিস্টোর নিশ্চিত করতে চেকবক্সটি টিক দিন।',
        ]);

        try {
            $result = $backupService->restoreBackup($backup, Auth::user());

            return back()->with(
                'success',
                "ব্যাকআপ {$backup->filename} থেকে ডেটাবেজ সফলভাবে রিস্টোর হয়েছে ({$result['tables_restored']}টি টেবিল, {$result['rows_restored']}টি রেকর্ড)। নিরাপত্তা ব্যাকআপ: {$result['safety_backup']->filename}"
            );
        } catch (\Throwable $e) {
            return back()->withErrors([
                'restore' => 'রিস্টোর ব্যর্থ হয়েছে: '.$e->getMessage(),
            ]);
        }
    }

    /**
     * Delete a backup file and its history entry.
     */
    public function destroyBackup(DatabaseBackup $backup, DatabaseBackupService $backupService): RedirectResponse
    {
        $filename = $backup->filename;
        $backupService->deleteBackup($backup, Auth::user());

        return back()->with('success', "ব্যাকআপ ফাইল {$filename} সফলভাবে মুছে ফেলা হয়েছে।");
    }

    /**
     * System Settings & App Management:
     * - Global eShikkha settings
     * - Mobile App Version Management (Teacher, Student, Guardian)
     * - Maintenance Mode control
     * - Live System Status & API/Server Monitoring
     */
    public function systemSettings(Request $request): View
    {
        $tab = (string) $request->query('tab', 'global');
        if (! in_array($tab, ['global', 'apps', 'maintenance', 'status'], true)) {
            $tab = 'global';
        }

        $setting = PlatformSetting::current();
        $appVersions = AppVersion::ensureDefaults();

        // Live Database Health & Latency Check
        $dbHealthy = true;
        $dbLatencyMs = 0.0;
        $dbTablesCount = 0;
        try {
            $start = microtime(true);
            DB::select('SELECT 1');
            $dbLatencyMs = round((microtime(true) - $start) * 1000, 2);
            $dbTablesCount = count(Schema::getTableListing());
        } catch (\Throwable) {
            $dbHealthy = false;
        }

        // Live Cache Health Check
        $cacheHealthy = false;
        try {
            $probeKey = 'eshikkha_health_probe_'.now()->timestamp;
            Cache::put($probeKey, 'ok', 10);
            $cacheHealthy = Cache::get($probeKey) === 'ok';
            Cache::forget($probeKey);
        } catch (\Throwable) {
            $cacheHealthy = false;
        }

        // Storage & Disk Telemetry
        $storagePath = storage_path();
        $diskFreeBytes = @disk_free_space($storagePath) ?: 0;
        $diskTotalBytes = @disk_total_space($storagePath) ?: 0;
        $diskUsedBytes = max($diskTotalBytes - $diskFreeBytes, 0);
        $diskUsedPercent = $diskTotalBytes > 0 ? round(($diskUsedBytes / $diskTotalBytes) * 100, 1) : 0.0;

        // API & Server Monitoring Telemetry
        $allRoutes = collect(Route::getRoutes()->getRoutes());
        $apiRoutes = $allRoutes->filter(fn ($r) => str_starts_with($r->uri(), 'api/'));
        $teacherApiCount = $apiRoutes->filter(fn ($r) => str_starts_with($r->uri(), 'api/teacher/'))->count();
        $studentApiCount = $apiRoutes->filter(fn ($r) => str_starts_with($r->uri(), 'api/student/'))->count();
        $guardianApiCount = $apiRoutes->filter(fn ($r) => str_starts_with($r->uri(), 'api/guardian/'))->count();

        $activeTokensCount = Schema::hasTable('personal_access_tokens')
            ? DB::table('personal_access_tokens')->count()
            : 0;

        $failedJobsCount = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->count()
            : 0;

        $lastBackup = DatabaseBackup::where('status', 'completed')->latest('id')->first();
        $recentSecurityAlerts24h = ActivityLog::where('category', 'security')
            ->whereIn('severity', ['warning', 'danger'])
            ->where('created_at', '>=', now()->subDay())
            ->count();

        $systemStatus = [
            'overall_healthy' => $dbHealthy && $cacheHealthy && ! $setting->maintenance_mode,
            'db_healthy' => $dbHealthy,
            'db_driver' => (string) DB::connection()->getDriverName(),
            'db_latency_ms' => $dbLatencyMs,
            'db_tables_count' => $dbTablesCount,
            'cache_healthy' => $cacheHealthy,
            'cache_driver' => (string) config('cache.default'),
            'queue_driver' => (string) config('queue.default'),
            'session_driver' => (string) config('session.driver'),
            'failed_jobs_count' => $failedJobsCount,
            'last_backup_at' => $lastBackup?->created_at,
            'maintenance_mode' => $setting->maintenance_mode,
        ];

        $serverMetrics = [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'environment' => (string) app()->environment(),
            'debug_mode' => (bool) config('app.debug'),
            'os' => PHP_OS_FAMILY.' ('.php_uname('s').')',
            'memory_usage_mb' => round(memory_get_usage(true) / 1048576, 2),
            'memory_peak_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
            'memory_limit' => (string) ini_get('memory_limit'),
            'disk_free_gb' => round($diskFreeBytes / 1073741824, 2),
            'disk_total_gb' => round($diskTotalBytes / 1073741824, 2),
            'disk_used_percent' => $diskUsedPercent,
            'total_api_routes' => $apiRoutes->count(),
            'teacher_api_routes' => $teacherApiCount,
            'student_api_routes' => $studentApiCount,
            'guardian_api_routes' => $guardianApiCount,
            'active_sanctum_tokens' => $activeTokensCount,
            'security_alerts_24h' => $recentSecurityAlerts24h,
            'server_time' => now()->format('d M Y, h:i:s A'),
            'timezone' => (string) config('app.timezone'),
        ];

        return view('superadmin.settings', compact(
            'tab',
            'setting',
            'appVersions',
            'systemStatus',
            'serverMetrics'
        ));
    }

    /**
     * Update eShikkha Global Platform Settings.
     */
    public function updateGlobalSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'platform_name' => ['required', 'string', 'max:255'],
            'platform_name_bn' => ['required', 'string', 'max:255'],
            'support_email' => ['required', 'email', 'max:255'],
            'support_phone' => ['required', 'string', 'max:40'],
            'helpline_hours' => ['nullable', 'string', 'max:120'],
            'official_website' => ['nullable', 'url', 'max:255'],
            'default_student_app_price' => ['required', 'integer', 'min:0', 'max:10000'],
            'default_academic_year' => ['required', 'string', 'max:20'],
            'timezone' => ['required', 'string', 'max:60'],
            'allow_institution_registration' => ['nullable', 'boolean'],
            'footer_notice' => ['nullable', 'string', 'max:500'],
        ]);

        $setting = PlatformSetting::current();
        $oldName = $setting->platform_name;
        $oldPrice = $setting->default_student_app_price;

        $setting->update([
            'platform_name' => trim($validated['platform_name']),
            'platform_name_bn' => trim($validated['platform_name_bn']),
            'support_email' => trim($validated['support_email']),
            'support_phone' => trim($validated['support_phone']),
            'helpline_hours' => trim((string) ($validated['helpline_hours'] ?? '')),
            'official_website' => filled($validated['official_website'] ?? null) ? trim((string) $validated['official_website']) : null,
            'default_student_app_price' => (int) $validated['default_student_app_price'],
            'default_academic_year' => trim($validated['default_academic_year']),
            'timezone' => trim($validated['timezone']),
            'allow_institution_registration' => $request->boolean('allow_institution_registration'),
            'footer_notice' => filled($validated['footer_notice'] ?? null) ? trim((string) $validated['footer_notice']) : null,
            'updated_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'system',
            'system.global_settings_updated',
            (Auth::user()?->name ?? 'Super Admin').' eShikkha-এর Global Settings আপডেট করেছেন।',
            $setting,
            null,
            [
                'platform_name' => ['from' => $oldName, 'to' => $setting->platform_name],
                'default_student_app_price' => ['from' => $oldPrice, 'to' => $setting->default_student_app_price],
                'allow_institution_registration' => $setting->allow_institution_registration,
            ],
            'info'
        );

        return redirect()
            ->route('super-admin.settings', ['tab' => 'global'])
            ->with('success', 'eShikkha Global Settings সফলভাবে সংরক্ষিত হয়েছে!');
    }

    /**
     * Toggle or configure Platform Maintenance Mode.
     */
    public function updateMaintenanceMode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'maintenance_mode' => ['nullable', 'boolean'],
            'maintenance_title' => ['required', 'string', 'max:255'],
            'maintenance_message' => ['nullable', 'string', 'max:2000'],
            'maintenance_ends_at' => ['nullable', 'date'],
        ]);

        $setting = PlatformSetting::current();
        $previousMode = $setting->maintenance_mode;
        $newMode = $request->boolean('maintenance_mode');

        $setting->update([
            'maintenance_mode' => $newMode,
            'maintenance_title' => trim($validated['maintenance_title']),
            'maintenance_message' => filled($validated['maintenance_message'] ?? null) ? trim((string) $validated['maintenance_message']) : null,
            'maintenance_ends_at' => filled($validated['maintenance_ends_at'] ?? null) ? Carbon::parse((string) $validated['maintenance_ends_at']) : null,
            'updated_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'system',
            $newMode ? 'system.maintenance_enabled' : 'system.maintenance_disabled',
            (Auth::user()?->name ?? 'Super Admin').($newMode ? ' প্ল্যাটফর্মে Maintenance Mode চালু করেছেন।' : ' প্ল্যাটফর্মের Maintenance Mode বন্ধ করে স্বাভাবিক করেছেন।'),
            $setting,
            null,
            [
                'maintenance_mode' => ['from' => $previousMode, 'to' => $newMode],
                'maintenance_title' => $setting->maintenance_title,
            ],
            $newMode ? 'warning' : 'success'
        );

        return redirect()
            ->route('super-admin.settings', ['tab' => 'maintenance'])
            ->with('success', $newMode ? 'Maintenance Mode চালু করা হয়েছে (Super Admin প্যানেল সচল থাকবে)।' : 'Maintenance Mode বন্ধ করা হয়েছে — প্ল্যাটফর্ম এখন সবার জন্য উন্মুক্ত।');
    }

    /**
     * Update Mobile App Version, Force Update flag, and download URLs.
     */
    public function updateAppVersion(Request $request, AppVersion $appVersion): RedirectResponse
    {
        $validated = $request->validate([
            'latest_version' => ['required', 'string', 'max:30'],
            'min_supported_version' => ['required', 'string', 'max:30'],
            'build_number' => ['required', 'integer', 'min:1', 'max:999999'],
            'force_update' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'android_download_url' => ['nullable', 'url', 'max:255'],
            'ios_download_url' => ['nullable', 'url', 'max:255'],
            'release_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldVersion = $appVersion->latest_version;
        $oldForce = $appVersion->force_update;

        $appVersion->update([
            'latest_version' => trim($validated['latest_version']),
            'min_supported_version' => trim($validated['min_supported_version']),
            'build_number' => (int) $validated['build_number'],
            'force_update' => $request->boolean('force_update'),
            'is_active' => $request->boolean('is_active'),
            'android_download_url' => filled($validated['android_download_url'] ?? null) ? trim((string) $validated['android_download_url']) : null,
            'ios_download_url' => filled($validated['ios_download_url'] ?? null) ? trim((string) $validated['ios_download_url']) : null,
            'release_notes' => filled($validated['release_notes'] ?? null) ? trim((string) $validated['release_notes']) : null,
            'updated_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'system',
            'system.app_version_updated',
            (Auth::user()?->name ?? 'Super Admin')." {$appVersion->app_name} ভার্সন {$oldVersion} থেকে {$appVersion->latest_version} (Build {$appVersion->build_number}) আপডেট করেছেন।",
            $appVersion,
            null,
            [
                'app_key' => $appVersion->app_key,
                'latest_version' => ['from' => $oldVersion, 'to' => $appVersion->latest_version],
                'force_update' => ['from' => $oldForce, 'to' => $appVersion->force_update],
                'build_number' => $appVersion->build_number,
            ],
            'info'
        );

        return redirect()
            ->route('super-admin.settings', ['tab' => 'apps'])
            ->with('success', "{$appVersion->app_name} ভার্সন ({$appVersion->latest_version}) সফলভাবে আপডেট হয়েছে!");
    }
}
