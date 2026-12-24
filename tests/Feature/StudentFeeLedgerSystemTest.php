<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\GuardianStudent;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeePayment;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentFeeLedgerSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_teacher_and_institution_fee_payments_sync_across_student_guardian_institution_and_super_admin(): void
    {
        $institution = Institution::firstOrFail();
        $admin = User::where('role', 'institution_admin')
            ->where('institution_id', $institution->id)
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);

        $superAdmin = User::where('role', 'super_admin')->first()
            ?? User::factory()->create(['role' => 'super_admin']);

        $class = AcademicClass::where('institution_id', $institution->id)->firstOrFail();
        $section = Section::where('academic_class_id', $class->id)->firstOrFail();

        $studentUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'student',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'user_id' => $studentUser->id,
            'admission_number' => 'FEE-SYNC-2026-001',
            'roll_number' => 701,
            'name' => 'রাকিবুল ইসলাম ফি টেস্ট',
            'guardian_name' => 'আব্দুল করিম',
            'guardian_phone' => '01711002233',
            'status' => 'active',
        ]);

        $guardianUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'guardian',
        ]);

        GuardianStudent::create([
            'guardian_user_id' => $guardianUser->id,
            'student_id' => $student->id,
            'relationship' => 'father',
            'status' => 'approved',
            'verified_at' => now(),
        ]);

        $teacherUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'teacher',
            'name' => 'মোঃ সাইফুল ইসলাম',
        ]);

        Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-FEE-01',
            'name' => 'মোঃ সাইফুল ইসলাম',
            'designation' => 'সহকারী শিক্ষক',
            'department' => 'গণিত',
            'phone' => '01711998877',
            'email' => $teacherUser->email,
            'status' => 'active',
        ]);

        // 1. Institution Admin adds Exam Fee (৳1500) + Monthly Fee (৳1000) = Total Billed ৳2500
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.fees-accounts.student-payment'), [
                'student_id' => $student->id,
                'action_type' => 'charge',
                'category' => 'পরীক্ষার ফি',
                'title' => 'বার্ষিক পরীক্ষার ফি ২০২৬',
                'bill_amount' => 1500,
                'due_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('institution.fees-accounts', ['tab' => 'student_ledger']));

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.fees-accounts.student-payment'), [
                'student_id' => $student->id,
                'action_type' => 'charge',
                'category' => 'মাসিক বেতন',
                'title' => 'ডিসেম্বর মাসিক বেতন',
                'bill_amount' => 1000,
                'due_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('institution.fees-accounts', ['tab' => 'student_ledger']));

        // 2. Teacher collects ৳2000 from Teacher App (leaves ৳500 due)
        Sanctum::actingAs($teacherUser);
        $this->postJson("/api/teacher/student-fees/{$student->id}/collect", [
            'category' => 'পরীক্ষার ফি',
            'title' => 'পরীক্ষা ও বেতন বাবদ জমা',
            'received_amount' => 2000,
            'payment_method' => 'Cash',
            'notes' => 'শ্রেণিকক্ষে নগদ গ্রহণ',
        ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.total_billed', 2500)
            ->assertJsonPath('summary.total_paid', 2000)
            ->assertJsonPath('summary.total_due', 500)
            ->assertJsonPath('summary.advance_balance', 0)
            ->assertJsonPath('payment.source', StudentFeePayment::SOURCE_TEACHER_APP);

        // 3. Institution Admin collects another ৳1000 -> Total Paid = ৳3000 -> Due = ৳0, Advance/Overpaid = ৳500!
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.fees-accounts.student-payment'), [
                'student_id' => $student->id,
                'action_type' => 'collect',
                'category' => 'আবাসিক ফি',
                'title' => 'অগ্রিম ও বকেয়া পরিশোধ',
                'received_amount' => 1000,
                'payment_method' => 'bKash',
            ])
            ->assertRedirect(route('institution.fees-accounts', ['tab' => 'student_ledger']));

        // 4. Student App immediately sees exact automatic totals (Billed 2500, Paid 3000, Due 0, Advance 500) + both receipts
        Sanctum::actingAs($studentUser);
        $this->getJson('/api/student/fees')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.total_billed', 2500)
            ->assertJsonPath('summary.total_paid', 3000)
            ->assertJsonPath('summary.total_due', 0)
            ->assertJsonPath('summary.advance_balance', 500)
            ->assertJsonPath('summary.balance_status', 'advance')
            ->assertJsonCount(2, 'payments');

        // 5. Guardian App immediately sees exact same totals & receipts for the child
        Sanctum::actingAs($guardianUser);
        $this->getJson("/api/guardian/children/{$student->id}/fees")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.total_billed', 2500)
            ->assertJsonPath('summary.total_paid', 3000)
            ->assertJsonPath('summary.advance_balance', 500)
            ->assertJsonCount(2, 'payments');

        // 6. Teacher App sees updated totals (including Institution Admin payment!)
        Sanctum::actingAs($teacherUser);
        $this->getJson("/api/teacher/student-fees/{$student->id}")
            ->assertOk()
            ->assertJsonPath('summary.total_paid', 3000)
            ->assertJsonPath('summary.advance_balance', 500)
            ->assertJsonCount(2, 'payments');

        // 7. Institution Panel Student Ledger displays student & payments
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.fees-accounts', ['tab' => 'student_ledger']))
            ->assertOk()
            ->assertSee($student->name)
            ->assertSee('মোঃ সাইফুল ইসলাম');

        // 8. Super Admin Panel Student Fees page & Inspect Student page both show synced data
        $this->actingAs($superAdmin)
            ->get(route('super-admin.student-fees', ['institution_id' => $institution->id]))
            ->assertOk()
            ->assertSee($student->name)
            ->assertSee('মোঃ সাইফুল ইসলাম');

        $this->actingAs($superAdmin)
            ->get(route('super-admin.students.inspect', $student->id))
            ->assertOk()
            ->assertSee('শিক্ষার্থীর সম্পূর্ণ ফি ও লেনদেন হিসাব')
            ->assertSee('মোঃ সাইফুল ইসলাম');
    }

    public function test_teacher_cannot_collect_fee_for_other_institution_student(): void
    {
        $institutions = Institution::take(2)->get();
        $this->assertCount(2, $institutions);

        $instA = $institutions[0];
        $instB = $institutions[1];

        $teacherUserA = User::factory()->create([
            'institution_id' => $instA->id,
            'role' => 'teacher',
        ]);

        $classB = AcademicClass::where('institution_id', $instB->id)->firstOrFail();
        $sectionB = Section::where('academic_class_id', $classB->id)->firstOrFail();
        $studentB = Student::create([
            'institution_id' => $instB->id,
            'academic_class_id' => $classB->id,
            'section_id' => $sectionB->id,
            'admission_number' => 'FOREIGN-FEE-999',
            'roll_number' => 999,
            'name' => 'অন্য স্কুলের শিক্ষার্থী',
            'guardian_name' => 'অভিভাবক',
            'guardian_phone' => '01799999999',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUserA);
        $this->postJson("/api/teacher/student-fees/{$studentB->id}/collect", [
            'category' => 'মাসিক বেতন',
            'title' => 'বেতন',
            'received_amount' => 500,
            'payment_method' => 'Cash',
        ])->assertNotFound();
    }
}
