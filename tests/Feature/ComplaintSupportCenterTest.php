<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Institution;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ComplaintSupportCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_can_receive_complaints_from_all_four_sources_and_filter_tabs(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $institution = Institution::firstOrFail();
        $teacher = Teacher::firstOrFail();
        $student = Student::firstOrFail();
        $guardian = User::where('role', 'guardian')->first() ?? User::create([
            'institution_id' => $institution->id,
            'name' => 'জনাব রফিকুল ইসলাম',
            'email' => 'guardian.complaint@example.com',
            'password' => Hash::make('password'),
            'role' => 'guardian',
            'phone' => '01755667788',
            'status' => 'active',
        ]);

        // 1. Institution complaint
        $this->actingAs($superAdmin)
            ->post(route('super-admin.complaints.store'), [
                'complainant_type' => 'institution',
                'institution_id' => $institution->id,
                'category' => 'technical',
                'priority' => 'urgent',
                'subject' => 'প্রতিষ্ঠান প্যানেল ডাউনলোড ধীরগতি',
                'description' => 'মার্কশিট পিডিএফ ডাউনলোড করতে বেশি সময় লাগছে।',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // 2. Teacher complaint
        $this->actingAs($superAdmin)
            ->post(route('super-admin.complaints.store'), [
                'complainant_type' => 'teacher',
                'teacher_id' => $teacher->id,
                'category' => 'attendance',
                'priority' => 'high',
                'subject' => 'শিক্ষক অ্যাপে QR স্ক্যান সমস্যা',
                'description' => 'সকালে গেট হাজিরা স্ক্যান করার সময় ক্যামেরা আটকে যায়।',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // 3. Student complaint
        $this->actingAs($superAdmin)
            ->post(route('super-admin.complaints.store'), [
                'complainant_type' => 'student',
                'student_id' => $student->id,
                'category' => 'app_issue',
                'priority' => 'medium',
                'subject' => 'স্টুডেন্ট অ্যাপে হোমওয়ার্ক দেখাচ্ছে না',
                'description' => 'গণিত বিষয়ের হোমওয়ার্ক তালিকা লোড হচ্ছে না।',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // 4. Guardian complaint
        $this->actingAs($superAdmin)
            ->post(route('super-admin.complaints.store'), [
                'complainant_type' => 'guardian',
                'complainant_user_id' => $guardian->id,
                'student_id' => $student->id,
                'category' => 'billing',
                'priority' => 'high',
                'subject' => 'ফি পেমেন্ট রিসিট পাওয়া যায়নি',
                'description' => 'বিকাশে ফি পরিশোধের পরও স্ট্যাটাস আপডেট হয়নি।',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(4, Complaint::count());
        $this->assertDatabaseHas('complaints', ['complainant_type' => 'institution', 'status' => 'open']);
        $this->assertDatabaseHas('complaints', ['complainant_type' => 'teacher', 'teacher_id' => $teacher->id]);
        $this->assertDatabaseHas('complaints', ['complainant_type' => 'student', 'student_id' => $student->id]);
        $this->assertDatabaseHas('complaints', ['complainant_type' => 'guardian', 'complainant_user_id' => $guardian->id]);

        // Every complaint has an initial 'submitted' history record
        $this->assertDatabaseCount('complaint_histories', 4);
        $this->assertDatabaseHas('activity_logs', [
            'category' => 'support',
            'action' => 'complaint.created',
        ]);

        // Source tab filtering works accurately
        $this->actingAs($superAdmin)
            ->get(route('super-admin.complaints', ['tab' => 'teacher']))
            ->assertOk()
            ->assertSee('শিক্ষক অ্যাপে QR স্ক্যান সমস্যা')
            ->assertDontSee('ফি পেমেন্ট রিসিট পাওয়া যায়নি');

        $this->actingAs($superAdmin)
            ->get(route('super-admin.complaints', ['tab' => 'guardian']))
            ->assertOk()
            ->assertSee('ফি পেমেন্ট রিসিট পাওয়া যায়নি')
            ->assertDontSee('শিক্ষক অ্যাপে QR স্ক্যান সমস্যা');
    }

    public function test_complaint_status_updates_resolution_and_full_history_are_preserved(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $institution = Institution::firstOrFail();

        $supportStaff = User::create([
            'name' => 'Support Officer Karim',
            'email' => 'support.karim@eshikkha.com',
            'password' => Hash::make('password'),
            'role' => 'super_admin_staff',
            'admin_role_title' => 'Support Executive',
            'admin_permissions' => ['view_dashboard', 'manage_complaints'],
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin)
            ->post(route('super-admin.complaints.store'), [
                'complainant_type' => 'institution',
                'institution_id' => $institution->id,
                'category' => 'account_access',
                'priority' => 'high',
                'subject' => 'পোর্টাল লগইন লিংক কাজ করছে না',
                'description' => 'পুরনো টোকেন দিয়ে লগইন করতে পারছি না।',
            ])
            ->assertRedirect();

        $complaint = Complaint::firstOrFail();

        // 1. Update status to in_progress and assign to support officer
        $this->actingAs($superAdmin)
            ->post(route('super-admin.complaints.status', $complaint->id), [
                'status' => 'in_progress',
                'priority' => 'urgent',
                'assigned_to_user_id' => $supportStaff->id,
                'note' => 'টেকনিক্যাল টিম পোর্টাল টোকেন যাচাই করছে।',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $complaint->refresh();
        $this->assertSame('in_progress', $complaint->status);
        $this->assertSame('urgent', $complaint->priority);
        $this->assertSame($supportStaff->id, $complaint->assigned_to_user_id);

        // 2. Add internal follow-up note
        $this->actingAs($supportStaff)
            ->post(route('super-admin.complaints.notes.store', $complaint->id), [
                'note' => 'নতুন অ্যাক্সেস টোকেন জেনারেট করে টেস্ট করা হয়েছে।',
                'is_internal' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // 3. Empty resolution summary fails validation
        $this->actingAs($supportStaff)
            ->post(route('super-admin.complaints.resolve', $complaint->id), [
                'resolution_summary' => '',
            ])
            ->assertSessionHasErrors('resolution_summary');

        // 4. Resolve and close the complaint
        $this->actingAs($supportStaff)
            ->post(route('super-admin.complaints.resolve', $complaint->id), [
                'resolution_summary' => 'নতুন নিরাপদ পোর্টাল লিংক ইস্যু করে প্রতিষ্ঠানকে প্রদান করা হয়েছে।',
                'close_ticket' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $complaint->refresh();
        $this->assertSame('closed', $complaint->status);
        $this->assertNotNull($complaint->resolved_at);
        $this->assertNotNull($complaint->closed_at);
        $this->assertSame($supportStaff->id, $complaint->resolved_by_user_id);
        $this->assertSame('নতুন নিরাপদ পোর্টাল লিংক ইস্যু করে প্রতিষ্ঠানকে প্রদান করা হয়েছে।', $complaint->resolution_summary);

        // Verify complete chronological history is preserved (submitted + assigned + status_changed + note_added + resolved + closed = 6)
        $actions = $complaint->histories()->pluck('action')->all();
        $this->assertContains('submitted', $actions);
        $this->assertContains('assigned', $actions);
        $this->assertContains('status_changed', $actions);
        $this->assertContains('note_added', $actions);
        $this->assertContains('resolved', $actions);
        $this->assertContains('closed', $actions);
        $this->assertCount(6, $actions);

        // Detail page renders resolution summary and timeline
        $this->actingAs($superAdmin)
            ->get(route('super-admin.complaints.show', $complaint->id))
            ->assertOk()
            ->assertSee($complaint->ticket_no)
            ->assertSee('নতুন নিরাপদ পোর্টাল লিংক ইস্যু করে প্রতিষ্ঠানকে প্রদান করা হয়েছে।')
            ->assertSee('টেকনিক্যাল টিম পোর্টাল টোকেন যাচাই করছে।');
    }

    public function test_rbac_blocks_staff_without_manage_complaints_permission(): void
    {
        $unauthorizedStaff = User::create([
            'name' => 'Billing Only Staff',
            'email' => 'billing.only@eshikkha.com',
            'password' => Hash::make('password'),
            'role' => 'super_admin_staff',
            'admin_permissions' => ['view_dashboard', 'manage_finances'],
            'status' => 'active',
        ]);

        $this->actingAs($unauthorizedStaff)
            ->get(route('super-admin.complaints'))
            ->assertForbidden();
    }

    public function test_teacher_student_and_guardian_can_submit_and_track_complaints_via_api(): void
    {
        $teacher = Teacher::with('user')->firstOrFail();
        $student = Student::with('user')->firstOrFail();
        $guardian = User::where('role', 'guardian')->first() ?? User::create([
            'institution_id' => $student->institution_id,
            'name' => 'অভিভাবক সালমা বেগম',
            'email' => 'guardian.api@example.com',
            'password' => Hash::make('password'),
            'role' => 'guardian',
            'phone' => '01811223344',
            'status' => 'active',
        ]);

        // Teacher submits via API
        Sanctum::actingAs($teacher->user);
        $teacherResponse = $this->postJson('/api/teacher/complaints', [
            'category' => 'academic',
            'priority' => 'medium',
            'subject' => 'রুটিন আপডেট অনুরোধ',
            'description' => 'দশম শ্রেণির গণিত ক্লাসের সময় পরিবর্তন প্রয়োজন।',
        ]);
        $teacherResponse->assertCreated()
            ->assertJsonPath('complaint.complainant_type', 'teacher')
            ->assertJsonPath('complaint.status', 'open');

        // Add an internal note and verify API hides internal notes from complainant
        $teacherComplaint = Complaint::where('complainant_type', 'teacher')->firstOrFail();
        $teacherComplaint->recordHistory('note_added', 'শুধুমাত্র অভ্যন্তরীণ নোট', 'open', 'open', null, true);

        $this->getJson('/api/teacher/complaints')
            ->assertOk()
            ->assertJsonCount(1, 'complaints')
            ->assertJsonCount(1, 'complaints.0.histories');

        // Cross-role access blocked (teacher cannot access student complaints API)
        $this->getJson('/api/student/complaints')->assertForbidden();

        // Student submits via API
        Sanctum::actingAs($student->user);
        $this->postJson('/api/student/complaints', [
            'category' => 'app_issue',
            'subject' => 'রেজাল্ট পিডিএফ খুলছে না',
            'description' => 'মোবাইলে রেজাল্ট ডাউনলোড বাটন কাজ করছে না।',
        ])->assertCreated()
            ->assertJsonPath('complaint.complainant_type', 'student');

        // Guardian submits via API
        Sanctum::actingAs($guardian);
        $this->postJson('/api/guardian/complaints', [
            'category' => 'attendance',
            'subject' => 'হাজিরা নোটিফিকেশন দেরিতে আসছে',
            'description' => 'সন্তানের প্রবেশের এসএমএস ৩০ মিনিট পরে আসছে।',
        ])->assertCreated()
            ->assertJsonPath('complaint.complainant_type', 'guardian');
    }
}
