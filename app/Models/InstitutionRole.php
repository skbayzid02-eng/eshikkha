<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstitutionRole extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'slug',
        'name',
        'description',
        'permissions',
        'is_system_role',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_system_role' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (self $role): void {
            $changed = $role->getChanges();
            unset($changed['updated_at']);
            if ($changed === []) {
                return;
            }

            $old = array_intersect_key($role->getOriginal(), $changed);
            ActivityLogger::recordAudit(
                category: 'admin',
                action: 'staff_permission_changed',
                description: "Institution role '{$role->name}' permissions/settings updated.",
                subject: $role,
                institutionId: (int) $role->institution_id,
                oldData: $old,
                newData: $changed,
                referenceId: "ROLE-{$role->id}"
            );
        });
    }

    /**
     * Granular institution panel permission catalog.
     *
     * @return array<string, array{label: string, group: string}>
     */
    public static function permissionCatalog(): array
    {
        return [
            'manage_students' => ['label' => 'শিক্ষার্থী তালিকা ও এনরোলমেন্ট', 'group' => 'একাডেমিক'],
            'manage_admissions' => ['label' => 'ভর্তি ব্যবস্থাপনা ও অনুমোদন', 'group' => 'একাডেমিক'],
            'manage_teachers' => ['label' => 'শিক্ষক ও স্টাফ ব্যবস্থাপনা', 'group' => 'প্রশাসন'],
            'manage_attendance' => ['label' => 'দৈনিক ও QR হাজিরা', 'group' => 'একাডেমিক'],
            'manage_exams_results' => ['label' => 'পরীক্ষা, মার্কশিট ও রেজাল্ট ইঞ্জিন', 'group' => 'একাডেমিক'],
            'edit_published_results' => ['label' => 'প্রকাশিত ফলাফল সংশোধন (Published Result Edit)', 'group' => 'একাডেমিক'],
            'manage_fees_accounts' => ['label' => 'ফি আদায় ও অ্যাকাউন্টস লেজার', 'group' => 'হিসাব'],
            'manage_payroll' => ['label' => 'শিক্ষক ও স্টাফ বেতন (Payroll)', 'group' => 'হিসাব'],
            'manage_leaves' => ['label' => 'শিক্ষক ও শিক্ষার্থী ছুটি অনুমোদন', 'group' => 'প্রশাসন'],
            'manage_library' => ['label' => 'গ্রন্থাগার (Library) ব্যবস্থাপনা', 'group' => 'অপারেশন'],
            'manage_transport' => ['label' => 'পরিবহন (Transport) ব্যবস্থাপনা', 'group' => 'অপারেশন'],
            'manage_inventory' => ['label' => 'ইনভেন্টরি ও স্টোর ব্যবস্থাপনা', 'group' => 'অপারেশন'],
            'adjust_inventory_stock' => ['label' => 'ইনভেন্টরি স্টক সমন্বয় (Stock Adjustment)', 'group' => 'অপারেশন'],
            'manage_calendar_notices' => ['label' => 'শিক্ষাপঞ্জি, ছুটি ও নোটিশ', 'group' => 'প্রশাসন'],
            'manage_documents' => ['label' => 'নিরাপদ ডকুমেন্ট ভল্ট', 'group' => 'প্রশাসন'],
            'view_confidential_documents' => ['label' => 'গোপনীয় ডকুমেন্ট অ্যাক্সেস (Confidential Vault)', 'group' => 'প্রশাসন'],
            'view_reports' => ['label' => 'উন্নত রিপোর্ট (Excel ও PDF)', 'group' => 'রিপোর্ট'],
            'manage_roles_permissions' => ['label' => 'রোল ও পারমিশন ব্যবস্থাপনা', 'group' => 'প্রশাসন'],
        ];
    }

    /**
     * The 6 standard institutional roles with sensible default permissions.
     *
     * @return list<array{slug: string, name: string, description: string, permissions: list<string>}>
     */
    public static function defaultRolePresets(): array
    {
        $allKeys = array_keys(self::permissionCatalog());

        return [
            [
                'slug' => 'head_teacher',
                'name' => 'প্রধান শিক্ষক',
                'description' => 'প্রতিষ্ঠানের সর্বোচ্চ প্রশাসনিক ও একাডেমিক নিয়ন্ত্রণ — সকল মডিউল ও রোল পারমিশন।',
                'permissions' => $allKeys,
            ],
            [
                'slug' => 'assistant_head_teacher',
                'name' => 'সহকারী প্রধান শিক্ষক',
                'description' => 'একাডেমিক তদারকি, ভর্তি, হাজিরা, পরীক্ষা, ছুটি অনুমোদন, শিক্ষাপঞ্জি ও রিপোর্ট।',
                'permissions' => [
                    'manage_students', 'manage_admissions', 'manage_teachers', 'manage_attendance',
                    'manage_exams_results', 'manage_leaves', 'manage_calendar_notices', 'manage_documents', 'view_reports',
                ],
            ],
            [
                'slug' => 'office_admin',
                'name' => 'অফিস অ্যাডমিন',
                'description' => 'ভর্তি আবেদন, শিক্ষার্থী তথ্য, ডকুমেন্ট ভল্ট, নোটিশ, লাইব্রেরি, পরিবহন ও স্টোর পরিচালনা।',
                'permissions' => [
                    'manage_students', 'manage_admissions', 'manage_calendar_notices',
                    'manage_documents', 'manage_library', 'manage_transport', 'manage_inventory',
                ],
            ],
            [
                'slug' => 'accountant',
                'name' => 'হিসাবরক্ষক',
                'description' => 'শিক্ষার্থী ফি আদায়, আয়-ব্যয় লেজার, শিক্ষক পে-রোল, পরিবহন ফি ও আর্থিক রিপোর্ট।',
                'permissions' => [
                    'manage_fees_accounts', 'manage_payroll', 'manage_transport', 'manage_inventory', 'view_reports',
                ],
            ],
            [
                'slug' => 'teacher',
                'name' => 'শিক্ষক',
                'description' => 'শ্রেণি হাজিরা, পরীক্ষা ও নম্বর এন্ট্রি, শিক্ষার্থী ছুটি ও শিক্ষাপঞ্জি।',
                'permissions' => [
                    'manage_attendance', 'manage_exams_results', 'manage_leaves', 'manage_calendar_notices',
                ],
            ],
            [
                'slug' => 'other_staff',
                'name' => 'অন্যান্য কর্মচারী',
                'description' => 'লাইব্রেরিয়ান, ট্রান্সপোর্ট সুপারভাইজার ও স্টোর কিপারদের নির্ধারিত কার্যক্রম।',
                'permissions' => [
                    'manage_library', 'manage_transport', 'manage_inventory',
                ],
            ],
        ];
    }

    /**
     * Default permission keys of a standard role preset.
     *
     * @return list<string>
     */
    public static function defaultPermissionsFor(string $slug): array
    {
        foreach (self::defaultRolePresets() as $preset) {
            if ($preset['slug'] === $slug) {
                return $preset['permissions'];
            }
        }

        return [];
    }

    public static function ensureDefaultsForInstitution(Institution $institution): void
    {
        foreach (self::defaultRolePresets() as $preset) {
            self::firstOrCreate(
                [
                    'institution_id' => $institution->id,
                    'slug' => $preset['slug'],
                ],
                [
                    'name' => $preset['name'],
                    'description' => $preset['description'],
                    'permissions' => $preset['permissions'],
                    'is_system_role' => true,
                    'is_active' => true,
                ]
            );
        }
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'institution_role_id');
    }

    public function hasPermission(string $permission): bool
    {
        return $this->is_active && in_array($permission, $this->permissions ?? [], true);
    }
}
