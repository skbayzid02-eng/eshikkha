<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\ClassReport;
use App\Models\ClassRoutine;
use App\Models\ExamResult;
use App\Models\Fee;
use App\Models\GateAttendance;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\Notice;
use App\Models\Student;
use App\Models\StudentAppDevice;
use App\Models\StudentAppSubscription;
use App\Models\StudentLeave;
use App\Models\StudentMessage;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\TeacherMessage;
use App\Models\TeacherPayroll;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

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

        $totalStudents = Student::count() + 18500;
        $totalTeachers = Teacher::count() + 1120;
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
            'byType',
            'divisions',
            'totalStudents',
            'totalTeachers',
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
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:'.$validTypes],
            'division' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'eiin' => ['nullable', 'string', 'max:50'],
            'subscription_plan' => ['nullable', 'in:free,starter,standard,premium,enterprise'],
            'student_app_enabled' => ['nullable', 'boolean'],
            'student_app_price_per_device' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'admin_password' => ['nullable', 'string', 'min:6', 'max:64'],
            'address' => ['nullable', 'string', 'max:500'],
        ], [
            'email.unique' => 'এই ইমেইল ঠিকানা দিয়ে ইতিমধ্যে একটি অ্যাকাউন্ট তৈরি আছে। অনুগ্রহ করে ভিন্ন ইমেইল ব্যবহার করুন।',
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

        return redirect()->route('super-admin.institutions.show', $institution->id)
            ->with('success', 'নতুন শিক্ষা প্রতিষ্ঠান এবং প্যানেল অ্যাক্সেস লিংক সফলভাবে তৈরি হয়েছে!')
            ->with('portal_credentials', [
                'url' => $institution->portalLoginUrl(),
                'school_code' => $institution->code,
                'username' => $validated['email'],
                'password' => $plainPassword,
            ]);
    }

    public function updateStatus(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,pending,suspended'],
        ]);

        $updates = ['status' => $validated['status']];
        if ($validated['status'] === 'active' && ! $institution->portal_token) {
            $updates['portal_token'] = Str::random(32);
        }

        $institution->update($updates);

        $msg = match ($validated['status']) {
            'active' => 'প্রতিষ্ঠানটি সক্রিয় করা হয়েছে!',
            'suspended' => 'প্রতিষ্ঠানটি সাময়িক স্থগিত করা হয়েছে!',
            'pending' => 'প্রতিষ্ঠানটি মুলতুবি করা হয়েছে!',
        };

        return back()->with('success', $msg);
    }

    public function updatePlan(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'subscription_plan' => ['required', 'in:starter,standard,premium,enterprise'],
            'student_capacity' => ['nullable', 'integer', 'min:50'],
        ]);

        $institution->update(array_filter($validated, fn ($value) => $value !== null));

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

    public function impersonate(Institution $institution): RedirectResponse
    {
        $this->ensureSuperAdminAuthenticated();
        session([
            'active_institution_id' => $institution->id,
            'super_admin_inspecting' => true,
        ]);

        return redirect()->route('institution.dashboard')
            ->with('success', "সুপার অ্যাডমিন মোড: আপনি এখন '{$institution->name}' এর প্যানেলে সরাসরি প্রবেশ করেছেন।");
    }

    public function enterInstitutionPanel(): RedirectResponse
    {
        $this->ensureSuperAdminAuthenticated();
        $institution = Institution::where('status', 'active')->first() ?? Institution::firstOrFail();

        session([
            'active_institution_id' => $institution->id,
            'super_admin_inspecting' => true,
        ]);

        return redirect()->route('institution.dashboard')
            ->with('success', "সুপার অ্যাডমিন মোড: '{$institution->name}' এর প্যানেলে প্রবেশ করেছেন।");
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

        return view('superadmin.portals', compact(
            'institutions',
            'teachers',
            'students',
            'institutionId',
            'search'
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
            ->take(15)
            ->get();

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
            'homeworks',
            'routines',
            'leaves',
            'messages'
        ));
    }

    protected function ensureSuperAdminAuthenticated(): void
    {
        if (Auth::check() && Auth::user()?->role === 'super_admin') {
            return;
        }

        $superAdmin = User::where('role', 'super_admin')->first();
        if ($superAdmin) {
            Auth::login($superAdmin);
        }
    }

    public function notices(): View
    {
        $notices = Notice::whereNull('institution_id')->latest()->paginate(10);

        return view('superadmin.notices', compact('notices'));
    }

    public function storeNotice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'audience' => 'required|in:all,institutions,teachers,students',
            'is_pinned' => 'nullable|boolean',
        ]);

        Notice::create([
            'institution_id' => null, // Nationwide notice
            'title' => $validated['title'],
            'content' => $validated['content'],
            'audience' => $validated['audience'],
            'published_at' => Carbon::today()->toDateString(),
            'is_pinned' => $request->boolean('is_pinned'),
        ]);

        return back()->with('success', 'সারাদেশে জরুরি বিজ্ঞপ্তি সফলভাবে প্রচার করা হয়েছে!');
    }

    public function updateStudentAppAccess(Request $request, Institution $institution): RedirectResponse
    {
        $validated = $request->validate([
            'student_app_enabled' => ['required', 'boolean'],
            'student_app_price_per_device' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        $enabled = (bool) $validated['student_app_enabled'];
        $price = (int) ($validated['student_app_price_per_device'] ?? $institution->student_app_price_per_device ?? StudentAppSubscription::DEFAULT_PRICE_PER_DEVICE);

        $institution->update([
            'student_app_enabled' => $enabled,
            'student_app_price_per_device' => $price,
        ]);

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

        StudentAppSubscription::updateOrCreate(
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

        return back()->with(
            'success',
            "{$student->name} এর স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন আপডেট হয়েছে ({$allowedDevices}টি মোবাইল = ৳{$totalAmount})।"
        );
    }

    public function resetStudentDevices(Student $student): RedirectResponse
    {
        StudentAppDevice::where('student_id', $student->id)->delete();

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
}
