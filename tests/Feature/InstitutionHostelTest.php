<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Fee;
use App\Models\HostelAllocation;
use App\Models\HostelBuilding;
use App\Models\HostelGatePass;
use App\Models\HostelMealLog;
use App\Models\HostelRoom;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionHostelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_hostel_management_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.hostel'))
            ->assertOk()
            ->assertSee('আবাসিক ব্যবস্থাপনা (Hostel & Residential)')
            ->assertSee('+ নতুন ভবন/হল');
    }

    public function test_can_create_building_room_allocate_seat_enforce_capacity_and_vacate(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        // 1. Create building
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.buildings.store'), [
                'name' => 'শহীদ তিতুমীর ছাত্রাবাস',
                'code' => 'BH-01',
                'type' => 'boys',
                'total_floors' => 4,
                'warden_name' => 'মাওলানা আব্দুল করিম',
                'warden_phone' => '01711000111',
            ])
            ->assertRedirect(route('institution.hostel', ['tab' => 'overview']));

        $building = HostelBuilding::where('institution_id', $institution->id)
            ->where('name', 'শহীদ তিতুমীর ছাত্রাবাস')
            ->firstOrFail();

        // 2. Create room with 1 bed capacity to test capacity enforcement
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.rooms.store'), [
                'hostel_building_id' => $building->id,
                'room_number' => '১০১',
                'floor_label' => '১ম তলা',
                'room_type' => 'single',
                'bed_capacity' => 1,
                'monthly_seat_fee' => 2000,
                'monthly_meal_fee' => 3500,
            ])
            ->assertRedirect(route('institution.hostel', ['tab' => 'rooms']));

        $room = HostelRoom::where('hostel_building_id', $building->id)
            ->where('room_number', '১০১')
            ->firstOrFail();

        // Duplicate room number in same building is rejected with error flash
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.rooms.store'), [
                'hostel_building_id' => $building->id,
                'room_number' => '১০১',
                'room_type' => 'single',
                'bed_capacity' => 2,
                'monthly_seat_fee' => 1500,
                'monthly_meal_fee' => 3000,
            ])
            ->assertSessionHas('error');

        $students = $this->createTwoStudents($institution);

        // 3. Allocate first student -> room becomes full
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.allocations.store'), [
                'student_id' => $students[0]->id,
                'hostel_room_id' => $room->id,
                'bed_number' => 'সিট-১',
                'meal_plan' => 'full_board',
                'check_in_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('institution.hostel', ['tab' => 'residents']));

        $room->refresh();
        $this->assertSame('full', $room->status);

        $allocation = HostelAllocation::where('student_id', $students[0]->id)->firstOrFail();
        $this->assertEquals(5500.0, $allocation->monthly_total);

        // 4. Allocating second student to the full room is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.allocations.store'), [
                'student_id' => $students[1]->id,
                'hostel_room_id' => $room->id,
                'bed_number' => 'সিট-২',
                'meal_plan' => 'full_board',
                'check_in_date' => now()->toDateString(),
            ])
            ->assertSessionHas('error');

        // 5. Vacate first student -> room returns to available
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.allocations.vacate', $allocation))
            ->assertRedirect(route('institution.hostel', ['tab' => 'residents']));

        $allocation->refresh();
        $room->refresh();
        $this->assertSame('vacated', $allocation->status);
        $this->assertSame('available', $room->status);
    }

    public function test_gate_pass_meal_logs_monthly_billing_and_print_views(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $building = HostelBuilding::create([
            'institution_id' => $institution->id,
            'name' => 'নূরানী আবাসিক ভবন',
            'type' => 'madrasah_boarding',
            'total_floors' => 3,
            'status' => 'active',
        ]);

        $room = HostelRoom::create([
            'institution_id' => $institution->id,
            'hostel_building_id' => $building->id,
            'room_number' => '২০২',
            'room_type' => 'hifz_hall',
            'bed_capacity' => 6,
            'monthly_seat_fee' => 1500,
            'monthly_meal_fee' => 3000,
            'status' => 'available',
        ]);

        [$student] = $this->createTwoStudents($institution);

        $allocation = HostelAllocation::create([
            'institution_id' => $institution->id,
            'hostel_building_id' => $building->id,
            'hostel_room_id' => $room->id,
            'student_id' => $student->id,
            'bed_number' => 'সিট-১',
            'monthly_seat_fee' => 1500,
            'monthly_meal_fee' => 3000,
            'meal_plan' => 'full_board',
            'check_in_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        // 1. Issue Gate Pass -> status becomes on_leave
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.gate-passes.store'), [
                'hostel_allocation_id' => $allocation->id,
                'pass_type' => 'home_leave',
                'out_at' => now()->format('Y-m-d H:i:s'),
                'expected_return_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
                'escort_name' => 'মোঃ সাইফুল ইসলাম (পিতা)',
                'escort_phone' => '01811000222',
                'reason' => 'পারিবারিক অনুষ্ঠান',
            ])
            ->assertRedirect(route('institution.hostel', ['tab' => 'gate-passes']));

        $allocation->refresh();
        $this->assertSame('on_leave', $allocation->status);

        $pass = HostelGatePass::where('hostel_allocation_id', $allocation->id)->firstOrFail();

        // Print gate pass slip
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.hostel.print', ['mode' => 'gate-pass', 'gate_pass_id' => $pass->id]))
            ->assertOk()
            ->assertSee($student->name)
            ->assertSee('আবাসিক গেট পাস / ছুটির ছাড়পত্র');

        // Mark returned -> allocation returns to active
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.gate-passes.return', $pass))
            ->assertRedirect(route('institution.hostel', ['tab' => 'gate-passes']));

        $pass->refresh();
        $allocation->refresh();
        $this->assertSame('returned', $pass->status);
        $this->assertNotNull($pass->actual_return_at);
        $this->assertSame('active', $allocation->status);

        // 2. Daily Meal & Night Roll-Call Log
        $today = now()->toDateString();
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.meal-logs.store'), [
                'log_date' => $today,
                'entries' => [
                    [
                        'allocation_id' => $allocation->id,
                        'breakfast' => 1,
                        'lunch' => 1,
                        'dinner' => 0,
                        'night_roll_status' => 'present',
                        'remarks' => 'রাতের খাবার বাইরে',
                    ],
                ],
            ])
            ->assertRedirect(route('institution.hostel', ['tab' => 'meals', 'meal_date' => $today]));

        $mealLog = HostelMealLog::where('hostel_allocation_id', $allocation->id)->firstOrFail();
        $this->assertTrue($mealLog->breakfast);
        $this->assertTrue($mealLog->lunch);
        $this->assertFalse($mealLog->dinner);
        $this->assertSame('present', $mealLog->night_roll_status);

        // 3. Monthly Hostel Fee Generation (and idempotency for duplicate month)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.generate-fees'), [
                'billing_month' => 'ডিসেম্বর ২০২৬',
                'due_date' => now()->addDays(10)->toDateString(),
            ])
            ->assertRedirect(route('institution.hostel', ['tab' => 'residents']));

        $this->assertSame(1, Fee::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('title', 'আবাসিক ও খাবার ফি — ডিসেম্বর ২০২৬')
            ->count());

        // Second run skips duplicate
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.hostel.generate-fees'), [
                'billing_month' => 'ডিসেম্বর ২০২৬',
                'due_date' => now()->addDays(10)->toDateString(),
            ])
            ->assertRedirect();

        $this->assertSame(1, Fee::where('institution_id', $institution->id)
            ->where('student_id', $student->id)
            ->where('title', 'আবাসিক ও খাবার ফি — ডিসেম্বর ২০২৬')
            ->count());

        // 4. Roster & Room Chart Print Views
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.hostel.print', ['mode' => 'roster']))
            ->assertOk()
            ->assertSee($student->name);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.hostel.print', ['mode' => 'room-chart']))
            ->assertOk()
            ->assertSee('রুম ২০২');
    }

    public function test_cross_tenant_hostel_actions_return_404(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $instA = $institutions[0];
            $instB = Institution::create([
                'name' => 'অন্য আবাসিক প্রতিষ্ঠান',
                'slug' => 'other-hostel-inst',
                'code' => 'OTH-HST',
                'type' => 'school',
                'status' => 'active',
            ]);
        } else {
            $instA = $institutions[0];
            $instB = $institutions[1];
        }

        $adminA = $this->getAdminUser($instA);

        $buildingB = HostelBuilding::create([
            'institution_id' => $instB->id,
            'name' => 'অন্য প্রতিষ্ঠানের হল',
            'type' => 'boys',
            'total_floors' => 2,
            'status' => 'active',
        ]);

        $this->actingAs($adminA)
            ->withSession(['active_institution_id' => $instA->id])
            ->delete(route('institution.hostel.buildings.destroy', $buildingB))
            ->assertNotFound();
    }

    private function getAdminUser(Institution $institution): User
    {
        return User::where('institution_id', $institution->id)
            ->where('role', 'institution_admin')
            ->first()
            ?? User::factory()->create([
                'institution_id' => $institution->id,
                'role' => 'institution_admin',
            ]);
    }

    /**
     * @return array<int, Student>
     */
    private function createTwoStudents(Institution $institution): array
    {
        $class = AcademicClass::create([
            'institution_id' => $institution->id,
            'name' => 'আবাসিক টেস্ট শ্রেণি '.uniqid(),
            'numeric_level' => 8,
        ]);

        $section = Section::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'name' => 'ক',
            'shift' => 'day',
        ]);

        $list = [];
        foreach (['মাহমুদুল হাসান', 'ফাহিম চৌধুরী'] as $idx => $name) {
            $list[] = Student::create([
                'institution_id' => $institution->id,
                'academic_class_id' => $class->id,
                'section_id' => $section->id,
                'admission_number' => 'HST-'.$institution->id.'-'.uniqid().'-'.$idx,
                'roll_number' => (string) ($idx + 1),
                'name' => $name,
                'guardian_name' => 'অভিভাবক',
                'guardian_phone' => '0175500010'.$idx,
                'status' => 'active',
            ]);
        }

        return $list;
    }
}
