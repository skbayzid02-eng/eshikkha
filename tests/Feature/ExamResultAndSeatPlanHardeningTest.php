<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamRoom;
use App\Models\Institution;
use App\Models\InstitutionRole;
use App\Models\SeatPlan;
use App\Models\SeatPlanAllocation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExamResultAndSeatPlanHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeInstitution(string $code): Institution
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

    public function test_result_engine_enforces_unique_marks_full_marks_limit_publish_permission_and_revisions(): void
    {
        $institution = $this->makeInstitution('RES-01');
        $year = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        InstitutionRole::ensureDefaultsForInstitution($institution);
        $teacherRole = $institution->institutionRoles()->where('slug', 'teacher')->firstOrFail();

        $admin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $teacherUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'teacher',
            'institution_role_id' => $teacherRole->id,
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
            'admission_number' => 'RES-ADM-01',
            'roll_number' => 1,
            'name' => 'তানভীর আহমেদ',
            'gender' => 'male',
            'guardian_name' => 'Guardian',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);
        $exam = Exam::create([
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'academic_class_id' => $class->id,
            'title' => 'Half Yearly 2026',
            'term' => 'midterm',
            'session_year' => '2026',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
            'status' => 'scheduled',
        ]);

        // 1. Marks exceeding full marks (70 + 25 + 15 = 110 > 100) must be rejected
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.result-engine.bulk-marks'), [
                'exam_id' => $exam->id,
                'subject_name' => 'Physics',
                'total_marks' => 100,
                'rows' => [
                    [
                        'student_id' => $student->id,
                        'theory_marks' => 70,
                        'practical_marks' => 25,
                        'internal_marks' => 15,
                    ],
                ],
            ])
            ->assertSessionHasErrors('rows.0');

        // 2. Valid marks save cleanly (60 + 15 + 10 = 85 -> A+)
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.result-engine.bulk-marks'), [
                'exam_id' => $exam->id,
                'subject_name' => 'Physics',
                'total_marks' => 100,
                'rows' => [
                    [
                        'student_id' => $student->id,
                        'theory_marks' => 60,
                        'practical_marks' => 15,
                        'internal_marks' => 10,
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        // 3. DB unique constraint blocks duplicate (exam_id, student_id, subject_name)
        $dupBlocked = false;
        try {
            ExamResult::create([
                'institution_id' => $institution->id,
                'academic_year_id' => $year->id,
                'exam_id' => $exam->id,
                'student_id' => $student->id,
                'subject_name' => 'Physics',
                'total_marks' => 100,
                'obtained_marks' => 75,
                'grade' => 'A',
                'grade_point' => 4.0,
            ]);
        } catch (QueryException) {
            $dupBlocked = true;
        }
        $this->assertTrue($dupBlocked, 'Duplicate exam_results row must be blocked by DB unique constraint.');

        // 4. Publish exam results
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.result-engine.publish'), [
                'exam_id' => $exam->id,
                'publish' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('result_engine_settings', [
            'exam_id' => $exam->id,
            'is_published' => true,
            'workflow_status' => 'published',
        ]);

        // 5. Teacher without edit_published_results permission gets 403 when editing published result
        $this->actingAs($teacherUser)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.result-engine.bulk-marks'), [
                'exam_id' => $exam->id,
                'subject_name' => 'Physics',
                'total_marks' => 100,
                'rows' => [
                    [
                        'student_id' => $student->id,
                        'theory_marks' => 50,
                        'practical_marks' => 10,
                        'internal_marks' => 10,
                    ],
                ],
            ])
            ->assertForbidden();

        // 6. Primary admin (has edit_published_results) can edit published result & revision is logged
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.result-engine.bulk-marks'), [
                'exam_id' => $exam->id,
                'subject_name' => 'Physics',
                'total_marks' => 100,
                'edit_reason' => 'Re-evaluation correction',
                'rows' => [
                    [
                        'student_id' => $student->id,
                        'theory_marks' => 55,
                        'practical_marks' => 10,
                        'internal_marks' => 10,
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('exam_result_revisions', [
            'institution_id' => $institution->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'subject_name' => 'Physics',
            'old_grade' => 'A+',
            'new_grade' => 'A',
            'workflow_status_at_edit' => 'published',
            'reason' => 'Re-evaluation correction',
            'edited_by_user_id' => $admin->id,
        ]);
    }

    public function test_seat_plan_enforces_unique_bench_seat_tenant_scope_room_capacity_and_safe_swap(): void
    {
        $instA = $this->makeInstitution('SEAT-A');
        $instB = $this->makeInstitution('SEAT-B');

        $yearA = AcademicYear::create([
            'institution_id' => $instA->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
            'status' => 'active',
        ]);

        $adminA = User::factory()->create([
            'institution_id' => $instA->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $classA1 = AcademicClass::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'name' => 'Class 9',
            'numeric_level' => 9,
            'medium' => 'bangla',
        ]);
        $classA2 = AcademicClass::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'name' => 'Class 10',
            'numeric_level' => 10,
            'medium' => 'bangla',
        ]);
        $secA1 = Section::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA1->id,
            'academic_year_id' => $yearA->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);
        $secA2 = Section::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA2->id,
            'academic_year_id' => $yearA->id,
            'name' => 'A',
            'shift' => 'morning',
        ]);

        $student1 = Student::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA1->id,
            'section_id' => $secA1->id,
            'admission_number' => 'SP-01',
            'roll_number' => 1,
            'name' => 'Student One',
            'gender' => 'male',
            'guardian_name' => 'G1',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);
        $student2 = Student::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA1->id,
            'section_id' => $secA1->id,
            'admission_number' => 'SP-02',
            'roll_number' => 2,
            'name' => 'Student Two',
            'gender' => 'male',
            'guardian_name' => 'G2',
            'guardian_phone' => '01722222222',
            'status' => 'active',
        ]);
        $otherClassStudent = Student::create([
            'institution_id' => $instA->id,
            'academic_class_id' => $classA2->id,
            'section_id' => $secA2->id,
            'admission_number' => 'SP-03',
            'roll_number' => 1,
            'name' => 'Other Class Student',
            'gender' => 'female',
            'guardian_name' => 'G3',
            'guardian_phone' => '01733333333',
            'status' => 'active',
        ]);

        $otherInstTeacher = Teacher::create([
            'institution_id' => $instB->id,
            'employee_id' => 'EMP-B-1',
            'name' => 'Other Inst Teacher',
            'designation' => 'Teacher',
            'department' => 'Math',
            'phone' => '01799999999',
            'email' => 'other@seat-b.edu.bd',
            'status' => 'active',
        ]);

        $roomA = ExamRoom::create([
            'institution_id' => $instA->id,
            'room_number' => 'Hall 101',
            'rows_count' => 2,
            'columns_count' => 2,
            'seats_per_bench' => 2,
            'capacity' => 8,
        ]);

        $examA = Exam::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'academic_class_id' => $classA1->id,
            'title' => 'Class 9 Midterm',
            'term' => 'midterm',
            'session_year' => '2026',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
            'status' => 'scheduled',
        ]);

        // 1. Cross-tenant invigilator must be rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.seat-plans.store'), [
                'exam_id' => $examA->id,
                'exam_room_id' => $roomA->id,
                'invigilator_id' => $otherInstTeacher->id,
                'rows_count' => 2,
                'columns_count' => 2,
                'seats_per_bench' => 2,
                'allocation_mode' => 'sequential',
                'shift' => 'morning',
            ])
            ->assertSessionHasErrors('invigilator_id');

        // 2. Planned capacity exceeding room capacity (5 * 3 * 2 = 30 > 8) must be rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.seat-plans.store'), [
                'exam_id' => $examA->id,
                'exam_room_id' => $roomA->id,
                'rows_count' => 5,
                'columns_count' => 3,
                'seats_per_bench' => 2,
                'allocation_mode' => 'sequential',
                'shift' => 'morning',
            ])
            ->assertSessionHasErrors('rows_count');

        // 3. Create valid seat plan & verify DB unique constraint on (seat_plan_id, bench_no, seat_index)
        $plan = SeatPlan::create([
            'institution_id' => $instA->id,
            'academic_year_id' => $yearA->id,
            'exam_id' => $examA->id,
            'exam_title' => $examA->title,
            'exam_room_id' => $roomA->id,
            'room_name' => $roomA->room_number,
            'rows_count' => 2,
            'columns_count' => 2,
            'seats_per_bench' => 2,
            'allocation_mode' => 'sequential',
            'shift' => 'morning',
        ]);

        SeatPlanAllocation::create([
            'seat_plan_id' => $plan->id,
            'student_id' => $student1->id,
            'academic_class_id' => $classA1->id,
            'section_id' => $secA1->id,
            'row_no' => 1,
            'col_no' => 1,
            'bench_no' => 1,
            'seat_index' => 1,
            'seat_code' => 'B1-S1',
        ]);

        $seatCollisionBlocked = false;
        try {
            SeatPlanAllocation::create([
                'seat_plan_id' => $plan->id,
                'student_id' => $student2->id,
                'academic_class_id' => $classA1->id,
                'section_id' => $secA1->id,
                'row_no' => 1,
                'col_no' => 1,
                'bench_no' => 1,
                'seat_index' => 1,
                'seat_code' => 'B1-S1',
            ]);
        } catch (QueryException) {
            $seatCollisionBlocked = true;
        }
        $this->assertTrue($seatCollisionBlocked, 'Two students on the same bench_no + seat_index must be blocked by DB unique constraint.');

        // 4. Assigning student from another exam's class must be rejected
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.seat-plans.assign-seat', $plan), [
                'student_id' => $otherClassStudent->id,
                'row_no' => 1,
                'col_no' => 1,
                'seat_index' => 2,
            ])
            ->assertSessionHasErrors('student_id');

        // 5. Manual reassignment onto occupied seat cleanly removes old occupant and assigns student2
        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.seat-plans.assign-seat', $plan), [
                'student_id' => $student2->id,
                'row_no' => 1,
                'col_no' => 1,
                'seat_index' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('seat_plan_allocations', [
            'seat_plan_id' => $plan->id,
            'student_id' => $student1->id,
        ]);
        $this->assertDatabaseHas('seat_plan_allocations', [
            'seat_plan_id' => $plan->id,
            'student_id' => $student2->id,
            'bench_no' => 1,
            'seat_index' => 1,
        ]);
    }
}
