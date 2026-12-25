<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AcademicYear;
use App\Models\Fee;
use App\Models\Institution;
use App\Models\InstitutionRole;
use App\Models\InventoryItem;
use App\Models\Section;
use App\Models\Student;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Models\TransportVehicle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TransportAndInventoryHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(): array
    {
        $institution = Institution::create([
            'name' => 'Metro School',
            'slug' => 'metro-school',
            'code' => 'MTR-01',
            'type' => 'school',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'phone' => '01700000000',
            'email' => 'metro@example.edu.bd',
            'status' => 'active',
            'portal_token' => Str::random(32),
        ]);

        $admin = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'status' => 'active',
        ]);

        $year = AcademicYear::create([
            'institution_id' => $institution->id,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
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

        $student1 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'MTR-001',
            'roll_number' => 1,
            'name' => 'Student One',
            'gender' => 'male',
            'guardian_name' => 'G1',
            'guardian_phone' => '01711111111',
            'status' => 'active',
        ]);

        $student2 = Student::create([
            'institution_id' => $institution->id,
            'academic_class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => 'MTR-002',
            'roll_number' => 2,
            'name' => 'Student Two',
            'gender' => 'female',
            'guardian_name' => 'G2',
            'guardian_phone' => '01722222222',
            'status' => 'active',
        ]);

        return [$institution, $admin, $year, $student1, $student2];
    }

    public function test_transport_enforces_unique_reg_no_atomic_capacity_seat_no_inactive_guard_and_ledger_payment(): void
    {
        [$institution, $admin, $year, $student1, $student2] = $this->seedContext();

        // 1. Register vehicle -> duplicate registration_no rejected
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.vehicles.store'), [
                'bus_number' => 'BUS-01',
                'registration_no' => 'DHAKA-METRO-GA-1122',
                'vehicle_type' => 'school_bus',
                'seat_capacity' => 2,
                'driver_name' => 'Karim',
                'driver_phone' => '01711223344',
            ])
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.vehicles.store'), [
                'bus_number' => 'BUS-02',
                'registration_no' => 'DHAKA-METRO-GA-1122',
                'vehicle_type' => 'school_bus',
                'seat_capacity' => 20,
                'driver_name' => 'Rahim',
                'driver_phone' => '01755667788',
            ])
            ->assertSessionHasErrors('registration_no');

        $vehicle = TransportVehicle::where('registration_no', 'DHAKA-METRO-GA-1122')->firstOrFail();

        $route = TransportRoute::create([
            'institution_id' => $institution->id,
            'transport_vehicle_id' => $vehicle->id,
            'name' => 'Mirpur Route',
            'code' => 'RT-1',
            'start_point' => 'Mirpur 10',
            'end_point' => 'Campus',
            'monthly_fee' => 1200,
            'status' => 'active',
        ]);

        $stop = TransportStop::create([
            'institution_id' => $institution->id,
            'transport_route_id' => $route->id,
            'stop_name' => 'Kazipara',
            'monthly_fee' => 1200,
            'sort_order' => 1,
        ]);

        // 2. Allocate student1 to seat A-1 -> duplicate seat A-1 for student2 must be rejected
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.allocations.store'), [
                'student_id' => $student1->id,
                'transport_vehicle_id' => $vehicle->id,
                'transport_route_id' => $route->id,
                'transport_stop_id' => $stop->id,
                'seat_no' => 'A-1',
                'start_date' => '2026-06-01',
            ])
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.allocations.store'), [
                'student_id' => $student2->id,
                'transport_vehicle_id' => $vehicle->id,
                'transport_route_id' => $route->id,
                'transport_stop_id' => $stop->id,
                'seat_no' => 'A-1',
                'start_date' => '2026-06-01',
            ])
            ->assertSessionHas('error');

        // 3. Vehicle with active allocations cannot be deactivated
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.vehicles.toggle', $vehicle))
            ->assertSessionHas('error');
        $this->assertSame('active', $vehicle->fresh()->status);

        // 4. Generate monthly transport fee (once, duplicate skipped) & collect via StudentFeeLedgerService
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.transport.fees.generate'), [
                'billing_month' => 'June 2026',
                'due_date' => '2026-06-15',
            ])
            ->assertSessionHas('success');

        $fee = Fee::where('student_id', $student1->id)->firstOrFail();

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.transport.fees.collect', $fee), [
                'payment_method' => 'bKash',
                'transaction_id' => 'TRN-BKASH-001',
            ])
            ->assertSessionHas('success');

        $this->assertSame('paid', $fee->fresh()->status);
        $this->assertDatabaseHas('student_fee_payments', [
            'fee_id' => $fee->id,
            'transaction_ref' => 'TRN-BKASH-001',
            'amount' => 1200,
        ]);
        $this->assertDatabaseHas('account_transactions', [
            'fee_id' => $fee->id,
            'transaction_ref' => 'TRN-BKASH-001',
            'recorded_by_user_id' => $admin->id,
        ]);
    }

    public function test_inventory_enforces_non_negative_locked_stock_idempotency_adjustment_permission_low_stock_and_history_protection(): void
    {
        [$institution, $admin, $year] = $this->seedContext();
        InstitutionRole::ensureDefaultsForInstitution($institution);

        $staffRole = $institution->institutionRoles()->where('slug', 'other_staff')->firstOrFail();
        $staffUser = User::factory()->create([
            'institution_id' => $institution->id,
            'role' => 'institution_admin',
            'institution_role_id' => $staffRole->id,
            'status' => 'active',
        ]);

        $item = InventoryItem::create([
            'institution_id' => $institution->id,
            'item_code' => 'INV-001',
            'name' => 'Whiteboard Marker',
            'category' => 'stationery',
            'unit' => 'pcs',
            'unit_price' => 50,
            'stock_quantity' => 5,
            'min_stock_level' => 3,
        ]);

        // 1. Sale > current stock (10 > 5) must be blocked (never negative)
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => 'sale',
                'quantity' => 10,
                'movement_date' => '2026-06-10',
            ])
            ->assertSessionHas('error');
        $this->assertSame(5, (int) $item->fresh()->stock_quantity);

        // 2. Purchase 5 -> stock becomes 10, Expense Ledger created with recorded_by_user_id; duplicate dedup_key blocked
        $this->actingAs($admin)
            ->withSession([
                'active_institution_id' => $institution->id,
                'active_academic_year_id' => $year->id,
            ])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => 'purchase',
                'quantity' => 5,
                'unit_price' => 50,
                'payment_method' => 'Cash',
                'movement_date' => '2026-06-10',
                'dedup_key' => 'inv-pur-unique-01',
                'post_to_ledger' => true,
            ])
            ->assertSessionHas('success');

        $this->assertSame(10, (int) $item->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'dedup_key' => 'inv-pur-unique-01',
            'recorded_by_user_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('account_transactions', [
            'institution_id' => $institution->id,
            'type' => 'expense',
            'amount' => 250,
            'recorded_by_user_id' => $admin->id,
        ]);

        // Duplicate submission with same dedup_key must NOT double-increment stock
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => 'purchase',
                'quantity' => 5,
                'unit_price' => 50,
                'movement_date' => '2026-06-10',
                'dedup_key' => 'inv-pur-unique-01',
            ])
            ->assertSessionHas('error');
        $this->assertSame(10, (int) $item->fresh()->stock_quantity);

        // 3. Stock adjustment without adjust_inventory_stock permission returns 403
        $this->actingAs($staffUser)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => 'adjustment',
                'adjustment_direction' => 'decrease',
                'quantity' => 2,
                'movement_date' => '2026-06-11',
            ])
            ->assertForbidden();

        // 4. Sale of 8 brings stock to 2 (<= min_stock_level 3) -> triggers low stock warning
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => 'sale',
                'quantity' => 8,
                'movement_date' => '2026-06-11',
                'dedup_key' => 'inv-sale-low-01',
            ])
            ->assertSessionHas('warning');
        $this->assertSame(2, (int) $item->fresh()->stock_quantity);

        // 5. Deleting item with movement history soft-deletes it and preserves movements
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->delete(route('institution.inventory.items.destroy', $item))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('inventory_items', ['id' => $item->id]);
        $this->assertDatabaseHas('inventory_movements', ['inventory_item_id' => $item->id]);
    }
}
