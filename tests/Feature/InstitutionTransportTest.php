<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AccountTransaction;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\Section;
use App\Models\Student;
use App\Models\TransportAllocation;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Models\TransportVehicle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionTransportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_transport_management_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.transport'))
            ->assertOk()
            ->assertSee('পরিবহন ব্যবস্থাপনা (Transport Management)')
            ->assertSee('+ নতুন স্কুল বাস');
    }

    public function test_full_transport_workflow_bus_route_stop_allocation_capacity_fees_and_ledger(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);
        [$student1, $student2] = $this->createTwoStudents($institution);

        // 1. Create School Bus with seat_capacity = 1 to test capacity enforcement
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.vehicles.store'), [
                'bus_number' => 'BUS-01',
                'registration_no' => 'ঢাকা মেট্রো-ব ১১-২২৩৩',
                'vehicle_type' => 'school_bus',
                'seat_capacity' => 1,
                'driver_name' => 'মোঃ জাকির হোসেন',
                'driver_phone' => '01711001122',
                'driver_license_no' => 'DL-998877',
                'helper_name' => 'মোঃ সোহেল',
            ])
            ->assertRedirect(route('institution.transport', ['tab' => 'vehicles']));

        $vehicle = TransportVehicle::where('institution_id', $institution->id)
            ->where('bus_number', 'BUS-01')
            ->firstOrFail();

        // 2. Create Route
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.routes.store'), [
                'transport_vehicle_id' => $vehicle->id,
                'name' => 'মিরপুর ১০ – ক্যাম্পাস',
                'start_point' => 'মিরপুর ১০ গোলচত্বর',
                'end_point' => 'প্রতিষ্ঠান ক্যাম্পাস',
                'monthly_fee' => 1500,
                'departure_time' => '07:00 AM',
                'return_time' => '02:00 PM',
            ])
            ->assertRedirect(route('institution.transport', ['tab' => 'routes']));

        $route = TransportRoute::where('institution_id', $institution->id)
            ->where('name', 'মিরপুর ১০ – ক্যাম্পাস')
            ->firstOrFail();

        // 3. Add Stoppage with custom fare 1200
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.stops.store'), [
                'transport_route_id' => $route->id,
                'stop_name' => 'শেওড়াপাড়া বাস স্ট্যান্ড',
                'pickup_time' => '07:15 AM',
                'drop_time' => '02:20 PM',
                'monthly_fee' => 1200,
            ])
            ->assertRedirect(route('institution.transport', ['tab' => 'routes']));

        $stop = TransportStop::where('transport_route_id', $route->id)
            ->where('stop_name', 'শেওড়াপাড়া বাস স্ট্যান্ড')
            ->firstOrFail();

        // 4. Allocate student 1 -> inherits stop's monthly_fee = 1200
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.allocations.store'), [
                'student_id' => $student1->id,
                'transport_vehicle_id' => $vehicle->id,
                'transport_route_id' => $route->id,
                'transport_stop_id' => $stop->id,
                'start_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('institution.transport', ['tab' => 'allocations']));

        $allocation = TransportAllocation::where('student_id', $student1->id)->firstOrFail();
        $this->assertEquals(1200.0, (float) $allocation->monthly_fee);
        $this->assertSame('active', $allocation->status);

        // Allocating student 2 to the full bus (capacity 1) is blocked
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.allocations.store'), [
                'student_id' => $student2->id,
                'transport_vehicle_id' => $vehicle->id,
                'transport_route_id' => $route->id,
                'start_date' => now()->toDateString(),
            ])
            ->assertSessionHas('error');

        // 5. Generate Monthly Transport Fees
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.fees.generate'), [
                'billing_month' => 'December 2026',
                'due_date' => now()->addDays(10)->toDateString(),
            ])
            ->assertRedirect(route('institution.transport', ['tab' => 'fees']));

        $fee = Fee::where('institution_id', $institution->id)
            ->where('student_id', $student1->id)
            ->where('invoice_no', 'like', 'TRN-%')
            ->firstOrFail();

        $this->assertEquals(1200.0, (float) $fee->amount);
        $this->assertSame('unpaid', $fee->status);

        // 6. Collect Transport Fee -> marks paid & posts to AccountTransaction ledger
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.fees.collect', $fee), [
                'payment_method' => 'bKash',
            ])
            ->assertRedirect(route('institution.transport', ['tab' => 'fees']));

        $fee->refresh();
        $this->assertSame('paid', $fee->status);
        $this->assertEquals(1200.0, (float) $fee->paid_amount);

        $tx = AccountTransaction::where('fee_id', $fee->id)->firstOrFail();
        $this->assertSame('income', $tx->type);
        $this->assertEquals(1200.0, (float) $tx->amount);

        // 7. Print Views render properly
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.transport.print', ['mode' => 'receipt', 'fee_id' => $fee->id]))
            ->assertOk()
            ->assertSee($fee->invoice_no);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.transport.print', ['mode' => 'roster']))
            ->assertOk()
            ->assertSee('BUS-01');

        // 8. Vacate Allocation
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.allocations.vacate', $allocation))
            ->assertRedirect(route('institution.transport', ['tab' => 'allocations']));

        $allocation->refresh();
        $this->assertSame('vacated', $allocation->status);
    }

    public function test_cross_tenant_transport_actions_are_blocked(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $this->markTestSkipped('Requires at least 2 seeded institutions.');
        }

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminB = $this->getAdminUser($instB);

        $vehicleA = TransportVehicle::create([
            'institution_id' => $instA->id,
            'bus_number' => 'BUS-A1',
            'registration_no' => 'REG-A1',
            'vehicle_type' => 'school_bus',
            'seat_capacity' => 30,
            'driver_name' => 'চালক ক',
            'driver_phone' => '01700000001',
            'status' => 'active',
        ]);

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.transport.vehicles.toggle', $vehicleA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->delete(route('institution.transport.vehicles.destroy', $vehicleA))
            ->assertNotFound();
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

    /**
     * @return array{0: Student, 1: Student}
     */
    private function createTwoStudents(Institution $institution): array
    {
        $class = $institution->academicClasses()->first()
            ?? AcademicClass::create([
                'institution_id' => $institution->id,
                'name' => 'নবম শ্রেণি',
                'numeric_level' => 9,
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

        $s1 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => $institution->code.'-TRN-001',
            'roll_number' => 101,
            'name' => 'রাফি আহমেদ',
            'gender' => 'male',
            'guardian_name' => 'মোঃ করিম',
            'guardian_phone' => '01711112222',
            'status' => 'active',
        ]);

        $s2 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => $institution->code.'-TRN-002',
            'roll_number' => 102,
            'name' => 'তাসনিম তাবাসসুম',
            'gender' => 'female',
            'guardian_name' => 'মোঃ সেলিম',
            'guardian_phone' => '01733334444',
            'status' => 'active',
        ]);

        return [$s1, $s2];
    }
}
