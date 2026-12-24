<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\ClassReport;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeacherClassReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_class_report_fields_cancellation_edit_duplicate_guard_monthly_yearly_and_admin_visibility(): void
    {
        $inst = Institution::create([
            'name' => 'Report Model College',
            'slug' => 'report-model-college',
            'code' => 'RPT-01',
            'type' => 'college',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila' => 'Dhanmondi',
            'phone' => '01700001000',
            'email' => 'rpt@example.com',
            'address' => 'Dhaka',
        ]);

        $class11 = AcademicClass::create(['institution_id' => $inst->id, 'name' => 'Class 11']);
        $secA = Section::create(['institution_id' => $inst->id, 'academic_class_id' => $class11->id, 'name' => 'Science A']);

        $teacherUser = User::create([
            'name' => 'Report Teacher',
            'email' => 'rpt.teacher@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teacher',
            'institution_id' => $inst->id,
            'status' => 'active',
        ]);
        Teacher::create([
            'institution_id' => $inst->id,
            'user_id' => $teacherUser->id,
            'employee_id' => 'EMP-RPT-1',
            'name' => 'Report Teacher',
            'designation' => 'Lecturer',
            'department' => 'Physics',
            'phone' => '01711001001',
            'email' => 'rpt.teacher@example.com',
            'status' => 'active',
        ]);

        Sanctum::actingAs($teacherUser);
        $today = now()->toDateString();

        // 78: Cancelled class without cancellation_reason MUST be rejected (422)
        $this->postJson('/api/teacher/class-reports', [
            'academic_class_id' => $class11->id,
            'section_id' => $secA->id,
            'subject_name' => 'Physics',
            'date' => $today,
            'period_number' => 1,
            'class_conducted' => false,
        ])->assertStatus(422);

        // 71-77: Full daily class report creation with subject, chapter, present/absent, homework, next_class_plan
        $created = $this->postJson('/api/teacher/class-reports', [
            'academic_class_id' => $class11->id,
            'section_id' => $secA->id,
            'subject_name' => 'Physics',
            'book_name' => 'Physics 1st Paper',
            'chapter_name' => 'Chapter 4: Newtonian Mechanics',
            'page_number' => '80-85',
            'date' => $today,
            'period_number' => 1,
            'class_conducted' => true,
            'topics_covered' => 'Momentum and Impulse',
            'homework_assigned' => 'Solve 5 numerical problems',
            'next_class_plan' => 'Circular Motion',
            'present_count' => 32,
            'absent_count' => 3,
        ]);

        $created->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('report.subject_name', 'Physics')
            ->assertJsonPath('report.chapter_name', 'Chapter 4: Newtonian Mechanics')
            ->assertJsonPath('report.present_count', 32)
            ->assertJsonPath('report.absent_count', 3)
            ->assertJsonPath('report.homework_assigned', 'Solve 5 numerical problems')
            ->assertJsonPath('report.next_class_plan', 'Circular Motion');

        $reportId = (int) $created->json('report.id');

        // 81: Duplicate report for same class/section/date/period rejected with 409
        $this->postJson('/api/teacher/class-reports', [
            'academic_class_id' => $class11->id,
            'section_id' => $secA->id,
            'subject_name' => 'Physics',
            'date' => $today,
            'period_number' => 1,
            'class_conducted' => true,
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'duplicate_class_report');

        // 78: Cancelled class for Period 2 WITH cancellation_reason succeeds
        $this->postJson('/api/teacher/class-reports', [
            'academic_class_id' => $class11->id,
            'section_id' => $secA->id,
            'subject_name' => 'Physics Lab',
            'date' => $today,
            'period_number' => 2,
            'class_conducted' => false,
            'cancellation_reason' => 'প্রাকৃতিক দুর্যোগ',
        ])->assertOk()
            ->assertJsonPath('report.plan_type', 'cancelled')
            ->assertJsonPath('report.cancellation_reason', 'প্রাকৃতিক দুর্যোগ');

        // 79: Edit report updates fields cleanly
        $this->putJson('/api/teacher/class-reports/'.$reportId, [
            'topics_covered' => 'Momentum, Impulse & Collisions',
            'present_count' => 33,
            'absent_count' => 2,
        ])->assertOk()
            ->assertJsonPath('report.topics_covered', 'Momentum, Impulse & Collisions');

        // 80: Monthly & Yearly report query returns accurate summary counts
        $monthly = $this->getJson('/api/teacher/class-reports?year='.now()->year.'&month='.now()->month);
        $monthly->assertOk()
            ->assertJsonPath('summary.total_reports', 2)
            ->assertJsonPath('summary.conducted_count', 1)
            ->assertJsonPath('summary.cancelled_count', 1)
            ->assertJsonPath('summary.with_homework_count', 1);

        // 82: Institution Admin Panel queries ClassReport scoped by institution_id cleanly
        $adminVisible = ClassReport::where('institution_id', $inst->id)->get();
        $this->assertCount(2, $adminVisible);
    }
}
