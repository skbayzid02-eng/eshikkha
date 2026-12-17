<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AdminEmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_can_create_staff_and_separate_admin_accounts_with_roles_and_permissions(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins'))
            ->assertStatus(200)
            ->assertSee('Admin & Employee Management')
            ->assertSee('Root Super Admin');

        // 1. Create a Super Admin Employee (super_admin_staff)
        $staffResponse = $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.store'), [
                'name' => 'Tanvir Ahmed',
                'email' => 'tanvir.staff@eshikkha.com',
                'phone' => '01711001122',
                'password' => 'Staff@2026',
                'role' => 'super_admin_staff',
                'admin_role_title' => 'Institution Approval Officer',
                'department' => 'Verification',
                'status' => 'active',
                'permissions' => ['approve_institutions'],
            ]);

        $staffResponse->assertRedirect(route('super-admin.admins'));
        $staffResponse->assertSessionHas('created_admin_credentials');

        $staff = User::where('email', 'tanvir.staff@eshikkha.com')->firstOrFail();
        $this->assertSame('super_admin_staff', $staff->role);
        $this->assertMatchesRegularExpression('/^EMP-\d{4}$/', (string) $staff->employee_code);
        $this->assertSame('Institution Approval Officer', $staff->admin_role_title);
        $this->assertSame(['approve_institutions'], $staff->admin_permissions);
        $this->assertSame('active', $staff->status);
        $this->assertSame($superAdmin->id, $staff->created_by_user_id);

        // 2. Create a separate Admin Account (platform_admin)
        $adminResponse = $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.store'), [
                'name' => 'Nusrat Jahan',
                'email' => 'nusrat.admin@eshikkha.com',
                'phone' => '01811002233',
                'password' => 'Admin@2026',
                'role' => 'platform_admin',
                'admin_role_title' => 'Operations Admin',
                'department' => 'Administration',
                'status' => 'active',
                'permissions' => ['view_dashboard', 'global_search', 'manage_institutions'],
            ]);

        $adminResponse->assertRedirect(route('super-admin.admins'));

        $admin = User::where('email', 'nusrat.admin@eshikkha.com')->firstOrFail();
        $this->assertSame('platform_admin', $admin->role);
        $this->assertMatchesRegularExpression('/^ADM-\d{4}$/', (string) $admin->employee_code);
        $this->assertSame(['view_dashboard', 'global_search', 'manage_institutions'], $admin->admin_permissions);
    }

    public function test_granular_permissions_control_who_can_do_what_and_updates_take_effect_immediately(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $staff = User::create([
            'name' => 'Approval Staff',
            'email' => 'approval.only@eshikkha.com',
            'password' => 'Approval@2026',
            'role' => 'super_admin_staff',
            'employee_code' => 'EMP-5001',
            'admin_role_title' => 'Approval Officer',
            'department' => 'Verification',
            'admin_permissions' => ['approve_institutions'],
            'status' => 'active',
        ]);

        // Logs in via /login and lands on their first permitted route (approvals)
        $this->post(route('login.post'), [
            'email' => 'approval.only@eshikkha.com',
            'password' => 'Approval@2026',
        ])->assertRedirect(route('super-admin.approvals'));

        $staff->refresh();
        $this->assertNotNull($staff->last_login_at);

        // Permitted route succeeds
        $this->actingAs($staff)
            ->get(route('super-admin.approvals'))
            ->assertStatus(200);

        // Unpermitted Super Admin routes are strictly blocked with 403
        $this->actingAs($staff)->get(route('super-admin.dashboard'))->assertStatus(403);
        $this->actingAs($staff)->get(route('super-admin.institutions'))->assertStatus(403);
        $this->actingAs($staff)->get(route('super-admin.notices'))->assertStatus(403);
        $this->actingAs($staff)->get(route('super-admin.subscriptions'))->assertStatus(403);
        $this->actingAs($staff)->get(route('super-admin.admins'))->assertStatus(403);
        $this->actingAs($staff)->get(route('super-admin.portals'))->assertStatus(403);
        $this->actingAs($staff)->get(route('institution.dashboard'))->assertStatus(403);

        // Root Super Admin reassigns permissions: swap approve_institutions -> manage_notices + view_dashboard
        $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.update', $staff->id), [
                'name' => 'Communication Staff',
                'phone' => '01722334455',
                'role' => 'platform_admin',
                'admin_role_title' => 'Communication Admin',
                'department' => 'Communication',
                'permissions' => ['view_dashboard', 'manage_notices'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $staff->refresh();
        $this->assertSame('platform_admin', $staff->role);
        $this->assertSame(['view_dashboard', 'manage_notices'], $staff->admin_permissions);

        // New permissions work immediately, revoked permission is now blocked
        $this->actingAs($staff)->get(route('super-admin.dashboard'))->assertStatus(200);
        $this->actingAs($staff)->get(route('super-admin.notices'))->assertStatus(200);
        $this->actingAs($staff)->get(route('super-admin.approvals'))->assertStatus(403);
    }

    public function test_disabling_and_enabling_admin_account_controls_login_and_active_session(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $admin = User::create([
            'name' => 'Operations Admin',
            'email' => 'ops.admin@eshikkha.com',
            'password' => 'OpsAdmin@2026',
            'role' => 'platform_admin',
            'employee_code' => 'ADM-6001',
            'admin_role_title' => 'Operations Admin',
            'department' => 'Operations',
            'admin_permissions' => ['view_dashboard', 'manage_institutions'],
            'status' => 'active',
        ]);

        // Disable the Admin Account
        $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.toggle-status', $admin->id), [
                'status' => 'suspended',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $admin->refresh();
        $this->assertSame('suspended', $admin->status);

        // Already-authenticated disabled admin is immediately blocked & logged out on next request
        $this->actingAs($admin)
            ->get(route('super-admin.dashboard'))
            ->assertStatus(403);

        $this->assertGuest();

        // Disabled admin cannot log in at /login
        Cache::flush();
        $this->post(route('login.post'), [
            'email' => 'ops.admin@eshikkha.com',
            'password' => 'OpsAdmin@2026',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        // Re-enable the Admin Account
        $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.toggle-status', $admin->id), [
                'status' => 'active',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $admin->refresh();
        $this->assertSame('active', $admin->status);

        // Reset password and verify login works again
        $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.reset-password', $admin->id), [
                'new_password' => 'NewOps@2026',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->post(route('logout'));
        Cache::flush();

        $this->post(route('login.post'), [
            'email' => 'ops.admin@eshikkha.com',
            'password' => 'NewOps@2026',
        ])->assertRedirect(route('super-admin.dashboard'));

        $this->get(route('super-admin.institutions'))->assertStatus(200);
    }

    public function test_root_super_admin_cannot_be_disabled_and_non_super_admins_are_blocked(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        // Root Super Admin cannot be disabled or stripped of permissions
        $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.toggle-status', $superAdmin->id), [
                'status' => 'suspended',
            ])
            ->assertSessionHasErrors('admin_account');

        $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.update', $superAdmin->id), [
                'name' => 'Modified Root',
                'role' => 'super_admin_staff',
                'admin_role_title' => 'Staff',
                'permissions' => ['view_dashboard'],
            ])
            ->assertSessionHasErrors('admin_account');

        $superAdmin->refresh();
        $this->assertSame('super_admin', $superAdmin->role);
        $this->assertSame('active', $superAdmin->status);

        // Institution Admin is completely blocked from Admin & Employee Management
        $institutionAdmin = User::where('role', 'institution_admin')->firstOrFail();

        $this->actingAs($institutionAdmin)
            ->get(route('super-admin.admins'))
            ->assertStatus(403);

        $this->actingAs($institutionAdmin)
            ->post(route('super-admin.admins.store'), [
                'name' => 'Hacker Admin',
                'email' => 'hacker@eshikkha.com',
                'password' => 'secret123',
                'role' => 'platform_admin',
                'admin_role_title' => 'Admin',
                'permissions' => ['manage_admins'],
            ])
            ->assertStatus(403);
    }
}
