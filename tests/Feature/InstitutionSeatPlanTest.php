<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\ExamRoom;
use App\Models\Institution;
use App\Models\SeatPlan;
use App\Models\SeatPlanAllocation;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionSeatPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_seat_plans_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.seat-plans'))
            ->assertOk()
            ->assertSee('পরীক্ষার সিট প্ল্যান (Exam Seat Plan)')
            ->assertSee('নতুন সিট প্ল্যান তৈরি');
    }

    public function test_can_create_and_delete_exam_room(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $response = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.seat-plans.rooms.store'), [
                'room_number' => 'হল-৩০৫',
                'building' => 'বিজ্ঞান ভবন',
                'rows_count' => 4,
                'columns_count' => 3,
                'seats_per_bench' => 2,
            ]);

        $response->assertRedirect(route('institution.seat-plans'));
        $response->assertSessionHas('success');

        $room = ExamRoom::where('institution_id', $institution->id)
            ->where('room_number', 'হল-৩০৫')
            ->first();

        $this->assertNotNull($room);
        $this->assertSame(24, $room->capacity);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.seat-plans.rooms.destroy', $room))
            ->assertRedirect(route('institution.seat-plans'));

        $this->assertDatabaseMissing('exam_rooms', ['id' => $room->id]);
    }

    public function test_can_generate_alternate_class_seat_plan_and_print_chart_and_slips(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $classes = AcademicClass::where('institution_id', $institution->id)->take(2)->get();
        if ($classes->count() < 2) {
            $classA = AcademicClass::create([
                'institution_id' => $institution->id,
                'name' => 'সিট-টেস্ট শ্রেণি ১',
                'numeric_level' => 6,
            ]);
            $classB = AcademicClass::create([
                'institution_id' => $institution->id,
                'name' => 'সিট-টেস্ট শ্রেণি ২',
                'numeric_level' => 7,
            ]);
        } else {
            $classA = $classes[0];
            $classB = $classes[1];
        }

        $sectionA = Section::firstOrCreate(
            ['academic_class_id' => $classA->id, 'name' => 'ক'],
            ['institution_id' => $institution->id, 'shift' => 'day']
        );
        $sectionB = Section::firstOrCreate(
            ['academic_class_id' => $classB->id, 'name' => 'ক'],
            ['institution_id' => $institution->id, 'shift' => 'day']
        );

        $activeYear = AcademicYear::where('institution_id', $institution->id)
            ->where('is_current', true)
            ->first()
            ?? AcademicYear::where('institution_id', $institution->id)->first();

        // Ensure at least 2 students per class exist and are enrolled in active year
        for ($i = 1; $i <= 2; $i++) {
            $stuA = Student::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $classA->id,
                'section_id' => $sectionA->id,
                'admission_number' => 'SP-A-'.$institution->id.'-'.$i,
                'roll_number' => 100 + $i,
                'name' => 'শিক্ষার্থী এ-'.$i,
                'guardian_name' => 'অভিভাবক',
                'guardian_phone' => '0170000010'.$i,
                'status' => 'active',
            ]);
            $stuB = Student::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $classB->id,
                'section_id' => $sectionB->id,
                'admission_number' => 'SP-B-'.$institution->id.'-'.$i,
                'roll_number' => 200 + $i,
                'name' => 'শিক্ষার্থী বি-'.$i,
                'guardian_name' => 'অভিভাবক',
                'guardian_phone' => '0170000020'.$i,
                'status' => 'active',
            ]);

            if ($activeYear) {
                StudentEnrollment::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear->id,
                    'student_id' => $stuA->id,
                    'academic_class_id' => $classA->id,
                    'section_id' => $sectionA->id,
                    'roll_number' => $stuA->roll_number,
                    'status' => 'enrolled',
                ]);
                StudentEnrollment::create([
                    'institution_id' => $institution->id,
                    'academic_year_id' => $activeYear->id,
                    'student_id' => $stuB->id,
                    'academic_class_id' => $classB->id,
                    'section_id' => $sectionB->id,
                    'roll_number' => $stuB->roll_number,
                    'status' => 'enrolled',
                ]);
            }
        }

        $response = $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.seat-plans.store'), [
                'exam_title' => 'বার্ষিক মূল্যায়ন পরীক্ষা ২০২৬',
                'room_name' => 'কক্ষ ১০১',
                'rows_count' => 2,
                'columns_count' => 2,
                'seats_per_bench' => 2,
                'allocation_mode' => 'alternate_class',
                'shift' => 'day',
                'class_ids' => [$classA->id, $classB->id],
                'exclude_already_seated' => '1',
            ]);

        $plan = SeatPlan::where('institution_id', $institution->id)
            ->where('room_name', 'কক্ষ ১০১')
            ->first();

        $this->assertNotNull($plan);
        $response->assertRedirect(route('institution.seat-plans', ['plan_id' => $plan->id]));

        $allocations = $plan->allocations()->get();
        $this->assertGreaterThanOrEqual(4, $allocations->count());
        $this->assertLessThanOrEqual(8, $allocations->count());

        // Bench 1 should place students from two different classes when both are available
        $benchOne = $allocations->where('bench_no', 1)->values();
        if ($benchOne->count() === 2) {
            $this->assertNotSame($benchOne[0]->academic_class_id, $benchOne[1]->academic_class_id);
        }

        // Verify chart print mode
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.seat-plans.print', ['plan_id' => $plan->id, 'mode' => 'chart']))
            ->assertOk()
            ->assertSee('হল সিট প্ল্যান চার্ট')
            ->assertSee('কক্ষ ১০১')
            ->assertSee('বার্ষিক মূল্যায়ন পরীক্ষা ২০২৬');

        // Verify slips print mode
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.seat-plans.print', ['plan_id' => $plan->id, 'mode' => 'slips']))
            ->assertOk()
            ->assertSee('পরীক্ষার্থীর ডেস্ক সিট স্লিপ')
            ->assertSee('B01-A');
    }

    public function test_can_unassign_assign_regenerate_and_delete_seat_plan(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        $student = Student::where('institution_id', $institution->id)->firstOrFail();

        $plan = SeatPlan::create([
            'institution_id' => $institution->id,
            'exam_title' => 'মডেল টেস্ট ২০২৬',
            'room_name' => 'রুম-৫০১',
            'rows_count' => 2,
            'columns_count' => 2,
            'seats_per_bench' => 2,
            'allocation_mode' => 'sequential',
            'shift' => 'morning',
        ]);

        // Manually assign student to R1-C1-S1 (B01-A)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.seat-plans.assign-seat', $plan), [
                'student_id' => $student->id,
                'row_no' => 1,
                'col_no' => 1,
                'seat_index' => 1,
            ])
            ->assertRedirect(route('institution.seat-plans', ['plan_id' => $plan->id]));

        $allocation = SeatPlanAllocation::where('seat_plan_id', $plan->id)
            ->where('student_id', $student->id)
            ->first();

        $this->assertNotNull($allocation);
        $this->assertSame('B01-A', $allocation->seat_code);

        // Unassign seat
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.seat-plans.allocations.destroy', $allocation))
            ->assertRedirect(route('institution.seat-plans', ['plan_id' => $plan->id]));

        $this->assertDatabaseMissing('seat_plan_allocations', ['id' => $allocation->id]);

        // Regenerate sequentially
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.seat-plans.regenerate', $plan), [
                'allocation_mode' => 'sequential',
            ])
            ->assertRedirect(route('institution.seat-plans', ['plan_id' => $plan->id]));

        $this->assertGreaterThan(0, $plan->allocations()->count());

        // Delete plan
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.seat-plans.destroy', $plan))
            ->assertRedirect(route('institution.seat-plans'));

        $this->assertDatabaseMissing('seat_plans', ['id' => $plan->id]);
    }

    public function test_prevents_cross_tenant_seat_plan_and_room_modifications(): void
    {
        $institutions = Institution::take(2)->get();
        $this->assertCount(2, $institutions);

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminA = $this->getAdminUser($instA);

        $roomB = ExamRoom::create([
            'institution_id' => $instB->id,
            'room_number' => 'বি-৯৯৯',
            'rows_count' => 3,
            'columns_count' => 3,
            'seats_per_bench' => 2,
            'capacity' => 18,
        ]);

        $planB = SeatPlan::create([
            'institution_id' => $instB->id,
            'exam_title' => 'গোপন পরীক্ষা বি',
            'room_name' => 'গোপন হল বি',
            'rows_count' => 2,
            'columns_count' => 2,
            'seats_per_bench' => 2,
            'allocation_mode' => 'sequential',
            'shift' => 'day',
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.seat-plans.rooms.destroy', $roomB))
            ->assertForbidden();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->post(route('institution.seat-plans.regenerate', $planB), [
                'allocation_mode' => 'sequential',
            ])
            ->assertForbidden();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.seat-plans.destroy', $planB))
            ->assertForbidden();

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->get(route('institution.seat-plans.print', ['plan_id' => $planB->id]))
            ->assertOk()
            ->assertDontSee('গোপন হল বি');
    }

    private function getAdminUser(Institution $institution): User
    {
        return User::where('role', 'institution_admin')
            ->where('institution_id', $institution->id)
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
    }
}
