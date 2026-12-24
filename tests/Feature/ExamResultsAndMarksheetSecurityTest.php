<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExamResultsAndMarksheetSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{institution: Institution, class: AcademicClass, section: Section, userA: User, studentA: Student, userB: User, studentB: Student}
     */
    private function createStudentsFixture(): array
    {
        $institution = Institution::create([
            'name' => 'Chattogram Collegiate School',
            'slug' => 'chattogram-collegiate-'.uniqid(),
            'code' => 'CCS-301',
            'eiin' => '104210',
            'type' => 'govt_high_school',
            'phone' => '01811000111',
            'email' => 'info@ccs.edu.bd',
            'address' => 'Chattogram',
            'district' => 'Chattogram',
            'division' => 'Chattogram',
            'status' => 'active',
            'student_app_enabled' => true,
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 10',
            'numeric_level' => 10,
            'group' => 'science',
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'Karnaphuli',
            'shift' => 'morning',
            'room_number' => 'Room 401',
        ]);

        $userA = User::create([
            'institution_id' => $institution->id,
            'name' => 'Samiul Haque',
            'email' => 'samiul@ccs.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $studentA = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $userA->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Samiul Haque',
            'roll_number' => '1',
            'admission_number' => 'CCS-ADM-2026-001',
            'gender' => 'male',
            'guardian_name' => 'Mizanur Rahman',
            'guardian_phone' => '01811223344',
            'status' => 'active',
        ]);

        $userB = User::create([
            'institution_id' => $institution->id,
            'name' => 'Nusrat Jahan',
            'email' => 'nusrat@ccs.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $studentB = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $userB->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Nusrat Jahan',
            'roll_number' => '2',
            'admission_number' => 'CCS-ADM-2026-002',
            'gender' => 'female',
            'guardian_name' => 'Jamal Uddin',
            'guardian_phone' => '01811556677',
            'status' => 'active',
        ]);

        return [
            'institution' => $institution,
            'class' => $class,
            'section' => $section,
            'userA' => $userA,
            'studentA' => $studentA,
            'userB' => $userB,
            'studentB' => $studentB,
        ];
    }

    public function test_student_without_results_gets_empty_state_and_no_demo_gpa(): void
    {
        $f = $this->createStudentsFixture();
        $this->actingAs($f['userA'], 'sanctum');

        // 42: No fake 4.15 / 8.64 / A+ GPA when no results exist
        $this->getJson('/api/student/academic-results')
            ->assertStatus(200)
            ->assertJsonPath('data.has_results', false)
            ->assertJsonPath('data.gpa', 0)
            ->assertJsonPath('data.cgpa', 0)
            ->assertJsonPath('data.grade', 'N/A')
            ->assertJsonPath('data.subject_marks', [])
            ->assertJsonPath('data.pdf_marksheet_url', '');

        $this->getJson('/api/student/results')
            ->assertStatus(200)
            ->assertJsonPath('has_results', false)
            ->assertJsonPath('gpa', 0)
            ->assertJsonPath('letter_grade', 'N/A')
            ->assertJsonPath('year_wise_history', []);
    }

    public function test_real_exam_results_gpa_grade_rules_year_history_marksheet_and_ownership_permission(): void
    {
        $f = $this->createStudentsFixture();

        // Past Year 2025 Exam (85% -> A+ 5.00, 72% -> A 4.00 => GPA 4.50, Grade A)
        $exam2025 = Exam::create([
            'institution_id' => $f['institution']->id,
            'academic_class_id' => $f['class']->id,
            'title' => 'Annual Exam 2025',
            'session_year' => '2025',
            'start_date' => '2025-11-10',
            'end_date' => '2025-11-20',
            'status' => 'published',
        ]);
        ExamResult::create([
            'institution_id' => $f['institution']->id,
            'exam_id' => $exam2025->id,
            'student_id' => $f['studentA']->id,
            'subject_name' => 'Physics',
            'obtained_marks' => 85,
            'total_marks' => 100,
            'grade' => 'A+',
            'grade_point' => 5.00,
        ]);
        ExamResult::create([
            'institution_id' => $f['institution']->id,
            'exam_id' => $exam2025->id,
            'student_id' => $f['studentA']->id,
            'subject_name' => 'Chemistry',
            'obtained_marks' => 72,
            'total_marks' => 100,
            'grade' => 'A',
            'grade_point' => 4.00,
        ]);

        // Current Year 2026 Exam where student fails one subject (25/100 => F) => Overall GPA must be 0.00 & Grade F
        $exam2026 = Exam::create([
            'institution_id' => $f['institution']->id,
            'academic_class_id' => $f['class']->id,
            'title' => 'Half Yearly 2026',
            'session_year' => '2026',
            'start_date' => '2026-06-10',
            'end_date' => '2026-06-18',
            'status' => 'published',
        ]);
        ExamResult::create([
            'institution_id' => $f['institution']->id,
            'exam_id' => $exam2026->id,
            'student_id' => $f['studentA']->id,
            'subject_name' => 'Mathematics',
            'obtained_marks' => 90,
            'total_marks' => 100,
            'grade' => 'A+',
            'grade_point' => 5.00,
        ]);
        ExamResult::create([
            'institution_id' => $f['institution']->id,
            'exam_id' => $exam2026->id,
            'student_id' => $f['studentA']->id,
            'subject_name' => 'English',
            'obtained_marks' => 25,
            'total_marks' => 100,
            'grade' => 'F',
            'grade_point' => 0.00,
        ]);

        $this->actingAs($f['userA'], 'sanctum');

        // 37 & 38: Exam 2025 exact GPA (4.50) & Grade (A)
        $res2025 = $this->getJson("/api/student/academic-results?exam_id={$exam2025->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.has_results', true)
            ->assertJsonPath('data.gpa', 4.5)
            ->assertJsonPath('data.grade', 'A')
            ->assertJsonPath('data.status', 'promoted')
            ->assertJsonPath('data.total_marks_obtained', 157)
            ->assertJsonPath('data.total_marks_possible', 200);

        // 41: Year-wise history includes both 2026 & 2025 in descending order
        $historyYears = collect($res2025->json('data.year_wise_history'))->pluck('year')->all();
        $this->assertSame(['2026', '2025'], $historyYears);

        // 41: Year filter (?year=2025) returns only 2025 results
        $this->getJson('/api/student/results?year=2025')
            ->assertStatus(200)
            ->assertJsonPath('gpa', 4.5)
            ->assertJsonPath('letter_grade', 'A')
            ->assertJsonCount(1, 'year_wise_history');

        // 38: Exam 2026 with one failed subject (<33%) MUST compute GPA 0 & Grade F
        $this->getJson("/api/student/academic-results?exam_id={$exam2026->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.gpa', 0)
            ->assertJsonPath('data.grade', 'F')
            ->assertJsonPath('data.status', 'failed');

        // 39: Marksheet download returns 200 with printable marksheet & Content-Disposition header
        $pdfRes = $this->get("/api/student/marksheet/{$exam2025->id}/pdf");
        $pdfRes->assertStatus(200);
        $this->assertStringContainsString('marksheet-', (string) $pdfRes->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Samiul Haque', $pdfRes->getContent());

        // 43: Student B CANNOT view Student A's results or download Student A's marksheet (403 Forbidden)
        $this->actingAs($f['userB'], 'sanctum');
        $otherId = $f['studentA']->id;
        $this->getJson("/api/student/results?student_id={$otherId}")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_student_id');
        $this->getJson("/api/student/academic-results?student_id={$otherId}")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_student_id');
        $this->getJson("/api/student/marksheet/{$exam2025->id}/pdf?student_id={$otherId}")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_student_id');
    }
}
