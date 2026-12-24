<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\ClassAttendance;
use App\Models\GateAttendance;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherAttendanceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_class_gate_separation_late_counts_duplicate_period_subject_edit_permission_and_history(): void
    {
        $institution = Institution::create([
            'name' => 'Attendance Model School',
            'slug' => 'attendance-model-school',
            'code' => 'ATT-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Uttara',
            'phone' => '01700000600',
            'email' => 'att@example.com',
            'address' => 'Dhaka',
        ]);

        $class9 = AcademicClass::create(['institution_id' => $institution->id, 'name' => 'Class 9']);
        $class10 = AcademicClass::create(['institution_id' => $institution->id, 'name' => 'Class 10']);
        $sec9A = Section::create(['institution_id' => $institution->id, 'academic_class_id' => $class9->id, 'name' => 'Section A']);
        $sec10A = Section::create(['institution_id' => $institution->id, 'academic_class_id' => $class10->id, 'name' => 'Section A']);

        $teacherUser1 = User::create([
            'name' => 'Teacher One',
            'email' => 't1.att@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $institution->id,
            'status' => 'active',
        ]);
        $teacher1 = Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => $teacherUser1->id,
            'employee_id' => 'EMP-ATT-1',
            'name' => 'Teacher One',
            'designation' => 'Lecturer',
            'department' => 'Physics',
            'phone' => '01711000701',
            'email' => 't1.att@example.com',
            'status' => 'active',
        ]);

        $teacherUser2 = User::create([
            'name' => 'Teacher Two',
            'email' => 't2.att@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $institution->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $institution->id,
            'user_id' => $teacherUser2->id,
            'employee_id' => 'EMP-ATT-2',
            'name' => 'Teacher Two',
            'designation' => 'Lecturer',
            'department' => 'Chemistry',
            'phone' => '01711000702',
            'email' => 't2.att@example.com',
            'status' => 'active',
        ]);

        $s1 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'name' => 'Student Present',
            'admission_number' => 'ATT-S-1',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'G1',
            'guardian_phone' => '01711111101',
            'status' => 'active',
        ]);
        $s2 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'name' => 'Student Late',
            'admission_number' => 'ATT-S-2',
            'roll_number' => '2',
            'gender' => 'female',
            'guardian_name' => 'G2',
            'guardian_phone' => '01711111102',
            'status' => 'active',
        ]);
        $s3 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'name' => 'Student Absent',
            'admission_number' => 'ATT-S-3',
            'roll_number' => '3',
            'gender' => 'male',
            'guardian_name' => 'G3',
            'guardian_phone' => '01711111103',
            'status' => 'active',
        ]);

        $today = now()->toDateString();
        Sanctum::actingAs($teacherUser1);

        // 30: Mismatched section (Class 9 with Class 10's section) must be rejected (422)
        $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class9->id,
            'section_id' => $sec10A->id,
            'subject_name' => 'Physics',
            'period_number' => 1,
            'date' => $today,
            'attendances' => [
                ['student_id' => $s1->id, 'status' => 'present'],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'invalid_class_section');

        // 25, 26, 27, 32, 33: Submit Period 1 Class Attendance (1 present, 1 late, 1 absent)
        // Present count = 2 (Present + Late), Late count = 1, Absent count = 1
        $p1 = $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'subject_name' => 'Physics',
            'period_number' => 1,
            'date' => $today,
            'attendances' => [
                ['student_id' => $s1->id, 'status' => 'present', 'is_late' => false],
                ['student_id' => $s2->id, 'status' => 'present', 'is_late' => true],
                ['student_id' => $s3->id, 'status' => 'absent', 'is_late' => false],
            ],
        ]);
        $p1->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('saved_count', 3)
            ->assertJsonPath('present_count', 2)
            ->assertJsonPath('late_count', 1)
            ->assertJsonPath('absent_count', 1);

        $savedP1 = ClassAttendance::where('student_id', $s1->id)->where('period_number', 1)->first();
        $this->assertNotNull($savedP1);
        $this->assertSame('Physics', $savedP1->subject_name);
        $this->assertSame($teacher1->id, $savedP1->teacher_id);

        // 29: Duplicate submission for same period without allow_edit -> 409
        $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'subject_name' => 'Physics',
            'period_number' => 1,
            'date' => $today,
            'attendances' => [
                ['student_id' => $s1->id, 'status' => 'present'],
            ],
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_attendance');

        // 31: Period 2 on the same day stores independently without colliding with Period 1
        $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'subject_name' => 'Chemistry',
            'period_number' => 2,
            'date' => $today,
            'attendances' => [
                ['student_id' => $s1->id, 'status' => 'absent'],
            ],
        ])->assertOk()->assertJsonPath('saved_count', 1);

        $this->assertSame(1, ClassAttendance::where('student_id', $s1->id)->where('period_number', 1)->where('status', 'present')->count());
        $this->assertSame(1, ClassAttendance::where('student_id', $s1->id)->where('period_number', 2)->where('status', 'absent')->count());

        // 34: Different teacher trying to edit Teacher 1's Period 1 attendance -> 403 edit_forbidden
        Sanctum::actingAs($teacherUser2);
        $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'subject_name' => 'Physics',
            'period_number' => 1,
            'date' => $today,
            'allow_edit' => true,
            'attendances' => [
                ['student_id' => $s1->id, 'status' => 'absent'],
            ],
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'edit_forbidden');

        // Original teacher with allow_edit=true CAN edit Period 1
        Sanctum::actingAs($teacherUser1);
        $this->postJson('/api/teacher/class-attendance', [
            'academic_class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'subject_name' => 'Physics',
            'period_number' => 1,
            'date' => $today,
            'allow_edit' => true,
            'attendances' => [
                ['student_id' => $s3->id, 'status' => 'present'],
            ],
        ])->assertOk();

        // 25 & 29: Gate Attendance stored separately in gate_attendances + duplicate blocked (409)
        $this->postJson('/api/teacher/gate-attendance', [
            'date' => $today,
            'attendances' => [
                ['student_id' => $s1->id, 'status' => 'present', 'entry_time' => '08:05:00', 'gate_number' => 'Gate 1'],
            ],
        ])->assertOk()->assertJsonPath('saved_count', 1);

        $this->assertSame(1, GateAttendance::where('student_id', $s1->id)->whereDate('date', $today)->count());

        $this->postJson('/api/teacher/gate-attendance', [
            'date' => $today,
            'attendances' => [
                ['student_id' => $s1->id, 'status' => 'present', 'entry_time' => '08:05:00'],
            ],
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_attendance');

        // 35: Yearly & Monthly Attendance History returns accurate report
        $this->getJson('/api/teacher/attendance/yearly?year='.now()->year.'&month='.now()->month)
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
