<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'institution_id',
    'name',
    'email',
    'password',
    'must_change_password',
    'password_changed_at',
    'role',
    'institution_role_id',
    'employee_code',
    'admin_role_title',
    'department',
    'admin_permissions',
    'phone',
    'avatar',
    'status',
    'preferred_locale',
    'created_by_user_id',
    'last_login_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Roles permitted to enter the Super Admin command center.
     *
     * @var list<string>
     */
    public const PLATFORM_ADMIN_ROLES = [
        'super_admin',
        'platform_admin',
        'super_admin_staff',
    ];

    /**
     * Granular Super Admin panel permissions catalog.
     *
     * @return array<string, array{label: string, description: string, icon: string}>
     */
    public static function adminPermissionCatalog(): array
    {
        return [
            'view_dashboard' => [
                'label' => 'ন্যাশনাল ড্যাশবোর্ড',
                'description' => 'সারাদেশের পরিসংখ্যান, KPI ও ওভারভিউ দেখা',
                'icon' => 'fa-chart-pie',
            ],
            'global_search' => [
                'label' => 'গ্লোবাল সার্চ',
                'description' => 'প্রতিষ্ঠান, শিক্ষক, শিক্ষার্থী, অভিভাবক ও EIIN/ID সার্চ করা',
                'icon' => 'fa-magnifying-glass',
            ],
            'manage_institutions' => [
                'label' => 'প্রতিষ্ঠান ব্যবস্থাপনা',
                'description' => 'নতুন প্রতিষ্ঠান তৈরি, তালিকা দেখা, স্ট্যাটাস ও অ্যাক্সেস লিংক রিজেনারেট করা',
                'icon' => 'fa-building-columns',
            ],
            'approve_institutions' => [
                'label' => 'আবেদন অনুমোদন ও যাচাই',
                'description' => 'নতুন প্রতিষ্ঠানের আবেদন দেখা, কাগজপত্র/EIIN/কোড যাচাই, অনুমোদন ও বাতিল করা',
                'icon' => 'fa-clipboard-check',
            ],
            'inspect_portals' => [
                'label' => 'সকল পোর্টাল পরিদর্শন (Read-Only)',
                'description' => 'প্রতিষ্ঠান প্যানেল, শিক্ষক অ্যাপ ও স্টুডেন্ট অ্যাপ ভিউ পর্যবেক্ষণ করা (কোনো পরিবর্তন ছাড়া)',
                'icon' => 'fa-eye',
            ],
            'special_institution_access' => [
                'label' => 'প্রতিষ্ঠান প্যানেলে বিশেষ পরিবর্তন অ্যাক্সেস',
                'description' => 'সুনির্দিষ্ট কারণ ও নির্দিষ্ট মেয়াদসহ প্রতিষ্ঠান প্যানেলে জরুরি পরিবর্তন (Special Write Access) ও সেশন বাতিল করার ক্ষমতা',
                'icon' => 'fa-key',
            ],
            'manage_subscriptions' => [
                'label' => 'স্টুডেন্ট অ্যাপ সাবস্ক্রিপশন',
                'description' => 'স্টুডেন্ট অ্যাপ অনুমোদন, ডিভাইস লিমিট (৳১০০/মোবাইল) ও রিসেট নিয়ন্ত্রণ করা',
                'icon' => 'fa-mobile-screen-button',
            ],
            'manage_finances' => [
                'label' => 'ফাইন্যান্সিয়াল ম্যানেজমেন্ট',
                'description' => 'প্রতিষ্ঠান ও শিক্ষার্থী সাবস্ক্রিপশন হিসাব, পেমেন্ট যাচাই, মাসিক/বার্ষিক আয়, বকেয়া, রিফান্ড ও লেনদেন ইতিহাস',
                'icon' => 'fa-sack-dollar',
            ],
            'manage_notices' => [
                'label' => 'ন্যাশনাল কমিউনিকেশন',
                'description' => 'বিভাগ/জেলা/প্রতিষ্ঠানভিত্তিক Push, SMS ও Email নোটিশ পাঠানো ও রিপোর্ট দেখা',
                'icon' => 'fa-bullhorn',
            ],
            'manage_complaints' => [
                'label' => 'Complaint & Support Center',
                'description' => 'প্রতিষ্ঠান, শিক্ষক, শিক্ষার্থী ও অভিভাবকের অভিযোগ গ্রহণ, স্ট্যাটাস পর্যবেক্ষণ, সমাধান ও ইতিহাস সংরক্ষণ',
                'icon' => 'fa-headset',
            ],
            'manage_admins' => [
                'label' => 'Admin ও কর্মী ব্যবস্থাপনা',
                'description' => 'নতুন অ্যাডমিন/কর্মী তৈরি, Role ও Permission নির্ধারণ এবং অ্যাকাউন্ট চালু/বন্ধ করা',
                'icon' => 'fa-users-gear',
            ],
            'view_monitoring' => [
                'label' => 'অ্যাক্টিভিটি ও মনিটরিং',
                'description' => 'প্রতিষ্ঠান সক্রিয় হওয়ার সময়, শিক্ষক-শিক্ষার্থী বৃদ্ধি, কার্যক্রম পর্যবেক্ষণ ও অ্যাডমিন অডিট লগ দেখা',
                'icon' => 'fa-wave-square',
            ],
            'view_reports' => [
                'label' => 'National Statistics & Reports',
                'description' => 'মোট প্রতিষ্ঠান, শিক্ষার্থী, শিক্ষক, বিভাগ/জেলা, সরকারি-বেসরকারি, মাসিক/বার্ষিক রিপোর্ট ও Excel/PDF ডাউনলোড',
                'icon' => 'fa-chart-line',
            ],
            'manage_backups' => [
                'label' => 'Backup & Restore System',
                'description' => 'Database Backup তৈরি, স্বয়ংক্রিয় ব্যাকআপ সময়সূচি, রিস্টোর এবং ব্যাকআপ ইতিহাস পরিচালনা',
                'icon' => 'fa-database',
            ],
            'manage_settings' => [
                'label' => 'System Settings & App Management',
                'description' => 'eShikkha গ্লোবাল সেটিংস, অ্যাপ ভার্সন ম্যানেজমেন্ট, মেইনটেন্যান্স মোড, সিস্টেম স্ট্যাটাস ও API/সার্ভার মনিটরিং',
                'icon' => 'fa-sliders',
            ],
        ];
    }

    /**
     * Quick role templates for assigning Admin & Staff permissions.
     *
     * @return array<string, array{label: string, role: string, title: string, department: string, permissions: list<string>}>
     */
    public static function adminRolePresets(): array
    {
        $allPermissions = array_keys(self::adminPermissionCatalog());

        return [
            'full_admin' => [
                'label' => 'Full Admin (সব অনুমতি)',
                'role' => 'platform_admin',
                'title' => 'Platform Admin',
                'department' => 'Administration',
                'permissions' => $allPermissions,
            ],
            'approval_officer' => [
                'label' => 'Approval Officer (আবেদন যাচাই)',
                'role' => 'super_admin_staff',
                'title' => 'Institution Approval Officer',
                'department' => 'Verification & Compliance',
                'permissions' => ['view_dashboard', 'global_search', 'approve_institutions'],
            ],
            'institution_manager' => [
                'label' => 'Institution Manager (প্রতিষ্ঠান)',
                'role' => 'platform_admin',
                'title' => 'Institution Operations Admin',
                'department' => 'Institution Operations',
                'permissions' => ['view_dashboard', 'global_search', 'manage_institutions', 'inspect_portals', 'view_monitoring', 'view_reports'],
            ],
            'billing_officer' => [
                'label' => 'Subscription Officer (সাবস্ক্রিপশন)',
                'role' => 'super_admin_staff',
                'title' => 'Subscription & Billing Executive',
                'department' => 'Accounts & Billing',
                'permissions' => ['view_dashboard', 'global_search', 'manage_subscriptions', 'manage_finances', 'view_reports'],
            ],
            'communication_officer' => [
                'label' => 'Communication Officer (নোটিশ)',
                'role' => 'super_admin_staff',
                'title' => 'National Communication Officer',
                'department' => 'Communication & PR',
                'permissions' => ['view_dashboard', 'global_search', 'manage_notices'],
            ],
            'support_staff' => [
                'label' => 'Support Staff (পরিদর্শন ও সহায়তা)',
                'role' => 'super_admin_staff',
                'title' => 'Technical Support Executive',
                'department' => 'Support Desk',
                'permissions' => ['view_dashboard', 'global_search', 'inspect_portals', 'manage_complaints', 'view_monitoring'],
            ],
        ];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'admin_permissions' => 'array',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Generate a cryptographically random temporary password for newly created accounts.
     */
    public static function generateTemporaryPassword(int $length = 10): string
    {
        return Str::password($length, letters: true, numbers: true, symbols: false, spaces: false);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by_user_id');
    }

    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function guardianStudents(): HasMany
    {
        return $this->hasMany(GuardianStudent::class, 'guardian_user_id');
    }

    public function children(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'guardian_students', 'guardian_user_id', 'student_id')
            ->withPivot(['relationship', 'status', 'verification_otp', 'verified_at'])
            ->withTimestamps();
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isPlatformAdmin(): bool
    {
        return in_array($this->role, self::PLATFORM_ADMIN_ROLES, true);
    }

    public function isActiveAccount(): bool
    {
        return $this->status === 'active';
    }

    public function hasAdminPermission(string $permission): bool
    {
        if (! $this->isPlatformAdmin() || ! $this->isActiveAccount()) {
            return false;
        }

        if ($this->role === 'super_admin') {
            return true;
        }

        $permissions = is_array($this->admin_permissions) ? $this->admin_permissions : [];

        return in_array($permission, $permissions, true);
    }

    /**
     * @return list<string>
     */
    public function grantedAdminPermissions(): array
    {
        if ($this->role === 'super_admin') {
            return array_keys(self::adminPermissionCatalog());
        }

        $valid = array_keys(self::adminPermissionCatalog());
        $assigned = is_array($this->admin_permissions) ? $this->admin_permissions : [];

        return array_values(array_intersect($valid, $assigned));
    }

    public function preferredSuperAdminRoute(): string
    {
        $map = [
            'view_dashboard' => 'super-admin.dashboard',
            'approve_institutions' => 'super-admin.approvals',
            'manage_institutions' => 'super-admin.institutions',
            'global_search' => 'super-admin.search',
            'inspect_portals' => 'super-admin.portals',
            'manage_subscriptions' => 'super-admin.subscriptions',
            'manage_finances' => 'super-admin.finance',
            'manage_notices' => 'super-admin.notices',
            'manage_complaints' => 'super-admin.complaints',
            'view_monitoring' => 'super-admin.monitoring',
            'view_reports' => 'super-admin.reports',
            'manage_backups' => 'super-admin.backups',
            'manage_settings' => 'super-admin.settings',
            'manage_admins' => 'super-admin.admins',
        ];

        foreach ($map as $permission => $routeName) {
            if ($this->hasAdminPermission($permission)) {
                return $routeName;
            }
        }

        return 'super-admin.dashboard';
    }

    public function adminRoleBadgeLabel(): string
    {
        return match ($this->role) {
            'super_admin' => 'Root Super Admin',
            'platform_admin' => 'Admin Account',
            'super_admin_staff' => 'Super Admin কর্মী',
            default => ucfirst(str_replace('_', ' ', (string) $this->role)),
        };
    }

    public function isInstitutionAdmin(): bool
    {
        return $this->role === 'institution_admin';
    }

    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    public function isGuardian(): bool
    {
        return $this->role === 'guardian';
    }

    public function institutionRole(): BelongsTo
    {
        return $this->belongsTo(InstitutionRole::class, 'institution_role_id');
    }

    /**
     * Determine whether the user may use a given Institution Panel permission.
     *
     * - Platform admins are governed by EnsureInstitutionPortalAccess (read-only / special access).
     * - Users with an assigned Institution Role get exactly that role's permissions,
     *   provided the role is active and belongs to the user's own institution.
     * - Primary institution admins without an assigned role keep full access.
     * - Legacy teachers without an assigned role fall back to the default "teacher" preset.
     */
    public function hasInstitutionPermission(string $permission): bool
    {
        if ($this->isPlatformAdmin()) {
            return true;
        }

        if ($this->status !== null && $this->status !== 'active') {
            return false;
        }

        if ($this->institution_role_id) {
            $institutionRole = $this->institutionRole;

            if (! $institutionRole || (int) $institutionRole->institution_id !== (int) $this->institution_id) {
                return false;
            }

            return $institutionRole->hasPermission($permission);
        }

        if ($this->role === 'institution_admin') {
            return true;
        }

        if ($this->role === 'teacher') {
            return in_array($permission, InstitutionRole::defaultPermissionsFor('teacher'), true);
        }

        return false;
    }

    /**
     * Determine whether the user holds at least one active Institution Panel permission.
     */
    public function hasAnyInstitutionPermission(): bool
    {
        if ($this->isPlatformAdmin()) {
            return true;
        }

        if ($this->status !== null && $this->status !== 'active') {
            return false;
        }

        if ($this->institution_role_id) {
            $institutionRole = $this->institutionRole;

            if (! $institutionRole
                || ! $institutionRole->is_active
                || (int) $institutionRole->institution_id !== (int) $this->institution_id) {
                return false;
            }

            return ! empty($institutionRole->permissions);
        }

        return in_array($this->role, ['institution_admin', 'teacher'], true);
    }
}
