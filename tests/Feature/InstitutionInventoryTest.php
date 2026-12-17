<?php

namespace Tests\Feature;

use App\Models\AccountTransaction;
use App\Models\Institution;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_inventory_management_page_renders_successfully(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.inventory'))
            ->assertOk()
            ->assertSee('ইনভেন্টরি ও স্টোর ব্যবস্থাপনা (Inventory &amp; Store)', false)
            ->assertSee('+ নতুন মালামাল');
    }

    public function test_full_inventory_lifecycle_furniture_computer_purchase_sale_damaged_lost_and_ledger(): void
    {
        $institution = Institution::firstOrFail();
        $admin = $this->getAdminUser($institution);

        // 1. Add Furniture & Computer items
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.items.store'), [
                'name' => 'ছাত্রদের উঁচু-নিচু বেঞ্চ',
                'category' => 'furniture',
                'unit' => 'সেট',
                'location' => 'রুম ১০১-১০৫',
                'unit_price' => 3500,
                'stock_quantity' => 10,
                'min_stock_level' => 5,
            ])
            ->assertRedirect(route('institution.inventory', ['tab' => 'stock']));

        $item = InventoryItem::where('institution_id', $institution->id)
            ->where('name', 'ছাত্রদের উঁচু-নিচু বেঞ্চ')
            ->firstOrFail();

        $this->assertSame(10, $item->stock_quantity);

        // 2. Purchase 5 more sets -> stock becomes 15 & expense ledger posted
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => InventoryMovement::TYPE_PURCHASE,
                'quantity' => 5,
                'unit_price' => 3600,
                'party_name' => 'রহমান ফার্নিচার',
                'payment_method' => 'Bank',
                'movement_date' => now()->toDateString(),
                'post_to_ledger' => 1,
            ])
            ->assertRedirect(route('institution.inventory', ['tab' => 'transactions']));

        $item->refresh();
        $this->assertSame(15, $item->stock_quantity);

        $purchaseMove = InventoryMovement::where('inventory_item_id', $item->id)
            ->where('movement_type', InventoryMovement::TYPE_PURCHASE)
            ->firstOrFail();
        $this->assertEquals(18000.0, (float) $purchaseMove->total_amount);
        $this->assertNotNull($purchaseMove->account_transaction_id);

        $expenseTx = AccountTransaction::findOrFail($purchaseMove->account_transaction_id);
        $this->assertSame('expense', $expenseTx->type);
        $this->assertEquals(18000.0, (float) $expenseTx->amount);

        // 3. Sale 3 sets -> stock becomes 12 & income ledger posted
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => InventoryMovement::TYPE_SALE,
                'quantity' => 3,
                'unit_price' => 2000,
                'party_name' => 'পুরাতন আসবাব ক্রেতা',
                'payment_method' => 'Cash',
                'movement_date' => now()->toDateString(),
                'post_to_ledger' => 1,
            ])
            ->assertRedirect(route('institution.inventory', ['tab' => 'transactions']));

        $item->refresh();
        $this->assertSame(12, $item->stock_quantity);

        $saleMove = InventoryMovement::where('inventory_item_id', $item->id)
            ->where('movement_type', InventoryMovement::TYPE_SALE)
            ->firstOrFail();
        $incomeTx = AccountTransaction::findOrFail($saleMove->account_transaction_id);
        $this->assertSame('income', $incomeTx->type);
        $this->assertEquals(6000.0, (float) $incomeTx->amount);

        // 4. Mark 2 as damaged & 1 as lost -> stock becomes 9, damaged=2, lost=1
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => InventoryMovement::TYPE_DAMAGED,
                'quantity' => 2,
                'movement_date' => now()->toDateString(),
                'remarks' => 'পা ভেঙে গেছে',
            ])
            ->assertRedirect(route('institution.inventory', ['tab' => 'damaged_lost']));

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => InventoryMovement::TYPE_LOST,
                'quantity' => 1,
                'movement_date' => now()->toDateString(),
                'remarks' => 'স্টোর অডিটে পাওয়া যায়নি',
            ])
            ->assertRedirect(route('institution.inventory', ['tab' => 'damaged_lost']));

        $item->refresh();
        $this->assertSame(9, $item->stock_quantity);
        $this->assertSame(2, $item->damaged_quantity);
        $this->assertSame(1, $item->lost_quantity);

        // Insufficient stock is rejected
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $item->id,
                'movement_type' => InventoryMovement::TYPE_SALE,
                'quantity' => 50,
                'movement_date' => now()->toDateString(),
            ])
            ->assertSessionHas('error');

        // 5. Print reports render cleanly
        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.inventory.print', ['mode' => 'stock']))
            ->assertOk()
            ->assertSee('ছাত্রদের উঁচু-নিচু বেঞ্চ');

        $this->actingAs($admin)
            ->withSession(['active_institution_id' => $institution->id])
            ->get(route('institution.inventory.print', ['mode' => 'damaged_lost']))
            ->assertOk()
            ->assertSee('পা ভেঙে গেছে');
    }

    public function test_cross_tenant_inventory_actions_are_blocked(): void
    {
        $institutions = Institution::take(2)->get();
        if ($institutions->count() < 2) {
            $this->markTestSkipped('Requires at least 2 seeded institutions.');
        }

        $instA = $institutions[0];
        $instB = $institutions[1];
        $adminB = $this->getAdminUser($instB);

        $itemA = InventoryItem::create([
            'institution_id' => $instA->id,
            'item_code' => 'INV-A001',
            'name' => 'প্রতিষ্ঠান ক কম্পিউটার',
            'category' => 'computer_equipment',
            'unit' => 'পিস',
            'unit_price' => 45000,
            'stock_quantity' => 5,
        ]);

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->delete(route('institution.inventory.items.destroy', $itemA))
            ->assertNotFound();

        $this->actingAs($adminB)
            ->withSession(['active_institution_id' => $instB->id])
            ->post(route('institution.inventory.movements.store'), [
                'inventory_item_id' => $itemA->id,
                'movement_type' => InventoryMovement::TYPE_DAMAGED,
                'quantity' => 1,
                'movement_date' => now()->toDateString(),
            ])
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
}
