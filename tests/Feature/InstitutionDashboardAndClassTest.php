<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFeePayment;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InstitutionDashboardAndClassTest extends TestCase
{
    use RefreshDatabase;

    private function makeInstitution(string $code = 'DASH-01'): Institution
    {
        return Institution::create([
            'name' => "School {$code}",
            'slug' => strtolower($code),
            'code' => $code,
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01700000000',
            'email' => strtolower($code).'@example.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);
    }

    public function test_dashboard_metrics_respect_academic_year_active_teachers_ledger_fees_and_stale_cache(): void
    {
        $institution = $this->makeInstitution('DASH-MET');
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

        // Classes: 1 in 2025, 1 active in 2026, 1 archived in 2026
        $class2025 = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2025->id,
            'name' => 'Class 8',
            'numeric_level' => 8,
            'medium' => 'bangla',
        ]);
        $class2026 = AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'medium' => 'bangla',
        ]);
        AcademicClass::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'name' => 'Archived Class',
            'numeric_level' => 10,
            'medium' => 'bangla',
            'is_archived' => true,
        ]);

        $sec2026 = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class2026->id,
            'academic_year_id' => $year2026->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);

        // 1 active teacher, 1 inactive teacher
        Teacher::create([
            'institution_id' => $institution->id,
            'employee_id' => 'EMP-1',
            'name' => 'Active Teacher',
            'designation' => 'Senior Teacher',
            'department' => 'Math',
            'phone' => '01711111111',
            'email' => 'active@dash.edu.bd',
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $institution->id,
            'employee_id' => 'EMP-2',
            'name' => 'Inactive Teacher',
            'designation' => 'Teacher',
            'department' => 'Math',
            'phone' => '01722222222',
            'email' => 'inactive@dash.edu.bd',
            'status' => 'inactive',
        ]);

        // 2 students in 2026: 1 returning (also enrolled in 2025), 1 new admission
        $returningStudent = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class2026->id,
            'section_id' => $sec2026->id,
            'admission_number' => 'ST-RET',
            'roll_number' => 1,
            'name' => 'Returning Student',
            'gender' => 'male',
            'guardian_name' => 'G1',
            'guardian_phone' => '01733333333',
            'status' => 'active',
        ]);
        $newStudent = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class2026->id,
            'section_id' => $sec2026->id,
            'admission_number' => 'ST-NEW',
            'roll_number' => 2,
            'name' => 'New Student',
            'gender' => 'female',
            'guardian_name' => 'G2',
            'guardian_phone' => '01744444444',
            'status' => 'active',
        ]);

        StudentEnrollment::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2025->id,
            'student_id' => $returningStudent->id,
            'academic_class_id' => $class2025->id,
            'status' => 'enrolled',
        ]);
        StudentEnrollment::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $returningStudent->id,
            'academic_class_id' => $class2026->id,
            'section_id' => $sec2026->id,
            'status' => 'promoted',
        ]);
        StudentEnrollment::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $newStudent->id,
            'academic_class_id' => $class2026->id,
            'section_id' => $sec2026->id,
            'status' => 'enrolled',
        ]);

        // Today's actual attendance: 1 present, 1 absent => 50%
        Attendance::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $returningStudent->id,
            'date' => Carbon::today()->toDateString(),
            'status' => 'present',
        ]);
        Attendance::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $newStudent->id,
            'date' => Carbon::today()->toDateString(),
            'status' => 'absent',
        ]);

        // Fees: 1 unpaid (1000), 1 partial (2000 billed, 700 paid via ledger -> 1300 partial due)
        Fee::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $returningStudent->id,
            'invoice_no' => 'INV-UNPAID-1',
            'title' => 'Monthly Fee',
            'amount' => 1000,
            'paid_amount' => 0,
            'due_date' => Carbon::today()->addDays(5),
            'status' => 'unpaid',
        ]);

        $partialFee = Fee::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $newStudent->id,
            'invoice_no' => 'INV-PARTIAL-1',
            'title' => 'Session Fee',
            'amount' => 2000,
            'paid_amount' => 700,
            'due_date' => Carbon::today()->addDays(5),
            'status' => 'partial',
        ]);

        StudentFeePayment::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $newStudent->id,
            'fee_id' => $partialFee->id,
            'receipt_no' => 'RCPT-1',
            'title' => 'Session Fee Partial',
            'amount' => 700,
            'payment_method' => 'cash',
            'source' => StudentFeePayment::SOURCE_INSTITUTION_PANEL,
            'paid_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->get(route('institution.dashboard'));

        $response->assertOk();
        $response->assertSee('নতুন ভর্তি: 1');
        $response->assertSee('পুরোনো: 1');
        $response->assertSee('1 জন নিষ্ক্রিয় বাদে');
        $response->assertSee('50%');
        $response->assertSee('৳ 700');
        $response->assertSee('৳ 1,000 (1)');
        $response->assertSee('৳ 1,300 (1)');
        $response->assertDontSee('আর্থিক পরিসংখ্যানের ক্যাশ কিছুটা পুরোনো হতে পারে');

        // Insert a newer payment after cache creation -> stale financial cache warning must appear
        Carbon::setTestNow(now()->addSeconds(5));
        StudentFeePayment::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'student_id' => $newStudent->id,
            'fee_id' => $partialFee->id,
            'receipt_no' => 'RCPT-2',
            'title' => 'Session Fee Second',
            'amount' => 300,
            'payment_method' => 'cash',
            'source' => StudentFeePayment::SOURCE_INSTITUTION_PANEL,
            'paid_at' => now(),
        ]);

        $staleResponse = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->get(route('institution.dashboard'));

        $staleResponse->assertOk();
        $staleResponse->assertSee('আর্থিক পরিসংখ্যানের ক্যাশ কিছুটা পুরোনো হতে পারে');

        // Refreshing cache clears stale warning and updates ledger total to ৳ 1,000
        Carbon::setTestNow(now()->addSeconds(5));
        $refreshedResponse = $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->get(route('institution.dashboard', ['refresh_cache' => 1]));

        $refreshedResponse->assertOk();
        $refreshedResponse->assertSee('৳ 1,000');
        $refreshedResponse->assertDontSee('আর্থিক পরিসংখ্যানের ক্যাশ কিছুটা পুরোনো হতে পারে');
        Carbon::setTestNow();
    }

    public function test_class_and_section_unique_constraints_historical_delete_guard_and_archiving(): void
    {
        $institution = $this->makeInstitution('CLS-01');
        $admin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $year2026 = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        // 1. Create Class 9 atomically with default section
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->post(route('institution.classes.store'), [
                'name' => 'Class 9',
                'numeric_level' => 9,
                'medium' => 'bangla',
            ])
            ->assertSessionHasNoErrors();

        $class = AcademicClass::where('institution_id', $institution->id)->where('name', 'Class 9')->firstOrFail();
        $this->assertSame(1, $class->sections()->count());

        // 2. Duplicate class name in same institution + academic year must be rejected
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->post(route('institution.classes.store'), [
                'name' => 'Class 9',
                'numeric_level' => 9,
                'medium' => 'bangla',
            ])
            ->assertSessionHasErrors('name');

        // 3. Create section 'Science A' and reject duplicate section name in same class + year
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->post(route('institution.classes.sections.store', $class->id), [
                'name' => 'Science A',
                'shift' => 'morning',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->post(route('institution.classes.sections.store', $class->id), [
                'name' => 'Science A',
                'shift' => 'morning',
            ])
            ->assertSessionHasErrors('name');

        // 4. Add a historical dependency (Exam) with 0 students -> destroyClass MUST block deletion
        Exam::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year2026->id,
            'academic_class_id' => $class->id,
            'title' => 'Half Yearly 2026',
            'term' => 'midterm',
            'session_year' => '2026',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
            'status' => 'scheduled',
        ]);

        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->delete(route('institution.classes.destroy', $class->id))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('academic_classes', ['id' => $class->id]);

        // 5. Archive the class instead of deleting -> is_archived becomes true, then restore
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->post(route('institution.classes.archive', $class->id))
            ->assertSessionHas('success');

        $class->refresh();
        $this->assertTrue($class->is_archived);
        $this->assertNotNull($class->archived_at);

        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year2026->id,
            ])
            ->post(route('institution.classes.archive', $class->id))
            ->assertSessionHas('success');

        $class->refresh();
        $this->assertFalse($class->is_archived);
        $this->assertNull($class->archived_at);
    }
}
