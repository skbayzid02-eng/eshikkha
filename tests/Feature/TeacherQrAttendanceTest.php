<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Attendance;
use App\Models\GateAttendance;
use App\Models\Institution;
use App\Models\PushNotification;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\QrTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherQrAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_qr_attendance_verification_custom_late_cutoff_duplicate_guard_notification_and_security(): void
    {
        $instA = Institution::create([
            'name' => 'QR School Alpha',
            'slug' => 'qr-school-alpha',
            'code' => 'QRA-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Dhanmondi',
            'phone' => '01700000700',
            'email' => 'qra@example.com',
            'address' => 'Dhaka',
            'id_card_settings' => [
                'late_cutoff_time' => '08:30',
            ],
        ]);
        $instB = Institution::create([
            'name' => 'QR School Beta',
            'slug' => 'qr-school-beta',
            'code' => 'QRB-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Mirpur',
            'phone' => '01700000701',
            'email' => 'qrb@example.com',
            'address' => 'Dhaka',
        ]);

        $classA = AcademicClass::create(['institution_id' => $instA->id, 'name' => 'Class 10']);
        $secA = Section::create(['institution_id' => $instA->id, 'academic_class_id' => $classA->id, 'name' => 'Section A']);
        $classB = AcademicClass::create(['institution_id' => $instB->id, 'name' => 'Class 10']);
        $secB = Section::create(['institution_id' => $instB->id, 'academic_class_id' => $classB->id, 'name' => 'Section A']);

        $teacherUserA = User::create([
            'name' => 'QR Teacher A',
            'email' => 'qr.teacher.a@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $instA->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $instA->id,
            'user_id' => $teacherUserA->id,
            'employee_id' => 'EMP-QR-1',
            'name' => 'QR Teacher A',
            'designation' => 'Lecturer',
            'department' => 'ICT',
            'phone' => '01711000801',
            'email' => 'qr.teacher.a@example.com',
            'status' => 'active',
        ]);

        $studentUserA = User::create([
            'name' => 'QR Student A',
            'email' => 'qr.student.a@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'student',
            'institution_id' => $instA->id,
            'status' => 'active',
        ]);
        $studentA = Student::create([
            'institution_id' => $instA->id,
            'user_id' => $studentUserA->id,
            'academic_class_id' => $classA->id,
            'section_id' => $secA->id,
            'name' => 'QR Student A',
            'admission_number' => 'QR-ADM-A1',
            'roll_number' => '1',
            'gender' => 'male',
            'guardian_name' => 'Guardian A',
            'guardian_phone' => '01711111201',
            'status' => 'active',
        ]);

        $studentB = Student::create([
            'institution_id' => $instB->id,
            'academic_class_id' => $classB->id,
            'section_id' => $secB->id,
            'name' => 'QR Student B',
            'admission_number' => 'QR-ADM-B1',
            'roll_number' => '1',
            'gender' => 'female',
            'guardian_name' => 'Guardian B',
            'guardian_phone' => '01711111202',
            'status' => 'active',
        ]);

        $qrService = app(QrTokenService::class);
        $tokenA = $qrService->generateForStudent($studentA)['token'];
        $tokenB = $qrService->generateForStudent($studentB)['token'];

        Sanctum::actingAs($teacherUserA);
        $today = now()->toDateString();

        // 38: Forged/invalid QR rejected (422)
        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => 'EQ1:1:1:1999999999:0000000000000000',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'forged');

        // 39: Cross-institution QR rejected (403)
        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => $tokenB,
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'wrong_institution');

        // 41, 42, 43, 44: Scan at 08:40 (after institution's 08:30 cutoff) -> marks LATE, server_verified, notifies student
        $scan = $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => $tokenA,
            'date' => $today,
            'scanned_at' => $today.' 08:40:00',
        ]);
        $scan->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('duplicate', false)
            ->assertJsonPath('server_verified', true)
            ->assertJsonPath('verification_status', 'server_verified')
            ->assertJsonPath('student.id', $studentA->id)
            ->assertJsonPath('attendance_status', 'late')
            ->assertJsonPath('date', $today);

        $this->assertSame(1, Attendance::where('student_id', $studentA->id)->whereDate('date', $today)->count());
        $this->assertSame(1, GateAttendance::where('student_id', $studentA->id)->whereDate('date', $today)->count());
        $this->assertSame(1, PushNotification::where('user_id', $studentUserA->id)->where('type', 'qr_attendance')->count());

        // 40: Repeated scan on same day -> duplicate=true, no duplicate attendance rows
        $dup = $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => $tokenA,
            'date' => $today,
            'scanned_at' => $today.' 08:45:00',
        ]);
        $dup->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('verification_status', 'server_verified');

        $this->assertSame(1, Attendance::where('student_id', $studentA->id)->whereDate('date', $today)->count());
    }
}
