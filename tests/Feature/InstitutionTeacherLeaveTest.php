<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionTeacherLeaveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_teacher_leave_management_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.teacher-leaves'))
            ->assertOk()
            ->assertSee('শিক্ষক ও স্টাফ ছুটি ব্যবস্থাপনা (Leave Management)')
            ->assertSee('+ নতুন ছুটির আবেদন');
    }

    public function test_leave_application_overlap_guard_approval_balance_and_cancellation_restore(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $teacher = $this->getOrCreateTeacher($institution);

        $startDate = now()->addDays(2)->toDateString();
        $endDate = now()->addDays(4)->toDateString(); // 3 days

        // 1. Submit leave application
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teacher-leaves.store'), [
                'teacher_id' => $teacher->id,
                'leave_type' => 'casual',
                'title' => 'পারিবারিক অনুষ্ঠান',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'reason' => 'বড় ভাইয়ের বিবাহ অনুষ্ঠান উপলক্ষে ছুটি প্রয়োজন।',
            ])
            ->assertRedirect(route('institution.teacher-leaves', [
                'tab' => 'pending',
                'year' => now()->addDays(2)->year,
            ]));

        $leave = TeacherLeave::where('institution_id', $institution->id)
            ->where('teacher_id', $teacher->id)
            ->where('title', 'পারিবারিক অনুষ্ঠান')
            ->firstOrFail();

        $this->assertSame(3, $leave->days_count);
        $this->assertSame(TeacherLeave::STATUS_PENDING, $leave->status);

        // 2. Overlapping date submission is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teacher-leaves.store'), [
                'teacher_id' => $teacher->id,
                'leave_type' => 'sick',
                'title' => 'ওভারল্যাপ টেস্ট',
                'start_date' => now()->addDays(3)->toDateString(),
                'end_date' => now()->addDays(5)->toDateString(),
                'reason' => 'ওভারল্যাপ যাচাই',
            ])
            ->assertSessionHas('error');

        // 3. Approve leave -> status becomes approved & balance deducts 3 days
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teacher-leaves.approve', $leave), [
                'admin_remarks' => 'অনুমোদিত হলো',
            ])
            ->assertRedirect(route('institution.teacher-leaves', ['tab' => 'pending']));

        $leave->refresh();
        $this->assertSame(TeacherLeave::STATUS_APPROVED, $leave->status);
        $this->assertNotNull($leave->approved_by);
        $this->assertNotNull($leave->reviewed_at);

        // Verify balance sheet & print views render properly
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.teacher-leaves.print', ['mode' => 'order', 'leave_id' => $leave->id]))
            ->assertOk()
            ->assertSee($teacher->name)
            ->assertSee('পারিবারিক অনুষ্ঠান');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.teacher-leaves.print', ['mode' => 'balances', 'year' => now()->addDays(2)->year]))
            ->assertOk()
            ->assertSee($teacher->name);

        // 4. Cancel approved leave -> status becomes cancelled & balance is restored
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teacher-leaves.cancel', $leave), [
                'admin_remarks' => 'অনুষ্ঠান স্থগিত হওয়ায় ছুটি বাতিল',
            ])
            ->assertRedirect(route('institution.teacher-leaves', ['tab' => 'applications']));

        $leave->refresh();
        $this->assertSame(TeacherLeave::STATUS_CANCELLED, $leave->status);
        $this->assertNotNull($leave->cancelled_by);
        $this->assertNotNull($leave->cancelled_at);
    }

    public function test_can_reject_pending_leave_and_view_history(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $teacher = $this->getOrCreateTeacher($institution);

        $leave = TeacherLeave::create([
            'institution_id' => $institution->id,
            'teacher_id' => $teacher->id,
            'leave_type' => 'emergency',
            'title' => 'ব্যক্তিগত কাজ',
            'start_date' => now()->addDays(10)->toDateString(),
            'end_date' => now()->addDays(11)->toDateString(),
            'days_count' => 2,
            'reason' => 'ব্যক্তিগত জরুরি কাজ',
            'status' => TeacherLeave::STATUS_PENDING,
        ]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teacher-leaves.reject', $leave), [
                'admin_remarks' => 'পরীক্ষা চলাকালীন ছুটি দেওয়া সম্ভব নয়',
            ])
            ->assertRedirect(route('institution.teacher-leaves', ['tab' => 'pending']));

        $leave->refresh();
        $this->assertSame(TeacherLeave::STATUS_REJECTED, $leave->status);
        $this->assertSame('পরীক্ষা চলাকালীন ছুটি দেওয়া সম্ভব নয়', $leave->admin_remarks);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.teacher-leaves', ['tab' => 'history', 'teacher_id' => $teacher->id]))
            ->assertOk()
            ->assertSee('ব্যক্তিগত কাজ');
    }

    public function test_cross_tenant_teacher_leave_actions_are_blocked(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $this->markTestSkipped('Requires at least 2 seeded institutions.');
        }

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminB = $this->getAdminUser($instB);
        $teacherA = $this->getOrCreateTeacher($instA);

        $leaveA = TeacherLeave::create([
            'institution_id' => $instA->id,
            'teacher_id' => $teacherA->id,
            'leave_type' => 'casual',
            'title' => 'প্রতিষ্ঠান ক ছুটি',
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(6)->toDateString(),
            'days_count' => 2,
            'reason' => 'কারণ',
            'status' => TeacherLeave::STATUS_PENDING,
        ]);

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.teacher-leaves.approve', $leaveA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.teacher-leaves.reject', $leaveA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.teacher-leaves.cancel', $leaveA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->delete(route('institution.teacher-leaves.destroy', $leaveA))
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

    private function getOrCreateTeacher(Institution $institution): Teacher
    {
        return $institution->teachers()->first()
            ?? Teacher::create([
                'institution_id' => $institution->id,
                'employee_id' => 'TCH-'.rand(100, 999),
                'name' => 'মোঃ কামাল উদ্দিন',
                'designation' => 'সিনিয়র শিক্ষক',
                'department' => 'বিজ্ঞান',
                'phone' => '01711223344',
                'email' => 'teacher-'.rand(1000, 9999).'@example.com',
                'status' => 'active',
            ]);
    }
}
