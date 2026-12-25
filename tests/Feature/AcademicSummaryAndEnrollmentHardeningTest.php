<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentExamSummary;
use App\Models\StudentPromotionHistory;
use App\Models\SubjectInternalMark;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class AcademicSummaryAndEnrollmentHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $suffix): array
    {
        $institution = Institution::create([
            'name' => "School {$suffix}",
            'slug' => "school-{$suffix}",
            'code' => "SCH-{$suffix}",
            'eiin' => (string) (600000 + crc32($suffix) % 300000),
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'address' => '123 School Road',
            'phone' => '01700000002',
            'email' => "info-{$suffix}@example.test",
            'status' => 'active',
        ]);

        $year = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'program_type' => 'school',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'name' => 'A',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => "ADM-{$suffix}-001",
            'roll_number' => '1',
            'name' => "Student {$suffix}",
            'gender' => 'male',
            'guardian_name' => "Guardian {$suffix}",
            'guardian_phone' => '01722222222',
            'status' => 'active',
        ]);

        $admin = User::create([
            'institution_id' => $institution->id,
            'name' => "Admin {$suffix}",
            'email' => "admin-{$suffix}@example.test",
            'password' => bcrypt('password'),
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        return [$institution, $year, $class, $section, $student, $admin];
    }

    public function test_student_exam_summary_has_no_fake_defaults_and_blocks_incomplete_results(): void
    {
        [$inst, $year, $class, , $student] = $this->createTenant('sum');

        $exam = Exam::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'title' => 'Half Yearly 2026',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
            'session_year' => 2026,
        ]);

        // Pending summary must NOT fabricate GPA 5.00, A+, rank 1, or promoted
        $pending = StudentExamSummary::create([
            'institution_id' => $inst->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
        ]);
        $pending->refresh();

        $this->assertNull($pending->gpa);
        $this->assertNull($pending->grade);
        $this->assertNull($pending->class_merit_rank);
        $this->assertNull($pending->section_merit_rank);
        $this->assertNull($pending->total_students_class);
        $this->assertNull($pending->total_students_section);
        $this->assertSame('pending', $pending->status);

        // Finalizing summary without ExamResults must be rejected
        try {
            $pending->update([
                'total_marks_possible' => 100,
                'total_marks_obtained' => 80,
                'gpa' => 5.00,
                'grade' => 'A+',
                'status' => 'passed',
            ]);
            $this->fail('Expected finalizing summary without exam_results to fail.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('no exam results', $e->getMessage());
        }
    }

    public function test_subject_internal_marks_have_null_attendance_default_decimal_precision_and_unique_item(): void
    {
        [$inst, $year, $class, , $student] = $this->createTenant('int');

        $exam = Exam::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'title' => 'Midterm 2026',
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-10',
            'session_year' => 2026,
        ]);

        $examResult = ExamResult::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'subject_name' => 'Physics',
            'total_marks' => 100,
            'obtained_marks' => 75.50,
            'grade' => 'A',
            'grade_point' => 4.00,
        ]);

        // Without attendance records, calculated rate is null (NOT 85.0)
        $this->assertNull(SubjectInternalMark::calculateAttendanceRateForResult($examResult));

        $item = SubjectInternalMark::create([
            'exam_result_id' => $examResult->id,
            'item_name' => 'Assignment 1',
            'marks_obtained' => 18.75,
            'total_marks' => 20.00,
        ]);
        $item->refresh();

        $this->assertNull($item->attendance_rate);
        $this->assertSame('18.75', (string) $item->marks_obtained);

        // Duplicate (exam_result_id, item_name) blocked by DB unique constraint
        $duplicateBlocked = false;
        try {
            SubjectInternalMark::create([
                'exam_result_id' => $examResult->id,
                'item_name' => 'Assignment 1',
                'marks_obtained' => 19.00,
                'total_marks' => 20.00,
            ]);
        } catch (QueryException) {
            $duplicateBlocked = true;
        }
        $this->assertTrue($duplicateBlocked, 'Duplicate internal assessment item_name must be blocked.');

        // With real attendance records, rate is calculated accurately
        Attendance::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'student_id' => $student->id,
            'date' => '2026-05-02',
            'status' => 'present',
        ]);
        Attendance::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'student_id' => $student->id,
            'date' => '2026-05-03',
            'status' => 'absent',
        ]);

        $this->assertSame(50.0, SubjectInternalMark::calculateAttendanceRateForResult($examResult));
    }

    public function test_academic_year_single_current_constraint_enrollment_isolation_and_promotion_history(): void
    {
        [$instA, $year2026, $class9, $sec9A, $stuA, $adminA] = $this->createTenant('ay-a');
        [, , , , $stuB] = $this->createTenant('ay-b');

        // Database blocks creating a second is_current = true year in same institution
        $secondCurrentBlocked = false;
        try {
            AcademicYear::create([
                'institution_id' => $instA->id,
                'name' => '2027',
                'start_date' => '2027-01-01',
                'end_date' => '2027-12-31',
                'is_current' => true,
            ]);
        } catch (QueryException) {
            $secondCurrentBlocked = true;
        }
        $this->assertTrue($secondCurrentBlocked, 'Second is_current=true academic year in same institution must be blocked.');

        // Non-current year succeeds, and activateAcademicYear switches atomically
        $year2027 = AcademicYear::create([
            'institution_id' => $instA->id,
            'name' => '2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_current' => false,
        ]);

        $this->actingAs($adminA)
            ->post(route('institution.academic-years.activate', $year2027))
            ->assertRedirect();

        $this->assertFalse($year2026->fresh()->is_current);
        $this->assertTrue($year2027->fresh()->is_current);

        // Cross-institution student in StudentEnrollment rejected
        try {
            StudentEnrollment::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $year2026->id,
                'student_id' => $stuB->id,
                'academic_class_id' => $class9->id,
                'section_id' => $sec9A->id,
                'roll_number' => 1,
                'status' => 'enrolled',
            ]);
            $this->fail('Expected cross-institution student enrollment to fail.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // Promotion preserves old enrollment and writes StudentPromotionHistory
        $class10 = AcademicClass::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $year2027->id,
            'name' => 'Class 10',
            'numeric_level' => 10,
            'program_type' => 'school',
        ]);
        $sec10A = Section::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $year2027->id,
            'academic_class_id' => $class10->id,
            'name' => 'A',
        ]);

        $this->actingAs($adminA)
            ->post(route('institution.academic-years.promote'), [
                'from_academic_year_id' => $year2026->id,
                'to_academic_year_id' => $year2027->id,
                'from_class_id' => $class9->id,
                'to_class_id' => $class10->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('student_enrollments', [
            'institution_id' => $instA->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $stuA->id,
            'academic_class_id' => $class9->id,
            'status' => 'promoted',
        ]);

        $this->assertDatabaseHas('student_enrollments', [
            'institution_id' => $instA->id,
            'academic_year_id' => $year2027->id,
            'student_id' => $stuA->id,
            'academic_class_id' => $class10->id,
            'section_id' => $sec10A->id,
            'status' => 'enrolled',
        ]);

        $this->assertDatabaseHas('student_promotion_histories', [
            'institution_id' => $instA->id,
            'student_id' => $stuA->id,
            'from_academic_year_id' => $year2026->id,
            'to_academic_year_id' => $year2027->id,
            'from_class_id' => $class9->id,
            'to_class_id' => $class10->id,
            'from_section_id' => $sec9A->id,
            'to_section_id' => $sec10A->id,
            'promoted_by_user_id' => $adminA->id,
        ]);
        $this->assertSame(1, StudentPromotionHistory::where('student_id', $stuA->id)->count());
    }
}
