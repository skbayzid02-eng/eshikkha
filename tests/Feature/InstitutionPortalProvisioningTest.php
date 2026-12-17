<?php

namespace Tests\Feature;

use App\Models\ClassReport;
use App\Models\Institution;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionPortalProvisioningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_modal_does_not_show_student_capacity_and_creates_portal_access_link(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin);

        // Modal does not display the removed 2500 student_capacity field
        $this->get(route('super-admin.dashboard'))
            ->assertStatus(200)
            ->assertDontSee('সর্বোচ্চ ধারণক্ষমতা (শিক্ষার্থী সংখ্যা)');

        // Super Admin creates a new institution without student_capacity
        $response = $this->post(route('super-admin.institutions.store'), [
            'name' => 'Bhuya Kandar High School',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Tangail',
            'eiin' => '114567',
            'subscription_plan' => 'standard',
            'phone' => '01711000099',
            'email' => 'bhuyakandar.admin@example.com',
        ]);

        $institution = Institution::where('email', 'bhuyakandar.admin@example.com')->firstOrFail();

        $response->assertRedirect(route('super-admin.institutions.show', $institution->id));
        $this->assertMatchesRegularExpression('/^\d{4}$/', $institution->code);
        $this->assertNotEmpty($institution->portal_token);
        $this->assertNotEmpty($institution->admin_initial_password);
        $this->assertSame(route('manage.login'), $institution->portalLoginUrl());
        $this->assertStringEndsWith('/manage/login', (string) $institution->portalLoginUrl());

        // Institution admin user is provisioned automatically
        $this->assertDatabaseHas('users', [
            'institution_id' => $institution->id,
            'email' => 'bhuyakandar.admin@example.com',
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        // Detail page displays the shareable "শিক্ষা প্রতিষ্ঠান প্যানেল" credentials card with short URL
        $this->get(route('super-admin.institutions.show', $institution->id))
            ->assertStatus(200)
            ->assertSee('শিক্ষা প্রতিষ্ঠান প্যানেল')
            ->assertSee(route('manage.login'))
            ->assertSee($institution->code)
            ->assertSee('bhuyakandar.admin@example.com')
            ->assertSee($institution->admin_initial_password);
    }

    public function test_institution_cannot_be_run_without_super_admin_link_and_valid_credentials(): void
    {
        // 1. Unauthenticated user cannot open /institution directly
        $this->get(route('institution.dashboard'))
            ->assertRedirect(route('manage.login'));

        // 2. Super Admin provisions a new institution
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin)->post(route('super-admin.institutions.store'), [
            'name' => 'Bhuya Kandar High School',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Tangail',
            'subscription_plan' => 'standard',
            'phone' => '01711000099',
            'email' => 'portal-admin@bhuyakandar.edu.bd',
            'admin_password' => 'ThBncCPK',
        ])->assertRedirect();

        auth()->logout();

        $institution = Institution::where('email', 'portal-admin@bhuyakandar.edu.bd')->firstOrFail();

        // 3. Short /manage/login link displays "শিক্ষা প্রতিষ্ঠান প্যানেল" (not the institution's name)
        $this->get(route('manage.login'))
            ->assertStatus(200)
            ->assertSee('শিক্ষা প্রতিষ্ঠান প্যানেল')
            ->assertDontSee('Bhuya Kandar High School');

        // 4. Wrong school code cannot log in
        $this->post(route('manage.login.post'), [
            'school_code' => '9999',
            'email' => 'portal-admin@bhuyakandar.edu.bd',
            'password' => 'ThBncCPK',
        ])->assertSessionHasErrors('school_code');

        $this->assertGuest();

        // 5. Correct /manage/login + School code + Username + Password opens the institution's panel
        $this->post(route('manage.login.post'), [
            'school_code' => $institution->code,
            'email' => 'portal-admin@bhuyakandar.edu.bd',
            'password' => 'ThBncCPK',
        ])->assertRedirect(route('institution.dashboard'));

        $this->assertAuthenticated();
        $this->get(route('institution.dashboard'))
            ->assertStatus(200)
            ->assertSee('Bhuya Kandar High School');
    }

    public function test_suspended_institution_and_regenerated_link_block_old_access(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin)->post(route('super-admin.institutions.store'), [
            'name' => 'Locked Academy',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Gazipur',
            'subscription_plan' => 'standard',
            'phone' => '01711000088',
            'email' => 'locked@academy.edu.bd',
            'admin_password' => 'OldPass12',
        ])->assertRedirect();

        $institution = Institution::where('email', 'locked@academy.edu.bd')->firstOrFail();
        $admin = User::where('email', 'locked@academy.edu.bd')->firstOrFail();

        // Suspending the institution blocks active sessions from running the panel
        $institution->update(['status' => 'suspended']);
        $this->actingAs($admin)
            ->get(route('institution.dashboard'))
            ->assertRedirect(route('manage.login'));

        // Regenerating portal access invalidates the old password and reactivates
        $this->actingAs($superAdmin)->post(route('super-admin.institutions.regenerate-access', $institution->id), [
            'admin_password' => 'NewPass99',
        ])->assertRedirect();

        auth()->logout();

        $institution->refresh();
        $this->assertSame('active', $institution->status);

        // Old password fails
        $this->post(route('manage.login.post'), [
            'school_code' => $institution->code,
            'email' => 'locked@academy.edu.bd',
            'password' => 'OldPass12',
        ])->assertSessionHasErrors('email');

        // Short /manage/login + new password works cleanly
        $this->post(route('manage.login.post'), [
            'school_code' => $institution->code,
            'email' => 'locked@academy.edu.bd',
            'password' => 'NewPass99',
        ])->assertRedirect(route('institution.dashboard'));
    }

    public function test_institution_admin_cannot_switch_to_or_view_other_institutions(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin)->post(route('super-admin.institutions.store'), [
            'name' => 'Rampal College',
            'type' => 'college',
            'division' => 'Khulna',
            'district' => 'Bagerhat',
            'subscription_plan' => 'standard',
            'phone' => '01711000077',
            'email' => 'rampal@college.edu.bd',
            'admin_password' => 'Rampal123',
        ])->assertRedirect();

        $rampal = Institution::where('email', 'rampal@college.edu.bd')->firstOrFail();
        $rampalAdmin = User::where('email', 'rampal@college.edu.bd')->firstOrFail();
        $otherInstitution = Institution::where('id', '!=', $rampal->id)->firstOrFail();

        // Sidebar does NOT render institution switcher, other institution names, or super admin link
        $this->actingAs($rampalAdmin)
            ->get(route('institution.dashboard'))
            ->assertStatus(200)
            ->assertSee('Rampal College')
            ->assertDontSee('প্রতিষ্ঠান পরিবর্তন করুন')
            ->assertDontSee($otherInstitution->name)
            ->assertDontSee('সুপার অ্যাডমিন প্যানেল');

        // Direct attempt to hit /institution/switch/{otherId} is strictly blocked with 403
        $this->actingAs($rampalAdmin)
            ->get(route('institution.switch', $otherInstitution->id))
            ->assertStatus(403);

        // Even if session active_institution_id is tampered with, admin remains locked to Rampal College
        $this->actingAs($rampalAdmin)
            ->withSession(['active_institution_id' => $otherInstitution->id])
            ->get(route('institution.dashboard'))
            ->assertStatus(200)
            ->assertSee('Rampal College')
            ->assertDontSee($otherInstitution->name);
    }

    public function test_super_admin_can_enter_any_institution_teacher_and_student_portal_without_password(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin);

        $institution = Institution::firstOrFail();
        $teacher = Teacher::firstOrFail();
        $student = Student::firstOrFail();

        // 1. Direct zero-password entry into any institution panel (even when suspended)
        $institution->update(['status' => 'suspended']);
        $this->get(route('super-admin.institutions.impersonate', $institution->id))
            ->assertRedirect(route('institution.dashboard'));

        $this->get(route('institution.dashboard'))
            ->assertStatus(200)
            ->assertSee($institution->name)
            ->assertDontSee('সুপার অ্যাডমিন প্যানেল');

        // 2. Unified portal inspector directory
        $this->get(route('super-admin.portals'))
            ->assertStatus(200)
            ->assertSee($teacher->name)
            ->assertSee($student->name);

        // 3. Zero-password Teacher App mirror view
        $this->get(route('super-admin.teachers.inspect', $teacher->id))
            ->assertStatus(200)
            ->assertSee('শিক্ষক অ্যাপ লাইভ ভিউ')
            ->assertSee($teacher->name);

        // 4. Zero-password Student App mirror view
        $this->get(route('super-admin.students.inspect', $student->id))
            ->assertStatus(200)
            ->assertSee('স্টুডেন্ট অ্যাপ লাইভ ভিউ')
            ->assertSee($student->name);
    }

    public function test_non_super_admins_are_blocked_from_super_admin_and_cross_user_isolation_holds(): void
    {
        $instAdmin = User::where('role', 'institution_admin')->firstOrFail();
        $teacherUser = User::where('role', 'teacher')->firstOrFail();
        $studentUser = User::where('role', 'student')->firstOrFail();
        $teacher = Teacher::firstOrFail();
        $student = Student::firstOrFail();

        // 1. Non-super-admins are strictly blocked (403) from Super Admin panel & inspectors
        foreach ([$instAdmin, $teacherUser, $studentUser] as $nonSuperAdmin) {
            $this->actingAs($nonSuperAdmin)
                ->get(route('super-admin.dashboard'))
                ->assertStatus(403);

            $this->actingAs($nonSuperAdmin)
                ->get(route('super-admin.portals'))
                ->assertStatus(403);

            $this->actingAs($nonSuperAdmin)
                ->get(route('super-admin.teachers.inspect', $teacher->id))
                ->assertStatus(403);

            $this->actingAs($nonSuperAdmin)
                ->get(route('super-admin.students.inspect', $student->id))
                ->assertStatus(403);
        }

        // 2. Student A cannot view Student B's app data by passing student_id
        $myStudent = Student::where('user_id', $studentUser->id)->firstOrFail();
        $otherStudent = Student::where('id', '!=', $myStudent->id)->firstOrFail();

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/student/profile?student_id='.$otherStudent->id)
            ->assertStatus(200)
            ->assertJsonPath('student.id', $myStudent->id);

        // 3. Teacher A cannot edit Teacher B's class report or read Teacher B's message
        $otherTeacher = Teacher::create([
            'institution_id' => $teacherUser->institution_id,
            'employee_id' => 'EMP-OTHER-999',
            'name' => 'Other Teacher',
            'designation' => 'Lecturer',
            'department' => 'Physics',
            'email' => 'other-teacher@drmc.edu.bd',
            'phone' => '01799000999',
            'status' => 'active',
        ]);

        $otherReport = ClassReport::create([
            'institution_id' => $teacherUser->institution_id,
            'academic_class_id' => $myStudent->academic_class_id,
            'teacher_id' => $otherTeacher->id,
            'subject_name' => 'Physics',
            'date' => today()->toDateString(),
            'class_conducted' => true,
            'plan_type' => 'completed',
        ]);

        $otherMessage = TeacherMessage::create([
            'institution_id' => $teacherUser->institution_id,
            'teacher_id' => $otherTeacher->id,
            'sender_name' => 'Principal',
            'title' => 'Confidential',
            'message' => 'Only for other teacher',
            'is_read' => false,
        ]);

        $this->actingAs($teacherUser, 'sanctum')
            ->putJson("/api/teacher/class-reports/{$otherReport->id}", [
                'subject_name' => 'Hijacked',
            ])->assertStatus(403);

        $this->actingAs($teacherUser, 'sanctum')
            ->postJson("/api/teacher/messages/{$otherMessage->id}/read")
            ->assertStatus(403);
    }
}
