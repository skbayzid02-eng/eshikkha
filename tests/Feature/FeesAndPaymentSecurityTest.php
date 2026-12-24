<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FeesAndPaymentSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{institution: Institution, userA: User, studentA: Student, userB: User, studentB: Student, fee: Fee}
     */
    private function createFeeFixture(): array
    {
        $institution = Institution::create([
            'name' => 'Barishal Zilla School',
            'slug' => 'barishal-zilla-school-'.uniqid(),
            'code' => 'BZS-501',
            'eiin' => '100740',
            'type' => 'govt_high_school',
            'phone' => '01718000111',
            'email' => 'info@bzs.edu.bd',
            'address' => 'Barishal',
            'district' => 'Barishal',
            'division' => 'Barishal',
            'status' => 'active',
            'student_app_enabled' => true,
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'group' => 'science',
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'Kirtankhola',
            'shift' => 'morning',
            'room_number' => 'Room 309',
        ]);

        $userA = User::create([
            'institution_id' => $institution->id,
            'name' => 'Tanmoy Das',
            'email' => 'tanmoy@bzs.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $studentA = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $userA->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Tanmoy Das',
            'roll_number' => '6',
            'admission_number' => 'BZS-ADM-2026-006',
            'gender' => 'male',
            'guardian_name' => 'Subrata Das',
            'guardian_phone' => '01718112233',
            'status' => 'active',
        ]);

        $userB = User::create([
            'institution_id' => $institution->id,
            'name' => 'Rafiul Islam',
            'email' => 'rafiul@bzs.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $studentB = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $userB->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Rafiul Islam',
            'roll_number' => '8',
            'admission_number' => 'BZS-ADM-2026-008',
            'gender' => 'male',
            'guardian_name' => 'Kamrul Islam',
            'guardian_phone' => '01718445566',
            'status' => 'active',
        ]);

        $fee = Fee::create([
            'institution_id' => $institution->id,
            'student_id' => $studentA->id,
            'invoice_no' => 'INV-BZS-2026-001',
            'title' => 'Monthly Tuition Fee - December 2026',
            'category' => 'মাসিক বেতন',
            'amount' => 1500,
            'paid_amount' => 0,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'unpaid',
        ]);

        return [
            'institution' => $institution,
            'userA' => $userA,
            'studentA' => $studentA,
            'userB' => $userB,
            'studentB' => $studentB,
            'fee' => $fee,
        ];
    }

    public function test_real_fee_ledger_payment_confirmation_duplicate_protection_receipt_and_history(): void
    {
        $f = $this->createFeeFixture();
        $this->actingAs($f['userA'], 'sanctum');

        // 53 & 54: Real Fee Ledger & accurate initial due (1500)
        $this->getJson('/api/student/fees')
            ->assertStatus(200)
            ->assertJsonPath('summary.total_billed', 1500)
            ->assertJsonPath('summary.total_paid', 0)
            ->assertJsonPath('summary.total_due', 1500);

        // 55: Overpayment exceeding due (2000 > 1500) rejected with 422
        $this->postJson("/api/student/fees/{$f['fee']->id}/pay", [
            'payment_method' => 'bKash',
            'account_number' => '01718112233',
            'amount' => 2000,
            'idempotency_key' => 'IDEMP-OVER-1',
        ])->assertStatus(422)->assertJsonPath('error_code', 'amount_exceeds_due');

        // 55 & 56: Partial payment of 1000 confirmed by server
        $pay1 = $this->postJson("/api/student/fees/{$f['fee']->id}/pay", [
            'payment_method' => 'bKash',
            'account_number' => '01718112233',
            'amount' => 1000,
            'idempotency_key' => 'IDEMP-TXN-100',
        ])->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('verified', true)
            ->assertJsonPath('summary.total_paid', 1000)
            ->assertJsonPath('summary.total_due', 500);

        $paymentId = $pay1->json('payment_id');
        $receiptNo = $pay1->json('receipt_no');
        $this->assertNotEmpty($receiptNo);

        // 57: Retrying the SAME idempotency_key returns 409 Conflict (duplicate transaction blocked)
        $this->postJson("/api/student/fees/{$f['fee']->id}/pay", [
            'payment_method' => 'bKash',
            'account_number' => '01718112233',
            'amount' => 1000,
            'idempotency_key' => 'IDEMP-TXN-100',
        ])->assertStatus(409)->assertJsonPath('error_code', 'duplicate_transaction');

        // Pay remaining 500 -> fee becomes settled (due = 0)
        $this->postJson("/api/student/fees/{$f['fee']->id}/pay", [
            'payment_method' => 'Nagad',
            'account_number' => '01718112233',
            'amount' => 500,
            'idempotency_key' => 'IDEMP-TXN-101',
        ])->assertStatus(200)
            ->assertJsonPath('summary.total_paid', 1500)
            ->assertJsonPath('summary.total_due', 0);

        // 57: Paying an already-paid fee returns 409 Conflict (fee_already_paid)
        $this->postJson("/api/student/fees/{$f['fee']->id}/pay", [
            'payment_method' => 'Rocket',
            'account_number' => '01718112233',
            'amount' => 100,
            'idempotency_key' => 'IDEMP-TXN-102',
        ])->assertStatus(409)->assertJsonPath('error_code', 'fee_already_paid');

        // 58: Download official receipt PDF/HTML returns 200 with Content-Disposition & student/receipt info
        $receiptRes = $this->get("/api/student/payments/{$paymentId}/receipt");
        $receiptRes->assertStatus(200);
        $this->assertStringContainsString($receiptNo, (string) $receiptRes->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Tanmoy Das', $receiptRes->getContent());

        // 59: Complete payment history includes both transactions with receipt_url
        $historyRes = $this->getJson('/api/student/fees')->assertStatus(200);
        $historyRes->assertJsonCount(2, 'payments')
            ->assertJsonPath('summary.payments_count', 2);
        $this->assertNotEmpty($historyRes->json('payments.0.receipt_url'));

        // Ownership check: Student B cannot view Student A's fees or receipt
        $this->actingAs($f['userB'], 'sanctum');
        $this->getJson("/api/student/fees?student_id={$f['studentA']->id}")->assertStatus(403);
        $this->getJson("/api/student/payments/{$paymentId}/receipt?student_id={$f['studentA']->id}")->assertStatus(403);
    }
}
