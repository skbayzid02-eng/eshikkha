<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AccountTransaction;
use App\Models\Institution;
use App\Models\LibraryBook;
use App\Models\LibraryCategory;
use App\Models\LibraryIssue;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_library_management_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.library'))
            ->assertOk()
            ->assertSee('গ্রন্থাগার ব্যবস্থাপনা (Library Management)')
            ->assertSee('+ শিক্ষার্থীকে বই প্রদান');
    }

    public function test_full_library_workflow_category_book_issue_late_return_fine_collection_and_ledger(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = $this->getOrCreateStudent($institution);

        // 1. Create Category
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.categories.store'), [
                'name' => 'বিজ্ঞান ও গণিত',
                'code' => 'SCI-01',
                'shelf_location' => 'শেলফ B-২',
            ])
            ->assertRedirect(route('institution.library', ['tab' => 'categories']));

        $category = LibraryCategory::where('institution_id', $institution->id)
            ->where('name', 'বিজ্ঞান ও গণিত')
            ->firstOrFail();

        // 2. Create Book with 1 copy and 10 taka/day fine rate
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.books.store'), [
                'library_category_id' => $category->id,
                'title' => 'উচ্চতর গণিত সহায়িকা',
                'author' => 'ড. জাফর ইকবাল',
                'isbn' => '978-984-0001',
                'shelf_no' => 'B-2',
                'price' => 350,
                'total_copies' => 1,
                'daily_fine_rate' => 10,
            ])
            ->assertRedirect(route('institution.library', ['tab' => 'books']));

        $book = LibraryBook::where('institution_id', $institution->id)
            ->where('title', 'উচ্চতর গণিত সহায়িকা')
            ->firstOrFail();

        $this->assertSame(1, $book->available_copies);

        // 3. Issue book to student (due 5 days ago to test late fine)
        $issueDate = now()->subDays(12)->toDateString();
        $dueDate = now()->subDays(5)->toDateString();

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.issues.store'), [
                'library_book_id' => $book->id,
                'student_id' => $student->id,
                'issue_date' => $issueDate,
                'due_date' => $dueDate,
            ])
            ->assertRedirect(route('institution.library', ['tab' => 'issues']));

        $book->refresh();
        $this->assertSame(0, $book->available_copies);

        // Cannot delete book while actively issued
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.library.books.destroy', $book))
            ->assertSessionHas('error');

        $issue = LibraryIssue::where('library_book_id', $book->id)
            ->where('student_id', $student->id)
            ->firstOrFail();

        $this->assertTrue($issue->isOverdue());
        $this->assertSame(5, $issue->currentLateDays());
        $this->assertEquals(50.0, $issue->estimatedFine());

        // 4. Return book today (5 days late -> 5 * 10 = 50 taka unpaid fine)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.issues.return', $issue), [
                'return_date' => now()->toDateString(),
                'fine_action' => 'unpaid',
            ])
            ->assertRedirect(route('institution.library', ['tab' => 'fines']));

        $book->refresh();
        $issue->refresh();

        $this->assertSame(1, $book->available_copies);
        $this->assertSame(LibraryIssue::STATUS_RETURNED, $issue->status);
        $this->assertSame(5, $issue->late_days);
        $this->assertEquals(50.0, (float) $issue->fine_amount);
        $this->assertSame('unpaid', $issue->fine_status);

        // 5. Collect unpaid fine -> posts income transaction to AccountTransaction ledger
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.issues.collect-fine', $issue), [
                'payment_method' => 'Cash',
            ])
            ->assertRedirect(route('institution.library', ['tab' => 'fines']));

        $issue->refresh();
        $this->assertSame('paid', $issue->fine_status);
        $this->assertEquals(50.0, (float) $issue->fine_paid_amount);
        $this->assertNotNull($issue->account_transaction_id);

        $tx = AccountTransaction::findOrFail($issue->account_transaction_id);
        $this->assertSame('income', $tx->type);
        $this->assertEquals(50.0, (float) $tx->amount);

        // 6. Print views render cleanly
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.library.print', ['mode' => 'receipt', 'issue_id' => $issue->id]))
            ->assertOk()
            ->assertSee($issue->issue_no)
            ->assertSee('উচ্চতর গণিত সহায়িকা');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.library.print', ['mode' => 'catalog']))
            ->assertOk()
            ->assertSee('উচ্চতর গণিত সহায়িকা');
    }

    public function test_can_waive_late_return_fine(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = $this->getOrCreateStudent($institution);

        $book = LibraryBook::create([
            'institution_id' => $institution->id,
            'title' => 'বাংলা ব্যাকরণ',
            'accession_no' => 'BK-9001',
            'total_copies' => 3,
            'available_copies' => 2,
            'daily_fine_rate' => 5,
            'status' => 'active',
        ]);

        $issue = LibraryIssue::create([
            'institution_id' => $institution->id,
            'library_book_id' => $book->id,
            'student_id' => $student->id,
            'issue_no' => 'LIB-WAIVE-001',
            'issue_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->subDays(4)->toDateString(),
            'returned_at' => now(),
            'status' => LibraryIssue::STATUS_RETURNED,
            'daily_fine_rate' => 5,
            'late_days' => 4,
            'fine_amount' => 20,
            'fine_status' => 'unpaid',
        ]);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.issues.waive-fine', $issue))
            ->assertRedirect(route('institution.library', ['tab' => 'fines']));

        $issue->refresh();
        $this->assertSame('waived', $issue->fine_status);
        $this->assertEquals(0.0, $issue->dueFineAmount());
    }

    public function test_cross_tenant_library_actions_are_blocked(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $this->markTestSkipped('Requires at least 2 seeded institutions.');
        }

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminB = $this->getAdminUser($instB);
        $studentA = $this->getOrCreateStudent($instA);

        $bookA = LibraryBook::create([
            'institution_id' => $instA->id,
            'title' => 'প্রতিষ্ঠান ক বই',
            'accession_no' => 'BK-TENANT-1',
            'total_copies' => 2,
            'available_copies' => 1,
            'daily_fine_rate' => 5,
            'status' => 'active',
        ]);

        $issueA = LibraryIssue::create([
            'institution_id' => $instA->id,
            'library_book_id' => $bookA->id,
            'student_id' => $studentA->id,
            'issue_no' => 'LIB-TENANT-001',
            'issue_date' => now()->subDays(5)->toDateString(),
            'due_date' => now()->subDays(1)->toDateString(),
            'status' => LibraryIssue::STATUS_ISSUED,
            'daily_fine_rate' => 5,
            'fine_status' => 'none',
        ]);

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.library.issues.return', $issueA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->delete(route('institution.library.books.destroy', $bookA))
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
                'name' => 'অষ্টম শ্রেণি',
                'numeric_level' => 8,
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
            'name' => 'সাদিয়া আক্তার',
            'gender' => 'female',
            'guardian_name' => 'মোঃ আনোয়ার হোসেন',
            'guardian_phone' => '01722334455',
            'guardian_relation' => 'পিতা',
            'status' => 'active',
        ]);
    }
}
