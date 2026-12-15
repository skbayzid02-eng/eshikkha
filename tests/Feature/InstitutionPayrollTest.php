<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Teacher;
use App\Models\TeacherPayroll;
use App\Models\TeacherSalaryStructure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionPayrollTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_payroll_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.payroll'))
            ->assertOk()
            ->assertSee('শিক্ষক পে-রোল ও বেতন ব্যবস্থাপনা (Payroll)')
            ->assertSee('পে-রোল জেনারেট');
    }

    public function test_can_setup_salary_structure_generate_monthly_payroll_disburse_print_and_export(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $teacher = Teacher::create([
            'institution_id' => $institution->id,
            'employee_id' => 'TCH-PAY-01',
            'name' => 'মোঃ সাইফুল ইসলাম',
            'designation' => 'সিনিয়র শিক্ষক',
            'department' => 'গণিত',
            'phone' => '01722000111',
            'email' => 'saiful.payroll@example.com',
            'status' => 'active',
        ]);

        // 1. Setup salary structure
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.payroll.structures.store'), [
                'teacher_id' => $teacher->id,
                'pay_grade' => 'MPO গ্রেড-৯',
                'basic_salary' => 22000,
                'house_rent_allowance' => 3000,
                'medical_allowance' => 1500,
                'transport_allowance' => 500,
                'other_allowance' => 0,
                'provident_fund_deduction' => 1000,
                'tax_deduction' => 0,
                'payment_method' => 'bank',
                'bank_name' => 'সোনালী ব্যাংক',
                'account_number' => '1234567890',
            ])
            ->assertRedirect();

        $structure = TeacherSalaryStructure::where('teacher_id', $teacher->id)->firstOrFail();
        $this->assertEquals(27000.0, $structure->gross_salary);
        $this->assertEquals(26000.0, $structure->net_salary);

        // 2. Generate Monthly Payroll with 50% Festival Bonus (50% of 22000 = 11000 -> Gross 38000 -> Net 37000)
        $month = '2026-12';
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.payroll.generate'), [
                'payroll_month' => $month,
                'bonus_percentage' => 50,
                'flat_bonus' => 0,
                'remarks' => 'বিজয় দিবস ও উৎসব বোনাসসহ',
            ])
            ->assertRedirect(route('institution.payroll', ['month' => $month, 'tab' => 'sheet']));

        $payroll = TeacherPayroll::where('teacher_id', $teacher->id)
            ->where('payroll_month', $month)
            ->firstOrFail();

        $this->assertEquals(11000.0, (float) $payroll->bonus_amount);
        $this->assertEquals(38000.0, (float) $payroll->gross_salary);
        $this->assertEquals(37000.0, (float) $payroll->net_salary);
        $this->assertSame('unpaid', $payroll->payment_status);

        // 3. Pay individual payslip
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.payroll.pay', $payroll), [
                'paid_amount' => 37000,
                'payment_method' => 'bank',
                'transaction_ref' => 'CHQ-2026-88',
            ])
            ->assertRedirect();

        $payroll->refresh();
        $this->assertSame('paid', $payroll->payment_status);
        $this->assertEquals(37000.0, (float) $payroll->paid_amount);
        $this->assertNotNull($payroll->paid_at);

        // 4. Print views (sheet, payslip, payslips-bulk)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.payroll.print', ['mode' => 'sheet', 'month' => $month]))
            ->assertOk()
            ->assertSee($teacher->name)
            ->assertSee('মাসিক বেতন শিট');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.payroll.print', ['mode' => 'payslip', 'payroll_id' => $payroll->id]))
            ->assertOk()
            ->assertSee($payroll->payslip_no)
            ->assertSee('বেতন স্লিপ (PAYSLIP)');

        // 5. CSV export
        $csv = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.payroll.export-csv', ['month' => $month]));

        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
        $this->assertStringContainsString($teacher->name, $csv->streamedContent());
    }

    public function test_manual_payroll_entry_bulk_disburse_and_cross_tenant_isolation(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $instA = $institutions[0];
            $instB = Institution::create([
                'name' => 'অন্য পে-রোল প্রতিষ্ঠান',
                'slug' => 'other-payroll-inst',
                'code' => 'OTH-PAY',
                'type' => 'school',
                'status' => 'active',
            ]);
        } else {
            $instA = $institutions[0];
            $instB = $institutions[1];
        }

        $adminA = $this->getAdminUser($instA);

        $teacherA = Teacher::create([
            'institution_id' => $instA->id,
            'employee_id' => 'TCH-A-99',
            'name' => 'ফারহানা আক্তার',
            'designation' => 'সহকারী শিক্ষক',
            'department' => 'ইংরেজি',
            'phone' => '01722000222',
            'email' => 'farhana.payroll@example.com',
            'status' => 'active',
        ]);

        // Manual entry with absent & advance deduction
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.payroll.manual.store'), [
                'teacher_id' => $teacherA->id,
                'payroll_month' => '2026-11',
                'basic_salary' => 20000,
                'house_rent_allowance' => 2000,
                'bonus_amount' => 1000,
                'absent_days' => 2,
                'absent_deduction' => 1000,
                'advance_deduction' => 2000,
                'payment_method' => 'bkash',
            ])
            ->assertRedirect();

        $pA = TeacherPayroll::where('teacher_id', $teacherA->id)->where('payroll_month', '2026-11')->firstOrFail();
        $this->assertEquals(20000.0, (float) $pA->net_salary); // 23000 - 3000

        // Bulk pay all unpaid of 2026-11
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.payroll.pay-all'), [
                'payroll_month' => '2026-11',
                'payment_method' => 'bkash',
                'transaction_ref' => 'BK-BATCH-11',
            ])
            ->assertRedirect();

        $pA->refresh();
        $this->assertSame('paid', $pA->payment_status);
        $this->assertSame('BK-BATCH-11', $pA->transaction_ref);

        // Cross-tenant isolation: instB payroll cannot be paid or deleted by instA
        $teacherB = Teacher::create([
            'institution_id' => $instB->id,
            'employee_id' => 'TCH-B-99',
            'name' => 'অন্য প্রতিষ্ঠানের শিক্ষক',
            'designation' => 'শিক্ষক',
            'department' => 'বাংলা',
            'phone' => '01722000333',
            'email' => 'other.payroll@example.com',
            'status' => 'active',
        ]);
        $pB = TeacherPayroll::create([
            'institution_id' => $instB->id,
            'teacher_id' => $teacherB->id,
            'payroll_month' => '2026-11',
            'month_label' => 'নভেম্বর ২০২৬',
            'payslip_no' => 'PAY-202611-OTHER-99',
            'basic_salary' => 15000,
            'gross_salary' => 15000,
            'net_salary' => 15000,
            'payment_status' => 'unpaid',
            'payment_method' => 'cash',
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.payroll.pay', $pB), [
                'paid_amount' => 15000,
                'payment_method' => 'cash',
            ])
            ->assertNotFound();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.payroll.destroy', $pB))
            ->assertNotFound();
    }

    private function getAdminUser(Institution $institution): User
    {
        return User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
    }
}
