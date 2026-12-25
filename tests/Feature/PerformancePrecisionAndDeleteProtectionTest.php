<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\AccountTransaction;
use App\Models\Attendance;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeePayment;
use App\Models\Teacher;
use App\Models\TeacherPayroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class PerformancePrecisionAndDeleteProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(): array
    {
        $institution = Institution::create([
            'name' => 'School Perf',
            'slug' => 'school-perf',
            'code' => 'SCH-PERF',
            'eiin' => '998877',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'address' => '123 Road',
            'phone' => '01700000099',
            'email' => 'perf@example.test',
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
            'admission_number' => 'ADM-PERF-001',
            'roll_number' => '1',
            'name' => 'Student Perf',
            'gender' => 'male',
            'guardian_name' => 'Guardian Perf',
            'guardian_phone' => '01777777771',
            'status' => 'active',
        ]);

        $teacher = Teacher::create([
            'institution_id' => $institution->id,
            'employee_id' => 'EMP-PERF-001',
            'name' => 'Teacher Perf',
            'email' => 'teacher-perf@example.test',
            'phone' => '01777777772',
            'department' => 'Math',
            'designation' => 'Lecturer',
            'status' => 'active',
        ]);

        return [$institution, $year, $class, $section, $student, $teacher];
    }

    public function test_historical_student_teacher_section_and_financial_records_are_protected_from_destructive_delete(): void
    {
        [$inst, $year, , $section, $student, $teacher] = $this->createTenant();

        // 1. Section with students cannot be forceDeleted, but CAN be archived
        try {
            $section->forceDelete();
            $this->fail('Expected section with students to block forceDelete.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('Archive it instead', $e->getMessage());
        }

        $section->archive();
        $this->assertTrue($section->fresh()->is_archived);
        $this->assertNotNull($section->fresh()->archived_at);

        // 2. Student with attendance cannot be forceDeleted (soft delete / archive only)
        Attendance::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'student_id' => $student->id,
            'date' => '2026-08-01',
            'status' => 'present',
        ]);

        try {
            $student->forceDelete();
            $this->fail('Expected student with attendance history to block forceDelete.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('historical', $e->getMessage());
        }

        // 3. Teacher with payroll cannot be forceDeleted
        TeacherPayroll::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'teacher_id' => $teacher->id,
            'payroll_month' => '2026-08',
            'month_label' => 'August 2026',
            'payslip_no' => 'PS-PERF-001',
            'basic_salary' => 30000,
            'gross_salary' => 30000,
            'total_deduction' => 0,
            'net_salary' => 30000,
        ]);

        try {
            $teacher->forceDelete();
            $this->fail('Expected teacher with payroll history to block forceDelete.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('historical', $e->getMessage());
        }

        // 4. Financial records (StudentFeePayment & AccountTransaction) are immutable against delete()
        $fee = Fee::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'student_id' => $student->id,
            'invoice_no' => 'INV-PERF-01',
            'title' => 'Tuition Fee',
            'category' => 'tuition',
            'amount' => 1500.50,
            'paid_amount' => 1500.50,
            'due_date' => '2026-08-10',
            'status' => 'paid',
        ]);

        $payment = StudentFeePayment::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'student_id' => $student->id,
            'fee_id' => $fee->id,
            'receipt_no' => 'RCP-PERF-01',
            'category' => 'tuition',
            'title' => 'Tuition Fee',
            'amount' => 1500.50,
            'payment_method' => 'cash',
            'paid_at' => now(),
        ]);

        $this->assertSame('1500.50', (string) $payment->amount);

        try {
            $payment->delete();
            $this->fail('Expected StudentFeePayment::delete() to be blocked.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        $tx = AccountTransaction::create([
            'institution_id' => $inst->id,
            'academic_year_id' => $year->id,
            'fee_id' => $fee->id,
            'voucher_no' => 'VCH-PERF-01',
            'type' => 'income',
            'category_name' => 'Tuition',
            'title' => 'Tuition Payment',
            'amount' => 1500.50,
            'payment_method' => 'cash',
            'transaction_date' => '2026-08-01',
        ]);

        try {
            $tx->delete();
            $this->fail('Expected AccountTransaction::delete() to be blocked.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
    }
}
