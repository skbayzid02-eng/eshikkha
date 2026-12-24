<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentDashboardRealDataTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{institution: Institution, class: AcademicClass, section: Section, user: User, student: Student}
     */
    private function createStudentFixture(string $className = 'Class 8', string $group = 'general'): array
    {
        $institution = Institution::create([
            'name' => 'Rajshahi Model School',
            'slug' => 'rajshahi-model-school-'.uniqid(),
            'code' => 'RMS-'.rand(100, 999),
            'eiin' => (string) rand(100000, 999999),
            'type' => 'govt_high_school',
            'phone' => '01712345678',
            'email' => 'info@rms.edu.bd',
            'address' => 'Rajshahi',
            'district' => 'Rajshahi',
            'division' => 'Rajshahi',
            'status' => 'active',
            'student_app_enabled' => true,
        ]);

        $academicClass = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => $className,
            'numeric_level' => 8,
            'group' => $group,
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $academicClass->id,
            'name' => 'Padma',
            'shift' => 'morning',
            'room_number' => 'Room 204',
        ]);

        $user = User::create([
            'institution_id' => $institution->id,
            'name' => 'Mim Akter',
            'email' => 'mim.'.uniqid().'@rms.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $user->id,
            'academic_class_id' => $academicClass->id,
            'section_id' => $section->id,
            'name' => 'Mim Akter',
            'roll_number' => '7',
            'admission_number' => 'RMS-ADM-2026-007',
            'gender' => 'female',
            'guardian_name' => 'Abdur Rahman',
            'guardian_phone' => '01711223344',
            'status' => 'active',
        ]);

        return [
            'institution' => $institution,
            'class' => $academicClass,
            'section' => $section,
            'user' => $user,
            'student' => $student,
        ];
    }

    public function test_empty_student_dashboard_returns_zeros_and_no_demo_fallbacks(): void
    {
        $fixture = $this->createStudentFixture('Class 8', 'general');
        $this->actingAs($fixture['user'], 'sanctum');

        $portal = $this->getJson('/api/student/portal-data')->assertStatus(200);

        // 19 & 20: Real profile, class, section
        $portal->assertJsonPath('profile.name', 'Mim Akter')
            ->assertJsonPath('profile.class.name', 'Class 8')
            ->assertJsonPath('profile.section.name', 'Padma');

        // 11: Due fees is 0 (never 3500)
        $portal->assertJsonPath('dashboard.fees_summary.due_amount', 0);

        // 12: Attendance is 0 & not_marked (never 96.4/96.5)
        $portal->assertJsonPath('dashboard.attendance.percentage', 0)
            ->assertJsonPath('dashboard.attendance.today_status', 'not_marked')
            ->assertJsonPath('dashboard.attendance.total_days', 0);

        // 13: Results overall_percentage is 0 & N/A (never 58.0/64.6)
        $portal->assertJsonPath('dashboard.results_summary.overall_percentage', 0)
            ->assertJsonPath('dashboard.results_summary.letter_grade', 'N/A')
            ->assertJsonPath('results.overall_percentage', 0)
            ->assertJsonPath('results.terms', []);

        // 14 & 15: No demo subjects or demo practicals when DB has none
        $portal->assertJsonPath('study.subjects', [])
            ->assertJsonPath('study.practicals', []);

        // Profile hub also returns 0 due fees (never 3500)
        $this->getJson('/api/student/profile-hub')
            ->assertStatus(200)
            ->assertJsonPath('fees_and_payments.due_amount', 0);
    }

    public function test_dashboard_returns_real_fees_attendance_results_subjects_and_practicals(): void
    {
        $fixture = $this->createStudentFixture('Class 10', 'science');
        $student = $fixture['student'];
        $institution = $fixture['institution'];
        $class = $fixture['class'];

        // Real Fees: 1500 unpaid + 1000 partially paid (400 paid) => 2100 due
        Fee::create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'invoice_no' => 'INV-2026-001',
            'title' => 'Tuition Fee',
            'amount' => 1500,
            'paid_amount' => 0,
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => 'unpaid',
        ]);
        Fee::create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'invoice_no' => 'INV-2026-002',
            'title' => 'Lab Fee',
            'amount' => 1000,
            'paid_amount' => 400,
            'due_date' => now()->addDays(10)->toDateString(),
            'status' => 'partial',
        ]);

        // Real Attendance: 3 present out of 4 => 75.0%
        foreach ([0, 1, 2] as $daysAgo) {
            Attendance::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $class->id,
                'section_id' => $fixture['section']->id,
                'student_id' => $student->id,
                'date' => now()->subDays($daysAgo)->toDateString(),
                'status' => 'present',
                'remarks' => 'On time',
            ]);
        }
        Attendance::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $fixture['section']->id,
            'student_id' => $student->id,
            'date' => now()->subDays(3)->toDateString(),
            'status' => 'absent',
            'remarks' => 'Sick',
        ]);

        // Real Subjects: Bangla (no practical) + Physics (practical)
        Subject::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'group' => 'general',
            'name' => 'Bangla 1st Paper',
            'code' => 'BAN-101',
            'full_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);
        Subject::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'group' => 'science',
            'name' => 'Physics',
            'code' => 'PHY-136',
            'full_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);

        // Real Exam Result: 170 / 200 => 85.0%
        $exam = Exam::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'title' => 'Half Yearly 2026',
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->subDays(5)->toDateString(),
            'status' => 'published',
        ]);
        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'subject_name' => 'Bangla 1st Paper',
            'obtained_marks' => 80,
            'total_marks' => 100,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);
        ExamResult::create([
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'subject_name' => 'Physics',
            'obtained_marks' => 90,
            'total_marks' => 100,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);

        $this->actingAs($fixture['user'], 'sanctum');

        $portal = $this->getJson('/api/student/portal-data')->assertStatus(200);

        $portal->assertJsonPath('dashboard.fees_summary.due_amount', 2100)
            ->assertJsonPath('dashboard.attendance.percentage', 75)
            ->assertJsonPath('dashboard.attendance.today_status', 'present')
            ->assertJsonPath('dashboard.results_summary.overall_percentage', 85)
            ->assertJsonPath('results.overall_percentage', 85)
            ->assertJsonCount(2, 'study.subjects')
            ->assertJsonPath('study.subjects.0.name', 'Bangla 1st Paper')
            ->assertJsonPath('study.subjects.1.name', 'Physics')
            ->assertJsonCount(1, 'study.practicals')
            ->assertJsonPath('study.practicals.0.subject', 'Physics');

        $this->getJson('/api/student/profile-hub')
            ->assertStatus(200)
            ->assertJsonPath('fees_and_payments.due_amount', 2100);
    }
}
