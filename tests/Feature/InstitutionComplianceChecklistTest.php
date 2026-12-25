<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamRoom;
use App\Models\Fee;
use App\Models\HostelBuilding;
use App\Models\HostelRoom;
use App\Models\Institution;
use App\Models\InstitutionAccessSession;
use App\Models\InstitutionRole;
use App\Models\OfflineSyncOperation;
use App\Models\SeatPlan;
use App\Models\SeatPlanAllocation;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFeePayment;
use App\Models\Teacher;
use App\Models\TeacherPayroll;
use App\Models\TeacherSalaryStructure;
use App\Models\User;
use App\Services\OfflineSyncService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class InstitutionComplianceChecklistTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $suffix): array
    {
        $institution = Institution::create([
            'name' => "School {$suffix}",
            'slug' => "school-{$suffix}",
            'code' => "SCH-{$suffix}",
            'eiin' => (string) (400000 + crc32($suffix) % 100000),
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'address' => '123 Road',
            'phone' => '01700000066',
            'email' => "comp-{$suffix}@example.test",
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
            'name' => 'Class 10',
            'numeric_level' => 10,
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
            'guardian_phone' => '01766666611',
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

    public function test_1_2_3_tenant_isolation_and_rbac_boundaries(): void
    {
        [$instA, , , , $stuA, $adminA] = $this->createTenant('rbac-a');
        [, , , , $stuB] = $this->createTenant('rbac-b');

        // 1. Institution A cannot view Institution B's Student
        $this->actingAs($adminA)
            ->get(route('institution.students.show', $stuB))
            ->assertStatus(403);

        // 2. Teacher without manage_fees_accounts cannot modify Fees
        $teacherRole = InstitutionRole::create([
            'institution_id' => $instA->id,
            'name' => 'Teacher Only',
            'slug' => 'teacher-only',
            'permissions' => ['manage_attendance'],
            'is_active' => true,
        ]);
        $teacherUser = User::create([
            'institution_id' => $instA->id,
            'institution_role_id' => $teacherRole->id,
            'name' => 'Teacher User',
            'email' => 'teacher-rbac@example.test',
            'password' => bcrypt('password'),
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->actingAs($teacherUser)
            ->post(route('institution.fees.store'), [
                'student_id' => $stuA->id,
                'title' => 'Unauthorized Fee',
                'category' => 'tuition',
                'amount' => 500,
                'due_date' => '2026-10-01',
            ])
            ->assertStatus(403);

        // 3. Accountant without manage_exams_results cannot modify Results
        $accountantRole = InstitutionRole::create([
            'institution_id' => $instA->id,
            'name' => 'Accountant Only',
            'slug' => 'accountant-only',
            'permissions' => ['manage_fees_accounts'],
            'is_active' => true,
        ]);
        $accountantUser = User::create([
            'institution_id' => $instA->id,
            'institution_role_id' => $accountantRole->id,
            'name' => 'Accountant User',
            'email' => 'accountant-rbac@example.test',
            'password' => bcrypt('password'),
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->actingAs($accountantUser)
            ->post(route('institution.result-engine.publish'), [
                'exam_id' => 1,
                'publish' => true,
            ])
            ->assertStatus(403);
    }

    public function test_4_5_6_7_8_academic_and_hostel_uniqueness_and_capacity(): void
    {
        [$instA, $yearA, $classA, $secA, $stuA, $adminA] = $this->createTenant('uniq-a');
        [, , , , $stuB] = $this->createTenant('uniq-b');

        // 4. Duplicate Student Roll in same Year+Class+Section blocked (via StudentEnrollment unique constraint)
        $stuRoll2 = Student::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-UNIQ-002',
            'roll_number' => '2',
            'name' => 'Student Roll 2',
            'gender' => 'male',
            'guardian_name' => 'G2',
            'guardian_phone' => '01700000012',
            'status' => 'active',
        ]);

        StudentEnrollment::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'student_id' => $stuA->id,
            'academic_class_id' => $classA->id,
            'section_id' => $secA->id,
            'roll_number' => 1,
            'status' => 'enrolled',
        ]);

        $dupRollBlocked = false;
        try {
            StudentEnrollment::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'student_id' => $stuRoll2->id,
                'academic_class_id' => $classA->id,
                'section_id' => $secA->id,
                'roll_number' => 1, // duplicate roll in same year+class+section
                'status' => 'enrolled',
            ]);
        } catch (QueryException) {
            $dupRollBlocked = true;
        }
        $this->assertTrue($dupRollBlocked);

        // 5. Duplicate Admission Number in same Institution blocked
        $dupAdmBlocked = false;
        try {
            Student::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'academic_class_id' => $classA->id,
                'section_id' => $secA->id,
                'admission_number' => $stuA->admission_number, // duplicate admission_number
                'roll_number' => '2',
                'name' => 'Dup Adm Student',
                'gender' => 'male',
                'guardian_name' => 'G3',
                'guardian_phone' => '01700000013',
                'status' => 'active',
            ]);
        } catch (QueryException) {
            $dupAdmBlocked = true;
        }
        $this->assertTrue($dupAdmBlocked);

        // 6. Attendance with foreign institution's Student ID rejected
        $this->actingAs($adminA)
            ->post(route('institution.attendance.store'), [
                'date' => '2026-10-02',
                'class_id' => $classA->id,
                'section_id' => $secA->id,
                'attendances' => [$stuB->id => 'present'],
            ])
            ->assertSessionHasErrors('attendances');

        // 7. Two students cannot share the same Seat in a SeatPlan
        $stuA2 = Student::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'academic_class_id' => $classA->id,
            'section_id' => $secA->id,
            'admission_number' => 'ADM-UNIQ-003',
            'roll_number' => '3',
            'name' => 'Student A2',
            'gender' => 'male',
            'guardian_name' => 'G4',
            'guardian_phone' => '01700000014',
            'status' => 'active',
        ]);

        $exam = Exam::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'academic_class_id' => $classA->id,
            'title' => 'Annual 2026',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-10',
            'session_year' => 2026,
        ]);
        $examRoom = ExamRoom::create([
            'institution_id' => $instA->id,
            'room_number' => 'R-101',
            'rows_count' => 2,
            'columns_count' => 2,
            'seats_per_bench' => 2,
            'capacity' => 8,
        ]);
        $seatPlan = SeatPlan::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'exam_id' => $exam->id,
            'exam_room_id' => $examRoom->id,
            'exam_title' => 'Annual 2026',
            'room_name' => 'R-101',
            'room_number' => 'R-101',
            'rows_count' => 2,
            'columns_count' => 2,
            'seats_per_bench' => 2,
            'capacity' => 8,
        ]);

        SeatPlanAllocation::create([
            'seat_plan_id' => $seatPlan->id,
            'student_id' => $stuA->id,
            'academic_class_id' => $classA->id,
            'section_id' => $secA->id,
            'row_no' => 1,
            'col_no' => 1,
            'bench_no' => 1,
            'seat_index' => 1,
            'seat_code' => 'B1S1',
        ]);

        $dupSeatBlocked = false;
        try {
            SeatPlanAllocation::create([
                'seat_plan_id' => $seatPlan->id,
                'student_id' => $stuA2->id,
                'academic_class_id' => $classA->id,
                'section_id' => $secA->id,
                'row_no' => 1,
                'col_no' => 1,
                'bench_no' => 1,
                'seat_index' => 1,
                'seat_code' => 'B1S1',
            ]);
        } catch (QueryException) {
            $dupSeatBlocked = true;
        }
        $this->assertTrue($dupSeatBlocked);

        // 8. Hostel Room capacity cannot be exceeded
        $building = HostelBuilding::create([
            'institution_id' => $instA->id,
            'name' => 'Dorm A',
            'code' => 'DA',
            'type' => 'boys',
            'total_floors' => 2,
            'status' => 'active',
        ]);
        $hostelRoom = HostelRoom::create([
            'institution_id' => $instA->id,
            'hostel_building_id' => $building->id,
            'room_number' => '101',
            'bed_capacity' => 1,
            'monthly_seat_fee' => 1000,
            'monthly_meal_fee' => 2000,
            'status' => 'available',
        ]);

        $this->actingAs($adminA)
            ->post(route('institution.hostel.allocations.store'), [
                'hostel_building_id' => $building->id,
                'hostel_room_id' => $hostelRoom->id,
                'student_id' => $stuA->id,
                'bed_number' => 'B1',
                'monthly_seat_fee' => 1000,
                'monthly_meal_fee' => 2000,
                'meal_plan' => 'full_board',
                'check_in_date' => '2026-10-01',
            ])
            ->assertRedirect();

        $this->actingAs($adminA)
            ->post(route('institution.hostel.allocations.store'), [
                'hostel_building_id' => $building->id,
                'hostel_room_id' => $hostelRoom->id,
                'student_id' => $stuA2->id,
                'bed_number' => 'B2',
                'monthly_seat_fee' => 1000,
                'monthly_meal_fee' => 2000,
                'meal_plan' => 'full_board',
                'check_in_date' => '2026-10-01',
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, $hostelRoom->allocations()->count());
    }

    public function test_9_10_11_duplicate_payment_payroll_and_offline_sync_idempotency(): void
    {
        [$instA, $yearA, , , $stuA, $adminA] = $this->createTenant('fin-comp');

        // 9. Duplicate Payment (receipt_no) blocked
        $fee = Fee::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'student_id' => $stuA->id,
            'invoice_no' => 'INV-COMP-01',
            'title' => 'Tuition',
            'category' => 'tuition',
            'amount' => 1000,
            'due_date' => '2026-10-10',
            'status' => 'unpaid',
        ]);

        StudentFeePayment::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'student_id' => $stuA->id,
            'fee_id' => $fee->id,
            'receipt_no' => 'RCP-DUP-001',
            'category' => 'tuition',
            'title' => 'Tuition',
            'amount' => 500,
            'payment_method' => 'cash',
            'paid_at' => now(),
        ]);

        $dupPayBlocked = false;
        try {
            StudentFeePayment::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'student_id' => $stuA->id,
                'fee_id' => $fee->id,
                'receipt_no' => 'RCP-DUP-001',
                'category' => 'tuition',
                'title' => 'Tuition',
                'amount' => 500,
                'payment_method' => 'cash',
                'paid_at' => now(),
            ]);
        } catch (QueryException) {
            $dupPayBlocked = true;
        }
        $this->assertTrue($dupPayBlocked);

        // 10. Duplicate Payroll for same teacher + month blocked
        $teacher = Teacher::create([
            'institution_id' => $instA->id,
            'employee_id' => 'EMP-COMP-01',
            'name' => 'Teacher Comp',
            'email' => 't-comp@example.test',
            'phone' => '01788888881',
            'department' => 'English',
            'designation' => 'Teacher',
            'status' => 'active',
        ]);

        TeacherPayroll::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'teacher_id' => $teacher->id,
            'payroll_month' => '2026-10',
            'month_label' => 'October 2026',
            'payslip_no' => 'PS-COMP-01',
            'basic_salary' => 20000,
            'gross_salary' => 20000,
            'total_deduction' => 0,
            'net_salary' => 20000,
        ]);

        $dupPayrollBlocked = false;
        try {
            TeacherPayroll::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'teacher_id' => $teacher->id,
                'payroll_month' => '2026-10',
                'month_label' => 'October 2026',
                'payslip_no' => 'PS-COMP-02',
                'basic_salary' => 20000,
                'gross_salary' => 20000,
                'total_deduction' => 0,
                'net_salary' => 20000,
            ]);
        } catch (QueryException) {
            $dupPayrollBlocked = true;
        }
        $this->assertTrue($dupPayrollBlocked);

        // 11. Offline Sync retry of already-applied mutation does NOT duplicate data
        $sync = app(OfflineSyncService::class);
        $op = [
            'client_mutation_id' => 'mut-idem-001',
            'entity_type' => 'attendance',
            'payload' => ['student_id' => $stuA->id, 'date' => '2026-10-05', 'status' => 'present'],
        ];
        $first = $sync->pushBatch([$op], $adminA, 'institution_admin', $instA->id);
        $second = $sync->pushBatch([$op], $adminA, 'institution_admin', $instA->id);

        $this->assertSame(1, $first['summary']['applied']);
        $this->assertSame(1, $second['summary']['duplicate']);
        $this->assertSame(OfflineSyncOperation::STATUS_DUPLICATE, $second['results'][0]['status']);
        $this->assertSame(1, Attendance::where('student_id', $stuA->id)->whereDate('date', '2026-10-05')->count());
    }

    public function test_12_13_14_15_session_invalidation_readonly_mode_archives_and_audit_logs(): void
    {
        [$instA, $yearA, $classA, $secA, $stuA, $adminA] = $this->createTenant('sec-comp');

        // 12. Inactive Staff's existing session is invalidated on next request
        $staff = User::create([
            'institution_id' => $instA->id,
            'name' => 'Staff Member',
            'email' => 'staff-sec@example.test',
            'password' => bcrypt('password'),
            'role' => 'teacher',
            'status' => 'active',
        ]);
        $this->actingAs($staff);
        $staff->update(['status' => 'inactive']);

        $this->get(route('institution.dashboard'))->assertRedirect();
        $this->assertGuest();

        // 13. Super Admin Read-Only Mode blocks POST mutations
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'sa-ro@example.test',
            'password' => bcrypt('password'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);
        $accessSession = InstitutionAccessSession::create([
            'institution_id' => $instA->id,
            'actor_id' => $superAdmin->id,
            'actor_name' => $superAdmin->name,
            'actor_role' => 'super_admin',
            'access_mode' => 'read_only',
            'reason' => 'Audit inspection',
            'status' => 'active',
            'entered_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        $this->actingAs($superAdmin)
            ->withSession([
                'active_institution_id' => $instA->id,
                'super_admin_institution_access_session_id' => $accessSession->id,
                'super_admin_institution_access_mode' => 'read_only',
            ])
            ->post(route('institution.classes.store'), ['name' => 'Blocked Class'])
            ->assertStatus(403);

        // 14. Archived Academic Year data remains intact & cannot be destroyed
        StudentEnrollment::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'student_id' => $stuA->id,
            'academic_class_id' => $classA->id,
            'section_id' => $secA->id,
            'roll_number' => 1,
            'status' => 'enrolled',
        ]);

        $this->actingAs($adminA)
            ->post(route('institution.academic-years.archive', $yearA))
            ->assertRedirect();
        $this->assertSame('archived', $yearA->fresh()->status);

        $this->actingAs($adminA)
            ->delete(route('institution.academic-years.destroy', $yearA))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('academic_years', ['id' => $yearA->id]);

        // 15. Audit Log captures old_data, new_data, reference_id, and is immutable; archiving institution preserves student data
        $this->actingAs($adminA);
        $stuA->update(['name' => 'Updated Student Name']);

        $audit = ActivityLog::where('action', 'student_information_changed')
            ->where('institution_id', $instA->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($adminA->id, $audit->actor_id);
        $this->assertSame($stuA->admission_number, $audit->reference_id);
        $this->assertSame('Student sec-comp', $audit->old_data['name'] ?? null);
        $this->assertSame('Updated Student Name', $audit->new_data['name'] ?? null);

        // Audit log is immutable against deletion
        $auditDeleteBlocked = false;
        try {
            $audit->delete();
        } catch (LogicException) {
            $auditDeleteBlocked = true;
        }
        $this->assertTrue($auditDeleteBlocked);

        // Teacher salary change & exam marks change also log automatically
        $teacher = Teacher::create([
            'institution_id' => $instA->id,
            'employee_id' => 'EMP-AUD-01',
            'name' => 'Teacher Aud',
            'email' => 't-aud@example.test',
            'phone' => '01799999991',
            'department' => 'Physics',
            'designation' => 'Teacher',
            'status' => 'active',
        ]);
        $salary = TeacherSalaryStructure::create([
            'institution_id' => $instA->id,
            'teacher_id' => $teacher->id,
            'basic_salary' => 25000,
        ]);
        $salary->update(['basic_salary' => 28000]);
        $this->assertDatabaseHas('activity_logs', [
            'institution_id' => $instA->id,
            'action' => 'teacher_salary_changed',
            'reference_id' => "SAL-{$teacher->id}",
        ]);

        $exam = Exam::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'academic_class_id' => $classA->id,
            'title' => 'Audit Exam',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-05',
            'session_year' => 2026,
        ]);
        $result = ExamResult::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'exam_id' => $exam->id,
            'student_id' => $stuA->id,
            'subject_name' => 'Physics',
            'total_marks' => 100,
            'obtained_marks' => 70,
            'grade' => 'A',
            'grade_point' => 4.00,
        ]);
        $result->update(['obtained_marks' => 82]);
        $this->assertDatabaseHas('activity_logs', [
            'institution_id' => $instA->id,
            'action' => 'exam_marks_changed',
        ]);

        // Archiving institution preserves all historical student data
        $instA->update(['status' => 'archived', 'archived_at' => now()]);
        $this->assertDatabaseHas('students', ['id' => $stuA->id, 'institution_id' => $instA->id]);
        $this->assertDatabaseHas('exam_results', ['id' => $result->id]);
    }
}
