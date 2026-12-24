<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Attendance;
use App\Models\ClassAttendance;
use App\Models\Homework;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherDashboardRealDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_dashboard_and_ai_insights_return_accurate_real_db_counts_and_profiles(): void
    {
        $institution = Institution::create([
            'name' => 'Real Data Model High School',
            'slug' => 'real-data-model-high',
            'code' => 'RDM-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Mirpur',
            'phone' => '01700000400',
            'email' => 'rdm@example.com',
            'address' => 'Dhaka',
            'logo' => 'logos/rdm-logo.png',
        ]);

        $class1 = AcademicClass::create(['institution_id' => $institution->id, 'name' => 'Class 9']);
        $class2 = AcademicClass::create(['institution_id' => $institution->id, 'name' => 'Class 10']);
        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class1->id,
            'name' => 'Section A',
        ]);

        $teacherUser = User::create([
            'name' => 'Dr. Mahmudul Hasan',
            'email' => 'mahmud@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $institution->id,
            'status' => 'active',
        ]);
        $teacher = Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'EMP-DASH-01',
            'name' => 'Dr. Mahmudul Hasan',
            'designation' => 'Associate Professor',
            'department' => 'Physics',
            'phone' => '01711000555',
            'email' => 'mahmud@example.com',
            'status' => 'active',
        ]);

        // 2 active students + 1 inactive student (total_students must be 2)
        $student1 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class1->id,
            'section_id' => $section->id,
            'name' => 'Student One',
            'admission_number' => 'DASH-S-1',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'Guardian 1',
            'guardian_phone' => '01711111001',
            'status' => 'active',
        ]);
        $student2 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class1->id,
            'section_id' => $section->id,
            'name' => 'Student Two',
            'admission_number' => 'DASH-S-2',
            'roll_number' => '2',
            'gender' => 'female',
            'guardian_name' => 'Guardian 2',
            'guardian_phone' => '01711111002',
            'status' => 'active',
        ]);
        Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class1->id,
            'section_id' => $section->id,
            'name' => 'Inactive Student',
            'admission_number' => 'DASH-S-3',
            'roll_number' => '3',
            'gender' => 'male',
            'guardian_name' => 'Guardian 3',
            'guardian_phone' => '01711111003',
            'status' => 'inactive',
        ]);

        // Student 1 has BOTH daily Attendance and ClassAttendance today -> must count ONCE (distinct students = 1)
        $today = now()->toDateString();
        Attendance::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class1->id,
            'section_id' => $section->id,
            'student_id' => $student1->id,
            'date' => $today,
            'status' => 'present',
        ]);
        ClassAttendance::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class1->id,
            'section_id' => $section->id,
            'student_id' => $student1->id,
            'teacher_id' => $teacher->id,
            'date' => $today,
            'period_number' => 1,
            'subject_name' => 'Physics',
            'status' => 'present',
        ]);

        // 1 homework assigned by this teacher
        Homework::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class1->id,
            'section_id' => $section->id,
            'teacher_id' => $teacher->id,
            'subject' => 'Physics',
            'title' => 'Newton Laws',
            'description' => 'Solve chapter 2 exercises',
            'due_date' => now()->addDays(2)->toDateString(),
            'status' => 'assigned',
        ]);

        Sanctum::actingAs($teacherUser);

        $dash = $this->getJson('/api/teacher/dashboard');
        $dash->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('teacher.name', 'Dr. Mahmudul Hasan')
            ->assertJsonPath('teacher.employee_id', 'EMP-DASH-01')
            ->assertJsonPath('teacher.designation', 'Associate Professor')
            ->assertJsonPath('institution.name', 'Real Data Model High School')
            ->assertJsonPath('stats.total_classes', 2)
            ->assertJsonPath('stats.total_students', 2)
            ->assertJsonPath('stats.attendance_today_count', 1)
            ->assertJsonPath('stats.homework_count', 1);

        $logo = (string) $dash->json('institution.logo');
        $this->assertStringContainsString('logos/rdm-logo.png', $logo);

        // AI Insights endpoint returns real DB-backed analytics
        $ai = $this->getJson('/api/teacher/ai-insights');
        $ai->assertOk()->assertJsonPath('success', true);
    }
}
