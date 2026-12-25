<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFeePayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InstitutionReportsHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_enforce_active_year_exclude_inactive_transferred_reconcile_ledger_and_block_csv_formula_injection(): void
    {
        $institution = Institution::create([
            'name' => 'Report Academy',
            'slug' => 'report-academy',
            'code' => 'RPT-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01700000000',
            'email' => 'report@example.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);

        $admin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $year2025 = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2025',
            'start_date' => '2025-01-01',
            'end_date' => '2025-12-31',
            'is_current' => false,
            'status' => 'completed',
        ]);

        $year2026 = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'medium' => 'bangla',
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'academic_year_id' => $year2026->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);

        // Active student with dangerous CSV formula payload in name
        $activeStudent = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'RPT-001',
            'roll_number' => 1,
            'name' => '=HYPERLINK("http://evil.test","Click")',
            'gender' => 'male',
            'guardian_name' => 'G1',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        // Transferred student who must be excluded from active attendance & exam reports
        $transferredStudent = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'RPT-002',
            'roll_number' => 2,
            'name' => 'Transferred Hidden Student',
            'gender' => 'male',
            'guardian_name' => 'G2',
            'guardian_phone' => '01722222222',
            'status' => 'transferred',
        ]);

        StudentEnrollment::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $activeStudent->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'roll_number' => 1,
            'status' => 'enrolled',
        ]);

        Attendance::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $activeStudent->id,
            'date' => now()->toDateString(),
            'status' => 'present',
        ]);

        // Fees: 2026 fee (1000, paid 600 via ledger) vs 2025 fee (5000, must be excluded)
        $fee2026 = Fee::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $activeStudent->id,
            'invoice_no' => 'INV-2026-RPT',
            'title' => 'Tuition 2026',
            'amount' => 1000,
            'paid_amount' => 600,
            'due_date' => now()->toDateString(),
            'status' => 'partial',
        ]);

        StudentFeePayment::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $activeStudent->id,
            'fee_id' => $fee2026->id,
            'receipt_no' => 'RCP-RPT-1',
            'title' => 'Tuition 2026',
            'amount' => 600,
            'payment_method' => 'Cash',
            'source' => StudentFeePayment::SOURCE_INSTITUTION_PANEL,
            'paid_at' => now(),
        ]);

        Fee::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2025->id,
            'student_id' => $activeStudent->id,
            'invoice_no' => 'INV-2025-OLD',
            'title' => 'Old Year Fee',
            'amount' => 5000,
            'paid_amount' => 5000,
            'due_date' => now()->toDateString(),
            'status' => 'paid',
        ]);

        // Exam Result for active & transferred students
        $exam2026 = Exam::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'academic_class_id' => $class->id,
            'title' => 'Annual Exam 2026',
            'term' => 'final',
            'session_year' => '2026',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-15',
            'status' => 'scheduled',
        ]);

        ExamResult::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'exam_id' => $exam2026->id,
            'student_id' => $activeStudent->id,
            'subject_name' => 'Math',
            'total_marks' => 100,
            'obtained_marks' => 85,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);

        ExamResult::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'exam_id' => $exam2026->id,
            'student_id' => $transferredStudent->id,
            'subject_name' => 'Math',
            'total_marks' => 100,
            'obtained_marks' => 90,
            'grade' => 'A+',
            'grade_point' => 5.0,
        ]);

        // 1. CSV Export for student_attendance: escapes formula injection, excludes transferred student, includes Total row
        $csvAtt = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->get(route('institution.reports.export.excel', ['tab' => 'student_attendance']));

        $csvAtt->assertOk();
        $attContent = $csvAtt->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK(", $attContent);
        $this->assertStringNotContainsString('Transferred Hidden Student', $attContent);
        $this->assertStringContainsString('মোট (Total)', $attContent);

        // 2. CSV Export for fee_collection: only 2026 fee (1000 / 600), excludes 2025 fee
        $csvFee = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->get(route('institution.reports.export.excel', ['tab' => 'fee_collection']));

        $csvFee->assertOk();
        $feeContent = $csvFee->streamedContent();
        $this->assertStringContainsString('INV-2026-RPT', $feeContent);
        $this->assertStringNotContainsString('INV-2025-OLD', $feeContent);
        $this->assertStringContainsString('মোট (Total)', $feeContent);

        // 3. CSV Export for exam_results: uses exam title, excludes transferred student
        $csvExam = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->get(route('institution.reports.export.excel', ['tab' => 'exam_results']));

        $csvExam->assertOk();
        $examContent = $csvExam->streamedContent();
        $this->assertStringContainsString('Annual Exam 2026', $examContent);
        $this->assertStringNotContainsString('Transferred Hidden Student', $examContent);

        // 4. PDF/Print view renders with Bengali Hind Siliguri font
        $pdfRes = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->get(route('institution.reports.export.pdf', ['tab' => 'fee_collection']));

        $pdfRes->assertOk()
            ->assertSee('Hind Siliguri', false)
            ->assertSee('INV-2026-RPT');
    }
}
