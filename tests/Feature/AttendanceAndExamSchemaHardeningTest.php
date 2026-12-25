<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\ClassAttendance;
use App\Models\ClassAttendanceAuditLog;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\GateAttendance;
use App\Models\Institution;
use App\Models\ResultPublishAudit;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class AttendanceAndExamSchemaHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $suffix): array
    {
        $institution = Institution::create([
            'name' => "School {$suffix}",
            'slug' => "school-{$suffix}",
            'code' => "SCH-{$suffix}",
            'eiin' => (string) (500000 + crc32($suffix) % 400000),
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'address' => '123 School Road',
            'phone' => '01700000001',
            'email' => "info-{$suffix}@example.test",
            'status' => 'active',
        ]);

        $year = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'name' => 'Class 8',
            'numeric_level' => 8,
            'program_type' => 'school',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'name' => 'A',
        ]);

        $student = Student::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => "ADM-{$suffix}-001",
            'roll_number' => '1',
            'name' => "Student {$suffix}",
            'gender' => 'male',
            'guardian_name' => "Guardian {$suffix}",
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        $admin = User::create([
            'institution_id' => $institution->id,
            'name' => "Admin {$suffix}",
            'email' => "admin-{$suffix}@example.test",
            'password' => bcrypt('password'),
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        return [$institution, $year, $class, $section, $student, $admin];
    }

    public function test_class_attendance_blocks_cross_institution_relations_and_logs_status_updates(): void
    {
        [$instA, $yearA, $classA, $secA, $stuA, $adminA] = $this->createTenant('ca-a');
        [$instB, , $classB, $secB, $stuB] = $this->createTenant('ca-b');

        $subjectB = Subject::create([
            'institution_id' => $instB->id,
            'academic_class_id' => $classB->id,
            'name' => 'Bangla',
        ]);

        // Cross-institution student rejected
        try {
            ClassAttendance::create([
                'institution_id' => $instA->id,
                'student_id' => $stuB->id,
                'academic_class_id' => $classA->id,
                'section_id' => $secA->id,
                'academic_year_id' => $yearA->id,
                'period_number' => 1,
                'date' => '2026-06-10',
                'status' => 'present',
            ]);
            $this->fail('Expected cross-institution student to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // Cross-institution subject rejected
        try {
            ClassAttendance::create([
                'institution_id' => $instA->id,
                'student_id' => $stuA->id,
                'academic_class_id' => $classA->id,
                'section_id' => $secA->id,
                'subject_id' => $subjectB->id,
                'academic_year_id' => $yearA->id,
                'period_number' => 1,
                'date' => '2026-06-10',
                'status' => 'present',
            ]);
            $this->fail('Expected cross-institution subject to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // Valid creation + status update writes ClassAttendanceAuditLog
        $this->actingAs($adminA);
        $record = ClassAttendance::create([
            'institution_id' => $instA->id,
            'student_id' => $stuA->id,
            'academic_class_id' => $classA->id,
            'section_id' => $secA->id,
            'academic_year_id' => $yearA->id,
            'period_number' => 1,
            'date' => '2026-06-10',
            'status' => 'present',
        ]);

        $record->update(['status' => 'late']);

        $this->assertDatabaseHas('class_attendance_audit_logs', [
            'institution_id' => $instA->id,
            'class_attendance_id' => $record->id,
            'student_id' => $stuA->id,
            'old_status' => 'present',
            'new_status' => 'late',
            'changed_by_user_id' => $adminA->id,
        ]);
        $this->assertSame(1, ClassAttendanceAuditLog::where('class_attendance_id', $record->id)->count());
    }

    public function test_gate_attendance_supports_multi_entry_validates_exit_time_and_syncs_qr_channel(): void
    {
        [$instA, $yearA, , , $stuA, $adminA] = $this->createTenant('ga-a');
        [, , , , $stuB] = $this->createTenant('ga-b');

        // Cross-institution student rejected
        try {
            GateAttendance::create([
                'institution_id' => $instA->id,
                'student_id' => $stuB->id,
                'academic_year_id' => $yearA->id,
                'date' => '2026-06-11',
                'entry_time' => '08:00:00',
                'status' => 'present',
                'source_channel' => 'manual',
            ]);
            $this->fail('Expected cross-institution gate attendance to fail.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // exit_time earlier than entry_time rejected
        try {
            GateAttendance::create([
                'institution_id' => $instA->id,
                'student_id' => $stuA->id,
                'academic_year_id' => $yearA->id,
                'date' => '2026-06-11',
                'entry_time' => '10:00:00',
                'exit_time' => '09:30:00',
                'status' => 'present',
                'source_channel' => 'manual',
            ]);
            $this->fail('Expected exit_time < entry_time to fail.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('exit_time cannot be earlier', $e->getMessage());
        }

        // Multiple entries/exits per day via entry_sequence
        $pass1 = GateAttendance::create([
            'institution_id' => $instA->id,
            'student_id' => $stuA->id,
            'academic_year_id' => $yearA->id,
            'date' => '2026-06-11',
            'entry_sequence' => 1,
            'entry_time' => '08:00:00',
            'exit_time' => '11:00:00',
            'status' => 'present',
            'source_channel' => 'manual',
            'device_id' => 'GATE-1',
            'device_verified' => true,
        ]);

        $pass2 = GateAttendance::create([
            'institution_id' => $instA->id,
            'student_id' => $stuA->id,
            'academic_year_id' => $yearA->id,
            'date' => '2026-06-11',
            'entry_sequence' => 2,
            'entry_time' => '12:00:00',
            'exit_time' => '15:00:00',
            'status' => 'present',
            'source_channel' => 'qr',
            'device_id' => 'QR-SCANNER-1',
            'device_verified' => true,
        ]);

        $this->assertSame(1, $pass1->entry_sequence);
        $this->assertSame(2, $pass2->entry_sequence);

        // QR Attendance scan also creates unified GateAttendance entry
        $this->actingAs($adminA)
            ->postJson(route('institution.qr-attendance.scan'), [
                'qr_data' => $stuA->admission_number,
                'date' => '2026-06-12',
                'device_id' => 'QR-DESK-01',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('gate_attendances', [
            'institution_id' => $instA->id,
            'student_id' => $stuA->id,
            'date' => '2026-06-12',
            'source_channel' => 'qr',
            'device_id' => 'QR-DESK-01',
            'device_verified' => 1,
        ]);
    }

    public function test_exam_results_enforce_decimal_precision_institution_isolation_and_publish_audit(): void
    {
        [$instA, $yearA, $classA, , $stuA, $adminA] = $this->createTenant('ex-a');
        [$instB, $yearB, $classB, , $stuB] = $this->createTenant('ex-b');

        $examA = Exam::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'academic_class_id' => $classA->id,
            'title' => 'Final Exam 2026',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-15',
            'session_year' => 2026,
        ]);

        $examB = Exam::create([
            'institution_id' => $instB->id,
            'academic_year_id' => $yearB->id,
            'academic_class_id' => $classB->id,
            'title' => 'Other School Exam',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-15',
            'session_year' => 2026,
        ]);

        // Cross-institution student in ExamResult rejected
        try {
            ExamResult::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'exam_id' => $examA->id,
                'student_id' => $stuB->id,
                'subject_name' => 'Mathematics',
                'total_marks' => 100,
                'obtained_marks' => 85.75,
                'grade' => 'A+',
                'grade_point' => 5.00,
            ]);
            $this->fail('Expected cross-institution student in ExamResult to fail.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // Cross-institution exam in ExamResult rejected
        try {
            ExamResult::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'exam_id' => $examB->id,
                'student_id' => $stuA->id,
                'subject_name' => 'Mathematics',
                'total_marks' => 100,
                'obtained_marks' => 85.75,
            ]);
            $this->fail('Expected cross-institution exam in ExamResult to fail.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // Exact decimal precision preserved
        $result = ExamResult::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'exam_id' => $examA->id,
            'student_id' => $stuA->id,
            'subject_name' => 'Mathematics',
            'total_marks' => 100,
            'theory_marks' => 62.50,
            'practical_marks' => 23.25,
            'internal_marks' => 0.00,
            'obtained_marks' => 85.75,
            'grade' => 'A+',
            'grade_point' => 5.00,
        ]);

        $this->assertSame('85.75', (string) $result->obtained_marks);
        $this->assertSame('5.00', (string) $result->grade_point);

        // Duplicate (exam_id, student_id, subject_name) blocked by unique constraint
        $duplicateBlocked = false;
        try {
            ExamResult::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'exam_id' => $examA->id,
                'student_id' => $stuA->id,
                'subject_name' => 'Mathematics',
                'total_marks' => 100,
                'obtained_marks' => 90.00,
            ]);
        } catch (QueryException) {
            $duplicateBlocked = true;
        }
        $this->assertTrue($duplicateBlocked, 'Duplicate exam_results row must be blocked by unique constraint.');

        // Verify ResultPublishAudit on publish toggle
        $this->actingAs($adminA)
            ->post(route('institution.result-engine.publish'), [
                'exam_id' => $examA->id,
                'publish' => true,
                'workflow_status' => 'published',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('result_publish_audits', [
            'institution_id' => $instA->id,
            'exam_id' => $examA->id,
            'old_status' => 'draft',
            'new_status' => 'published',
            'published_by_user_id' => $adminA->id,
        ]);
        $this->assertSame(1, ResultPublishAudit::where('exam_id', $examA->id)->count());

        $summary = StudentExamSummary::where('exam_id', $examA->id)->where('student_id', $stuA->id)->first();
        $this->assertNotNull($summary);
        $this->assertSame('85.75', (string) $summary->total_marks_obtained);
    }
}
