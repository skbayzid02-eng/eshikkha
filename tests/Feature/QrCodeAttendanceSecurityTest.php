<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Student;
use App\Models\User;
use App\Services\QrTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class QrCodeAttendanceSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $teacherUser;

    protected User $studentUser;

    protected Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->teacherUser = User::where('email', 'teacher@drmc.edu.bd')->firstOrFail();
        $this->studentUser = User::where('email', 'student@drmc.edu.bd')->firstOrFail();
        $this->student = Student::where('user_id', $this->studentUser->id)->firstOrFail();
    }

    public function test_student_unique_signed_qr_is_verified_by_teacher_and_updates_student_app_live(): void
    {
        // Clear any seeded today attendance for clean live check
        Attendance::where('student_id', $this->student->id)
            ->whereDate('date', today())
            ->delete();

        // 1. Student generates their unique signed QR token
        $qrRes = $this->actingAs($this->studentUser, 'sanctum')
            ->getJson('/api/student/qr-code')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'today_attendance' => [
                    'marked' => false,
                ],
            ]);

        $signedToken = (string) $qrRes->json('qr_token');
        $this->assertStringStartsWith('EQ1:', $signedToken);

        // 2. Teacher scans student's signed QR token
        $scanRes = $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/qr-attendance/scan', [
                'qr_data' => $signedToken,
                'status_override' => 'present',
            ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'duplicate' => false,
                'verified_by' => 'signed_qr',
                'attendance_status' => 'present',
            ])
            ->assertJsonPath('student.id', $this->student->id)
            ->assertJsonPath('student.roll_number', $this->student->roll_number);

        $recordedTime = (string) $scanRes->json('time');
        $this->assertNotEmpty($recordedTime);

        $this->assertDatabaseHas('gate_attendances', [
            'student_id' => $this->student->id,
            'status' => 'present',
            'gate_number' => 'Signed QR',
        ]);

        // 3. Student app immediately sees live updated attendance date & time via lightweight status endpoint
        $this->actingAs($this->studentUser, 'sanctum')
            ->getJson('/api/student/qr-code/status')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('today_attendance.marked', true)
            ->assertJsonPath('today_attendance.status', 'present')
            ->assertJsonPath('today_attendance.date', today()->toDateString())
            ->assertJsonPath('today_attendance.time', $recordedTime);

        // 4. Student QR endpoint also reflects live updated attendance date & time
        $this->actingAs($this->studentUser, 'sanctum')
            ->getJson('/api/student/qr-code')
            ->assertStatus(200)
            ->assertJsonPath('today_attendance.marked', true)
            ->assertJsonPath('today_attendance.status', 'present')
            ->assertJsonPath('today_attendance.date', today()->toDateString());
    }

    public function test_absent_student_is_upgraded_to_present_on_qr_scan_and_rescan_is_duplicate(): void
    {
        Attendance::where('student_id', $this->student->id)
            ->whereDate('date', today())
            ->delete();

        Attendance::create([
            'institution_id' => $this->student->institution_id,
            'student_id' => $this->student->id,
            'date' => today()->toDateString(),
            'status' => 'absent',
            'remarks' => 'Morning roll call',
        ]);

        $token = app(QrTokenService::class)->generateForStudent($this->student)['token'];

        // Scanning upgrades absent -> late/present
        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/qr-attendance/scan', [
                'qr_data' => $token,
                'status_override' => 'late',
            ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'duplicate' => false,
                'attendance_status' => 'late',
                'verified_by' => 'signed_qr',
            ]);

        // Re-scanning an already late/present student returns duplicate=true
        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/qr-attendance/scan', [
                'qr_data' => $token,
                'status_override' => 'present',
            ])->assertStatus(200)
            ->assertJson([
                'success' => true,
                'duplicate' => true,
                'attendance_status' => 'late',
            ]);
    }

    public function test_forged_expired_and_cross_institution_qr_tokens_are_rejected(): void
    {
        $service = app(QrTokenService::class);

        // 1. Forged signature
        $valid = $service->generateForStudent($this->student)['token'];
        $forged = substr($valid, 0, -4).'ffff';

        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/qr-attendance/scan', [
                'qr_data' => $forged,
            ])->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'forged',
            ]);

        // 1b. Tampered token version prefix
        $tamperedPrefix = 'EQ2:'.substr($valid, 4);
        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/qr-attendance/scan', [
                'qr_data' => $tamperedPrefix,
            ])->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'forged',
            ]);

        // 2. Expired token
        $expired = $service->generateForStudent($this->student, -10)['token'];
        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/qr-attendance/scan', [
                'qr_data' => $expired,
            ])->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'expired',
            ]);

        // 3. Cross-institution student QR token
        $otherStudent = Student::where('institution_id', '!=', $this->teacherUser->institution_id)->firstOrFail();
        $otherToken = $service->generateForStudent($otherStudent)['token'];

        $this->actingAs($this->teacherUser, 'sanctum')
            ->postJson('/api/teacher/qr-attendance/scan', [
                'qr_data' => $otherToken,
            ])->assertStatus(403)
            ->assertJson([
                'success' => false,
                'error_code' => 'wrong_institution',
            ]);
    }

    public function test_role_isolation_prevents_unauthorized_qr_minting_and_scanning(): void
    {
        // Unauthenticated requests blocked with 401
        $this->getJson('/api/student/qr-code')->assertStatus(401);
        $this->getJson('/api/student/qr-code/status')->assertStatus(401);

        // Teacher cannot mint a student's signed QR token
        $this->actingAs($this->teacherUser, 'sanctum')
            ->getJson('/api/student/qr-code?student_id='.$this->student->id)
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->actingAs($this->teacherUser, 'sanctum')
            ->getJson('/api/student/qr-code/status?student_id='.$this->student->id)
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        // Student cannot scan attendance via teacher endpoint
        $this->actingAs($this->studentUser, 'sanctum')
            ->postJson('/api/teacher/qr-attendance/scan', [
                'qr_data' => 'EQ1:1:1:9999999999:0000000000000000',
            ])->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_qr_scan_requires_token_auth_and_enforces_rate_limiting(): void
    {
        // Unauthenticated request blocked with 401
        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => 'EQ1:1:1:9999999999:0000000000000000',
        ])->assertStatus(401);

        // Clear rate limiter and hit the 30/min threshold cleanly
        RateLimiter::clear('qr-scan');
        $this->actingAs($this->teacherUser, 'sanctum');

        for ($i = 0; $i < 30; $i++) {
            $res = $this->postJson('/api/teacher/qr-attendance/scan', [
                'qr_data' => 'EQ1:1:1:9999999999:0000000000000000',
            ]);
            $this->assertNotEquals(429, $res->status());
        }

        // 31st request within the same minute is rate-limited (429)
        $this->postJson('/api/teacher/qr-attendance/scan', [
            'qr_data' => 'EQ1:1:1:9999999999:0000000000000000',
        ])->assertStatus(429)
            ->assertJson(['success' => false]);
    }

    public function test_student_qr_token_generation_enforces_rate_limiting(): void
    {
        RateLimiter::clear('qr-token');
        $this->actingAs($this->studentUser, 'sanctum');

        for ($i = 0; $i < 20; $i++) {
            $this->getJson('/api/student/qr-code')->assertStatus(200);
        }

        // 21st QR token mint request within the same minute is rate-limited (429)
        $this->getJson('/api/student/qr-code')
            ->assertStatus(429)
            ->assertJson(['success' => false]);
    }
}
