<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\AccountHead;
use App\Models\AccountTransaction;
use App\Models\AdmissionApplication;
use App\Models\AdmissionSession;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\InstitutionRole;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentFeeLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdmissionAndFinancialLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(): array
    {
        $institution = Institution::create([
            'name' => 'Ledger Academy',
            'slug' => 'ledger-academy',
            'code' => 'LDG-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01700000000',
            'email' => 'ledger@example.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);

        $admin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $year = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'academic_year_id' => $year->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'LDG-ADM-001',
            'roll_number' => 1,
            'name' => 'নাহিদ হাসান',
            'gender' => 'male',
            'guardian_name' => 'Guardian',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        return [$institution, $admin, $year, $class, $section, $student];
    }

    public function test_admission_enforces_exam_max_marks_merit_lock_waitlist_seat_limit_double_pay_and_refund_ledger(): void
    {
        [$institution, $admin, $year, $class] = $this->seedContext();
        InstitutionRole::ensureDefaultsForInstitution($institution);

        $officeAdminRole = $institution->institutionRoles()->where('slug', 'office_admin')->firstOrFail();
        $officeAdmin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'institution_role_id' => $officeAdminRole->id,
            'status' => 'active',
        ]);

        $session = AdmissionSession::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'title' => 'Admission 2026',
            'code' => 'ADM-2026',
            'application_start_date' => '2026-01-01',
            'application_end_date' => '2026-12-31',
            'exam_total_marks' => 100,
            'exam_pass_marks' => 40,
            'seat_limit' => 1,
            'application_fee' => 200,
            'admission_fee' => 2000,
            'is_online_open' => true,
            'status' => 'open',
        ]);

        $app1 = AdmissionApplication::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'admission_session_id' => $session->id,
            'academic_class_id' => $class->id,
            'application_no' => 'APP-2026-001',
            'tracking_code' => 'TRK00001',
            'applicant_name' => 'Applicant One',
            'gender' => 'male',
            'guardian_phone' => '01711111111',
            'fee_amount' => 2000,
            'exam_status' => 'passed',
            'exam_total_marks' => 100,
            'exam_obtained_marks' => 85,
            'final_score' => 85,
            'status' => 'submitted',
        ]);

        $app2 = AdmissionApplication::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'admission_session_id' => $session->id,
            'academic_class_id' => $class->id,
            'application_no' => 'APP-2026-002',
            'tracking_code' => 'TRK00002',
            'applicant_name' => 'Applicant Two',
            'gender' => 'female',
            'guardian_phone' => '01722222222',
            'fee_amount' => 2000,
            'exam_status' => 'passed',
            'exam_total_marks' => 100,
            'exam_obtained_marks' => 75,
            'final_score' => 75,
            'status' => 'submitted',
        ]);

        // 1. Exam marks > total marks rejected
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.exam-result', $app1), [
                'exam_total_marks' => 100,
                'exam_obtained_marks' => 105,
            ])
            ->assertSessionHasErrors('exam_obtained_marks');

        // 2. Publish merit list -> seat_limit = 1 approves app1, waitlists app2, locks session
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.results.publish'), [
                'admission_session_id' => $session->id,
                'seat_limit' => 1,
                'auto_allocate' => true,
            ])
            ->assertSessionHas('success');

        $this->assertTrue($session->fresh()->merit_locked);
        $this->assertSame(AdmissionApplication::STATUS_APPROVED, $app1->fresh()->status);
        $this->assertSame(AdmissionApplication::STATUS_WAITLISTED, $app2->fresh()->status);

        // 3. Re-publishing locked merit list without edit_published_results is blocked (403)
        $this->actingAs($officeAdmin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.results.publish'), [
                'admission_session_id' => $session->id,
            ])
            ->assertForbidden();

        // 4. Promoting app2 from waitlist while seat_limit (1) is full must be blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.promote-waitlist', $app2))
            ->assertSessionHas('error');

        // 5. Collect full admission fee once -> succeeds; second charge is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.collect-fee', $app1), [
                'received_amount' => 2000,
                'payment_method' => 'bKash',
                'transaction_id' => 'BKASH-ADM-999',
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('account_transactions', [
            'institution_id' => $institution->id,
            'transaction_ref' => 'BKASH-ADM-999',
            'recorded_by_user_id' => $admin->id,
            'amount' => 2000,
        ]);

        // Double payment must be rejected
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.collect-fee', $app1), [
                'received_amount' => 500,
                'payment_method' => 'Cash',
            ])
            ->assertSessionHasErrors('received_amount');

        // 6. Refund > paid_amount rejected; valid refund creates reverse AccountTransaction
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.cancel', $app1), [
                'cancellation_reason' => 'Moved abroad',
                'refund_amount' => 2500,
            ])
            ->assertSessionHasErrors('refund_amount');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.admissions.applications.cancel', $app1), [
                'cancellation_reason' => 'Moved abroad',
                'refund_amount' => 1500,
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('account_transactions', [
            'institution_id' => $institution->id,
            'type' => 'expense',
            'is_reversal' => true,
            'amount' => 1500,
            'recorded_by_user_id' => $admin->id,
        ]);
    }

    public function test_fee_ledger_handles_locks_waivers_duplicate_refs_refunds_head_protection_audits_and_reports(): void
    {
        [$institution, $admin, $year, $class, $section, $student] = $this->seedContext();
        $ledger = app(StudentFeeLedgerService::class);

        $fee = Fee::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'student_id' => $student->id,
            'invoice_no' => 'INV-2026-001',
            'title' => 'Tuition Fee',
            'category' => 'মাসিক বেতন',
            'amount' => 1000,
            'discount_amount' => 100,
            'waiver_amount' => 100,
            'waiver_reason' => 'Merit Scholarship',
            'due_date' => '2026-06-30',
            'status' => 'unpaid',
            'paid_amount' => 0,
            'recorded_by_user_id' => $admin->id,
        ]);

        // Net payable is 1000 - 100 - 100 = 800
        $this->assertSame(800.0, $fee->netPayableAmount());

        // 1. Partial payment of 500 -> fee status = partial, paid_amount = 500
        $payment = $ledger->collectPayment($institution, $student, [
            'fee_id' => $fee->id,
            'received_amount' => 500,
            'payment_method' => 'Nagad',
            'transaction_id' => 'NAGAD-TX-101',
            'academic_year_id' => $year->id,
        ], $admin);

        $fee->refresh();
        $this->assertSame('partial', $fee->status);
        $this->assertSame(500.0, (float) $fee->paid_amount);

        // 2. Duplicate transaction_ref must throw ValidationException
        $dupRejected = false;
        try {
            $ledger->collectPayment($institution, $student, [
                'fee_id' => $fee->id,
                'received_amount' => 300,
                'payment_method' => 'Nagad',
                'transaction_id' => 'NAGAD-TX-101',
                'academic_year_id' => $year->id,
            ], $admin);
        } catch (ValidationException) {
            $dupRejected = true;
        }
        $this->assertTrue($dupRejected, 'Duplicate payment transaction_ref must be rejected.');

        // 3. Refund 200 -> decrements paid_amount to 300 & posts reverse ledger transaction
        $ledger->refundPayment($institution, $payment, 200, 'Overcharge adjustment', $admin);

        $fee->refresh();
        $this->assertSame(300.0, (float) $fee->paid_amount);
        $this->assertSame('partial', $fee->status);
        $this->assertDatabaseHas('student_fee_payments', [
            'reversed_payment_id' => $payment->id,
            'is_refund' => true,
            'amount' => -200,
        ]);
        $this->assertDatabaseHas('account_transactions', [
            'institution_id' => $institution->id,
            'type' => 'expense',
            'is_reversal' => true,
            'amount' => 200,
            'recorded_by_user_id' => $admin->id,
        ]);

        // 4. Account Head with transactions is soft-deleted (transactions preserved)
        $head = AccountHead::create([
            'institution_id' => $institution->id,
            'name' => 'বিদ্যুৎ বিল',
            'type' => 'expense',
            'status' => 'active',
        ]);

        $tx = AccountTransaction::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'account_head_id' => $head->id,
            'voucher_no' => 'VCH-EXP-001',
            'type' => 'expense',
            'category_name' => $head->name,
            'title' => 'June Electricity Bill',
            'amount' => 1500,
            'payment_method' => 'Bank',
            'transaction_date' => now()->toDateString(),
            'recorded_by' => $admin->name,
            'recorded_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.fees-accounts.heads.destroy', $head))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('account_heads', ['id' => $head->id]);
        $this->assertDatabaseHas('account_transactions', ['id' => $tx->id]);

        // 5. Editing transaction records AccountTransactionAudit
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->put(route('institution.fees-accounts.transactions.update', $tx), [
                'title' => 'June Electricity Bill (Revised)',
                'amount' => 1600,
                'payment_method' => 'Bank',
                'transaction_date' => now()->toDateString(),
                'edit_reason' => 'Corrected meter bill amount',
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('account_transaction_audits', [
            'account_transaction_id' => $tx->id,
            'action' => 'updated',
            'reason' => 'Corrected meter bill amount',
            'edited_by_user_id' => $admin->id,
        ]);

        // 6. Financial reports summary returns daily by payment method & monthly income/expense for active year only
        $reportRes = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->getJson(route('institution.fees-accounts.reports.summary'));

        $reportRes->assertOk()
            ->assertJsonStructure([
                'institution_id',
                'academic_year_id',
                'daily_collection_by_method',
                'monthly_summary' => ['total_income', 'total_expense', 'net_balance'],
            ]);
    }
}
