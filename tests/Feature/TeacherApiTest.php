<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\ClassRoutine;
use App\Models\Exam;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\Teacher;
use App\Models\TeacherMessage;
use App\Models\TeacherPayroll;
use App\Models\TeacherSalaryStructure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $teacherUser;

    protected Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->teacherUser = User::where('email', 'teacher@drmc.edu.bd')->firstOrFail();
        $this->teacher = Teacher::where('user_id', $this->teacherUser->id)->firstOrFail();
    }

    public function test_teacher_can_login_with_email_phone_or_employee_id(): void
    {
        foreach ([$this->teacherUser->email, $this->teacherUser->phone, $this->teacher->employee_id] as $identifier) {
            $response = $this->postJson('/api/teacher/login', [
                'email' => $identifier,
                'password' => 'password',
            ]);

            $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                ])
                ->assertJsonStructure([
                    'token',
                    'teacher' => ['id', 'name', 'employee_id', 'designation', 'department', 'email'],
                    'institution' => ['id', 'name', 'code', 'type'],
                ]);
        }
    }

    public function test_unlinked_admin_created_teacher_can_set_any_6_char_password_on_first_login(): void
    {
        $institution = Institution::firstOrFail();
        $unlinked = Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => null,
            'employee_id' => 'EMP-TEST-99',
            'name' => 'Sk Bayzid',
            'designation' => 'সহকারী',
            'department' => 'Bangla',
            'phone' => '01987655411',
            'email' => 'teacher.new@example.com',
            'status' => 'active',
        ]);

        // Password shorter than 6 characters is rejected
        $this->postJson('/api/teacher/login', [
            'email' => 'teacher.new@example.com',
            'password' => '12345',
        ])->assertStatus(422)
            ->assertJson(['success' => false]);

        // Any custom 6+ character password works on first login and becomes saved
        $response = $this->postJson('/api/teacher/login', [
            'email' => 'teacher.new@example.com',
            'password' => 'myPass987',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'teacher' => [
                    'email' => 'teacher.new@example.com',
                    'employee_id' => 'EMP-TEST-99',
                ],
            ]);

        $unlinked->refresh();
        $this->assertNotNull($unlinked->user_id);
        $this->assertDatabaseHas('users', [
            'id' => $unlinked->user_id,
            'email' => 'teacher.new@example.com',
            'role' => 'teacher',
        ]);

        // Subsequent login with wrong password fails
        $this->postJson('/api/teacher/login', [
            'email' => 'teacher.new@example.com',
            'password' => 'otherPass1',
        ])->assertStatus(401);

        // Subsequent login with the teacher's chosen password succeeds
        $this->postJson('/api/teacher/login', [
            'email' => 'teacher.new@example.com',
            'password' => 'myPass987',
        ])->assertStatus(200)->assertJson(['success' => true]);
    }

    public function test_login_fails_with_invalid_password(): void
    {
        $response = $this->postJson('/api/teacher/login', [
            'email' => $this->teacherUser->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    public function test_non_teacher_user_cannot_access_teacher_endpoints(): void
    {
        $studentUser = User::where('role', 'student')->firstOrFail();

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/teacher/dashboard')
            ->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_teacher_can_logout_and_change_password(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');

        $this->postJson('/api/teacher/change-password', [
            'current_password' => 'password',
            'new_password' => 'newpass123',
            'new_password_confirmation' => 'newpass123',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->postJson('/api/teacher/login', [
            'email' => $this->teacherUser->email,
            'password' => 'newpass123',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->postJson('/api/teacher/logout')
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_dashboard_profile_and_routine_return_real_data(): void
    {
        $class = AcademicClass::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $section = Section::where('academic_class_id', $class->id)->first();

        ClassRoutine::create([
            'institution_id' => $this->teacherUser->institution_id,
            'academic_class_id' => $class->id,
            'section_id' => $section?->id,
            'teacher_id' => $this->teacher->id,
            'day' => now()->format('l'),
            'period_number' => 1,
            'subject' => 'উচ্চতর গণিত',
            'start_time' => '08:00 AM',
            'end_time' => '08:45 AM',
            'room' => 'Room 301',
            'is_break' => false,
        ]);

        $this->actingAs($this->teacherUser, 'sanctum');

        $this->getJson('/api/teacher/profile')
            ->assertStatus(200)
            ->assertJsonPath('teacher.employee_id', $this->teacher->employee_id);

        $this->getJson('/api/teacher/dashboard')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonStructure([
                'teacher',
                'institution',
                'stats' => [
                    'total_classes',
                    'total_students',
                    'attendance_today_count',
                    'today_routines_count',
                    'today_reports_count',
                    'homework_count',
                    'unread_messages_count',
                    'pending_leaves_count',
                ],
                'today_routines',
                'classes',
                'recent_notices',
            ]);

        $this->getJson('/api/teacher/routine')
            ->assertStatus(200)
            ->assertJsonPath('routines.0.subject', 'উচ্চতর গণিত');
    }

    public function test_teacher_can_fetch_students_and_submit_class_and_gate_attendance(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');

        $class = AcademicClass::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $student = Student::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $today = now()->toDateString();

        $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class->id,
            'subject_name' => 'গণিত',
            'period_number' => 1,
            'date' => $today,
            'attendances' => [
                ['student_id' => $student->id, 'status' => 'present'],
            ],
        ])->assertStatus(200)->assertJson(['success' => true, 'saved_count' => 1]);

        $this->getJson("/api/teacher/students?academic_class_id={$class->id}&date={$today}&mode=class&period_number=1")
            ->assertStatus(200)
            ->assertJsonPath('students.0.attendance_status', 'present');

        $this->postJson('/api/teacher/gate-attendance', [
            'date' => $today,
            'attendances' => [
                ['student_id' => $student->id, 'status' => 'late', 'gate_number' => 'Gate 1'],
            ],
        ])->assertStatus(200)->assertJson(['success' => true, 'saved_count' => 1]);

        $this->getJson("/api/teacher/students?class_id={$class->id}&date={$today}&mode=gate")
            ->assertStatus(200)
            ->assertJsonPath('students.0.attendance_status', 'late');
    }

    public function test_teacher_can_submit_and_list_class_reports_and_homework(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');

        $class = AcademicClass::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $today = now()->toDateString();

        $this->postJson('/api/teacher/class-reports', [
            'academic_class_id' => $class->id,
            'subject_name' => 'উচ্চতর গণিত',
            'period_number' => 2,
            'date' => $today,
            'class_conducted' => true,
            'topics_covered' => 'ত্রিকোণমিতি অধ্যায় ৮.১',
            'homework_assigned' => 'অনুশীলনী ৮.১ এর ১-৫ নং',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->getJson('/api/teacher/class-reports')
            ->assertStatus(200)
            ->assertJsonPath('reports.data.0.subject_name', 'উচ্চতর গণিত');

        $this->postJson('/api/teacher/homework', [
            'academic_class_id' => $class->id,
            'subject' => 'উচ্চতর গণিত',
            'title' => 'ত্রিকোণমিতি অনুশীলনী',
            'description' => 'বইয়ের ১ থেকে ৫ নম্বর অংক খাতায় সমাধান করো।',
            'due_date' => now()->addDays(2)->toDateString(),
            'total_marks' => 20,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $this->getJson('/api/teacher/homework')
            ->assertStatus(200)
            ->assertJsonFragment(['title' => 'ত্রিকোণমিতি অনুশীলনী']);
    }

    public function test_teacher_can_fetch_exams_and_submit_and_view_marks(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');

        $exam = Exam::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $student = Student::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();

        $this->getJson('/api/teacher/exams')
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonFragment(['id' => $exam->id]);

        $this->postJson('/api/teacher/marks', [
            'exam_id' => $exam->id,
            'subject_name' => 'পদার্থবিজ্ঞান',
            'marks' => [
                [
                    'student_id' => $student->id,
                    'obtained_marks' => 88,
                    'total_marks' => 100,
                ],
            ],
        ])->assertStatus(200)->assertJson(['success' => true, 'saved_count' => 1]);

        $this->getJson("/api/teacher/marks?exam_id={$exam->id}&subject_name=".urlencode('পদার্থবিজ্ঞান'))
            ->assertStatus(200)
            ->assertJsonPath('entries.0.obtained_marks', 88)
            ->assertJsonPath('entries.0.grade', 'A+');
    }

    public function test_teacher_can_manage_leaves_messages_notices_and_payrolls(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');

        $student = Student::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $leave = StudentLeave::create([
            'institution_id' => $this->teacherUser->institution_id,
            'student_id' => $student->id,
            'leave_type' => 'sick',
            'title' => 'জ্বরের জন্য ছুটি',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'days_count' => 2,
            'reason' => 'অসুস্থতা',
            'status' => 'pending',
        ]);

        $this->getJson('/api/teacher/leaves')
            ->assertStatus(200)
            ->assertJsonFragment(['title' => 'জ্বরের জন্য ছুটি']);

        $this->postJson("/api/teacher/leaves/{$leave->id}/status", [
            'status' => 'approved',
        ])->assertStatus(200)->assertJsonPath('leave.status', 'approved');

        $message = TeacherMessage::create([
            'teacher_id' => $this->teacher->id,
            'institution_id' => $this->teacherUser->institution_id,
            'sender_name' => 'Principal',
            'sender_role' => 'institution_admin',
            'category' => 'জরুরী নির্দেশনা',
            'title' => 'মিটিং নোটিশ',
            'message' => 'আগামীকাল সকাল ১০টায় শিক্ষক মিটিং।',
            'is_read' => false,
        ]);

        $this->getJson('/api/teacher/messages')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1);

        $this->postJson("/api/teacher/messages/{$message->id}/read")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        TeacherSalaryStructure::create([
            'institution_id' => $this->teacherUser->institution_id,
            'teacher_id' => $this->teacher->id,
            'pay_grade' => 'Grade-1',
            'basic_salary' => 30000,
            'house_rent_allowance' => 10000,
            'medical_allowance' => 2500,
            'transport_allowance' => 1500,
            'other_allowance' => 0,
            'provident_fund_deduction' => 2000,
            'tax_deduction' => 500,
            'payment_method' => 'bank',
        ]);

        TeacherPayroll::create([
            'institution_id' => $this->teacherUser->institution_id,
            'teacher_id' => $this->teacher->id,
            'payroll_month' => '2026-11',
            'month_label' => 'নভেম্বর ২০২৬',
            'payslip_no' => 'PAY-2026-11-01',
            'basic_salary' => 30000,
            'house_rent_allowance' => 10000,
            'medical_allowance' => 2500,
            'transport_allowance' => 1500,
            'other_allowance' => 0,
            'bonus_amount' => 0,
            'provident_fund_deduction' => 2000,
            'tax_deduction' => 500,
            'absent_days' => 0,
            'absent_deduction' => 0,
            'advance_deduction' => 0,
            'gross_salary' => 44000,
            'total_deduction' => 2500,
            'net_salary' => 41500,
            'paid_amount' => 41500,
            'payment_status' => 'paid',
        ]);

        $this->getJson('/api/teacher/payrolls')
            ->assertStatus(200)
            ->assertJsonPath('payrolls.0.payslip_no', 'PAY-2026-11-01');

        $this->getJson('/api/teacher/notices')
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_cross_tenant_leave_approval_is_forbidden(): void
    {
        $otherInstitution = Institution::where('id', '!=', $this->teacherUser->institution_id)->firstOrFail();
        $otherStudent = Student::where('institution_id', $otherInstitution->id)->firstOrFail();

        $otherLeave = StudentLeave::create([
            'institution_id' => $otherInstitution->id,
            'student_id' => $otherStudent->id,
            'leave_type' => 'casual',
            'title' => 'অন্য প্রতিষ্ঠানের ছুটি',
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'days_count' => 1,
            'reason' => 'পারিবারিক কাজ',
            'status' => 'pending',
        ]);

        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson("/api/teacher/leaves/{$otherLeave->id}/status", ['status' => 'approved'])
            ->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_present_and_late_counts_once_as_present_in_12_month_report(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');

        $class = AcademicClass::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $student = Student::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $year = now()->year + 2;

        // Day 1: Present + Late (dual toggle: status=present, is_late=true -> stored as late, counted ONCE as present)
        $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class->id,
            'subject_name' => 'গণিত',
            'period_number' => 1,
            'date' => "{$year}-01-10",
            'attendances' => [
                ['student_id' => $student->id, 'status' => 'present', 'is_late' => true],
            ],
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'present_count' => 1,
                'late_count' => 1,
                'absent_count' => 0,
            ]);

        // Day 2: Pure present in February
        $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class->id,
            'subject_name' => 'গণিত',
            'period_number' => 1,
            'date' => "{$year}-02-05",
            'attendances' => [
                ['student_id' => $student->id, 'status' => 'present', 'is_late' => false],
            ],
        ])->assertStatus(200);

        // Day 3: Absent in March
        $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class->id,
            'subject_name' => 'গণিত',
            'period_number' => 1,
            'date' => "{$year}-03-12",
            'attendances' => [
                ['student_id' => $student->id, 'status' => 'absent'],
            ],
        ])->assertStatus(200);

        $response = $this->getJson("/api/teacher/attendance/yearly?year={$year}&class_id={$class->id}&student_id={$student->id}");
        $response->assertStatus(200)
            ->assertJsonCount(12, 'months')
            ->assertJsonPath('students_summary.0.present_days', 2)
            ->assertJsonPath('students_summary.0.late_days', 1)
            ->assertJsonPath('students_summary.0.absent_days', 1)
            ->assertJsonPath('students_summary.0.total_days', 3)
            ->assertJsonPath('students_summary.0.months.0.present_days', 1)
            ->assertJsonPath('students_summary.0.months.0.late_days', 1);
    }

    public function test_class_reports_and_homeworks_support_future_plans_owner_only_edit_and_student_visibility(): void
    {
        $class = AcademicClass::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $futureDate = now()->addDays(5)->toDateString();

        // Owner teacher creates a future planned class report & scheduled homework
        $this->actingAs($this->teacherUser, 'sanctum');

        $reportRes = $this->postJson('/api/teacher/class-reports', [
            'academic_class_id' => $class->id,
            'subject_name' => 'পদার্থবিজ্ঞান',
            'period_number' => 3,
            'date' => $futureDate,
            'class_conducted' => true,
            'plan_type' => 'planned',
            'topics_covered' => 'অধ্যায় ৪: কাজ, ক্ষমতা ও শক্তি',
            'next_class_plan' => 'গাণিতিক সমস্যা অনুশীলন',
            'next_class_date' => now()->addDays(7)->toDateString(),
        ])->assertStatus(200)
            ->assertJsonPath('report.plan_type', 'planned')
            ->assertJsonPath('report.can_edit', true);

        $reportId = $reportRes->json('report.id');

        $hwRes = $this->postJson('/api/teacher/homework', [
            'academic_class_id' => $class->id,
            'subject' => 'পদার্থবিজ্ঞান',
            'title' => 'ভবিষ্যৎ অনুশীলনী',
            'description' => 'অধ্যায় ৪ এর সৃজনশীল ১ ও ২।',
            'assigned_date' => $futureDate,
            'due_date' => now()->addDays(8)->toDateString(),
            'total_marks' => 30,
        ])->assertStatus(200)
            ->assertJsonPath('homework.assigned_date', $futureDate)
            ->assertJsonPath('homework.can_edit', true);

        $homeworkId = $hwRes->json('homework.id');

        // Owner CAN update their own report & homework
        $this->putJson("/api/teacher/class-reports/{$reportId}", [
            'topics_covered' => 'অধ্যায় ৪: আপডেটেড পাঠ পরিকল্পনা',
        ])->assertStatus(200)
            ->assertJsonPath('report.topics_covered', 'অধ্যায় ৪: আপডেটেড পাঠ পরিকল্পনা');

        $this->putJson("/api/teacher/homework/{$homeworkId}", [
            'title' => 'আপডেটেড ভবিষ্যৎ অনুশীলনী',
        ])->assertStatus(200)
            ->assertJsonPath('homework.title', 'আপডেটেড ভবিষ্যৎ অনুশীলনী');

        // Another teacher in the SAME institution CANNOT edit owner's report or homework (403)
        $otherTeacherUser = User::create([
            'institution_id' => $this->teacherUser->institution_id,
            'name' => 'অন্য শিক্ষক',
            'email' => 'other-teacher@drmc.edu.bd',
            'phone' => '01715009999',
            'role' => 'teacher',
            'password' => 'password',
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $this->teacherUser->institution_id,
            'user_id' => $otherTeacherUser->id,
            'employee_id' => 'EMP-DRMC-99',
            'name' => 'অন্য শিক্ষক',
            'designation' => 'প্রভাষক',
            'department' => 'Physics',
            'phone' => '01715009999',
            'email' => 'other-teacher@drmc.edu.bd',
            'status' => 'active',
        ]);

        $this->actingAs($otherTeacherUser, 'sanctum')
            ->putJson("/api/teacher/class-reports/{$reportId}", ['topics_covered' => 'Hack'])
            ->assertStatus(403);

        $this->actingAs($otherTeacherUser, 'sanctum')
            ->putJson("/api/teacher/homework/{$homeworkId}", ['title' => 'Hack'])
            ->assertStatus(403);

        // Student in the same class CAN see both the future class report and scheduled homework
        $studentUser = User::where('email', 'student@drmc.edu.bd')->firstOrFail();
        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/student/class-reports')
            ->assertStatus(200)
            ->assertJsonFragment(['topics_covered' => 'অধ্যায় ৪: আপডেটেড পাঠ পরিকল্পনা']);

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/student/homework')
            ->assertStatus(200)
            ->assertJsonFragment(['title' => 'আপডেটেড ভবিষ্যৎ অনুশীলনী']);

        // AI Insights endpoint returns real analytics & recommendations
        $this->actingAs($this->teacherUser, 'sanctum')
            ->getJson('/api/teacher/ai-insights')
            ->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'insights' => [
                    'year',
                    'health_score',
                    'attendance_rate',
                    'late_rate',
                    'planned_reports_count',
                    'upcoming_homeworks_count',
                    'at_risk_students',
                    'recommendations',
                ],
            ]);
    }

    public function test_teacher_can_scan_student_qr_attendance_and_prevent_duplicate(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');

        $student = Student::where('institution_id', $this->teacherUser->institution_id)->firstOrFail();
        $date = now()->addDays(10)->toDateString();

        // First scan succeeds
        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => $student->admission_number,
            'date' => $date,
            'status_override' => 'present',
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'duplicate' => false,
                'attendance_status' => 'present',
            ])
            ->assertJsonPath('student.id', $student->id);

        // Second scan on same date flags duplicate
        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => $student->admission_number,
            'date' => $date,
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'duplicate' => true,
                'attendance_status' => 'present',
            ]);

        // Today log endpoint returns the scanned record
        $this->getJson("/api/teacher/qr-attendance/today?date={$date}")
            ->assertStatus(200)
            ->assertJsonPath('stats.present', 1)
            ->assertJsonPath('records.0.student_id', $student->id);

        // Unknown QR returns 404
        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => 'UNKNOWN-QR-9999',
            'date' => $date,
        ])->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    public function test_teacher_can_check_in_and_view_own_monthly_attendance(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');

        $this->postJson('/api/teacher/my-attendance/check-in', [
            'status' => 'present',
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'already_checked_in' => false,
                'record' => [
                    'status' => 'present',
                ],
            ]);

        // Second check-in on same day returns already_checked_in = true
        $this->postJson('/api/teacher/my-attendance/check-in')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'already_checked_in' => true,
            ]);

        // Fetch my-attendance for current month/year
        $this->getJson('/api/teacher/my-attendance')
            ->assertStatus(200)
            ->assertJsonPath('today.checked_in', true)
            ->assertJsonPath('today.status', 'present')
            ->assertJsonPath('month_stats.present_days', 1)
            ->assertJsonCount(12, 'months');
    }

    public function test_teacher_can_apply_for_own_leave_and_view_yearly_balance(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');

        $start = now()->addDays(3)->toDateString();
        $end = now()->addDays(5)->toDateString();

        $this->postJson('/api/teacher/my-leaves', [
            'leave_type' => 'casual',
            'title' => 'পারিবারিক জরুরি কাজ',
            'start_date' => $start,
            'end_date' => $end,
            'reason' => 'ব্যক্তিগত কাজে শহরের বাইরে যেতে হবে।',
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'leave' => [
                    'leave_type' => 'casual',
                    'days_count' => 3,
                    'status' => 'pending',
                ],
            ]);

        // Overlapping date range is rejected cleanly
        $this->postJson('/api/teacher/my-leaves', [
            'leave_type' => 'sick',
            'title' => 'ওভারল্যাপ টেস্ট',
            'start_date' => $start,
            'end_date' => $start,
            'reason' => 'অসুস্থতা',
        ])->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->getJson('/api/teacher/my-leaves')
            ->assertStatus(200)
            ->assertJsonPath('summary.pending_days', 3)
            ->assertJsonPath('summary.pending_count', 1)
            ->assertJsonFragment(['title' => 'পারিবারিক জরুরি কাজ']);
    }

    public function test_teacher_can_create_homework_and_class_report_with_chapter_and_page_details(): void
    {
        $this->actingAs($this->teacherUser, 'sanctum');
        $today = now()->toDateString();
        $academicClass = AcademicClass::where('institution_id', $this->teacher->institution_id)->firstOrFail();
        $section = Section::where('academic_class_id', $academicClass->id)->first();

        $this->postJson('/api/teacher/homework', [
            'academic_class_id' => $academicClass->id,
            'section_id' => $section?->id,
            'subject' => 'বাংলা ১ম পত্র',
            'book_name' => 'সাহিত্যপাঠ',
            'chapter_name' => 'অধ্যায় ৪: বিলাসী',
            'page_number' => '১২-১৬',
            'title' => 'বিলাসী গল্পের সৃজনশীল প্রশ্ন',
            'description' => 'প্রশ্ন ১ ও ২ খাতায় লিখে আনতে হবে।',
            'assigned_date' => $today,
            'due_date' => now()->addDays(2)->toDateString(),
            'total_marks' => 20,
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'homework' => [
                    'subject' => 'বাংলা ১ম পত্র',
                    'book_name' => 'সাহিত্যপাঠ',
                    'chapter_name' => 'অধ্যায় ৪: বিলাসী',
                    'page_number' => '১২-১৬',
                ],
            ]);

        $this->postJson('/api/teacher/class-reports', [
            'academic_class_id' => $academicClass->id,
            'section_id' => $section?->id,
            'subject_name' => 'উচ্চতর গণিত',
            'book_name' => 'উচ্চতর গণিত ১ম পত্র',
            'chapter_name' => 'অধ্যায় ৩: সরলরেখা',
            'page_number' => '৬৪-৬৮',
            'period_number' => 2,
            'date' => $today,
            'class_conducted' => true,
            'topics_covered' => 'দূরত্ব ও অন্তর্বিভক্তিকরণ সূত্র।',
            'homework_assigned' => 'অনুশীলনী ৩(খ) ১-৫',
            'next_class_plan' => 'সরলরেখার ঢাল',
        ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'report' => [
                    'subject_name' => 'উচ্চতর গণিত',
                    'book_name' => 'উচ্চতর গণিত ১ম পত্র',
                    'chapter_name' => 'অধ্যায় ৩: সরলরেখা',
                    'page_number' => '৬৪-৬৮',
                ],
            ]);
    }

    public function test_student_can_submit_assignment_and_teacher_can_check_and_give_feedback(): void
    {
        $student = Student::where('institution_id', $this->teacher->institution_id)->firstOrFail();
        $studentUser = User::findOrFail($student->user_id);

        $this->actingAs($this->teacherUser, 'sanctum');
        $hwRes = $this->postJson('/api/teacher/homework', [
            'academic_class_id' => $student->academic_class_id,
            'section_id' => $student->section_id,
            'subject' => 'পদার্থবিজ্ঞান',
            'title' => 'নিউটনীয় বলবিদ্যা অ্যাসাইনমেন্ট',
            'description' => 'সৃজনশীল ১ ও ২ সমাধান করে জমা দাও।',
            'due_date' => now()->addDays(2)->toDateString(),
            'total_marks' => 25,
        ])->assertStatus(200);

        $homeworkId = $hwRes->json('homework.id');

        // Student submits written answer + attachment metadata
        $this->actingAs($studentUser, 'sanctum');
        $submitRes = $this->postJson("/api/student/homework/{$homeworkId}/submit", [
            'answer_text' => 'ভরবেগের সংরক্ষণ সূত্র প্রমাণসহ লেখা হয়েছে।',
            'attachment_type' => 'pdf',
            'attachment_name' => 'physics_ch4.pdf',
        ])->assertStatus(200)
            ->assertJsonPath('submission.status', 'submitted')
            ->assertJsonPath('submission.attachment_name', 'physics_ch4.pdf');

        $submissionId = $submitRes->json('submission.id');

        // Teacher views submissions & grades with marks + feedback
        $this->actingAs($this->teacherUser, 'sanctum');
        $this->getJson("/api/teacher/homework/{$homeworkId}/submissions")
            ->assertStatus(200)
            ->assertJsonPath('summary.submitted_count', 1)
            ->assertJsonPath('submissions.0.id', $submissionId);

        $this->postJson("/api/teacher/homework-submissions/{$submissionId}/grade", [
            'marks_obtained' => 23,
            'teacher_feedback' => 'চমৎকার উপস্থাপনা! চিত্রগুলো আরও পরিষ্কার হতে পারত।',
        ])->assertStatus(200)
            ->assertJsonPath('submission.status', 'graded')
            ->assertJsonPath('submission.marks_obtained', 23);

        // Student sees teacher's marks & feedback in their homework list
        $this->actingAs($studentUser, 'sanctum');
        $this->getJson('/api/student/homework')
            ->assertStatus(200)
            ->assertJsonFragment([
                'id' => $homeworkId,
                'status' => 'graded',
                'marks_obtained' => 23,
                'teacher_feedback' => 'চমৎকার উপস্থাপনা! চিত্রগুলো আরও পরিষ্কার হতে পারত।',
            ]);
    }
}
