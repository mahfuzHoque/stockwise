<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\ReorderRule;
use App\Models\Inventory\StockLedger;
use App\Models\Inventory\Transfer;
use App\Models\Inventory\TransferItem;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\ReorderPlanningService;
use Tests\Support\PurchaseOrderTestCase;

class ReorderPlanningTest extends PurchaseOrderTestCase
{
    private ReorderRule $rule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->supplier->update(['lead_time_days' => 5]);
        $this->rule = ReorderRule::create([
            'product_id' => $this->bolt->id, 'warehouse_id' => $this->warehouse->id,
            'min_level' => 20, 'max_level' => 100,
        ]);
    }

    private function moveStock(string $type, int $quantity): void
    {
        app(LedgerService::class)->post($this->bolt->id, $this->warehouse->id, $type, $quantity, 'test', null, $this->officer->id);
    }

    private function suggestions()
    {
        return app(ReorderPlanningService::class)->suggestions();
    }

    public function test_quantity_uses_max_level_available_stock_and_lead_time_usage(): void
    {
        $this->moveStock(StockLedger::TYPE_RECEIPT, 75);
        $this->assertCount(0, $this->suggestions());

        // 60 issued in 30 days is 2 a day, so 5 days of lead time need 10 more.
        $this->moveStock(StockLedger::TYPE_ISSUE, -60);
        $plan = $this->suggestions()->sole();
        $this->assertSame(15, $plan['available']);
        $this->assertSame(2.0, $plan['daily_usage']);
        $this->assertSame(95, $plan['options'][0]['quantity']); // 100 + 10 - 15 - 0
    }

    public function test_reorder_point_includes_lead_time_usage_and_its_exact_boundary(): void
    {
        $this->moveStock(StockLedger::TYPE_RECEIPT, 91);
        $this->moveStock(StockLedger::TYPE_ISSUE, -60);
        $this->assertCount(0, $this->suggestions()); // 31 is above 20 + 10.
        $this->moveStock(StockLedger::TYPE_ADJUSTMENT, -1);
        $this->assertSame(80, $this->suggestions()->sole()['options'][0]['quantity']);
    }

    public function test_one_click_creates_a_single_draft_and_clears_the_suggestion(): void
    {
        $this->get('/reorder-planning')->assertOk()->assertSee('100 from Metro Parts')->assertSee('Create draft PO');
        $url = "/reorder-planning/{$this->rule->id}/draft";
        $this->post($url, ['supplier_id' => $this->supplier->id, 'quantity' => 9999])->assertSessionHasNoErrors()
            ->assertRedirect('/purchase-orders/'.PurchaseOrder::sole()->id);

        $order = PurchaseOrder::sole();
        $this->assertSame('draft', $order->status);
        $this->assertSame(100, $order->items->sole()->ordered_quantity);
        $this->assertSame(today()->addDays(5)->toDateString(), $order->expected_delivery_date->toDateString());

        $this->post($url, ['supplier_id' => $this->supplier->id])->assertSessionHasErrors('supplier_id');
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->get('/reorder-planning')->assertOk()->assertSee('Nothing needs reordering');

        // A cancelled order is no longer incoming, so the shortage returns.
        $this->patch("/purchase-orders/{$order->id}/cancel", ['cancellation_reason' => 'Wrong supplier']);
        $this->assertCount(1, $this->suggestions());
    }

    public function test_stock_on_its_way_from_another_warehouse_counts_as_incoming(): void
    {
        $other = Warehouse::create(['code' => 'C', 'name' => 'Chattogram']);
        $transfer = Transfer::create([
            'transfer_number' => 'T-1', 'source_warehouse_id' => $other->id,
            'destination_warehouse_id' => $this->warehouse->id, 'status' => Transfer::STATUS_IN_TRANSIT,
        ]);
        TransferItem::create([
            'transfer_id' => $transfer->id, 'product_id' => $this->bolt->id,
            'requested_quantity' => 15, 'dispatched_quantity' => 15,
        ]);
        $plan = $this->suggestions()->sole();
        $this->assertSame(15, $plan['incoming']);
        $this->assertSame(85, $plan['options'][0]['quantity']);
    }

    public function test_only_active_suppliers_are_offered_and_the_fastest_comes_first(): void
    {
        $fast = Supplier::create(['name' => 'Quick Co', 'contact_person' => 'Q', 'email' => 'q@example.test', 'phone' => '1', 'lead_time_days' => 1]);
        $fast->linkProduct($this->bolt, '9.0000');
        $this->assertSame(['Quick Co', 'Metro Parts'], $this->suggestions()->sole()['options']->pluck('supplier.name')->all());

        $fast->deactivate();
        $this->supplier->deactivate();
        $this->get('/reorder-planning')->assertOk()->assertSee('Link an active supplier');
        $this->post("/reorder-planning/{$this->rule->id}/draft", ['supplier_id' => $fast->id])->assertSessionHasErrors('supplier_id');
    }

    public function test_rules_validate_the_maximum_and_only_order_managers_create_drafts(): void
    {
        $data = ['product_id' => $this->nut->id, 'warehouse_id' => $this->warehouse->id, 'min_level' => 10];
        $this->post('/reorder-rules', $data + ['max_level' => 10])->assertSessionHasErrors('max_level');
        $this->post('/reorder-rules', $data)->assertSessionHasNoErrors();
        $this->get('/reorder-planning')->assertOk()->assertSee('1 reorder rule without a maximum level');
        $this->get('/reorder-rules')->assertOk()->assertSee('Not set');

        foreach ([Role::WarehouseStaff, Role::Approver, Role::SeniorManager, Role::Auditor] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get('/reorder-planning')->assertOk()->assertDontSee('Create draft PO');
            $this->post("/reorder-planning/{$this->rule->id}/draft", ['supplier_id' => $this->supplier->id])->assertForbidden();
        }
        $this->assertDatabaseCount('purchase_orders', 0);
    }
}
