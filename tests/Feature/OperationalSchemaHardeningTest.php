<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\ExamRoom;
use App\Models\Fee;
use App\Models\HostelAllocation;
use App\Models\HostelBuilding;
use App\Models\HostelRoom;
use App\Models\Institution;
use App\Models\SeatPlan;
use App\Models\SeatPlanAllocation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherPayroll;
use App\Models\TeacherSalaryStructure;
use App\Models\TransportAllocation;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Models\TransportVehicle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class OperationalSchemaHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $suffix): array
    {
        $institution = Institution::create([
            'name' => "School {$suffix}",
            'slug' => "school-{$suffix}",
            'code' => "SCH-{$suffix}",
            'eiin' => (string) (700000 + crc32($suffix) % 200000),
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'address' => '123 School Road',
            'phone' => '01700000003',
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

        $student1 = Student::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => "ADM-{$suffix}-001",
            'roll_number' => '1',
            'name' => "Student 1 {$suffix}",
            'gender' => 'male',
            'guardian_name' => "Guardian 1 {$suffix}",
            'guardian_phone' => '01733333331',
            'status' => 'active',
        ]);

        $student2 = Student::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => "ADM-{$suffix}-002",
            'roll_number' => '2',
            'name' => "Student 2 {$suffix}",
            'gender' => 'male',
            'guardian_name' => "Guardian 2 {$suffix}",
            'guardian_phone' => '01733333332',
            'status' => 'active',
        ]);

        $teacher = Teacher::create([
            'institution_id' => $institution->id,
            'employee_id' => "EMP-{$suffix}-001",
            'name' => "Teacher {$suffix}",
            'email' => "teacher-{$suffix}@example.test",
            'phone' => '01744444441',
            'department' => 'Science',
            'designation' => 'Senior Teacher',
            'status' => 'active',
        ]);

        return [$institution, $year, $class, $section, $student1, $student2, $teacher];
    }

    public function test_seat_plan_allocation_enforces_institution_isolation_and_unique_seat(): void
    {
        [$instA, $yearA, $classA, $secA, $stuA1, $stuA2] = $this->createTenant('sp-a');
        [, , , , $stuB1] = $this->createTenant('sp-b');

        $examA = Exam::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'academic_class_id' => $classA->id,
            'title' => 'Final 2026',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-10',
            'session_year' => 2026,
        ]);

        $roomA = ExamRoom::create([
            'institution_id' => $instA->id,
            'room_number' => '101',
            'room_name' => 'Hall 101',
            'rows_count' => 5,
            'columns_count' => 4,
            'seats_per_bench' => 2,
            'capacity' => 40,
        ]);

        $planA = SeatPlan::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'exam_id' => $examA->id,
            'exam_room_id' => $roomA->id,
            'exam_title' => 'Final 2026',
            'room_name' => 'Hall 101',
            'room_number' => '101',
            'rows_count' => 5,
            'columns_count' => 4,
            'seats_per_bench' => 2,
            'capacity' => 40,
        ]);

        // Cross-institution student rejected
        try {
            SeatPlanAllocation::create([
                'seat_plan_id' => $planA->id,
                'student_id' => $stuB1->id,
                'academic_class_id' => $classA->id,
                'section_id' => $secA->id,
                'row_no' => 1,
                'col_no' => 1,
                'bench_no' => 1,
                'seat_index' => 1,
                'seat_code' => 'R1B1S1',
            ]);
            $this->fail('Expected cross-institution seat plan student to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // Valid allocation auto-fills institution_id
        $alloc = SeatPlanAllocation::create([
            'seat_plan_id' => $planA->id,
            'student_id' => $stuA1->id,
            'academic_class_id' => $classA->id,
            'section_id' => $secA->id,
            'row_no' => 1,
            'col_no' => 1,
            'bench_no' => 1,
            'seat_index' => 1,
            'seat_code' => 'R1B1S1',
        ]);
        $this->assertSame($instA->id, (int) $alloc->institution_id);

        // Duplicate seat location (bench_no=1, seat_index=1) blocked by DB unique constraint
        $duplicateSeatBlocked = false;
        try {
            SeatPlanAllocation::create([
                'seat_plan_id' => $planA->id,
                'student_id' => $stuA2->id,
                'academic_class_id' => $classA->id,
                'section_id' => $secA->id,
                'row_no' => 1,
                'col_no' => 1,
                'bench_no' => 1,
                'seat_index' => 1,
                'seat_code' => 'R1B1S1',
            ]);
        } catch (QueryException) {
            $duplicateSeatBlocked = true;
        }
        $this->assertTrue($duplicateSeatBlocked, 'Duplicate seat (bench_no, seat_index) must be blocked.');
    }

    public function test_financial_and_payroll_tables_enforce_tenant_isolation_and_unique_monthly_payroll(): void
    {
        [$instA, $yearA, , , , , $teacherA] = $this->createTenant('fin-a');
        [, $yearB, , , $stuB1, , $teacherB] = $this->createTenant('fin-b');

        // Cross-institution student on Fee rejected
        try {
            Fee::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'student_id' => $stuB1->id,
                'invoice_no' => 'INV-CROSS-01',
                'title' => 'Tuition',
                'category' => 'tuition',
                'amount' => 1000,
                'due_date' => '2026-07-10',
                'status' => 'unpaid',
            ]);
            $this->fail('Expected cross-institution student on Fee to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // Cross-institution teacher on TeacherSalaryStructure rejected
        try {
            TeacherSalaryStructure::create([
                'institution_id' => $instA->id,
                'teacher_id' => $teacherB->id,
                'basic_salary' => 25000,
            ]);
            $this->fail('Expected cross-institution teacher on SalaryStructure to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        $structureA = TeacherSalaryStructure::create([
            'institution_id' => $instA->id,
            'teacher_id' => $teacherA->id,
            'basic_salary' => 25000,
        ]);

        // Cross-institution academic year on TeacherPayroll rejected
        try {
            TeacherPayroll::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearB->id,
                'teacher_id' => $teacherA->id,
                'teacher_salary_structure_id' => $structureA->id,
                'payroll_month' => '2026-07',
                'month_label' => 'July 2026',
                'payslip_no' => 'PS-2026-07-001',
                'basic_salary' => 25000,
                'gross_salary' => 25000,
                'total_deduction' => 0,
                'net_salary' => 25000,
            ]);
            $this->fail('Expected cross-institution academic year on Payroll to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // Valid payroll created, duplicate for same teacher+month blocked
        TeacherPayroll::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'teacher_id' => $teacherA->id,
            'teacher_salary_structure_id' => $structureA->id,
            'payroll_month' => '2026-07',
            'month_label' => 'July 2026',
            'payslip_no' => 'PS-2026-07-001',
            'basic_salary' => 25000,
            'gross_salary' => 25000,
            'total_deduction' => 0,
            'net_salary' => 25000,
        ]);

        $duplicatePayrollBlocked = false;
        try {
            TeacherPayroll::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'teacher_id' => $teacherA->id,
                'teacher_salary_structure_id' => $structureA->id,
                'payroll_month' => '2026-07',
                'month_label' => 'July 2026',
                'payslip_no' => 'PS-2026-07-002',
                'basic_salary' => 25000,
                'gross_salary' => 25000,
                'total_deduction' => 0,
                'net_salary' => 25000,
            ]);
        } catch (QueryException) {
            $duplicatePayrollBlocked = true;
        }
        $this->assertTrue($duplicatePayrollBlocked, 'Duplicate payroll for same teacher and month must be blocked.');
    }

    public function test_hostel_database_enforces_active_student_and_bed_uniqueness_and_soft_deletes_room(): void
    {
        [$instA, $yearA, , , $stuA1, $stuA2] = $this->createTenant('hos-a');
        [, , , , $stuB1] = $this->createTenant('hos-b');

        $buildingA = HostelBuilding::create([
            'institution_id' => $instA->id,
            'name' => 'North Dorm',
            'code' => 'ND-1',
            'type' => 'boys',
            'total_floors' => 3,
            'status' => 'active',
        ]);

        $roomA = HostelRoom::create([
            'institution_id' => $instA->id,
            'hostel_building_id' => $buildingA->id,
            'room_number' => '101',
            'bed_capacity' => 2,
            'monthly_seat_fee' => 1500,
            'monthly_meal_fee' => 2500,
            'status' => 'available',
        ]);

        // Cross-institution student rejected
        try {
            HostelAllocation::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'hostel_building_id' => $buildingA->id,
                'hostel_room_id' => $roomA->id,
                'student_id' => $stuB1->id,
                'bed_number' => 'B1',
                'status' => 'active',
            ]);
            $this->fail('Expected cross-institution hostel student to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // First active allocation succeeds
        $alloc1 = HostelAllocation::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'hostel_building_id' => $buildingA->id,
            'hostel_room_id' => $roomA->id,
            'student_id' => $stuA1->id,
            'bed_number' => 'B1',
            'check_in_date' => '2026-06-01',
            'status' => 'active',
        ]);

        // Same bed B1 for another student blocked at DB level
        $dupBedBlocked = false;
        try {
            HostelAllocation::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'hostel_building_id' => $buildingA->id,
                'hostel_room_id' => $roomA->id,
                'student_id' => $stuA2->id,
                'bed_number' => 'B1',
                'check_in_date' => '2026-06-01',
                'status' => 'active',
            ]);
        } catch (QueryException) {
            $dupBedBlocked = true;
        }
        $this->assertTrue($dupBedBlocked, 'Duplicate active bed allocation must be blocked.');

        // Same student getting second active allocation on B2 blocked at DB level
        $dupStudentBlocked = false;
        try {
            HostelAllocation::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'hostel_building_id' => $buildingA->id,
                'hostel_room_id' => $roomA->id,
                'student_id' => $stuA1->id,
                'bed_number' => 'B2',
                'check_in_date' => '2026-06-01',
                'status' => 'active',
            ]);
        } catch (QueryException) {
            $dupStudentBlocked = true;
        }
        $this->assertTrue($dupStudentBlocked, 'Duplicate active hostel allocation for same student must be blocked.');

        // Checking out releases active_lock so bed B1 can be reused, and soft-deleting room preserves history
        $alloc1->update(['status' => 'checked_out', 'check_out_date' => '2026-08-01']);
        $this->assertNull($alloc1->fresh()->active_lock);

        $alloc2 = HostelAllocation::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'hostel_building_id' => $buildingA->id,
            'hostel_room_id' => $roomA->id,
            'student_id' => $stuA2->id,
            'bed_number' => 'B1',
            'check_in_date' => '2026-08-02',
            'status' => 'active',
        ]);
        $this->assertSame(1, $alloc2->active_lock);

        $roomA->delete();
        $this->assertSoftDeleted('hostel_rooms', ['id' => $roomA->id]);
        $this->assertDatabaseHas('hostel_allocations', ['id' => $alloc1->id]);
    }

    public function test_transport_database_enforces_active_student_and_seat_uniqueness_and_tenant_isolation(): void
    {
        [$instA, $yearA, , , $stuA1, $stuA2] = $this->createTenant('tr-a');
        [, , , , $stuB1] = $this->createTenant('tr-b');

        $vehicleA = TransportVehicle::create([
            'institution_id' => $instA->id,
            'bus_number' => 'BUS-01',
            'registration_no' => 'DHAKA-METRO-11-2233',
            'vehicle_type' => 'school_bus',
            'seat_capacity' => 30,
            'driver_name' => 'Karim Uddin',
            'driver_phone' => '01755555555',
            'status' => 'active',
        ]);

        $routeA = TransportRoute::create([
            'institution_id' => $instA->id,
            'transport_vehicle_id' => $vehicleA->id,
            'name' => 'Mirpur Route',
            'code' => 'R-01',
            'start_point' => 'Mirpur 10',
            'end_point' => 'Campus Gate',
            'monthly_fee' => 1200,
            'status' => 'active',
        ]);

        $stopA = TransportStop::create([
            'institution_id' => $instA->id,
            'transport_route_id' => $routeA->id,
            'stop_name' => 'Mirpur 10',
            'sequence' => 1,
        ]);

        // Cross-institution student rejected
        try {
            TransportAllocation::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'student_id' => $stuB1->id,
                'transport_vehicle_id' => $vehicleA->id,
                'transport_route_id' => $routeA->id,
                'transport_stop_id' => $stopA->id,
                'seat_no' => 'S1',
                'monthly_fee' => 1200,
                'status' => 'active',
            ]);
            $this->fail('Expected cross-institution transport student to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('same institution', $e->getMessage());
        }

        // Active allocation succeeds
        $t1 = TransportAllocation::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'student_id' => $stuA1->id,
            'transport_vehicle_id' => $vehicleA->id,
            'transport_route_id' => $routeA->id,
            'transport_stop_id' => $stopA->id,
            'seat_no' => 'S1',
            'monthly_fee' => 1200,
            'start_date' => '2026-06-01',
            'status' => 'active',
        ]);

        // Duplicate seat S1 on same vehicle blocked
        $dupSeatBlocked = false;
        try {
            TransportAllocation::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'student_id' => $stuA2->id,
                'transport_vehicle_id' => $vehicleA->id,
                'transport_route_id' => $routeA->id,
                'transport_stop_id' => $stopA->id,
                'seat_no' => 'S1',
                'monthly_fee' => 1200,
                'start_date' => '2026-06-01',
                'status' => 'active',
            ]);
        } catch (QueryException) {
            $dupSeatBlocked = true;
        }
        $this->assertTrue($dupSeatBlocked, 'Duplicate active seat_no on same vehicle must be blocked.');

        // Duplicate active allocation for same student blocked
        $dupStudentBlocked = false;
        try {
            TransportAllocation::create([
                'institution_id' => $instA->id,
                'academic_year_id' => $yearA->id,
                'student_id' => $stuA1->id,
                'transport_vehicle_id' => $vehicleA->id,
                'transport_route_id' => $routeA->id,
                'transport_stop_id' => $stopA->id,
                'seat_no' => 'S2',
                'monthly_fee' => 1200,
                'start_date' => '2026-06-01',
                'status' => 'active',
            ]);
        } catch (QueryException) {
            $dupStudentBlocked = true;
        }
        $this->assertTrue($dupStudentBlocked, 'Duplicate active transport allocation for same student must be blocked.');

        // Cancelling releases active_lock
        $t1->update(['status' => 'cancelled']);
        $this->assertNull($t1->fresh()->active_lock);
    }
}
