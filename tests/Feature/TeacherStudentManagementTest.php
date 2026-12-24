<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherStudentManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createInstitution(string $code, string $name): Institution
    {
        return Institution::create([
            'name' => $name,
            'slug' => strtolower($code).'-school',
            'code' => $code,
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Gulshan',
            'phone' => '01700000500',
            'email' => strtolower($code).'@example.com',
            'address' => 'Dhaka',
        ]);
    }

    public function test_students_list_class_section_search_details_and_cross_institution_authorization(): void
    {
        $instA = $this->createInstitution('STD-A', 'School Alpha');
        $instB = $this->createInstitution('STD-B', 'School Beta');

        $class9A = AcademicClass::create(['institution_id' => $instA->id, 'name' => 'Class 9']);
        $class10A = AcademicClass::create(['institution_id' => $instA->id, 'name' => 'Class 10']);
        $secA1 = Section::create(['institution_id' => $instA->id, 'academic_class_id' => $class9A->id, 'name' => 'Section A']);
        $secA2 = Section::create(['institution_id' => $instA->id, 'academic_class_id' => $class9A->id, 'name' => 'Section B']);
        $sec10A = Section::create(['institution_id' => $instA->id, 'academic_class_id' => $class10A->id, 'name' => 'Section A']);

        $class9B = AcademicClass::create(['institution_id' => $instB->id, 'name' => 'Class 9']);
        $secB1 = Section::create(['institution_id' => $instB->id, 'academic_class_id' => $class9B->id, 'name' => 'Section A']);

        $teacherUserA = User::create([
            'name' => 'Teacher A',
            'email' => 'teacher.std.a@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $instA->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $instA->id,
            'user_id' => $teacherUserA->id,
            'employee_id' => 'EMP-STD-A',
            'name' => 'Teacher A',
            'designation' => 'Lecturer',
            'department' => 'Science',
            'phone' => '01711000666',
            'email' => 'teacher.std.a@example.com',
            'status' => 'active',
        ]);

        $st1 = Student::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $class9A->id,
            'section_id' => $secA1->id,
            'name' => 'Farhana Yasmin',
            'admission_number' => 'ADM-A-001',
            'roll_number' => '14',
            'gender' => 'female',
            'blood_group' => 'A+',
            'guardian_name' => 'Abdul Karim',
            'guardian_phone' => '01711223301',
            'status' => 'active',
        ]);
        $st2 = Student::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $class9A->id,
            'section_id' => $secA2->id,
            'name' => 'Mehedi Hasan',
            'admission_number' => 'ADM-A-002',
            'roll_number' => '25',
            'gender' => 'male',
            'guardian_name' => 'Rafiqul Islam',
            'guardian_phone' => '01711223302',
            'status' => 'active',
        ]);
        Student::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $class10A->id,
            'section_id' => $sec10A->id,
            'name' => 'Naimur Rahman',
            'admission_number' => 'ADM-A-003',
            'roll_number' => '3',
            'gender' => 'male',
            'guardian_name' => 'Habibur Rahman',
            'guardian_phone' => '01711223303',
            'status' => 'active',
        ]);

        $otherInstStudent = Student::create([
            'institution_id' => $instB->id,
            'academic_class_id' => $class9B->id,
            'section_id' => $secB1->id,
            'name' => 'Secret Other School Student',
            'admission_number' => 'ADM-B-999',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'Other Guardian',
            'guardian_phone' => '01799999999',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUserA);

        // 16 & 23: Returns ONLY Institution A's 3 students (never Institution B's student)
        $this->getJson('/api/teacher/students')
            ->assertOk()
            ->assertJsonCount(3, 'students');

        // 17: Filter by Class 10
        $this->getJson('/api/teacher/students?class_id='.$class10A->id)
            ->assertOk()
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.name', 'Naimur Rahman');

        // 18: Filter by Class 9 + Section B
        $this->getJson('/api/teacher/students?class_id='.$class9A->id.'&section_id='.$secA2->id)
            ->assertOk()
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.name', 'Mehedi Hasan');

        // 19: Search by Roll Number
        $this->getJson('/api/teacher/students?search=14')
            ->assertOk()
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.id', $st1->id);

        // 20: Search by Name
        $this->getJson('/api/teacher/students?search=Farhana')
            ->assertOk()
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.id', $st1->id);

        // 21: Search by Admission Number
        $this->getJson('/api/teacher/students?search=ADM-A-002')
            ->assertOk()
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.id', $st2->id);

        // 22: Student Detail returns Guardian info, Phone, and Academic info
        $this->getJson('/api/teacher/students/'.$st1->id)
            ->assertOk()
            ->assertJsonPath('student.guardian_name', 'Abdul Karim')
            ->assertJsonPath('student.guardian_phone', '01711223301')
            ->assertJsonPath('student.class_name', 'Class 9')
            ->assertJsonPath('student.section_name', 'Section A')
            ->assertJsonPath('student.blood_group', 'A+');

        // 23: Cross-institution access blocked with 403
        $this->getJson('/api/teacher/students/'.$otherInstStudent->id)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_institution');

        $this->getJson('/api/teacher/students?class_id='.$class9B->id)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_institution');

        $this->getJson('/api/teacher/students?section_id='.$secB1->id)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_institution');
    }
}
