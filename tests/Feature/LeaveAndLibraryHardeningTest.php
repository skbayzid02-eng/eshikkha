<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\LibraryBook;
use App\Models\LibraryCategory;
use App\Models\LibraryIssue;
use App\Models\SchoolCalendarEvent;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\Teacher;
use App\Models\TeacherLeave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LeaveAndLibraryHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(): array
    {
        $institution = Institution::create([
            'name' => 'Central High',
            'slug' => 'central-high',
            'code' => 'CTR-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01700000000',
            'email' => 'central@example.edu.bd',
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

        $studentUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'student',
            'status' => 'active',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $studentUser->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'CTR-ADM-01',
            'roll_number' => 1,
            'name' => 'রাফি আহমেদ',
            'gender' => 'male',
            'guardian_name' => 'রহিম আহমেদ',
            'guardian_phone' => '01711223344',
            'status' => 'active',
        ]);

        $teacher = Teacher::create([
            'institution_id' => $institution->id,
            'employee_id' => 'EMP-CTR-01',
            'name' => 'কামাল উদ্দিন',
            'designation' => 'Senior Teacher',
            'department' => 'Math',
            'phone' => '01755667788',
            'email' => 'kamal@central.edu.bd',
            'status' => 'active',
        ]);

        return [$institution, $admin, $year, $class, $section, $student, $teacher];
    }

    public function test_teacher_and_student_leaves_enforce_holidays_approver_user_id_guardian_check_attendance_sync_and_history_protection(): void
    {
        [$institution, $admin, $year, $class, $section, $student, $teacher] = $this->seedContext();

        // Add a public holiday on 2026-07-06 (Monday); 2026-07-03 is Friday (weekend).
        // Range 2026-07-02 (Thu) to 2026-07-07 (Tue) = 6 calendar days - 1 Friday - 1 Holiday = 4 working days!
        SchoolCalendarEvent::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'title' => 'National Holiday',
            'event_type' => 'holiday',
            'start_date' => '2026-07-06',
            'end_date' => '2026-07-06',
        ]);

        // 1. Teacher leave excludes Friday + Holiday -> days_count = 4
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teacher-leaves.store'), [
                'teacher_id' => $teacher->id,
                'leave_type' => 'casual',
                'title' => 'Family Trip',
                'start_date' => '2026-07-02',
                'end_date' => '2026-07-07',
                'reason' => 'Family event',
            ])
            ->assertSessionHas('success');

        $teacherLeave = TeacherLeave::where('teacher_id', $teacher->id)->firstOrFail();
        $this->assertSame(4, (int) $teacherLeave->days_count);

        // 2. Approve teacher leave records approved_by_user_id & second approve is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teacher-leaves.approve', $teacherLeave))
            ->assertSessionHas('success');

        $this->assertSame($admin->id, $teacherLeave->fresh()->approved_by_user_id);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.teacher-leaves.approve', $teacherLeave))
            ->assertSessionHas('error');

        // 3. Deleting teacher leave history is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.teacher-leaves.destroy', $teacherLeave))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('teacher_leaves', ['id' => $teacherLeave->id]);

        // 4. Student leave with mismatched guardian_phone is rejected
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.student-leaves.store'), [
                'student_id' => $student->id,
                'applied_by_type' => 'guardian',
                'guardian_phone' => '01999999999',
                'leave_type' => 'sick',
                'title' => 'Fever',
                'start_date' => '2026-07-12',
                'end_date' => '2026-07-13',
                'reason' => 'High fever',
            ])
            ->assertSessionHasErrors('guardian_phone');

        // 5. Valid student leave -> approve records approved_by_user_id, syncs excused Attendance, and notifies student
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.student-leaves.store'), [
                'student_id' => $student->id,
                'applied_by_type' => 'guardian',
                'guardian_phone' => '01711223344',
                'leave_type' => 'sick',
                'title' => 'Fever',
                'start_date' => '2026-07-12',
                'end_date' => '2026-07-13',
                'reason' => 'High fever',
            ])
            ->assertSessionHas('success');

        $studentLeave = StudentLeave::where('student_id', $student->id)->firstOrFail();

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.student-leaves.approve', $studentLeave))
            ->assertSessionHas('success');

        $this->assertSame($admin->id, $studentLeave->fresh()->approved_by_user_id);
        $this->assertDatabaseHas('attendances', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'status' => 'excused',
        ]);
        $this->assertDatabaseHas('push_notifications', [
            'institution_id' => $institution->id,
            'user_id' => $student->user_id,
            'type' => 'student_leave',
        ]);

        // Deleting student leave history is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.student-leaves.destroy', $studentLeave))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('student_leaves', ['id' => $studentLeave->id]);
    }

    public function test_library_enforces_isbn_uniqueness_locked_last_copy_issue_single_fine_ledger_and_history_delete_guard(): void
    {
        [$institution, $admin, $year, $class, $section, $student] = $this->seedContext();

        $student2 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'CTR-ADM-02',
            'roll_number' => 2,
            'name' => 'সাকিব আল হাসান',
            'gender' => 'male',
            'guardian_name' => 'G2',
            'guardian_phone' => '01722334455',
            'status' => 'active',
        ]);

        $cat = LibraryCategory::create([
            'institution_id' => $institution->id,
            'name' => 'Science',
            'code' => 'SCI',
        ]);

        // 1. Store book with ISBN and 1 copy -> duplicate ISBN must be rejected
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.books.store'), [
                'library_category_id' => $cat->id,
                'title' => 'Physics Part 1',
                'isbn' => '978-984-0001',
                'total_copies' => 1,
                'daily_fine_rate' => 10,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.books.store'), [
                'library_category_id' => $cat->id,
                'title' => 'Physics Duplicate',
                'isbn' => '978-984-0001',
                'total_copies' => 2,
                'daily_fine_rate' => 10,
            ])
            ->assertSessionHasErrors('isbn');

        $book = LibraryBook::where('isbn', '978-984-0001')->firstOrFail();

        // 2. Issue last copy to student1 -> available_copies becomes 0; student2 is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.issues.store'), [
                'library_book_id' => $book->id,
                'student_id' => $student->id,
                'issue_date' => '2026-06-01',
                'due_date' => '2026-06-05',
            ])
            ->assertSessionHas('success');

        $this->assertSame(0, (int) $book->fresh()->available_copies);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.issues.store'), [
                'library_book_id' => $book->id,
                'student_id' => $student2->id,
                'issue_date' => '2026-06-02',
                'due_date' => '2026-06-06',
            ])
            ->assertSessionHas('error');

        $issue = LibraryIssue::where('library_book_id', $book->id)->firstOrFail();

        // 3. Return 3 days late with pay_now -> stock restored to 1, fine 30 posted to ledger with recorded_by_user_id, double return blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.issues.return', $issue), [
                'return_date' => '2026-06-08',
                'fine_action' => 'pay_now',
                'payment_method' => 'Cash',
            ])
            ->assertSessionHas('success');

        $this->assertSame(1, (int) $book->fresh()->available_copies);
        $this->assertNotNull($issue->fresh()->fine_calculated_at);
        $this->assertSame(30.0, (float) $issue->fresh()->fine_amount);
        $this->assertDatabaseHas('account_transactions', [
            'institution_id' => $institution->id,
            'transaction_ref' => $issue->issue_no,
            'amount' => 30,
            'recorded_by_user_id' => $admin->id,
        ]);

        // Second return attempt blocked (prevents double fine / double stock increment)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.library.issues.return', $issue), [
                'return_date' => '2026-06-10',
                'fine_action' => 'pay_now',
            ])
            ->assertSessionHas('error');
        $this->assertSame(1, (int) $book->fresh()->available_copies);

        // 4. Book with historical issue record cannot be deleted
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.library.books.destroy', $book))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('library_books', ['id' => $book->id]);
    }
}
