<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\PlatformTransaction;
use App\Models\Student;
use App\Models\StudentAppSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialManagementSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_records_pending_student_payment_and_verifies_it_to_activate_subscription(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $student = Student::with('institution')->firstOrFail();

        // 1. Record a pending 2-device student subscription payment (৳200)
        $this->actingAs($superAdmin)
            ->post(route('super-admin.finance.store'), [
                'transaction_type' => 'student_subscription',
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'devices_count' => 2,
                'payment_method' => 'bKash',
                'payment_reference' => 'BKX-VERIFY-200',
                'payer_phone' => '01711223344',
                'status' => 'pending',
                'billing_period' => date('Y-m'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $transaction = PlatformTransaction::where('payment_reference', 'BKX-VERIFY-200')->firstOrFail();
        $this->assertSame(200, $transaction->amount);
        $this->assertSame('pending', $transaction->status);

        // Appears in Due & Payment Verification queue
        $this->actingAs($superAdmin)
            ->get(route('super-admin.finance', ['tab' => 'dues']))
            ->assertStatus(200)
            ->assertSee($transaction->invoice_no)
            ->assertSee('BKX-VERIFY-200');

        // 2. Verify & approve the payment -> automatically activates StudentAppSubscription
        $this->actingAs($superAdmin)
            ->post(route('super-admin.finance.verify', $transaction->id), [
                'payment_reference' => 'BKX-VERIFY-200',
                'verification_notes' => 'bKash মার্চেন্ট স্টেটমেন্টে পাওয়া গেছে।',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $transaction->refresh();
        $this->assertSame('verified', $transaction->status);
        $this->assertNotNull($transaction->verified_at);
        $this->assertSame($superAdmin->id, $transaction->verified_by_user_id);

        $subscription = StudentAppSubscription::where('student_id', $student->id)->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(2, $subscription->allowed_devices);
        $this->assertSame(200, $subscription->total_amount);

        // Audit log persisted
        $this->assertDatabaseHas('activity_logs', [
            'category' => 'finance',
            'action' => 'finance.payment_verified',
            'subject_id' => $transaction->id,
        ]);
    }

    public function test_super_admin_rejects_invalid_payment_with_required_reason(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $institution = Institution::firstOrFail();

        $transaction = PlatformTransaction::create([
            'invoice_no' => PlatformTransaction::generateInvoiceNumber(),
            'institution_id' => $institution->id,
            'transaction_type' => 'institution_billing',
            'devices_count' => 1,
            'amount' => 500,
            'payment_method' => 'Nagad',
            'payment_reference' => 'FAKE-TRX-999',
            'status' => 'pending',
        ]);

        // Empty reason is rejected by validation
        $this->actingAs($superAdmin)
            ->post(route('super-admin.finance.reject', $transaction->id), [
                'rejection_reason' => '',
            ])
            ->assertSessionHasErrors('rejection_reason');

        // Valid reason rejects payment
        $this->actingAs($superAdmin)
            ->post(route('super-admin.finance.reject', $transaction->id), [
                'rejection_reason' => 'Nagad TrxID ভুয়া প্রমাণিত হয়েছে।',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $transaction->refresh();
        $this->assertSame('rejected', $transaction->status);
        $this->assertSame('Nagad TrxID ভুয়া প্রমাণিত হয়েছে।', $transaction->rejection_reason);
        $this->assertSame(0, $transaction->netAmount());
    }

    public function test_refund_management_supports_partial_and_full_refunds_and_blocks_over_refund(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $student = Student::firstOrFail();

        // Create directly verified ৳200 student payment
        $this->actingAs($superAdmin)
            ->post(route('super-admin.finance.store'), [
                'transaction_type' => 'student_subscription',
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'devices_count' => 2,
                'payment_method' => 'bKash',
                'payment_reference' => 'BKX-REFUND-200',
                'status' => 'verified',
            ])
            ->assertRedirect();

        $transaction = PlatformTransaction::where('payment_reference', 'BKX-REFUND-200')->firstOrFail();

        // 1. Partial refund of ৳100
        $this->actingAs($superAdmin)
            ->post(route('super-admin.finance.refund', $transaction->id), [
                'refund_amount' => 100,
                'refund_reason' => 'শিক্ষার্থী ২টি থেকে ১টি মোবাইলে পরিবর্তন করেছে।',
                'refund_reference' => 'RFND-PART-01',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $transaction->refresh();
        $this->assertSame('partially_refunded', $transaction->status);
        $this->assertSame(100, $transaction->refunded_amount);
        $this->assertSame(100, $transaction->netAmount());
        $this->assertSame(100, $transaction->refundableAmount());

        // 2. Attempting to over-refund (৳150 > remaining ৳100) fails validation
        $this->actingAs($superAdmin)
            ->post(route('super-admin.finance.refund', $transaction->id), [
                'refund_amount' => 150,
                'refund_reason' => 'Over refund attempt',
            ])
            ->assertSessionHasErrors('refund_amount');

        // 3. Refund remaining ৳100 and suspend linked student subscription
        $this->actingAs($superAdmin)
            ->post(route('super-admin.finance.refund', $transaction->id), [
                'refund_amount' => 100,
                'refund_reason' => 'অভিভাবকের অনুরোধে সম্পূর্ণ রিফান্ড।',
                'refund_reference' => 'RFND-FULL-02',
                'suspend_subscription' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $transaction->refresh();
        $this->assertSame('refunded', $transaction->status);
        $this->assertSame(200, $transaction->refunded_amount);
        $this->assertSame(0, $transaction->netAmount());

        $subscription = StudentAppSubscription::where('student_id', $student->id)->firstOrFail();
        $this->assertSame('suspended', $subscription->status);
    }

    public function test_finance_tabs_reports_accounting_and_rbac_enforcement_work_cleanly(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $student = Student::firstOrFail();

        $this->actingAs($superAdmin)
            ->post(route('super-admin.finance.store'), [
                'transaction_type' => 'student_subscription',
                'institution_id' => $student->institution_id,
                'student_id' => $student->id,
                'devices_count' => 1,
                'payment_method' => 'Rocket',
                'payment_reference' => 'RCK-REPORT-100',
                'status' => 'verified',
            ])
            ->assertRedirect();

        // All 7 tabs render cleanly for authorized admin
        foreach (['overview', 'institutions', 'students', 'dues', 'reports', 'refunds', 'ledger'] as $tab) {
            $this->actingAs($superAdmin)
                ->get(route('super-admin.finance', ['tab' => $tab, 'year' => date('Y')]))
                ->assertStatus(200)
                ->assertSee('Financial Management System');
        }

        // Ledger search by TrxID finds exact record
        $this->actingAs($superAdmin)
            ->get(route('super-admin.finance', ['tab' => 'ledger', 'search' => 'RCK-REPORT-100']))
            ->assertStatus(200)
            ->assertSee('RCK-REPORT-100');

        // RBAC enforcement
        $staffWithoutFinance = User::create([
            'name' => 'Notice Staff',
            'email' => 'nofinance@eshikkha.com',
            'password' => 'Secret@2026',
            'role' => 'super_admin_staff',
            'employee_code' => 'EMP-9101',
            'admin_role_title' => 'Notice Officer',
            'admin_permissions' => ['manage_notices'],
            'status' => 'active',
        ]);

        $billingOfficer = User::create([
            'name' => 'Billing Officer',
            'email' => 'billing@eshikkha.com',
            'password' => 'Secret@2026',
            'role' => 'super_admin_staff',
            'employee_code' => 'EMP-9102',
            'admin_role_title' => 'Accounts Officer',
            'admin_permissions' => ['manage_finances'],
            'status' => 'active',
        ]);

        $institutionAdmin = User::where('role', 'institution_admin')->firstOrFail();

        $this->actingAs($staffWithoutFinance)->get(route('super-admin.finance'))->assertStatus(403);
        $this->actingAs($institutionAdmin)->get(route('super-admin.finance'))->assertStatus(403);
        $this->actingAs($billingOfficer)->get(route('super-admin.finance'))->assertStatus(200);
    }
}
