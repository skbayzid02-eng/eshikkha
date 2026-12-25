<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\Notice;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $stats = [
            'total_institutions' => Institution::count(),
            'total_students' => Student::count(),
            'total_teachers' => Teacher::count(),
            'total_districts' => Institution::whereNotNull('district')
                ->where('district', '!=', '')
                ->distinct('district')
                ->count('district'),
            'schools_count' => Institution::where('type', 'school')->count(),
            'colleges_count' => Institution::where('type', 'college')->count(),
            'madrasahs_count' => Institution::where('type', 'madrasah')->count(),
            'universities_count' => Institution::where('type', 'university')->count(),
        ];

        $institutions = Institution::where('status', 'active')->latest()->take(8)->get();
        $notices = Notice::whereNull('institution_id')->orWhere('is_pinned', true)->latest()->take(4)->get();
        $supportedTypes = Institution::supportedTypes();

        return view('home', compact('stats', 'institutions', 'notices', 'supportedTypes'));
    }

    public function login(): View
    {
        $institutions = Institution::where('status', 'active')->get();

        return view('auth.login', compact('institutions'));
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();

            if (! $user || ! $user->isActiveAccount()) {
                ActivityLogger::record(
                    'security',
                    'auth.disabled_login_blocked',
                    "নিষ্ক্রিয় অ্যাকাউন্ট {$credentials['email']} ওয়েব লগইনের চেষ্টা করেছে।",
                    $user,
                    $user?->institution_id,
                    ['ip' => $request->ip()],
                    'warning',
                    $user
                );

                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'আপনার অ্যাকাউন্টটি বর্তমানে বন্ধ (Disabled) রয়েছে। সুপার অ্যাডমিনের সাথে যোগাযোগ করুন।',
                ])->onlyInput('email');
            }

            $request->session()->regenerate();
            $user->forceFill(['last_login_at' => now()])->save();

            ActivityLogger::record(
                'security',
                'auth.login_success',
                "{$user->name} ({$user->email}) ওয়েব পোর্টালে লগইন করেছেন।",
                $user,
                $user->institution_id,
                ['role' => $user->role, 'ip' => $request->ip()],
                'success',
                $user
            );

            if ($user->isPlatformAdmin()) {
                return redirect()->route($user->preferredSuperAdminRoute());
            }

            if ($user->role === 'institution_admin' || $user->role === 'teacher') {
                return redirect()->route('institution.dashboard');
            }

            return redirect()->route('home');
        }

        ActivityLogger::record(
            'security',
            'auth.login_failed',
            "ইমেইল {$credentials['email']} দিয়ে ওয়েব লগইন ব্যর্থ হয়েছে।",
            null,
            null,
            ['email' => $credentials['email'], 'ip' => $request->ip()],
            'warning'
        );

        return back()->withErrors([
            'email' => 'প্রদত্ত ইমেইল বা পাসওয়ার্ড সঠিক নয়।',
        ])->onlyInput('email');
    }

    public function institutionPortalLogin(?string $token = null): View
    {
        $invalidLink = false;

        if ($token !== null) {
            $validInstitution = Institution::where('portal_token', $token)
                ->where('status', 'active')
                ->exists();

            if (! $validInstitution) {
                $invalidLink = true;
            }
        }

        return view('auth.institution_portal_login', [
            'portalToken' => $token,
            'invalidLink' => $invalidLink,
        ]);
    }

    public function authenticateInstitutionPortal(Request $request, ?string $token = null): RedirectResponse
    {
        $validated = $request->validate([
            'school_code' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'school_code.required' => 'স্কুল কোড প্রদান করুন।',
            'email.required' => 'ইউজারনেম (ইমেইল) প্রদান করুন।',
            'password.required' => 'পাসওয়ার্ড প্রদান করুন।',
        ]);

        $schoolCode = trim($validated['school_code']);
        $institution = Institution::where('code', $schoolCode)->first();

        if (! $institution || $institution->status !== 'active' || ! $institution->portal_token) {
            return back()
                ->withErrors(['school_code' => 'স্কুল কোড সঠিক নয় অথবা সুপার অ্যাডমিন কর্তৃক এই প্রতিষ্ঠান এখনো সক্রিয় করা হয়নি।'])
                ->onlyInput('school_code', 'email');
        }

        if ($token !== null && ! hash_equals((string) $institution->portal_token, $token)) {
            return back()
                ->withErrors(['school_code' => 'এই অ্যাক্সেস লিংকের সাথে প্রদত্ত স্কুল কোড মেলেনি। সঠিক লিংক ও কোড ব্যবহার করুন।'])
                ->onlyInput('school_code', 'email');
        }

        $user = User::where('institution_id', $institution->id)
            ->where('email', trim($validated['email']))
            ->whereIn('role', ['institution_admin', 'teacher'])
            ->where('status', 'active')
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            ActivityLogger::record(
                'security',
                'auth.institution_login_failed',
                "প্রতিষ্ঠান '{$institution->name}' ({$institution->code})-এ {$validated['email']} দিয়ে লগইন ব্যর্থ হয়েছে।",
                $institution,
                $institution->id,
                ['email' => trim($validated['email']), 'ip' => $request->ip()],
                'warning'
            );

            return back()
                ->withErrors(['email' => 'ইউজারনেম (ইমেইল) অথবা পাসওয়ার্ড সঠিক নয়।'])
                ->onlyInput('school_code', 'email');
        }

        if (! $user->hasAnyInstitutionPermission()) {
            return back()
                ->withErrors(['email' => 'আপনার নির্ধারিত রোলটি নিষ্ক্রিয় বা কোনো মডিউলের অনুমতি নেই। প্রতিষ্ঠান প্রধানের সাথে যোগাযোগ করুন।'])
                ->onlyInput('school_code', 'email');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        session(['active_institution_id' => $institution->id]);

        ActivityLogger::record(
            'security',
            'auth.institution_login_success',
            "{$user->name} ({$user->email}) প্রতিষ্ঠান '{$institution->name}' প্যানেলে লগইন করেছেন।",
            $institution,
            $institution->id,
            ['role' => $user->role, 'school_code' => $institution->code, 'ip' => $request->ip()],
            'success',
            $user
        );

        return redirect()
            ->route('institution.dashboard')
            ->with('success', "স্বাগতম! '{$institution->name}' এর শিক্ষা প্রতিষ্ঠান প্যানেলে সফলভাবে প্রবেশ করেছেন।");
    }

    public function superAdminLogin(): View|RedirectResponse
    {
        $user = Auth::user();

        if ($user && $user->isPlatformAdmin() && $user->isActiveAccount()) {
            return redirect()->route($user->preferredSuperAdminRoute());
        }

        return view('superadmin.login');
    }

    public function authenticateSuperAdmin(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'অ্যাডমিন ইমেইল প্রদান করুন।',
            'email.email' => 'সঠিক ইমেইল ঠিকানা লিখুন।',
            'password.required' => 'পাসওয়ার্ড প্রদান করুন।',
        ]);

        $email = strtolower(trim($credentials['email']));
        $user = User::where('email', $email)->first();

        if (! $user || ! $user->isPlatformAdmin() || ! Hash::check($credentials['password'], $user->password)) {
            ActivityLogger::record(
                'security',
                'security.super_admin_login_failed',
                "Super Admin লগইন ব্যর্থ হয়েছে (ইমেইল: {$email})।",
                $user,
                null,
                [
                    'email' => $email,
                    'ip' => $request->ip(),
                    'reason' => ! $user ? 'unknown_email' : (! $user->isPlatformAdmin() ? 'non_platform_role' : 'invalid_password'),
                ],
                'warning'
            );

            return back()
                ->withErrors(['email' => 'প্রদত্ত অ্যাডমিন ইমেইল বা পাসওয়ার্ড সঠিক নয়।'])
                ->onlyInput('email');
        }

        if (! $user->isActiveAccount()) {
            ActivityLogger::record(
                'security',
                'security.disabled_account_login_blocked',
                "নিষ্ক্রিয় অ্যাডমিন অ্যাকাউন্ট {$user->email} লগইনের চেষ্টা করেছে।",
                $user,
                null,
                ['ip' => $request->ip()],
                'warning',
                $user
            );

            return back()
                ->withErrors(['email' => 'আপনার অ্যাডমিন অ্যাকাউন্টটি বর্তমানে বন্ধ (Disabled) রয়েছে। সুপার অ্যাডমিনের সাথে যোগাযোগ করুন।'])
                ->onlyInput('email');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        ActivityLogger::record(
            'security',
            'security.super_admin_login_success',
            "{$user->name} ({$user->email}) সফলভাবে Super Admin প্যানেলে লগইন করেছেন।",
            $user,
            null,
            ['ip' => $request->ip(), 'role' => $user->role],
            'success',
            $user
        );

        return redirect()->intended(route($user->preferredSuperAdminRoute()));
    }

    public function logoutSuperAdmin(Request $request): RedirectResponse
    {
        $user = Auth::user();

        if ($user) {
            ActivityLogger::record(
                'security',
                'security.super_admin_logout',
                "{$user->name} ({$user->email}) Super Admin প্যানেল থেকে নিরাপদে লগআউট করেছেন।",
                $user,
                null,
                ['ip' => $request->ip()],
                'info',
                $user
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('super-admin.login')
            ->with('success', 'আপনি নিরাপদে Super Admin প্যানেল থেকে লগআউট করেছেন।');
    }

    public function quickLogin(Request $request, string $role, ?int $institutionId = null): RedirectResponse
    {
        if ($role === 'super_admin' || ! app()->environment(['local', 'testing'])) {
            ActivityLogger::record(
                'security',
                'security.quick_login_blocked',
                "অননুমোদিত Quick Login ({$role}) প্রচেষ্টা ব্লক করা হয়েছে।",
                null,
                null,
                ['role' => $role, 'ip' => $request->ip()],
                'danger'
            );

            abort(403, 'Super Admin-এর জন্য কুইক লগইন সম্পূর্ণ বন্ধ রয়েছে। অনুমোদিত ইমেইল ও পাসওয়ার্ড দিয়ে লগইন করুন।');
        }

        if ($role === 'institution_admin') {
            $query = User::where('role', 'institution_admin');
            if ($institutionId) {
                $query->where('institution_id', $institutionId);
            }
            $user = $query->first() ?? User::where('role', 'institution_admin')->first();
            if ($user) {
                Auth::login($user);
                session(['active_institution_id' => $user->institution_id]);

                return redirect()->route('institution.dashboard')->with('success', 'প্রতিষ্ঠান প্যানেলে সফলভাবে প্রবেশ করেছেন!');
            }
        }

        if ($role === 'teacher') {
            $user = User::where('role', 'teacher')->first();
            if ($user) {
                Auth::login($user);
                session(['active_institution_id' => $user->institution_id]);

                return redirect()->route('institution.dashboard')->with('success', 'শিক্ষক প্যানেলে সফলভাবে প্রবেশ করেছেন!');
            }
        }

        return redirect()->route('home');
    }

    public function registerInstitution(Request $request): RedirectResponse
    {
        $validTypes = implode(',', Institution::validTypes());
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:'.$validTypes],
            'division' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:255'],
            'eiin' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'registration_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);

        do {
            $code = (string) random_int(1000, 9999);
        } while (Institution::where('code', $code)->exists());

        $slugBase = Str::slug($validated['name']) ?: 'institution';
        $slug = $slugBase.'-'.$code;

        $documentsPath = null;
        $documentsOriginalName = null;
        if ($request->hasFile('registration_document')) {
            $file = $request->file('registration_document');
            $documentsPath = $file->store('institution-documents');
            $documentsOriginalName = $file->getClientOriginalName();
        }

        $institution = Institution::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'code' => $code,
            'portal_token' => null,
            'eiin' => $validated['eiin'] ? trim($validated['eiin']) : null,
            'type' => $validated['type'],
            'division' => $validated['division'],
            'district' => $validated['district'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'address' => $validated['address'] ?? null,
            'documents_path' => $documentsPath,
            'documents_original_name' => $documentsOriginalName,
            'status' => 'pending',
            'student_app_enabled' => false,
            'student_app_price_per_device' => 100,
            'subscription_plan' => 'free',
            'student_capacity' => 10000,
        ]);

        ActivityLogger::record(
            'approval',
            'institution.applied',
            "নতুন শিক্ষা প্রতিষ্ঠান '{$institution->name}' ({$institution->district}) নিবন্ধনের আবেদন জমা দিয়েছে।",
            $institution,
            $institution->id,
            [
                'code' => $institution->code,
                'eiin' => $institution->eiin,
                'division' => $institution->division,
                'district' => $institution->district,
            ],
            'info'
        );

        return redirect()->back()->with('success', 'আপনার শিক্ষা প্রতিষ্ঠানের নিবন্ধনের আবেদন সফলভাবে গৃহীত হয়েছে। সুপার অ্যাডমিন কাগজপত্র, EIIN ও কোড যাচাই করে অনুমোদন করবেন।');
    }

    public function logout(Request $request): RedirectResponse
    {
        $redirectTo = $request->query('redirect');
        $user = Auth::user();

        if ($user) {
            ActivityLogger::record(
                'security',
                'auth.logout',
                "{$user->name} ({$user->email}) লগআউট করেছেন।",
                $user,
                $user->institution_id,
                ['role' => $user->role, 'ip' => $request->ip()],
                'info',
                $user
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($redirectTo === 'login') {
            return redirect()->route('login')->with('info', 'লগআউট সম্পন্ন হয়েছে। এখন সুপার অ্যাডমিন হিসেবে লগইন করুন।');
        }

        return redirect()->route('home')->with('info', 'আপনি সফলভাবে লগআউট হয়েছেন।');
    }
}
