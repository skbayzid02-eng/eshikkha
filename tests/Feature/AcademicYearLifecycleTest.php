<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicYearLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected Institution $institution;

    protected User $admin;

    protected AcademicYear $year2026;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->institution = Institution::first();
        $this->admin = User::where('role', 'institution_admin')->where('institution_id', $this->institution->id)->first()
            ?? User::factory()->create([
                'institution_id' => $this->institution->id,
                'role' => 'institution_admin',
            ]);

        $this->year2026 = AcademicYear::firstOrCreate(
            ['institution_id' => $this->institution->id, 'name' => '2026'],
            [
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'is_current' => true,
                'status' => 'active',
            ]
        );
    }

    public function test_can_switch_academic_year(): void
    {
        $year2027 = AcademicYear::create([
            'institution_id' => $this->institution->id,
            'name' => '2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_current' => false,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin)->get(route('institution.academic-years.switch', $year2027->id));
        $response->assertSessionHas('active_academic_year_id', $year2027->id);
    }

    public function test_dashboard_isolates_and_filters_data_by_academic_year(): void
    {
        $class = AcademicClass::where('institution_id', $this->institution->id)->first();
        $student = Student::where('institution_id', $this->institution->id)->first();

        // 2026 Enrollment
        StudentEnrollment::updateOrCreate(
            [
                'institution_id' => $this->institution->id,
                'academic_year_id' => $this->year2026->id,
                'student_id' => $student->id,
            ],
            [
                'academic_class_id' => $class->id,
                'roll_number' => 1,
                'enrollment_date' => '2026-01-01',
                'status' => 'enrolled',
            ]
        );

        // 2026 Fee
        Fee::create([
            'institution_id' => $this->institution->id,
            'academic_year_id' => $this->year2026->id,
            'student_id' => $student->id,
            'invoice_no' => 'INV-TEST-2026-01',
            'title' => '2026 Tuition',
            'amount' => 5000,
            'due_date' => '2026-02-01',
            'status' => 'paid',
            'paid_amount' => 5000,
        ]);

        // When viewing 2026: dashboard shows data
        $response2026 = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $this->year2026->id])
            ->get(route('institution.dashboard'));

        $response2026->assertStatus(200);
        $response2026->assertSee('2026');
        $response2026->assertSee('5,000');

        // Create 2027 (completely empty year)
        $year2027 = AcademicYear::create([
            'institution_id' => $this->institution->id,
            'name' => '2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        // When viewing 2027: dashboard is clean and fresh (all 0)
        $response2027 = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2027->id])
            ->get(route('institution.dashboard'));

        $response2027->assertStatus(200);
        $response2027->assertSee('2027');
        $response2027->assertSee('0%'); // Attendance 0%
        $response2027->assertSee('কোনো শিক্ষার্থী তালিকাভুক্ত নেই');

        // And 2026 data remains permanently stored in database
        $this->assertDatabaseHas('fees', [
            'academic_year_id' => $this->year2026->id,
            'invoice_no' => 'INV-TEST-2026-01',
        ]);
        $this->assertDatabaseHas('student_enrollments', [
            'academic_year_id' => $this->year2026->id,
            'student_id' => $student->id,
        ]);
    }

    public function test_cannot_delete_academic_year_with_operational_data(): void
    {
        $student = Student::where('institution_id', $this->institution->id)->first();
        $class = AcademicClass::where('institution_id', $this->institution->id)->first();

        StudentEnrollment::firstOrCreate(
            [
                'institution_id' => $this->institution->id,
                'academic_year_id' => $this->year2026->id,
                'student_id' => $student->id,
            ],
            [
                'academic_class_id' => $class->id,
                'roll_number' => 1,
                'enrollment_date' => '2026-01-01',
                'status' => 'enrolled',
            ]
        );

        $response = $this->actingAs($this->admin)->delete(route('institution.academic-years.destroy', $this->year2026->id));
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('academic_years', ['id' => $this->year2026->id]);
    }

    public function test_batch_promotion_creates_new_enrollments_in_new_year(): void
    {
        $year2027 = AcademicYear::create([
            'institution_id' => $this->institution->id,
            'name' => '2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_current' => false,
            'status' => 'active',
        ]);

        $class7 = AcademicClass::firstOrCreate(
            ['institution_id' => $this->institution->id, 'name' => 'Class 7'],
            ['numeric_level' => 7, 'is_active' => true]
        );
        $class8 = AcademicClass::firstOrCreate(
            ['institution_id' => $this->institution->id, 'name' => 'Class 8'],
            ['numeric_level' => 8, 'is_active' => true]
        );

        $student = Student::where('institution_id', $this->institution->id)->first();
        $student->update(['academic_class_id' => $class7->id]);

        $response = $this->actingAs($this->admin)->post(route('institution.academic-years.promote'), [
            'from_academic_year_id' => $this->year2026->id,
            'to_academic_year_id' => $year2027->id,
            'from_class_id' => $class7->id,
            'to_class_id' => $class8->id,
        ]);

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('student_enrollments', [
            'institution_id' => $this->institution->id,
            'academic_year_id' => $year2027->id,
            'student_id' => $student->id,
            'academic_class_id' => $class8->id,
        ]);
    }

    public function test_exams_and_marksheets_page_shows_banner_and_modals(): void
    {
        $response = $this->actingAs($this->admin)->get(route('institution.exams'));
        $response->assertStatus(200);
        $response->assertSee('পরীক্ষা ও ফলাফল মার্কশিট');
        $response->assertSee('নতুন শিক্ষাবর্ষ চালু');
        $response->assertSee('ডাইনামিক মার্কশিট ফর্ম');
        $response->assertSee('ফলাফল এন্ট্রি');
    }

    public function test_all_five_modules_strictly_isolate_data_by_academic_year(): void
    {
        $year2028 = AcademicYear::create([
            'institution_id' => $this->institution->id,
            'name' => '2028',
            'start_date' => '2028-01-01',
            'end_date' => '2028-12-31',
            'is_current' => false,
            'status' => 'active',
        ]);

        // When active year is 2028 (fresh year with 0 enrollments):
        // 1. Students Module
        $resStudents = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.students'));
        $resStudents->assertStatus(200);
        $resStudents->assertSee('কোনো শিক্ষার্থী তালিকাভুক্ত নেই');

        // 2. Classes Module
        $resClasses = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.classes'));
        $resClasses->assertStatus(200);
        $resClasses->assertSee('কোনো শ্রেণি বা শাখা যুক্ত করা হয়নি');
        $resClasses->assertSee('2028');
        $resClasses->assertDontSee('অষ্টম শ্রেণি (Class 8)');

        // 3. Attendance Module
        $resAttendance = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.attendance'));
        $resAttendance->assertStatus(200);
        $resAttendance->assertSee('কোনো শিক্ষার্থী তালিকাভুক্ত নেই');

        // 4. Fees Module
        $resFees = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.fees'));
        $resFees->assertStatus(200);
        $resFees->assertSee('কোনো ফি ইনভয়েস পাওয়া যায়নি');

        // 5. Exams Module
        $resExams = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.exams'));
        $resExams->assertStatus(200);
        $resExams->assertSee('2028');
    }

    public function test_classes_and_sections_are_strictly_isolated_by_academic_year(): void
    {
        $year2028 = AcademicYear::create([
            'institution_id' => $this->institution->id,
            'name' => '2028',
            'start_date' => '2028-01-01',
            'end_date' => '2028-12-31',
            'is_current' => false,
            'status' => 'active',
        ]);

        // Prior to adding classes in 2028, 2028 has 0 classes
        $res2028Before = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.classes'));
        $res2028Before->assertSee('কোনো শ্রেণি বা শাখা যুক্ত করা হয়নি');
        $res2028Before->assertDontSee('অষ্টম শ্রেণি (Class 8)');

        // Now create a class specifically in 2028
        $createRes = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->post(route('institution.classes.store'), [
                'name' => '২০২৮ দশম শ্রেণি (Class 10)',
                'numeric_level' => 10,
                'group' => 'science',
                'medium' => 'bangla',
                'initial_section_name' => 'মেঘনা শাখা (Section Meghna)',
                'shift' => 'morning',
            ]);
        $createRes->assertSessionHas('success');

        // Confirm database record has academic_year_id = $year2028->id
        $this->assertDatabaseHas('academic_classes', [
            'institution_id' => $this->institution->id,
            'academic_year_id' => $year2028->id,
            'name' => '২০২৮ দশম শ্রেণি (Class 10)',
        ]);
        $this->assertDatabaseHas('sections', [
            'institution_id' => $this->institution->id,
            'academic_year_id' => $year2028->id,
            'name' => 'মেঘনা শাখা (Section Meghna)',
        ]);

        // When viewing 2028: the new class is displayed, and 2026 classes are NOT displayed
        $res2028After = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.classes'));
        $res2028After->assertSee('২০২৮ দশম শ্রেণি (Class 10)');
        $res2028After->assertSee('মেঘনা শাখা (Section Meghna)');
        $res2028After->assertDontSee('অষ্টম শ্রেণি (Class 8)');

        // When switching back to 2026: 2026 classes exist, and 2028 class is NOT displayed
        $res2026 = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $this->year2026->id])
            ->get(route('institution.classes'));
        $res2026->assertSee('অষ্টম শ্রেণি (Class 8)');
        $res2026->assertDontSee('২০২৮ দশম শ্রেণি (Class 10)');
    }

    public function test_exams_and_results_are_strictly_isolated_by_academic_year(): void
    {
        $year2028 = AcademicYear::create([
            'institution_id' => $this->institution->id,
            'name' => '2028',
            'start_date' => '2028-01-01',
            'end_date' => '2028-12-31',
            'is_current' => false,
            'status' => 'active',
        ]);

        // In 2028, before creating exams, exams page shows 0 exams
        $resExams2028 = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.exams'));
        $resExams2028->assertStatus(200);
        $resExams2028->assertSee('2028');
        $resExams2028->assertSee('কোনো শ্রেণি, পরীক্ষা বা মার্কশিটের তথ্য যুক্ত করা হয়নি');
        $resExams2028->assertDontSee('অর্ধবার্ষিক মূল্যায়ন ২০২৬');

        // Create a class in 2028
        $class2028 = AcademicClass::create([
            'institution_id' => $this->institution->id,
            'academic_year_id' => $year2028->id,
            'name' => '২০২৮ দশম শ্রেণি',
            'numeric_level' => 10,
            'medium' => 'bangla',
            'group' => 'science',
        ]);

        // Create an exam specifically in 2028
        $createExamRes = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->post(route('institution.exams.store'), [
                'academic_class_id' => $class2028->id,
                'title' => '২০২৮ নির্বাচনী পরীক্ষা',
                'start_date' => '2028-10-01',
                'end_date' => '2028-10-15',
                'session_year' => '2028',
            ]);
        $createExamRes->assertSessionHas('success');

        $this->assertDatabaseHas('exams', [
            'institution_id' => $this->institution->id,
            'academic_year_id' => $year2028->id,
            'title' => '২০২৮ নির্বাচনী পরীক্ষা',
        ]);

        // When viewing 2028: the new exam is visible, and 2026 exams are not
        $resAfter = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.exams'));
        $resAfter->assertSee('২০২৮ নির্বাচনী পরীক্ষা');
        $resAfter->assertDontSee('অর্ধবার্ষিক মূল্যায়ন ২০২৬');

        // When switching back to 2026: 2026 exams are visible, and 2028 exam is not
        $res2026 = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $this->year2026->id])
            ->get(route('institution.exams'));
        $res2026->assertSee('2026');
        $res2026->assertDontSee('২০২৮ নির্বাচনী পরীক্ষা');
    }

    public function test_routines_are_strictly_isolated_by_academic_year(): void
    {
        $year2028 = AcademicYear::create([
            'institution_id' => $this->institution->id,
            'name' => '2028',
            'start_date' => '2028-01-01',
            'end_date' => '2028-12-31',
            'is_current' => false,
            'status' => 'active',
        ]);

        // In 2028, routines page shows 0 routines
        $resRoutines2028 = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.routines'));
        $resRoutines2028->assertStatus(200);
        $resRoutines2028->assertSee('2028');
        $resRoutines2028->assertSee('কোনো ক্লাস রুটিন শিডিউল তৈরি করা হয়নি');

        // Save a routine in 2028
        $class2028 = AcademicClass::create([
            'institution_id' => $this->institution->id,
            'academic_year_id' => $year2028->id,
            'name' => '২০২৮ দশম শ্রেণি',
            'numeric_level' => 10,
            'medium' => 'bangla',
            'group' => 'science',
        ]);

        $section2028 = Section::create([
            'institution_id' => $this->institution->id,
            'academic_class_id' => $class2028->id,
            'academic_year_id' => $year2028->id,
            'name' => 'শাখা - ক',
            'shift' => 'morning',
            'room_number' => 'Room 101',
        ]);

        $createRoutineRes = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->post(route('institution.routines.store'), [
                'day' => 'Saturday',
                'period_number' => 1,
                'start_time' => '09:00 AM',
                'end_time' => '09:45 AM',
                'subject' => 'পদার্থবিজ্ঞান ২০২৮',
                'academic_class_id' => $class2028->id,
                'section_id' => $section2028->id,
                'room' => 'Room 201',
            ]);
        $createRoutineRes->assertSessionHas('success');

        $this->assertDatabaseHas('class_routines', [
            'institution_id' => $this->institution->id,
            'academic_year_id' => $year2028->id,
            'subject' => 'পদার্থবিজ্ঞান ২০২৮',
        ]);

        // When viewing 2028: the new routine is visible
        $resRoutinesAfter = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $year2028->id])
            ->get(route('institution.routines'));
        $resRoutinesAfter->assertSee('পদার্থবিজ্ঞান ২০২৮');

        // When switching back to 2026: 2028 routine is NOT visible
        $resRoutines2026 = $this->actingAs($this->admin)
            ->withSession(['active_academic_year_id' => $this->year2026->id])
            ->get(route('institution.routines'));
        $resRoutines2026->assertDontSee('পদার্থবিজ্ঞান ২০২৮');
    }
}
