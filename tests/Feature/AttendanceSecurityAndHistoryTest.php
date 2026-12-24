<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Attendance;
use App\Models\ClassAttendance;
use App\Models\GateAttendance;
use App\Models\GuardianStudent;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendanceSecurityAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{institution: Institution, class: AcademicClass, section: Section, studentAUser: User, studentA: Student, studentB: Student, guardianA: User, guardianB: User}
     */
    private function createAttendanceFixture(): array
    {
        $institution = Institution::create([
            'name' => 'Sylhet Model High School',
            'slug' => 'sylhet-model-high-school-'.uniqid(),
            'code' => 'SMHS-202',
            'eiin' => '130456',
            'type' => 'govt_high_school',
            'phone' => '01715000111',
            'email' => 'info@smhs.edu.bd',
            'address' => 'Sylhet',
            'district' => 'Sylhet',
            'division' => 'Sylhet',
            'status' => 'active',
            'student_app_enabled' => true,
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'group' => 'science',
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'Surma',
            'shift' => 'morning',
            'room_number' => 'Room 302',
        ]);

        $studentAUser = User::create([
            'institution_id' => $institution->id,
            'name' => 'Hasan Mahmud',
            'email' => 'hasan@smhs.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $studentA = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $studentAUser->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Hasan Mahmud',
            'roll_number' => '4',
            'admission_number' => 'SMHS-ADM-2026-004',
            'gender' => 'male',
            'guardian_name' => 'Abul Kalam',
            'guardian_phone' => '01715111222',
            'status' => 'active',
        ]);

        $studentBUser = User::create([
            'institution_id' => $institution->id,
            'name' => 'Rina Akter',
            'email' => 'rina@smhs.edu.bd',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'status' => 'active',
        ]);

        $studentB = Student::create([
            'institution_id' => $institution->id,
            'user_id' => $studentBUser->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'name' => 'Rina Akter',
            'roll_number' => '5',
            'admission_number' => 'SMHS-ADM-2026-005',
            'gender' => 'female',
            'guardian_name' => 'Rashidul Islam',
            'guardian_phone' => '01715333444',
            'status' => 'active',
        ]);

        $guardianA = User::create([
            'institution_id' => $institution->id,
            'name' => 'Abul Kalam',
            'email' => 'abul@guardian.edu.bd',
            'phone' => '01715111222',
            'password' => Hash::make('password123'),
            'role' => 'guardian',
            'status' => 'active',
        ]);

        $guardianB = User::create([
            'institution_id' => $institution->id,
            'name' => 'Rashidul Islam',
            'email' => 'rashid@guardian.edu.bd',
            'phone' => '01715333444',
            'password' => Hash::make('password123'),
            'role' => 'guardian',
            'status' => 'active',
        ]);

        GuardianStudent::create([
            'institution_id' => $institution->id,
            'guardian_user_id' => $guardianA->id,
            'student_id' => $studentA->id,
            'relationship' => 'father',
            'status' => 'approved',
            'verified_at' => now(),
        ]);

        // 31: Real Gate Attendance (RFID)
        GateAttendance::create([
            'institution_id' => $institution->id,
            'student_id' => $studentA->id,
            'date' => now()->toDateString(),
            'entry_time' => '07:48:00',
            'exit_time' => '13:30:00',
            'status' => 'present',
            'gate_number' => 'Main Gate',
            'device_id' => 'RFID-GATE-01',
            'remarks' => 'RFID Card Scan',
        ]);

        // 32: Real Class Attendance
        ClassAttendance::create([
            'institution_id' => $institution->id,
            'student_id' => $studentA->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'period_number' => 1,
            'subject_name' => 'Physics',
            'date' => now()->toDateString(),
            'status' => 'present',
            'remarks' => 'Present in lab',
        ]);

        // 34: Daily & Monthly Attendance History (2 present, 1 absent => 66.7%)
        Attendance::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'student_id' => $studentA->id,
            'date' => now()->toDateString(),
            'status' => 'present',
            'remarks' => 'On time',
        ]);
        Attendance::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'student_id' => $studentA->id,
            'date' => now()->subDay()->toDateString(),
            'status' => 'present',
            'remarks' => 'On time',
        ]);
        Attendance::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'student_id' => $studentA->id,
            'date' => now()->subDays(2)->toDateString(),
            'status' => 'absent',
            'remarks' => 'Fever',
        ]);

        return [
            'institution' => $institution,
            'class' => $class,
            'section' => $section,
            'studentAUser' => $studentAUser,
            'studentA' => $studentA,
            'studentB' => $studentB,
            'guardianA' => $guardianA,
            'guardianB' => $guardianB,
        ];
    }

    public function test_student_gate_class_and_history_attendance_return_real_data_and_block_wrong_student_id(): void
    {
        $f = $this->createAttendanceFixture();
        $this->actingAs($f['studentAUser'], 'sanctum');

        // 31: Real Gate Attendance
        $this->getJson('/api/student/gate-attendance')
            ->assertStatus(200)
            ->assertJsonPath('student_id', $f['studentA']->id)
            ->assertJsonPath('records.0.device_id', 'RFID-GATE-01')
            ->assertJsonPath('records.0.entry_time', '07:48:00');

        // 32: Real Class Attendance
        $this->getJson('/api/student/class-attendance')
            ->assertStatus(200)
            ->assertJsonPath('student_id', $f['studentA']->id)
            ->assertJsonPath('records.0.subject_name', 'Physics')
            ->assertJsonPath('records.0.period_number', 1);

        // 34: Daily & Monthly Attendance History
        $this->getJson('/api/student/attendance')
            ->assertStatus(200)
            ->assertJsonPath('attendance_percentage', 66.7)
            ->assertJsonPath('present_count', 2)
            ->assertJsonPath('absent_count', 1)
            ->assertJsonCount(3, 'attendances')
            ->assertJsonStructure(['monthly_summary' => [['month_name', 'total_days', 'present_count', 'percentage']]]);

        $this->getJson('/api/student/attendance-analytics')
            ->assertStatus(200)
            ->assertJsonPath('data.overall.percentage', 66.7)
            ->assertJsonPath('data.overall.total_days', 3);

        // 35: Ownership Verification — Student A cannot query Student B's ID
        $otherId = $f['studentB']->id;
        $this->getJson("/api/student/attendance?student_id={$otherId}")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_student_id');
        $this->getJson("/api/student/attendance-analytics?student_id={$otherId}")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_student_id');
        $this->getJson("/api/student/gate-attendance?student_id={$otherId}")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_student_id');
        $this->getJson("/api/student/class-attendance?student_id={$otherId}")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'forbidden_student_id');
    }

    public function test_guardian_receives_accurate_child_attendance_and_cannot_view_other_child(): void
    {
        $f = $this->createAttendanceFixture();

        // 33: Approved Guardian A gets accurate analytics, gate, and class attendance
        $this->actingAs($f['guardianA'], 'sanctum');
        $this->getJson("/api/guardian/children/{$f['studentA']->id}/attendance-analytics")
            ->assertStatus(200)
            ->assertJsonPath('data.student_id', $f['studentA']->id)
            ->assertJsonPath('data.overall.percentage', 66.7);

        $this->getJson("/api/guardian/children/{$f['studentA']->id}/gate-attendance")
            ->assertStatus(200)
            ->assertJsonPath('records.0.device_id', 'RFID-GATE-01');

        $this->getJson("/api/guardian/children/{$f['studentA']->id}/class-attendance")
            ->assertStatus(200)
            ->assertJsonPath('records.0.subject_name', 'Physics');

        // 35: Unlinked Guardian B is blocked with 403
        $this->actingAs($f['guardianB'], 'sanctum');
        $this->getJson("/api/guardian/children/{$f['studentA']->id}/attendance-analytics")->assertStatus(403);
        $this->getJson("/api/guardian/children/{$f['studentA']->id}/gate-attendance")->assertStatus(403);
        $this->getJson("/api/guardian/children/{$f['studentA']->id}/class-attendance")->assertStatus(403);
    }
}
