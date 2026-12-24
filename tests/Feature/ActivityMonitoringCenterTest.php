<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivityMonitoringCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_institution_activation_timestamp_and_admin_changes_are_persisted_and_visible_in_monitoring_center(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $pendingInstitution = Institution::create([
            'name' => 'Khulna Digital Academy',
            'slug' => 'khulna-digital-academy-5501',
            'code' => '5501',
            'portal_token' => null,
            'eiin' => '117890',
            'type' => 'school',
            'division' => 'Khulna',
            'district' => 'Khulna',
            'phone' => '01711009988',
            'email' => 'info@khulnadigital.edu.bd',
            'status' => 'pending',
            'subscription_plan' => 'free',
            'student_app_enabled' => false,
        ]);

        $this->assertNull($pendingInstitution->activated_at);

        // Approve the institution as Super Admin
        $this->actingAs($superAdmin)
            ->post(route('super-admin.approvals.approve', $pendingInstitution->id), [
                'eiin' => '117890',
                'code' => '5501',
                'admin_password' => 'Khulna@2026',
                'student_app_enabled' => '1',
            ])
            ->assertRedirect(route('super-admin.institutions.show', $pendingInstitution->id));

        $pendingInstitution->refresh();
        $this->assertNotNull($pendingInstitution->activated_at);

        // Approval audit log was recorded with actor & before/after diff
        $approvalLog = ActivityLog::where('action', 'institution.approved')
            ->where('institution_id', $pendingInstitution->id)
            ->firstOrFail();

        $this->assertSame($superAdmin->id, $approvalLog->actor_id);
        $this->assertSame('super_admin', $approvalLog->actor_role);
        $this->assertSame('pending', $approvalLog->changes['status']['from']);
        $this->assertSame('active', $approvalLog->changes['status']['to']);

        // Monitoring Center renders activation time, telemetry, and audit history
        $this->actingAs($superAdmin)
            ->get(route('super-admin.monitoring'))
            ->assertStatus(200)
            ->assertSee('Activity & Monitoring Center')
            ->assertSee('Khulna Digital Academy')
            ->assertSee('institution.approved')
            ->assertSee($superAdmin->name);
    }

    public function test_admin_rbac_changes_and_filters_track_which_admin_changed_what(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $opsAdmin = User::create([
            'name' => 'Farhana Operations Admin',
            'email' => 'farhana.ops@eshikkha.com',
            'password' => 'Ops@2026',
            'role' => 'platform_admin',
            'employee_code' => 'ADM-7001',
            'admin_role_title' => 'Operations Admin',
            'department' => 'Operations',
            'admin_permissions' => ['manage_institutions', 'manage_subscriptions', 'view_monitoring'],
            'status' => 'active',
        ]);

        $institution = Institution::firstOrFail();

        // Separate Admin Account toggles Student App Access for an institution
        $this->actingAs($opsAdmin)
            ->post(route('super-admin.institutions.student-app', $institution->id), [
                'student_app_enabled' => '1',
                'student_app_price_per_device' => 100,
            ])
            ->assertRedirect();

        // Root Super Admin disables opsAdmin's account
        $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.toggle-status', $opsAdmin->id), [
                'status' => 'suspended',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $opsAdmin->id,
            'actor_role' => 'platform_admin',
            'category' => 'subscription',
            'action' => 'student_app.toggled',
            'institution_id' => $institution->id,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $superAdmin->id,
            'category' => 'admin',
            'action' => 'admin.status_toggled',
            'subject_id' => $opsAdmin->id,
        ]);

        // Filter audit logs by specific actor (opsAdmin) and category (subscription)
        $this->actingAs($superAdmin)
            ->get(route('super-admin.monitoring', [
                'tab' => 'audit',
                'actor_id' => $opsAdmin->id,
                'category' => 'subscription',
            ]))
            ->assertStatus(200)
            ->assertSee('Farhana Operations Admin')
            ->assertSee('student_app.toggled')
            ->assertDontSee('admin.status_toggled');
    }

    public function test_new_teacher_and_student_additions_appear_in_growth_analytics_and_activity_logs(): void
    {
        Storage::fake('public');

        $institutionAdmin = User::where('role', 'institution_admin')->firstOrFail();
        $institution = Institution::findOrFail($institutionAdmin->institution_id);
        $class = $institution->academicClasses()->firstOrFail();

        // Institution Admin adds a new Teacher
        $this->actingAs($institutionAdmin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teachers.store'), [
                'name' => 'Md. Rakibul Islam Monitor',
                'photo' => UploadedFile::fake()->createWithContent('teacher-monitor.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
                'designation' => 'Senior Lecturer',
                'department' => 'Physics',
                'phone' => '01799887766',
                'email' => 'rakibul.monitor@school.edu.bd',
            ])
            ->assertRedirect();

        // Institution Admin adds a new Student
        $this->actingAs($institutionAdmin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.students.store'), [
                'name' => 'Arafat Hossain Monitor',
                'photo' => UploadedFile::fake()->createWithContent('student-monitor.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
                'academic_class_id' => $class->id,
                'roll_number' => 987,
                'gender' => 'male',
                'guardian_name' => 'Kamrul Hossain',
                'guardian_phone' => '01877665544',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('activity_logs', [
            'category' => 'teacher',
            'action' => 'teacher.added',
            'institution_id' => $institution->id,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'category' => 'student',
            'action' => 'student.added',
            'institution_id' => $institution->id,
        ]);

        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $this->actingAs($superAdmin)
            ->get(route('super-admin.monitoring', ['tab' => 'growth', 'days' => '7']))
            ->assertStatus(200)
            ->assertSee('Md. Rakibul Islam Monitor')
            ->assertSee('Arafat Hossain Monitor');
    }

    public function test_monitoring_center_enforces_rbac_permissions(): void
    {
        $staffWithoutPermission = User::create([
            'name' => 'No Monitor Staff',
            'email' => 'nomonitor@eshikkha.com',
            'password' => 'Secret@2026',
            'role' => 'super_admin_staff',
            'employee_code' => 'EMP-8001',
            'admin_role_title' => 'Notice Staff',
            'admin_permissions' => ['manage_notices'],
            'status' => 'active',
        ]);

        $staffWithPermission = User::create([
            'name' => 'Monitor Officer',
            'email' => 'monitor.officer@eshikkha.com',
            'password' => 'Secret@2026',
            'role' => 'super_admin_staff',
            'employee_code' => 'EMP-8002',
            'admin_role_title' => 'Monitoring Officer',
            'admin_permissions' => ['view_monitoring'],
            'status' => 'active',
        ]);

        $institutionAdmin = User::where('role', 'institution_admin')->firstOrFail();

        $this->actingAs($staffWithoutPermission)
            ->get(route('super-admin.monitoring'))
            ->assertStatus(403);

        $this->actingAs($institutionAdmin)
            ->get(route('super-admin.monitoring'))
            ->assertStatus(403);

        $this->actingAs($staffWithPermission)
            ->get(route('super-admin.monitoring'))
            ->assertStatus(200)
            ->assertSee('Activity & Monitoring Center');
    }

    public function test_audit_log_tracks_who_logged_in_suspended_institution_changed_data_sent_notice_with_timestamps_and_csv_export(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $institutionAdmin = User::where('role', 'institution_admin')->firstOrFail();
        $institution = Institution::findOrFail($institutionAdmin->institution_id);

        // 1. Who logged in (Web login + Super Admin login)
        $this->post(route('login.post'), [
            'email' => $institutionAdmin->email,
            'password' => 'password',
        ])->assertRedirect(route('institution.dashboard'));

        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $institutionAdmin->id,
            'category' => 'security',
            'action' => 'auth.login_success',
        ]);

        // Institution Admin sends a notice -> who sent a notice
        $this->actingAs($institutionAdmin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.notices.store'), [
                'title' => 'অডিট টেস্ট নোটিশ',
                'content' => 'সবাইকে সময়মতো উপস্থিত থাকতে হবে।',
                'audience' => 'all',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $institutionAdmin->id,
            'category' => 'notice',
            'action' => 'institution.notice_sent',
            'institution_id' => $institution->id,
        ]);

        // 2. Who suspended/closed an institution
        $this->actingAs($superAdmin)
            ->post(route('super-admin.institutions.status', $institution->id), [
                'status' => 'suspended',
            ])
            ->assertRedirect();

        $suspendLog = ActivityLog::where('action', 'institution.suspended')
            ->where('institution_id', $institution->id)
            ->firstOrFail();

        $this->assertSame($superAdmin->id, $suspendLog->actor_id);
        $this->assertSame('suspended', $suspendLog->changes['status']['to']);
        $this->assertNotNull($suspendLog->created_at);

        // 3. Audit focus filters work for logins, institution_closed, data_changes, and notices
        $this->actingAs($superAdmin)
            ->get(route('super-admin.monitoring', ['tab' => 'audit', 'audit_focus' => 'logins']))
            ->assertOk()
            ->assertSee('auth.login_success')
            ->assertDontSee('institution.suspended');

        $this->actingAs($superAdmin)
            ->get(route('super-admin.monitoring', ['tab' => 'audit', 'audit_focus' => 'institution_closed']))
            ->assertOk()
            ->assertSee('institution.suspended')
            ->assertSee($superAdmin->name);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.monitoring', ['tab' => 'audit', 'audit_focus' => 'notices']))
            ->assertOk()
            ->assertSee('institution.notice_sent')
            ->assertSee('অডিট টেস্ট নোটিশ');

        $this->actingAs($superAdmin)
            ->get(route('super-admin.monitoring', [
                'tab' => 'audit',
                'audit_focus' => 'data_changes',
                'from_date' => now()->toDateString(),
                'to_date' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('institution.suspended');

        // 4. Audit Log CSV Export contains exact date/time and records
        $csvResponse = $this->actingAs($superAdmin)
            ->get(route('super-admin.monitoring.export', ['audit_focus' => 'institution_closed']));

        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));
        $csvBody = $csvResponse->streamedContent();
        $this->assertStringContainsString('institution.suspended', $csvBody);
        $this->assertStringContainsString($superAdmin->name, $csvBody);
    }
}
