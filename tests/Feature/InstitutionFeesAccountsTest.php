<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AccountHead;
use App\Models\AccountTransaction;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionFeesAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_fees_accounts_page_renders_and_seeds_default_account_heads(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.fees-accounts'))
            ->assertOk()
            ->assertSee('ফি ও অ্যাকাউন্টস (Fees & Accounts)')
            ->assertSee('আয়-ব্যয় লেজার ও ক্যাশবুক');

        $this->assertGreaterThanOrEqual(10, AccountHead::where('institution_id', $institution->id)->count());
    }

    public function test_bulk_class_fee_generation_partial_and_full_collection_auto_posts_to_ledger_and_prints_receipt(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'অ্যাকাউন্টস টেস্ট শ্রেণি',
            'numeric_level' => 7,
        ]);
        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'ক',
            'shift' => 'day',
        ]);
        $student = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'ACC-TEST-001',
            'roll_number' => '1',
            'name' => 'রাকিবুল ইসলাম',
            'guardian_name' => 'অভিভাবক',
            'guardian_phone' => '01744000111',
            'status' => 'active',
        ]);

        // 1. Bulk generate class fee
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.fees-accounts.bulk-fees'), [
                'academic_class_id' => $class->id,
                'title' => 'ডিসেম্বর ২০২৬ টিউশন ফি',
                'amount' => 2000,
                'due_date' => now()->addDays(7)->toDateString(),
            ])
            ->assertRedirect(route('institution.fees-accounts', ['tab' => 'fees']));

        $fee = Fee::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('title', 'ডিসেম্বর ২০২৬ টিউশন ফি')
            ->firstOrFail();

        // 2. Partial payment (800 of 2000) -> status partial + income voucher created
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.fees-accounts.fees.collect', $fee), [
                'received_amount' => 800,
                'payment_method' => 'bKash',
                'transaction_id' => 'BK-PART-01',
            ])
            ->assertRedirect();

        $fee->refresh();
        $this->assertSame('partial', $fee->status);
        $this->assertEquals(800.0, (float) $fee->paid_amount);

        // 3. Remaining payment (1200) -> status paid + second income voucher created
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.fees-accounts.fees.collect', $fee), [
                'received_amount' => 1200,
                'payment_method' => 'Cash',
            ])
            ->assertRedirect();

        $fee->refresh();
        $this->assertSame('paid', $fee->status);
        $this->assertEquals(2000.0, (float) $fee->paid_amount);

        $ledgerSum = AccountTransaction::where('fee_id', $fee->id)->where('type', 'income')->sum('amount');
        $this->assertEquals(2000.0, (float) $ledgerSum);

        // 4. Print Money Receipt
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.fees-accounts.print', ['mode' => 'receipt', 'fee_id' => $fee->id]))
            ->assertOk()
            ->assertSee('মানি রসিদ (Money Receipt)')
            ->assertSee('রাকিবুল ইসলাম');
    }

    public function test_can_manage_heads_record_income_and_expense_vouchers_print_and_export_csv(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        // 1. Add custom Expense Head
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.fees-accounts.heads.store'), [
                'type' => 'expense',
                'code' => 'EXP-901',
                'name' => 'সায়েন্স ল্যাবরেটরি সরঞ্জাম',
            ])
            ->assertRedirect(route('institution.fees-accounts', ['tab' => 'heads']));

        $head = AccountHead::where('institution_id', $institution->id)
            ->where('name', 'সায়েন্স ল্যাবরেটরি সরঞ্জাম')
            ->firstOrFail();

        // 2. Record Expense Voucher
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.fees-accounts.transactions.store'), [
                'type' => 'expense',
                'account_head_id' => $head->id,
                'title' => 'রসায়ন ল্যাবের কেমিক্যাল ক্রয়',
                'amount' => 4500,
                'payment_method' => 'Bank',
                'party_name' => 'ঢাকা সায়েন্টিফিক স্টোর',
                'transaction_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('institution.fees-accounts', ['tab' => 'ledger']));

        $tx = AccountTransaction::where('institution_id', $institution->id)
            ->where('title', 'রসায়ন ল্যাবের কেমিক্যাল ক্রয়')
            ->firstOrFail();

        $this->assertStringStartsWith('VCH-EXP-', $tx->voucher_no);

        // 3. Print Voucher & Statement
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.fees-accounts.print', ['mode' => 'voucher', 'transaction_id' => $tx->id]))
            ->assertOk()
            ->assertSee($tx->voucher_no)
            ->assertSee('ব্যয় ভাউচার');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.fees-accounts.print', ['mode' => 'statement']))
            ->assertOk()
            ->assertSee('আয়-ব্যয় হিসাব বিবরণী ও ক্যাশবুক');

        // 4. CSV Export
        $csv = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.fees-accounts.export-csv'));

        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
        $this->assertStringContainsString('রসায়ন ল্যাবের কেমিক্যাল ক্রয়', $csv->streamedContent());

        // 5. Delete transaction & head
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.fees-accounts.transactions.destroy', $tx))
            ->assertRedirect();

        $this->assertDatabaseMissing('account_transactions', ['id' => $tx->id]);
    }

    public function test_cross_tenant_account_actions_return_404(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $instA = $institutions[0];
            $instB = Institution::create([
                'name' => 'অন্য অ্যাকাউন্টস প্রতিষ্ঠান',
                'slug' => 'other-accounts-inst',
                'code' => 'OTH-ACC',
                'type' => 'school',
                'status' => 'active',
            ]);
        } else {
            $instA = $institutions[0];
            $instB = $institutions[1];
        }

        $adminA = $this->getAdminUser($instA);

        $txB = AccountTransaction::create([
            'institution_id' => $instB->id,
            'voucher_no' => 'VCH-EXP-OTHER-999',
            'type' => 'expense',
            'category_name' => 'বিদ্যুৎ বিল',
            'title' => 'অন্য প্রতিষ্ঠানের খরচ',
            'amount' => 1000,
            'payment_method' => 'Cash',
            'transaction_date' => now()->toDateString(),
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.fees-accounts.transactions.destroy', $txB))
            ->assertNotFound();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->get(route('institution.fees-accounts.print', ['mode' => 'voucher', 'transaction_id' => $txB->id]))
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
