<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\ClassAttendance;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(): array
    {
        $institution = Institution::create([
            'name' => 'Attendance School',
            'slug' => 'att-school',
            'code' => 'ATT-SCH',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01700000000',
            'email' => 'att@example.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);

        $admin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $year = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'academic_year_id' => $year->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'ATT-ADM-001',
            'roll_number' => 1,
            'name' => 'রাকিব হাসান',
            'gender' => 'male',
            'guardian_name' => 'Guardian',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        return [$institution, $admin, $year, $class, $section, $student];
    }

    public function test_attendances_and_class_attendances_enforce_unique_business_keys_including_nulls(): void
    {
        [$institution, $admin, $year, $class, $section, $student] = $this->seedContext();

        // 1. attendances unique (institution_id, student_id, date)
        Attendance::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'student_id' => $student->id,
            'date' => '2026-06-20',
            'status' => 'present',
        ]);

        $duplicateBlocked = false;
        try {
            Attendance::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $year->id,
                'student_id' => $student->id,
                'date' => '2026-06-20',
                'status' => 'absent',
            ]);
        } catch (QueryException) {
            $duplicateBlocked = true;
        }
        $this->assertTrue($duplicateBlocked, 'Duplicate daily attendance must be blocked by DB unique constraint.');

        // 2. class_attendances NULL-safe business_key unique constraint (period_number = NULL, subject_id = NULL)
        $firstClassAtt = ClassAttendance::create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'academic_year_id' => $year->id,
            'period_number' => null,
            'subject_id' => null,
            'date' => '2026-06-20',
            'status' => 'present',
        ]);

        $this->assertSame(
            "{$institution->id}:{$student->id}:{$year->id}:2026-06-20:0:0",
            $firstClassAtt->business_key
        );

        $nullKeyDuplicateBlocked = false;
        try {
            ClassAttendance::create([
                'institution_id' => $institution->id,
                'student_id' => $student->id,
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'academic_year_id' => $year->id,
                'period_number' => null,
                'subject_id' => null,
                'date' => '2026-06-20',
                'status' => 'late',
            ]);
        } catch (QueryException) {
            $nullKeyDuplicateBlocked = true;
        }
        $this->assertTrue($nullKeyDuplicateBlocked, 'Duplicate class attendance with NULL period/subject must be blocked by business_key.');
    }

    public function test_manual_attendance_records_audit_history_and_real_notification_delivery_status(): void
    {
        [$institution, $admin, $year, $class, $section, $student] = $this->seedContext();

        // 1. Mark present -> creates initial audit log
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.attendance.store'), [
                'date' => '2026-06-21',
                'class_id' => $class->id,
                'section_id' => $section->id,
                'attendances' => [
                    $student->id => 'present',
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance_audit_logs', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'old_status' => null,
            'new_status' => 'present',
            'changed_by_user_id' => $admin->id,
            'source' => 'manual',
        ]);

        // 2. Edit to absent -> records edit audit log (present -> absent) + real push & skipped SMS logs
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.attendance.store'), [
                'date' => '2026-06-21',
                'class_id' => $class->id,
                'section_id' => $section->id,
                'attendances' => [
                    $student->id => 'absent',
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance_audit_logs', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'old_status' => 'present',
            'new_status' => 'absent',
            'changed_by_user_id' => $admin->id,
        ]);

        $this->assertDatabaseHas('attendance_notification_logs', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'channel' => 'push',
            'status' => 'sent',
        ]);

        $this->assertDatabaseHas('attendance_notification_logs', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'channel' => 'sms',
            'status' => 'skipped',
            'provider_response' => 'sms_gateway_not_configured',
        ]);
    }

    public function test_qr_attendance_scan_records_source_channel_audit_and_handles_duplicates(): void
    {
        [$institution, $admin, $year, $class, $section, $student] = $this->seedContext();

        $firstScan = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->postJson(route('institution.qr-attendance.scan'), [
                'qr_data' => $student->admission_number,
                'date' => '2026-06-22',
                'class_id' => $class->id,
                'section_id' => $section->id,
            ]);

        $firstScan->assertOk()
            ->assertJson([
                'success' => true,
                'duplicate' => false,
            ]);

        $this->assertDatabaseHas('attendances', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'source_channel' => 'qr',
        ]);

        $this->assertDatabaseHas('attendance_audit_logs', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'source' => 'qr',
        ]);

        // Second scan on same date returns duplicate = true gracefully
        $secondScan = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->postJson(route('institution.qr-attendance.scan'), [
                'qr_data' => $student->admission_number,
                'date' => '2026-06-22',
                'class_id' => $class->id,
                'section_id' => $section->id,
            ]);

        $secondScan->assertOk()
            ->assertJson([
                'success' => true,
                'duplicate' => true,
            ]);
    }
}
