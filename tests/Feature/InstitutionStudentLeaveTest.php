<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionStudentLeaveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_student_leave_management_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.student-leaves'))
            ->assertOk()
            ->assertSee('শিক্ষার্থী ছুটি ব্যবস্থাপনা (Student Leave Management)')
            ->assertSee('অভিভাবকের মাধ্যমে অনলাইন ছুটির আবেদন পোর্টাল');
    }

    public function test_public_guardian_leave_submission_verification_and_status_tracking(): void
    {
        $institution = Institution::firstOrFail();
        $student = $this->getOrCreateStudent($institution);

        $this->get(route('public.student-leave.form', ['institutionCode' => $institution->code]))
            ->assertOk()
            ->assertSee('অভিভাবকের মাধ্যমে ছুটির আবেদন ফরম');

        // Wrong guardian phone is rejected
        $this->post(route('public.student-leave.submit', ['institutionCode' => $institution->code]), [
            'admission_number' => $student->admission_number,
            'guardian_name' => 'অচেনা ব্যক্তি',
            'guardian_phone' => '01999999999',
            'guardian_relation' => 'পিতা',
            'leave_type' => 'sick',
            'title' => 'ভুল ফোন টেস্ট',
            'start_date' => now()->addDays(2)->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'reason' => 'অসুস্থতা',
        ])->assertSessionHas('error');

        // Valid admission_number + guardian_phone succeeds
        $this->post(route('public.student-leave.submit', ['institutionCode' => $institution->code]), [
            'admission_number' => $student->admission_number,
            'guardian_name' => $student->guardian_name,
            'guardian_phone' => $student->guardian_phone,
            'guardian_relation' => 'পিতা',
            'leave_type' => 'sick',
            'title' => 'জ্বরের কারণে ছুটি',
            'start_date' => now()->addDays(2)->toDateString(),
            'end_date' => now()->addDays(4)->toDateString(),
            'reason' => 'গতকাল থেকে প্রচণ্ড জ্বর।',
        ])->assertRedirect(route('public.student-leave.form', [
            'institutionCode' => $institution->code,
            'admission_number' => $student->admission_number,
            'guardian_phone' => $student->guardian_phone,
        ]));

        $leave = StudentLeave::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('title', 'জ্বরের কারণে ছুটি')
            ->firstOrFail();

        $this->assertSame('guardian', $leave->applied_by_type);
        $this->assertSame(3, $leave->days_count);
        $this->assertSame(StudentLeave::STATUS_PENDING, $leave->status);

        // Public status tracker displays submitted leave
        $this->get(route('public.student-leave.form', [
            'institutionCode' => $institution->code,
            'admission_number' => $student->admission_number,
            'guardian_phone' => $student->guardian_phone,
        ]))
            ->assertOk()
            ->assertSee($student->name)
            ->assertSee('জ্বরের কারণে ছুটি');
    }

    public function test_student_leave_approval_cancellation_rejection_history_and_print(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = $this->getOrCreateStudent($institution);

        $startDate = now()->addDays(5)->toDateString();
        $endDate = now()->addDays(6)->toDateString();

        // 1. Store student leave from panel
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.student-leaves.store'), [
                'student_id' => $student->id,
                'applied_by_type' => 'student',
                'leave_type' => 'family',
                'title' => 'পারিবারিক ভ্রমণ',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'reason' => 'পরিবারের সাথে গ্রামের বাড়ি যাচ্ছি।',
            ])
            ->assertRedirect(route('institution.student-leaves', [
                'tab' => 'pending',
                'year' => now()->addDays(5)->year,
            ]));

        $leave = StudentLeave::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('title', 'পারিবারিক ভ্রমণ')
            ->firstOrFail();

        // 2. Overlap is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.student-leaves.store'), [
                'student_id' => $student->id,
                'applied_by_type' => 'guardian',
                'leave_type' => 'sick',
                'title' => 'ওভারল্যাপ ছুটি',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'reason' => 'ওভারল্যাপ যাচাই',
            ])
            ->assertSessionHas('error');

        // 3. Approve leave
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.student-leaves.approve', $leave), [
                'admin_remarks' => 'অনুমোদিত',
            ])
            ->assertRedirect(route('institution.student-leaves', ['tab' => 'pending']));

        $leave->refresh();
        $this->assertSame(StudentLeave::STATUS_APPROVED, $leave->status);
        $this->assertNotNull($leave->approved_by);
        $this->assertNotNull($leave->reviewed_at);

        // 4. Print slip & history register
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.student-leaves.print', ['mode' => 'order', 'leave_id' => $leave->id]))
            ->assertOk()
            ->assertSee($student->name)
            ->assertSee('পারিবারিক ভ্রমণ');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.student-leaves.print', ['mode' => 'history', 'year' => now()->addDays(5)->year]))
            ->assertOk()
            ->assertSee('পারিবারিক ভ্রমণ');

        // 5. Cancel approved leave
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.student-leaves.cancel', $leave), [
                'admin_remarks' => 'ভ্রমণ স্থগিত হয়েছে',
            ])
            ->assertRedirect(route('institution.student-leaves', ['tab' => 'applications']));

        $leave->refresh();
        $this->assertSame(StudentLeave::STATUS_CANCELLED, $leave->status);
        $this->assertNotNull($leave->cancelled_by);

        // 6. Reject another pending leave
        $pendingLeave = StudentLeave::create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'applied_by_type' => 'guardian',
            'guardian_name' => $student->guardian_name,
            'guardian_phone' => $student->guardian_phone,
            'leave_type' => 'personal',
            'title' => 'পরীক্ষার সময় ছুটি',
            'start_date' => now()->addDays(12)->toDateString(),
            'end_date' => now()->addDays(13)->toDateString(),
            'days_count' => 2,
            'reason' => 'ব্যক্তিগত কাজ',
            'status' => StudentLeave::STATUS_PENDING,
        ]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.student-leaves.reject', $pendingLeave), [
                'admin_remarks' => 'পরীক্ষা থাকায় ছুটি মঞ্জুর হয়নি',
            ])
            ->assertRedirect(route('institution.student-leaves', ['tab' => 'pending']));

        $pendingLeave->refresh();
        $this->assertSame(StudentLeave::STATUS_REJECTED, $pendingLeave->status);
    }

    public function test_cross_tenant_student_leave_actions_are_blocked(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $this->markTestSkipped('Requires at least 2 seeded institutions.');
        }

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminB = $this->getAdminUser($instB);
        $studentA = $this->getOrCreateStudent($instA);

        $leaveA = StudentLeave::create([
            'institution_id' => $instA->id,
            'student_id' => $studentA->id,
            'applied_by_type' => 'guardian',
            'leave_type' => 'sick',
            'title' => 'প্রতিষ্ঠান ক ছুটি',
            'start_date' => now()->addDays(3)->toDateString(),
            'end_date' => now()->addDays(4)->toDateString(),
            'days_count' => 2,
            'reason' => 'অসুস্থতা',
            'status' => StudentLeave::STATUS_PENDING,
        ]);

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.student-leaves.approve', $leaveA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.student-leaves.reject', $leaveA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.student-leaves.cancel', $leaveA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->delete(route('institution.student-leaves.destroy', $leaveA))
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

    private function getOrCreateStudent(Institution $institution): Student
    {
        $existing = $institution->students()->first();
        if ($existing) {
            return $existing;
        }

        $class = $institution->academicClasses()->first()
            ?? AcademicClass::create([
                'institution_id' => $institution->id,
                'name' => 'ষষ্ঠ শ্রেণি',
                'numeric_level' => 6,
                'group' => 'general',
                'medium' => 'bangla',
            ]);

        $section = Section::where('academic_class_id', $class->id)->first()
            ?? Section::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $class->id,
                'name' => 'শাখা - ক',
                'shift' => 'morning',
            ]);

        return Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => $institution->code.'-ADM-2026-'.rand(100, 999),
            'roll_number' => 1,
            'name' => 'মাহমুদুল হাসান',
            'gender' => 'male',
            'guardian_name' => 'মোঃ নজরুল ইসলাম',
            'guardian_phone' => '01755667788',
            'guardian_relation' => 'পিতা',
            'status' => 'active',
        ]);
    }
}
