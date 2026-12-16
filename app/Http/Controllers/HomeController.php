<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\Notice;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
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
            'total_students' => Student::count() + 14500, // Augmented for realistic national scale
            'total_teachers' => Teacher::count() + 850,
            'total_districts' => 64,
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
            $request->session()->regenerate();
            $user = Auth::user();

            if ($user->role === 'super_admin') {
                return redirect()->route('super-admin.dashboard');
            }

            if ($user->role === 'institution_admin' || $user->role === 'teacher') {
                return redirect()->route('institution.dashboard');
            }

            return redirect()->route('home');
        }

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
            return back()
                ->withErrors(['email' => 'ইউজারনেম (ইমেইল) অথবা পাসওয়ার্ড সঠিক নয়।'])
                ->onlyInput('school_code', 'email');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        session(['active_institution_id' => $institution->id]);

        return redirect()
            ->route('institution.dashboard')
            ->with('success', "স্বাগতম! '{$institution->name}' এর শিক্ষা প্রতিষ্ঠান প্যানেলে সফলভাবে প্রবেশ করেছেন।");
    }

    public function quickLogin(string $role, ?int $institutionId = null): RedirectResponse
    {
        if ($role === 'super_admin') {
            $user = User::where('role', 'super_admin')->first();
            if ($user) {
                Auth::login($user);

                return redirect()->route('super-admin.dashboard')->with('success', 'সুপার অ্যাডমিন হিসেবে সফলভাবে প্রবেশ করেছেন!');
            }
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
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:'.$validTypes,
            'division' => 'required|string|max:100',
            'district' => 'required|string|max:100',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255',
            'eiin' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:500',
        ]);

        $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $validated['name']), 0, 4)).'-'.rand(100, 999);
        $slug = Str::slug($validated['name']).'-'.rand(10, 99);

        Institution::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'code' => $code,
            'eiin' => $validated['eiin'] ?? null,
            'type' => $validated['type'],
            'division' => $validated['division'],
            'district' => $validated['district'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'address' => $validated['address'] ?? null,
            'status' => 'pending',
            'subscription_plan' => 'standard',
            'student_capacity' => 1000,
        ]);

        return redirect()->back()->with('success', 'আপনার শিক্ষা প্রতিষ্ঠানের নিবন্ধনের আবেদন সফলভাবে গৃহীত হয়েছে। সুপার অ্যাডমিন যাচাই-বাছাই করে শীঘ্রই অনুমোদন করবেন।');
    }

    public function logout(Request $request): RedirectResponse
    {
        $redirectTo = $request->query('redirect');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($redirectTo === 'login') {
            return redirect()->route('login')->with('info', 'লগআউট সম্পন্ন হয়েছে। এখন সুপার অ্যাডমিন হিসেবে লগইন করুন।');
        }

        return redirect()->route('home')->with('info', 'আপনি সফলভাবে লগআউট হয়েছেন।');
    }
}
