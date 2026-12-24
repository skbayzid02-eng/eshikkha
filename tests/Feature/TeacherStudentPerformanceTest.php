<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\ClassAttendance;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\GuardianStudent;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherStudentPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_student_performance_weak_identification_guardian_info_and_class_report(): void
    {
        $inst = Institution::create([
            'name' => 'Performance High School',
            'slug' => 'performance-high-school',
            'code' => 'PHS001',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Uttara',
            'phone' => '01713000011',
            'email' => 'phs@example.com',
            'address' => 'Uttara, Dhaka',
        ]);

        $otherInst = Institution::create([
            'name' => 'Other Perf School',
            'slug' => 'other-perf-school',
            'code' => 'OPS002',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Banani',
            'phone' => '01713000022',
            'email' => 'ops@example.com',
            'address' => 'Banani',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 9', 'numeric_value' => 9]);
        $class10 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 10', 'numeric_value' => 10]);
        $otherClass = AcademicClass::create(['institution_id' => $otherInst->id, 'name' => 'Other Class', 'numeric_value' => 9]);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class9->id, 'name' => 'A']);
        $sec10 = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class10->id, 'name' => 'A']);

        $teacherUser = User::create([
            'name' => 'Perf Teacher',
            'email' => 'perf.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        $teacher = Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'TCH-PERF-1',
            'name' => 'Perf Teacher',
            'designation' => 'Senior Teacher',
            'department' => 'Science',
            'phone' => '01713000033',
            'email' => 'perf.teacher@example.com',
            'status' => 'active',
        ]);

        $strongStudent = Student::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-P-1',
            'roll_number' => '1',
            'name' => 'Strong Student',
            'gender' => 'male',
            'guardian_name' => 'Strong Father',
            'guardian_phone' => '01713000101',
            'status' => 'active',
        ]);

        $weakStudent = Student::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-P-2',
            'roll_number' => '2',
            'name' => 'Weak Student',
            'gender' => 'female',
            'guardian_name' => 'Fallback Guardian',
            'guardian_phone' => '01713000102',
            'status' => 'active',
        ]);

        $noDataStudent = Student::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class10->id,
            'section_id' => $sec10->id,
            'admission_number' => 'ADM-P-3',
            'roll_number' => '1',
            'name' => 'New Student',
            'gender' => 'male',
            'guardian_name' => 'New Guardian',
            'guardian_phone' => '01713000103',
            'status' => 'active',
        ]);

        // Approved guardian link for Weak Student
        $guardianUser = User::create([
            'name' => 'Verified Real Guardian',
            'email' => 'verified.guardian@example.com',
            'phone' => '01719998877',
            'password' => Hash::make('secret123'),
            'role' => 'guardian',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        GuardianStudent::create([
            'guardian_user_id' => $guardianUser->id,
            'student_id' => $weakStudent->id,
            'relationship' => 'mother',
            'status' => 'approved',
        ]);

        // 118: Real ClassAttendance (Strong: 4/4 = 100%, Weak: 2/4 = 50%)
        for ($d = 1; $d <= 4; $d++) {
            ClassAttendance::create([
                'institution_id' => $inst->id,
                'academic_class_id' => $class9->id,
                'section_id' => $secA->id,
                'student_id' => $strongStudent->id,
                'teacher_id' => $teacher->id,
                'date' => now()->subDays($d)->toDateString(),
                'status' => $d === 1 ? 'late' : 'present',
            ]);
            ClassAttendance::create([
                'institution_id' => $inst->id,
                'academic_class_id' => $class9->id,
                'section_id' => $secA->id,
                'student_id' => $weakStudent->id,
                'teacher_id' => $teacher->id,
                'date' => now()->subDays($d)->toDateString(),
                'status' => $d <= 2 ? 'present' : 'absent',
            ]);
        }

        // 119: Real ExamResult (Strong: 90/100 = 90%, Weak: 35/100 = 35%)
        $exam = Exam::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'title' => 'Midterm Exam',
            'start_date' => now()->subWeek()->toDateString(),
            'end_date' => now()->toDateString(),
        ]);

        ExamResult::create([
            'institution_id' => $inst->id,
            'exam_id' => $exam->id,
            'student_id' => $strongStudent->id,
            'subject_name' => 'Physics',
            'total_marks' => 100,
            'obtained_marks' => 90,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);
        ExamResult::create([
            'institution_id' => $inst->id,
            'exam_id' => $exam->id,
            'student_id' => $weakStudent->id,
            'subject_name' => 'Physics',
            'total_marks' => 100,
            'obtained_marks' => 35,
            'grade' => 'D',
            'grade_point' => 1.0,
        ]);

        // 120: Real Homework & HomeworkSubmission (2 assigned for Class 9: Strong submitted 2 = 100%, Weak submitted 1 = 50%)
        $hw1 = Homework::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'teacher_id' => $teacher->id,
            'subject' => 'Physics',
            'title' => 'HW 1',
            'assigned_date' => now()->subDays(3)->toDateString(),
            'due_date' => now()->addDay()->toDateString(),
            'status' => 'active',
        ]);
        $hw2 = Homework::create([
            'institution_id' => $inst->id,
            'academic_class_id' => $class9->id,
            'section_id' => $secA->id,
            'teacher_id' => $teacher->id,
            'subject' => 'Physics',
            'title' => 'HW 2',
            'assigned_date' => now()->subDays(2)->toDateString(),
            'due_date' => now()->addDays(2)->toDateString(),
            'status' => 'active',
        ]);

        HomeworkSubmission::create([
            'institution_id' => $inst->id,
            'homework_id' => $hw1->id,
            'student_id' => $strongStudent->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        HomeworkSubmission::create([
            'institution_id' => $inst->id,
            'homework_id' => $hw2->id,
            'student_id' => $strongStudent->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        HomeworkSubmission::create([
            'institution_id' => $inst->id,
            'homework_id' => $hw1->id,
            'student_id' => $weakStudent->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        Sanctum::actingAs($teacherUser);

        // Cross-institution class blocked
        $this->getJson('/api/teacher/student-performance?class_id='.$otherClass->id)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_institution');

        // 118-123: Class 9 performance report
        $res = $this->getJson('/api/teacher/student-performance?class_id='.$class9->id);
        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('class_report.total_students', 2)
            ->assertJsonPath('class_report.weak_students_count', 1)
            ->assertJsonPath('class_report.average_attendance', 75)
            ->assertJsonPath('class_report.average_exam_score', 62.5)
            ->assertJsonPath('class_report.average_homework_rate', 75);

        $students = collect($res->json('students'));
        $strong = $students->firstWhere('student_id', $strongStudent->id);
        $weak = $students->firstWhere('student_id', $weakStudent->id);

        $this->assertEquals(100, $strong['attendance_percentage']);
        $this->assertEquals(90, $strong['exam_average']);
        $this->assertEquals(100, $strong['homework_completion_rate']);
        $this->assertFalse($strong['is_weak']);

        $this->assertEquals(50, $weak['attendance_percentage']);
        $this->assertEquals(35, $weak['exam_average']);
        $this->assertEquals(50, $weak['homework_completion_rate']);
        $this->assertTrue($weak['is_weak']);
        $this->assertCount(3, $weak['weak_reasons']);
        $this->assertSame('Verified Real Guardian', $weak['guardian_name']);
        $this->assertSame('01719998877', $weak['guardian_phone']);

        // No-data student gets null metrics (never synthetic/fake percentages!)
        $class10Res = $this->getJson('/api/teacher/student-performance?class_id='.$class10->id)->assertOk();
        $this->assertNull($class10Res->json('students.0.attendance_percentage'));
        $this->assertNull($class10Res->json('students.0.exam_average'));
        $this->assertNull($class10Res->json('students.0.homework_completion_rate'));
        $this->assertFalse($class10Res->json('students.0.is_weak'));
    }
}
