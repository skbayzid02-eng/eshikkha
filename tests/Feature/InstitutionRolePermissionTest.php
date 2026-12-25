<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\InstitutionRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionRolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_roles_page_auto_provisions_all_six_standard_roles(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.roles'))
            ->assertOk()
            ->assertSee('প্রধান শিক্ষক')
            ->assertSee('সহকারী প্রধান শিক্ষক')
            ->assertSee('অফিস অ্যাডমিন')
            ->assertSee('হিসাবরক্ষক')
            ->assertSee('শিক্ষক')
            ->assertSee('অন্যান্য কর্মচারী');

        $this->assertSame(6, $institution->institutionRoles()->where('is_system_role', true)->count());
    }

    public function test_can_manage_roles_permissions_and_staff_user_assignments(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        InstitutionRole::ensureDefaultsForInstitution($institution);

        $accountantRole = $institution->institutionRoles()->where('slug', 'accountant')->firstOrFail();
        $headTeacherRole = $institution->institutionRoles()->where('slug', 'head_teacher')->firstOrFail();

        // 1. Update Accountant permissions
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.roles.update', $accountantRole), [
                'name' => 'হিসাবরক্ষক',
                'description' => 'হিসাব ও পে-রোল দায়িত্বপ্রাপ্ত',
                'permissions' => ['manage_fees_accounts', 'manage_payroll', 'view_reports'],
                'is_active' => 1,
            ])
            ->assertRedirect(route('institution.roles', ['tab' => 'roles']));

        $accountantRole->refresh();
        $this->assertTrue($accountantRole->hasPermission('manage_fees_accounts'));
        $this->assertFalse($accountantRole->hasPermission('manage_roles_permissions'));

        // System role cannot be deleted
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.roles.destroy', $accountantRole))
            ->assertSessionHas('error');

        // 2. Create & delete custom role
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.roles.store'), [
                'name' => 'লাইব্রেরিয়ান',
                'description' => 'শুধুমাত্র গ্রন্থাগার পরিচালনা',
                'permissions' => ['manage_library'],
            ])
            ->assertRedirect(route('institution.roles', ['tab' => 'roles']));

        $customRole = $institution->institutionRoles()->where('name', 'লাইব্রেরিয়ান')->firstOrFail();
        $this->assertFalse($customRole->is_system_role);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.roles.destroy', $customRole))
            ->assertRedirect(route('institution.roles', ['tab' => 'roles']));

        $this->assertDatabaseMissing('institution_roles', ['id' => $customRole->id]);

        // 3. Create new staff user with Accountant role & test hasInstitutionPermission
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.roles.users.store'), [
                'name' => 'মোঃ সাইফুল ইসলাম',
                'email' => 'accountant-test@example.com',
                'phone' => '01711223344',
                'password' => 'secret123',
                'institution_role_id' => $accountantRole->id,
                'department' => 'হিসাব বিভাগ',
            ])
            ->assertRedirect(route('institution.roles', ['tab' => 'users']));

        $staffUser = User::where('email', 'accountant-test@example.com')->firstOrFail();
        $this->assertTrue($staffUser->hasInstitutionPermission('manage_fees_accounts'));
        $this->assertFalse($staffUser->hasInstitutionPermission('manage_roles_permissions'));

        // 4. Reassign staff user to Head Teacher role
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.roles.users.assign', $staffUser), [
                'institution_role_id' => $headTeacherRole->id,
                'status' => 'active',
            ])
            ->assertRedirect(route('institution.roles', ['tab' => 'users']));

        $staffUser->refresh();
        $this->assertTrue($staffUser->hasInstitutionPermission('manage_roles_permissions'));
    }

    public function test_cross_tenant_role_and_user_assignment_is_blocked(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $this->markTestSkipped('Requires at least 2 seeded institutions.');
        }

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminB = $this->getAdminUser($instB);

        InstitutionRole::ensureDefaultsForInstitution($instA);
        $roleA = $instA->institutionRoles()->firstOrFail();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.roles.update', $roleA), [
                'name' => 'Hacked Role',
                'permissions' => [],
            ])
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->delete(route('institution.roles.destroy', $roleA))
            ->assertNotFound();
    }

    public function test_accountant_role_is_blocked_from_unpermitted_routes_on_the_server(): void
    {
        $institution = Institution::where('slug', 'drmc')->firstOrFail();
        $accountant = $this->createStaffUserWithRole($institution, 'accountant');

        $blockedRoutes = [
            route('institution.students'),
            route('institution.attendance'),
            route('institution.library'),
            route('institution.roles'),
            route('institution.teachers'),
        ];

        foreach ($blockedRoutes as $url) {
            $this->actingAs($accountant)
                ->withSession(['active_institution_id' => $institution->id])
                ->get($url)
                ->assertForbidden();
        }

        $this->actingAs($accountant)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.payroll'))
            ->assertOk();

        $this->actingAs($accountant)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.fees-accounts'))
            ->assertOk();
    }

    public function test_write_requests_without_permission_are_rejected_and_not_persisted(): void
    {
        $institution = Institution::where('slug', 'drmc')->firstOrFail();
        $accountant = $this->createStaffUserWithRole($institution, 'accountant');

        $this->actingAs($accountant)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.roles.store'), [
                'name' => 'Escalated Role',
                'permissions' => array_keys(InstitutionRole::permissionCatalog()),
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('institution_roles', ['name' => 'Escalated Role']);

        $this->actingAs($accountant)
            ->withSession(['active_institution_id' => $institution->id])
            ->postJson(route('institution.library.categories.store'), ['name' => 'Blocked Category'])
            ->assertForbidden();
    }

    public function test_sidebar_hides_modules_without_permission(): void
    {
        $institution = Institution::where('slug', 'drmc')->firstOrFail();
        $accountant = $this->createStaffUserWithRole($institution, 'accountant');

        $this->actingAs($accountant)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.payroll'))
            ->assertOk()
            ->assertSee(route('institution.fees-accounts'), false)
            ->assertDontSee(route('institution.students'), false)
            ->assertDontSee(route('institution.library'), false)
            ->assertDontSee(route('institution.roles'), false);
    }

    public function test_deactivated_role_revokes_all_module_access(): void
    {
        $institution = Institution::where('slug', 'drmc')->firstOrFail();
        $librarian = $this->createStaffUserWithRole($institution, 'other_staff');

        $this->actingAs($librarian)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.library'))
            ->assertOk();

        $librarian->institutionRole->update(['is_active' => false]);

        $this->actingAs($librarian->fresh())
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.library'))
            ->assertForbidden();
    }

    public function test_role_from_another_institution_grants_no_permission(): void
    {
        $drmc = Institution::where('slug', 'drmc')->firstOrFail();
        $tamirul = Institution::where('slug', 'tamirul-millat')->firstOrFail();
        InstitutionRole::ensureDefaultsForInstitution($tamirul);

        $user = $this->createStaffUserWithRole($drmc, 'office_admin');
        $user->update([
            'institution_role_id' => $tamirul->institutionRoles()->where('slug', 'head_teacher')->value('id'),
        ]);

        $this->assertFalse($user->fresh()->hasInstitutionPermission('manage_students'));
    }

    public function test_primary_admin_and_legacy_teacher_keep_expected_access(): void
    {
        $institution = Institution::where('slug', 'drmc')->firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.roles'))
            ->assertOk();

        $legacyTeacher = User::where('email', 'teacher@drmc.edu.bd')->firstOrFail();
        $this->assertNull($legacyTeacher->institution_role_id);
        $this->assertTrue($legacyTeacher->hasInstitutionPermission('manage_attendance'));
        $this->assertFalse($legacyTeacher->hasInstitutionPermission('manage_fees_accounts'));

        $this->actingAs($legacyTeacher)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.fees-accounts'))
            ->assertForbidden();
    }

    public function test_teacher_role_is_strictly_limited_to_academic_modules_only(): void
    {
        $institution = Institution::where('slug', 'drmc')->firstOrFail();
        $teacher = $this->createStaffUserWithRole($institution, 'teacher');

        // Allowed academic modules
        foreach ([
            route('institution.dashboard'),
            route('institution.attendance'),
            route('institution.result-engine'),
            route('institution.routines'),
            route('institution.homework-diary'),
            route('institution.student-leaves'),
            route('institution.notices'),
            route('institution.calendar'),
        ] as $allowedUrl) {
            $this->actingAs($teacher)
                ->withSession(['active_institution_id' => $institution->id])
                ->get($allowedUrl)
                ->assertOk();
        }

        // Blocked admin, finance, HR, and operations modules
        foreach ([
            route('institution.students'),
            route('institution.teachers'),
            route('institution.admissions'),
            route('institution.fees'),
            route('institution.fees-accounts'),
            route('institution.payroll'),
            route('institution.library'),
            route('institution.transport'),
            route('institution.inventory'),
            route('institution.documents'),
            route('institution.reports'),
            route('institution.roles'),
        ] as $blockedUrl) {
            $this->actingAs($teacher)
                ->withSession(['active_institution_id' => $institution->id])
                ->get($blockedUrl)
                ->assertForbidden();
        }

        // Dashboard hides sensitive fee total & student directory for teacher
        $this->actingAs($teacher)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.dashboard'))
            ->assertOk()
            ->assertDontSee(__('institution.dashboard.collected_fees'))
            ->assertDontSee(__('institution.dashboard.all_students'));
    }

    public function test_librarian_role_can_only_access_library_and_cannot_use_offline_sync(): void
    {
        $institution = Institution::where('slug', 'drmc')->firstOrFail();
        $librarianRole = InstitutionRole::create([
            'institution_id' => $institution->id,
            'slug' => 'librarian',
            'name' => 'লাইব্রেরিয়ান',
            'description' => 'শুধুমাত্র গ্রন্থাগার ব্যবস্থাপনা',
            'permissions' => ['manage_library'],
            'is_system_role' => false,
            'is_active' => true,
        ]);

        $librarian = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'institution_role_id' => $librarianRole->id,
            'status' => 'active',
        ]);

        $this->actingAs($librarian)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.library'))
            ->assertOk();

        foreach ([
            route('institution.students'),
            route('institution.teachers'),
            route('institution.attendance'),
            route('institution.fees-accounts'),
            route('institution.payroll'),
            route('institution.result-engine'),
            route('institution.roles'),
            route('institution.offline-sync.bundle'),
            route('institution.offline-sync.conflicts'),
        ] as $blockedUrl) {
            $this->actingAs($librarian)
                ->withSession(['active_institution_id' => $institution->id])
                ->get($blockedUrl)
                ->assertForbidden();
        }

        $this->actingAs($librarian)
            ->withSession(['active_institution_id' => $institution->id])
            ->postJson(route('institution.offline-sync.push'), [
                'operations' => [[
                    'client_mutation_id' => 'lib-hijack-01',
                    'entity_type' => 'notice',
                    'operation' => 'create',
                    'payload' => ['title' => 'Unauthorized', 'content' => 'Blocked'],
                ]],
            ])
            ->assertForbidden();
    }

    public function test_inactive_staff_account_and_empty_role_are_blocked_from_portal(): void
    {
        $institution = Institution::where('slug', 'drmc')->firstOrFail();

        $inactiveTeacher = $this->createStaffUserWithRole($institution, 'teacher');
        $inactiveTeacher->update(['status' => 'inactive']);

        $this->actingAs($inactiveTeacher)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.dashboard'))
            ->assertRedirect(route('manage.login'));

        $emptyRole = InstitutionRole::create([
            'institution_id' => $institution->id,
            'slug' => 'no_access_staff',
            'name' => 'কোনো অনুমতি নেই',
            'permissions' => [],
            'is_system_role' => false,
            'is_active' => true,
        ]);

        $noPermUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'institution_role_id' => $emptyRole->id,
            'status' => 'active',
        ]);

        $this->actingAs($noPermUser)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.dashboard'))
            ->assertForbidden();
    }

    private function createStaffUserWithRole(Institution $institution, string $roleSlug): User
    {
        InstitutionRole::ensureDefaultsForInstitution($institution);
        $role = $institution->institutionRoles()->where('slug', $roleSlug)->firstOrFail();

        return User::factory()->create([
            'institution_id' => $institution->id,
            'role' => $roleSlug === 'teacher' ? 'teacher' : 'institution_admin',
            'institution_role_id' => $role->id,
            'status' => 'active',
        ]);
    }

    private function getAdminUser(Institution $institution): User
    {
        $admin = User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first();

        if (! $admin) {
            $admin = User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
        }

        return $admin;
    }
}
