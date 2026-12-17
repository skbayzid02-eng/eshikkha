<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AccountTransaction;
use App\Models\AdmissionApplication;
use App\Models\AdmissionSession;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionAdmissionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admission_management_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.admissions'))
            ->assertOk()
            ->assertSee('ভর্তি ব্যবস্থাপনা সিস্টেম (Admission Management)')
            ->assertSee('অনলাইন ভর্তি আবেদন ও ফলাফল ট্র্যাকিং পোর্টাল');
    }

    public function test_public_online_admission_submission_and_status_tracking(): void
    {
        $institution = Institution::firstOrFail();
        $academicClass = $this->getOrCreateClass($institution);

        $session = AdmissionSession::create([
            'institution_id' => $institution->id,
            'title' => '২০২৬ অনলাইন ভর্তি সেশন',
            'code' => 'SES-2026-ONL',
            'application_start_date' => now()->subDays(2)->toDateString(),
            'application_end_date' => now()->addDays(20)->toDateString(),
            'exam_total_marks' => 100,
            'exam_pass_marks' => 40,
            'seat_limit' => 2,
            'application_fee' => 200,
            'admission_fee' => 3000,
            'is_online_open' => true,
            'status' => 'open',
        ]);

        // Public page loads without authentication
        $this->get(route('public.admission.form', ['institutionCode' => $institution->code]))
            ->assertOk()
            ->assertSee('অনলাইন ভর্তি আবেদন ফরম')
            ->assertSee($institution->name);

        // Submit online application
        $response = $this->post(route('public.admission.submit', ['institutionCode' => $institution->code]), [
            'admission_session_id' => $session->id,
            'academic_class_id' => $academicClass->id,
            'applicant_name' => 'তানভীর আহমেদ',
            'gender' => 'male',
            'father_name' => 'মোঃ রফিকুল ইসলাম',
            'mother_name' => 'সালমা বেগম',
            'guardian_phone' => '01712345678',
            'present_address' => 'মিরপুর ১০, ঢাকা',
            'previous_institution' => 'আদর্শ প্রাথমিক বিদ্যালয়',
            'quota' => 'general',
        ]);

        $application = AdmissionApplication::where('institution_id', $institution->id)
            ->where('applicant_name', 'তানভীর আহমেদ')
            ->firstOrFail();

        $response->assertRedirect(route('public.admission.form', [
            'institutionCode' => $institution->code,
            'application_no' => $application->application_no,
            'guardian_phone' => '01712345678',
        ]));

        $this->assertSame('online', $application->application_source);
        $this->assertSame(AdmissionApplication::STATUS_SUBMITTED, $application->status);
        $this->assertEquals(3000.0, (float) $application->fee_amount);
        $this->assertNotEmpty($application->exam_roll);

        // Track application status publicly
        $this->get(route('public.admission.form', [
            'institutionCode' => $institution->code,
            'application_no' => $application->application_no,
            'guardian_phone' => '01712345678',
        ]))
            ->assertOk()
            ->assertSee('তানভীর আহমেদ')
            ->assertSee($application->application_no);
    }

    public function test_full_admission_lifecycle_verification_exam_merit_fee_enroll_cancel_and_waitlist_promotion(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $academicClass = $this->getOrCreateClass($institution);
        $section = Section::where('institution_id', $institution->id)
            ->where('academic_class_id', $academicClass->id)
            ->first() ?? Section::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $academicClass->id,
                'name' => 'শাখা - ক',
                'shift' => 'morning',
            ]);

        // 1. Create Admission Session with seat_limit = 1 to test merit + waitlist
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.sessions.store'), [
                'title' => 'ষষ্ঠ শ্রেণি ভর্তি ২০২৬',
                'academic_class_id' => $academicClass->id,
                'application_start_date' => now()->toDateString(),
                'application_end_date' => now()->addDays(15)->toDateString(),
                'exam_date' => now()->addDays(20)->toDateString(),
                'exam_total_marks' => 100,
                'exam_pass_marks' => 40,
                'seat_limit' => 1,
                'application_fee' => 200,
                'admission_fee' => 2500,
                'is_online_open' => 1,
            ])
            ->assertRedirect(route('institution.admissions', ['tab' => 'sessions']));

        $session = AdmissionSession::where('institution_id', $institution->id)
            ->where('title', 'ষষ্ঠ শ্রেণি ভর্তি ২০২৬')
            ->firstOrFail();

        // 2. Create 3 applications (2 will pass, 1 will fail)
        foreach (['আরিফুল ইসলাম', 'নুসরাত জাহান', 'সাকিব হাসান'] as $idx => $name) {
            $this->actingAs($admin)
                ->withSession(['active_institution_id' => $institution->id])
                ->post(route('institution.admissions.applications.store'), [
                    'admission_session_id' => $session->id,
                    'academic_class_id' => $academicClass->id,
                    'application_source' => 'online',
                    'applicant_name' => $name,
                    'gender' => $idx === 1 ? 'female' : 'male',
                    'father_name' => 'পিতা '.$idx,
                    'guardian_phone' => '0170000000'.$idx,
                ])
                ->assertRedirect(route('institution.admissions', ['tab' => 'applications']));
        }

        $app1 = AdmissionApplication::where('applicant_name', 'আরিফুল ইসলাম')->firstOrFail();
        $app2 = AdmissionApplication::where('applicant_name', 'নুসরাত জাহান')->firstOrFail();
        $app3 = AdmissionApplication::where('applicant_name', 'সাকিব হাসান')->firstOrFail();

        // 3. Verify application 1
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.verify', $app1), [
                'action' => 'verify',
                'documents_verified' => 1,
                'verification_notes' => 'জন্ম নিবন্ধন ও প্রশংসাপত্র সঠিক',
            ])
            ->assertRedirect(route('institution.admissions', ['tab' => 'verification']));

        $app1->refresh();
        $this->assertSame(AdmissionApplication::STATUS_VERIFIED, $app1->status);
        $this->assertTrue($app1->documents_verified);

        // 4. Bulk Exam Results entry
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.results.bulk'), [
                'results' => [
                    ['application_id' => $app1->id, 'exam_obtained_marks' => 82, 'viva_marks' => 10],
                    ['application_id' => $app2->id, 'exam_obtained_marks' => 70, 'viva_marks' => 8],
                    ['application_id' => $app3->id, 'exam_obtained_marks' => 25, 'viva_marks' => 5],
                ],
            ])
            ->assertRedirect(route('institution.admissions', ['tab' => 'results']));

        $app1->refresh();
        $app2->refresh();
        $app3->refresh();

        $this->assertSame('passed', $app1->exam_status);
        $this->assertEquals(92.0, (float) $app1->final_score);
        $this->assertSame('passed', $app2->exam_status);
        $this->assertEquals(78.0, (float) $app2->final_score);
        $this->assertSame('failed', $app3->exam_status);

        // 5. Publish Merit List with seat_limit = 1 -> app1 approved (#1), app2 waitlisted (#1)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.results.publish'), [
                'admission_session_id' => $session->id,
                'seat_limit' => 1,
                'auto_allocate' => 1,
            ])
            ->assertRedirect(route('institution.admissions', ['tab' => 'results']));

        $app1->refresh();
        $app2->refresh();

        $this->assertSame(1, $app1->merit_position);
        $this->assertSame(AdmissionApplication::STATUS_APPROVED, $app1->status);
        $this->assertSame(2, $app2->merit_position);
        $this->assertSame(AdmissionApplication::STATUS_WAITLISTED, $app2->status);
        $this->assertSame(1, $app2->waitlist_position);

        // 6. Collect Admission Fee with discount + automatic ledger posting
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.collect-fee', $app1), [
                'fee_amount' => 2500,
                'discount_amount' => 500,
                'received_amount' => 2000,
                'payment_method' => 'bKash',
                'transaction_id' => 'BKASH-ADM-999',
            ])
            ->assertRedirect(route('institution.admissions', ['tab' => 'fees']));

        $app1->refresh();
        $this->assertSame('paid', $app1->fee_status);
        $this->assertEquals(2000.0, (float) $app1->paid_amount);
        $this->assertNotEmpty($app1->receipt_no);
        $this->assertNotNull($app1->account_transaction_id);

        $ledgerTx = AccountTransaction::findOrFail($app1->account_transaction_id);
        $this->assertSame('income', $ledgerTx->type);
        $this->assertEquals(2000.0, (float) $ledgerTx->amount);

        // 7. Print Receipt, Admit Card, Merit List
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.admissions.print', ['mode' => 'receipt', 'application_id' => $app1->id]))
            ->assertOk()
            ->assertSee($app1->receipt_no)
            ->assertSee('আরিফুল ইসলাম');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.admissions.print', ['mode' => 'merit-list']))
            ->assertOk()
            ->assertSee('আরিফুল ইসলাম')
            ->assertSee('নুসরাত জাহান');

        // 8. Confirm Admission -> Enrolls as Active Student + StudentEnrollment
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.confirm', $app1), [
                'section_id' => $section->id,
                'roll_number' => 1,
            ])
            ->assertRedirect(route('institution.admissions', ['tab' => 'fees']));

        $app1->refresh();
        $this->assertSame(AdmissionApplication::STATUS_ADMITTED, $app1->status);
        $this->assertNotNull($app1->student_id);

        $student = Student::findOrFail($app1->student_id);
        $this->assertSame('active', $student->status);
        $this->assertSame('আরিফুল ইসলাম', $student->name);

        // 9. Cancel Admission with refund + Auto-Promote Waitlisted app2
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.cancel', $app1), [
                'cancellation_reason' => 'অভিভাবকের আবেদনে স্থানান্তর',
                'refund_amount' => 1500,
                'auto_promote_waitlist' => 1,
            ])
            ->assertRedirect(route('institution.admissions', ['tab' => 'waitlist']));

        $app1->refresh();
        $app2->refresh();
        $student->refresh();

        $this->assertSame(AdmissionApplication::STATUS_CANCELLED, $app1->status);
        $this->assertEquals(1500.0, (float) $app1->refund_amount);
        $this->assertSame('pending', $app1->refund_status);
        $this->assertSame('inactive', $student->status);

        $enrollment = StudentEnrollment::where('student_id', $student->id)->first();
        if ($enrollment) {
            $this->assertSame('cancelled', $enrollment->status);
        }

        // Waitlisted app2 was auto-promoted to approved!
        $this->assertSame(AdmissionApplication::STATUS_APPROVED, $app2->status);
        $this->assertNull($app2->waitlist_position);
        $this->assertNotNull($app2->promoted_from_waitlist_at);

        // 10. Mark Refund Completed
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.refund', $app1))
            ->assertRedirect(route('institution.admissions', ['tab' => 'waitlist']));

        $app1->refresh();
        $this->assertSame('refunded', $app1->refund_status);
        $this->assertSame('refunded', $app1->fee_status);
    }

    public function test_cross_tenant_admission_access_is_blocked(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $this->markTestSkipped('Requires at least 2 seeded institutions.');
        }

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminB = $this->getAdminUser($instB);

        $classA = $this->getOrCreateClass($instA);

        $appA = AdmissionApplication::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA->id,
            'application_no' => 'TENANT-TEST-0001',
            'tracking_code' => 'TRK12345',
            'applicant_name' => 'প্রতিষ্ঠান ক প্রার্থী',
            'gender' => 'male',
            'guardian_phone' => '01811111111',
            'status' => AdmissionApplication::STATUS_SUBMITTED,
            'fee_amount' => 2000,
        ]);

        // Admin of Institution B cannot verify, collect fee, or cancel Institution A's application
        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.admissions.applications.verify', $appA), [
                'action' => 'approve',
            ])
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.admissions.applications.collect-fee', $appA), [
                'received_amount' => 1000,
                'payment_method' => 'Cash',
            ])
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.admissions.applications.cancel', $appA), [
                'cancellation_reason' => 'Unauthorized',
            ])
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

    private function getOrCreateClass(Institution $institution): AcademicClass
    {
        return $institution->academicClasses()->first()
            ?? AcademicClass::create([
                'institution_id' => $institution->id,
                'name' => 'ষষ্ঠ শ্রেণি (Class 6)',
                'numeric_level' => 6,
                'group' => 'general',
                'medium' => 'bangla',
            ]);
    }
}
