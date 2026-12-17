<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Attendance;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherPayroll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionAdvancedReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_all_five_report_tabs_render_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        foreach (['student_attendance', 'teacher_attendance', 'exam_results', 'fee_collection', 'salary_payroll'] as $tab) {
            $this->actingAs($admin)
                ->withSession(['active_institution_id' => $institution->id])
                ->get(route('institution.reports', ['tab' => $tab]))
                ->assertOk()
                ->assertSee('উন্নত রিপোর্ট কেন্দ্র (Advanced Reports)')
                ->assertSee('Excel Export')
                ->assertSee('PDF / প্রিন্ট Export');
        }
    }

    public function test_excel_and_pdf_exports_work_for_all_report_types(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = $this->getOrCreateStudent($institution);
        $teacher = $this->getOrCreateTeacher($institution);

        Attendance::create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'date' => now()->toDateString(),
            'status' => 'present',
        ]);

        Attendance::create([
            'institution_id' => $institution->id,
            'teacher_id' => $teacher->id,
            'date' => now()->toDateString(),
            'status' => 'present',
        ]);

        Fee::create([
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'invoice_no' => 'RPT-FEE-001',
            'title' => 'মাসিক বেতন',
            'amount' => 1500,
            'paid_amount' => 1500,
            'due_date' => now()->toDateString(),
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        TeacherPayroll::create([
            'institution_id' => $institution->id,
            'teacher_id' => $teacher->id,
            'payroll_month' => now()->format('Y-m'),
            'month_label' => now()->format('F Y'),
            'payslip_no' => 'PS-RPT-001',
            'basic_salary' => 20000,
            'gross_salary' => 25000,
            'total_deduction' => 1000,
            'net_salary' => 24000,
            'paid_amount' => 24000,
            'payment_status' => 'paid',
        ]);

        foreach (['student_attendance', 'teacher_attendance', 'exam_results', 'fee_collection', 'salary_payroll'] as $tab) {
            // Excel CSV Export
            $excelResponse = $this->actingAs($admin)
                ->withSession(['active_institution_id' => $institution->id])
                ->get(route('institution.reports.export.excel', ['tab' => $tab]));

            $excelResponse->assertOk();
            $this->assertStringContainsString('text/csv', (string) $excelResponse->headers->get('Content-Type'));
            $content = $excelResponse->streamedContent();
            $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

            // PDF / Print Export
            $this->actingAs($admin)
                ->withSession(['active_institution_id' => $institution->id])
                ->get(route('institution.reports.export.pdf', ['tab' => $tab]))
                ->assertOk()
                ->assertSee($institution->name);
        }
    }

    private function getAdminUser(Institution $institution): User
    {
        $admin = User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first();

        if (! $admin) {
            $admin = User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
        }

        return $admin;
    }

    private function getOrCreateStudent(Institution $institution): Student
    {
        $existing = $institution->students()->first();
        if ($existing) {
            return $existing;
        }

        $class = $institution->academicClasses()->first()
            ?? AcademicClass::create([
                'institution_id' => $institution->id,
                'name' => 'দশম শ্রেণি',
                'numeric_level' => 10,
                'group' => 'science',
                'medium' => 'bangla',
            ]);

        $section = Section::where('academic_class_id', $class->id)->first()
            ?? Section::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $class->id,
                'name' => 'শাখা - ক',
                'shift' => 'morning',
            ]);

        return Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => $institution->code.'-RPT-001',
            'roll_number' => 1,
            'name' => 'রিপোর্ট শিক্ষার্থী',
            'gender' => 'male',
            'guardian_name' => 'অভিভাবক',
            'guardian_phone' => '01700112233',
            'status' => 'active',
        ]);
    }

    private function getOrCreateTeacher(Institution $institution): Teacher
    {
        return $institution->teachers()->first()
            ?? Teacher::create([
                'institution_id' => $institution->id,
                'employee_id' => 'TCH-'.rand(100, 999),
                'name' => 'রিপোর্ট শিক্ষক',
                'designation' => 'সিনিয়র শিক্ষক',
                'department' => 'বিজ্ঞান',
                'phone' => '01799887766',
                'email' => 'rpt-teacher-'.rand(1000, 9999).'@example.com',
                'status' => 'active',
            ]);
    }
}
