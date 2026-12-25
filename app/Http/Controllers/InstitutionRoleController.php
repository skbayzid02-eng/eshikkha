<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\InstitutionRole;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InstitutionRoleController extends Controller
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
     * Institution Panel: Role & Permission Management Dashboard.
     */
    public function index(Request $request): View
    {
        $institution = $this->getActiveInstitution();
        $activeYear = $this->getActiveAcademicYear($institution);
        $allInstitutions = Institution::orderBy('name')->get();
        $allAcademicYears = $institution->academicYears()->orderByDesc('is_current')->orderByDesc('id')->get();

        // Ensure all 6 standard institutional roles exist for this institution
        InstitutionRole::ensureDefaultsForInstitution($institution);

        $activeTab = (string) $request->query('tab', 'roles');
        if (! in_array($activeTab, ['roles', 'users', 'matrix'], true)) {
            $activeTab = 'roles';
        }

        $roles = $institution->institutionRoles()
            ->withCount('users')
            ->orderByDesc('is_system_role')
            ->orderBy('id')
            ->get();

        $staffUsers = User::where('institution_id', $institution->id)
            ->whereIn('role', ['institution_admin', 'teacher'])
            ->with('institutionRole')
            ->orderBy('name')
            ->get();

        $permissionCatalog = InstitutionRole::permissionCatalog();

        $stats = [
            'total_roles' => $roles->count(),
            'system_roles' => $roles->where('is_system_role', true)->count(),
            'custom_roles' => $roles->where('is_system_role', false)->count(),
            'total_staff_users' => $staffUsers->count(),
            'assigned_users' => $staffUsers->whereNotNull('institution_role_id')->count(),
            'total_permissions' => count($permissionCatalog),
        ];

        return view('institution.roles', compact(
            'institution',
            'allInstitutions',
            'activeYear',
            'allAcademicYears',
            'activeTab',
            'roles',
            'staffUsers',
            'permissionCatalog',
            'stats'
        ));
    }

    /**
     * Create a new custom Institution Role.
     */
    public function storeRole(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        $validKeys = array_keys(InstitutionRole::permissionCatalog());

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:500',
            'permissions' => 'nullable|array',
            'permissions.*' => ['string', Rule::in($validKeys)],
        ]);

        $slug = Str::slug($validated['name'], '_');
        if ($slug === '') {
            $slug = 'role_'.strtolower(Str::random(6));
        }

        $baseSlug = $slug;
        $counter = 1;
        while ($institution->institutionRoles()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'_'.$counter++;
        }

        $role = InstitutionRole::create([
            'institution_id' => $institution->id,
            'slug' => $slug,
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'permissions' => array_values(array_unique($validated['permissions'] ?? [])),
            'is_system_role' => false,
            'is_active' => true,
        ]);

        ActivityLogger::record(
            'rbac',
            'institution_role.created',
            "নতুন রোল '{$role->name}' তৈরি করা হয়েছে (".count($role->permissions ?? []).'টি পারমিশন)।',
            $role,
            $institution->id,
            ['slug' => $role->slug, 'permissions' => $role->permissions],
            'success'
        );

        return redirect()
            ->route('institution.roles', ['tab' => 'roles'])
            ->with('success', "নতুন রোল '{$role->name}' সফলভাবে তৈরি করা হয়েছে।");
    }

    /**
     * Update a Role's Name, Description, Active State & Permissions.
     */
    public function updateRole(Request $request, InstitutionRole $institutionRole): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($institutionRole->institution_id !== $institution->id) {
            abort(404);
        }

        $validKeys = array_keys(InstitutionRole::permissionCatalog());

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:500',
            'permissions' => 'nullable|array',
            'permissions.*' => ['string', Rule::in($validKeys)],
            'is_active' => 'nullable|boolean',
        ]);

        $permissions = array_values(array_unique($validated['permissions'] ?? []));

        $institutionRole->update([
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? $institutionRole->description,
            'permissions' => $permissions,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $institutionRole->is_active,
        ]);

        // Flush permission cache for all users assigned to this role
        $affectedUserIds = $institutionRole->users()->pluck('id');
        foreach ($affectedUserIds as $affectedUserId) {
            Cache::forget("institution_user_permissions:{$affectedUserId}");
        }

        ActivityLogger::record(
            'rbac',
            'institution_role.updated',
            "রোল '{$institutionRole->name}' এর পারমিশন হালনাগাদ করা হয়েছে (".count($permissions).'টি পারমিশন)।',
            $institutionRole,
            $institution->id,
            ['permissions' => $permissions],
            'info'
        );

        return redirect()
            ->route('institution.roles', ['tab' => 'roles'])
            ->with('success', "রোল '{$institutionRole->name}' এর পারমিশন সফলভাবে হালনাগাদ হয়েছে।");
    }

    /**
     * Delete a custom Institution Role (system roles are protected).
     */
    public function destroyRole(InstitutionRole $institutionRole): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ($institutionRole->institution_id !== $institution->id) {
            abort(404);
        }

        if ($institutionRole->is_system_role) {
            return back()->with('error', 'প্রাতিষ্ঠানিক ডিফল্ট রোল মুছে ফেলা যাবে না — প্রয়োজনে পারমিশন পরিবর্তন করুন।');
        }

        $name = $institutionRole->name;
        $institutionRole->delete();

        return redirect()
            ->route('institution.roles', ['tab' => 'roles'])
            ->with('success', "কাস্টম রোল '{$name}' মুছে ফেলা হয়েছে।");
    }

    /**
     * Create a new Institution Staff Account and assign an Institution Role.
     */
    public function storeStaffUser(Request $request): RedirectResponse
    {
        $institution = $this->getActiveInstitution();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:6|max:100',
            'institution_role_id' => 'required|integer|exists:institution_roles,id',
            'department' => 'nullable|string|max:100',
        ]);

        $instRole = $institution->institutionRoles()->findOrFail($validated['institution_role_id']);
        $baseRole = $instRole->slug === 'teacher' ? 'teacher' : 'institution_admin';

        $user = User::create([
            'institution_id' => $institution->id,
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'role' => $baseRole,
            'institution_role_id' => $instRole->id,
            'admin_role_title' => $instRole->name,
            'department' => $validated['department'] ?? null,
            'status' => 'active',
            'created_by_user_id' => Auth::id(),
        ]);

        ActivityLogger::record(
            'rbac',
            'institution_user.created',
            "নতুন স্টাফ ইউজার '{$user->name}' ({$instRole->name}) তৈরি করা হয়েছে।",
            $user,
            $institution->id,
            ['role' => $instRole->slug, 'email' => $user->email],
            'success'
        );

        return redirect()
            ->route('institution.roles', ['tab' => 'users'])
            ->with('success', "স্টাফ ইউজার '{$user->name}' ({$instRole->name}) সফলভাবে তৈরি করা হয়েছে।");
    }

    /**
     * Assign or update an existing Institution Staff User's Role & Status.
     */
    public function assignUserRole(Request $request, User $user): RedirectResponse
    {
        $institution = $this->getActiveInstitution();
        if ((int) $user->institution_id !== (int) $institution->id || $user->isPlatformAdmin()) {
            abort(404);
        }

        $validated = $request->validate([
            'institution_role_id' => 'required|integer|exists:institution_roles,id',
            'status' => 'nullable|in:active,inactive',
        ]);

        $instRole = $institution->institutionRoles()->findOrFail($validated['institution_role_id']);

        $user->update([
            'institution_role_id' => $instRole->id,
            'admin_role_title' => $instRole->name,
            'status' => $validated['status'] ?? $user->status ?? 'active',
        ]);

        Cache::forget("institution_user_permissions:{$user->id}");

        if ($user->status !== 'active' && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        ActivityLogger::record(
            'rbac',
            'institution_user.role_updated',
            "'{$user->name}' এর রোল '{$instRole->name}' নির্ধারণ করা হয়েছে।",
            $user,
            $institution->id,
            ['role_slug' => $instRole->slug],
            'info'
        );

        return redirect()
            ->route('institution.roles', ['tab' => 'users'])
            ->with('success', "'{$user->name}' কে '{$instRole->name}' রোলে নিযুক্ত করা হয়েছে।");
    }
}
