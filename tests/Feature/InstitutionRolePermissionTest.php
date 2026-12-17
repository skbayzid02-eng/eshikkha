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
