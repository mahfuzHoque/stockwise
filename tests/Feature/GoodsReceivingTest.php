<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\Procurement\Budget;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use Tests\Support\PurchaseOrderTestCase;

class GoodsReceivingTest extends PurchaseOrderTestCase
{
    public function test_only_new_orders_take_the_configured_tolerance(): void
    {
        config(['procurement.tolerance_percent' => '10']);
        $this->post('/purchase-orders', $this->data() + ['tolerance_percent' => 80])
            ->assertSessionHasNoErrors();
        $order = PurchaseOrder::sole();
        $this->assertSame(10, $order->tolerance_percent);

        config(['procurement.tolerance_percent' => 20]);
        $this->put('/purchase-orders/'.$order->id, $this->data() + ['tolerance_percent' => 95])
            ->assertSessionHasNoErrors();
        $this->assertSame(10, $order->refresh()->tolerance_percent);
        $this->post('/purchase-orders', $this->data())->assertSessionHasNoErrors();
        $this->assertSame(20, $order->newQuery()->latest('id')->firstOrFail()->tolerance_percent);
    }

    public function test_invalid_tolerance_never_allows_an_overage(): void
    {
        foreach ([-1, 'oops', '1.5', '101', true] as $setting) {
            config(['procurement.tolerance_percent' => $setting]);
            $this->assertSame(0, PurchaseOrder::configuredTolerance());
        }
    }

    public function test_variance_and_allowance_use_whole_units_and_cumulative_receipts(): void
    {
        $order = $this->draft();
        $bolt = $order->items->firstWhere('product_id', $this->bolt->id);
        $nut = $order->items->firstWhere('product_id', $this->nut->id);
        $this->assertSame(1, $nut->remainingAllowance(10)); // 1.1 rounds down to 1.
        $this->assertSame(10, $bolt->remainingAllowance(0));

        $bolt->setRelation('receiptLines', collect([['quantity' => 4]]));
        $this->assertSame(-6, $bolt->varianceQuantity());
        $this->assertSame(6, $bolt->outstandingQuantity());
        $this->assertSame(7, $bolt->remainingAllowance(10));

        $bolt->setRelation('receiptLines', collect([['quantity' => 4], ['quantity' => 7]]));
        $this->assertSame(1, $bolt->varianceQuantity());
        $this->assertSame(0, $bolt->outstandingQuantity());
        $this->assertSame(0, $bolt->remainingAllowance(10));
    }

    private function approvedOrder(int $percent = 10): PurchaseOrder
    {
        config(['procurement.tolerance_percent' => $percent]);
        Budget::create([
            'name' => 'Operations', 'scope_type' => 'department', 'scope_value' => 'Operations',
            'period_start' => today()->subDay(), 'period_end' => today()->addDay(), 'limit_amount' => 100,
        ]);
        $order = $this->draft();
        $this->patch("/purchase-orders/{$order->id}/submit", [
            'scope_type' => 'department', 'scope_value' => 'Operations',
        ])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create(['role' => Role::Approver]))
            ->patch("/purchase-orders/{$order->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $order->refresh()->status);
        $this->actingAs(User::factory()->create(['role' => Role::WarehouseStaff]));

        return $order;
    }

    private function deliver(PurchaseOrder $order, string $note, int $bolts, ?int $nuts = null)
    {
        $lines = $order->items->keyBy('product_id');
        $quantities = [$lines[$this->bolt->id]->id => $bolts];
        if ($nuts !== null) {
            $quantities[$lines[$this->nut->id]->id] = $nuts;
        }

        return $this->post('/receiving/'.$order->id, [
            'delivery_reference' => $note,
            'quantities' => $quantities,
            'tolerance_percent' => 100, // The browser cannot change the stored limit.
        ]);
    }

    public function test_two_deliveries_share_one_limit_and_only_the_accepted_units_reach_stock(): void
    {
        $order = $this->approvedOrder();
        config(['procurement.tolerance_percent' => 90]);
        $this->deliver($order, 'A', 4)->assertSessionHasNoErrors();
        $this->deliver($order, 'B', 8, 1)->assertSessionHasErrors('quantities');
        $this->assertSame('partially_received', $order->refresh()->status);
        $this->assertDatabaseCount('receivings', 1);
        $this->assertDatabaseCount('receiving_items', 1);
        $this->assertSame('4.0000', StockBalance::sole()->on_hand);
        $this->assertSame(4, StockLedger::sole()->quantity);

        $this->deliver($order, 'B', 7, 1)->assertSessionHasNoErrors()->assertRedirect('/receiving');
        $this->assertSame('received', $order->refresh()->status);
        $this->assertTrue($order->fullyReceived());
        $this->assertSame(1, $order->items->firstWhere('product_id', $this->bolt->id)->varianceQuantity());
        $this->assertSame('11.0000', StockBalance::where('product_id', $this->bolt->id)->sole()->on_hand);
        $this->assertSame([4, 7, 1], StockLedger::orderBy('id')->pluck('quantity')->all());
        $this->assertSame('12.46', $order->budget->spent_amount);
        $this->actingAs($this->officer)->patch("/purchase-orders/{$order->id}/close")->assertSessionHasNoErrors();
        $this->assertSame('closed', $order->refresh()->status);
    }

    public function test_one_excess_line_cannot_cover_a_shortage_on_another_product(): void
    {
        $order = $this->approvedOrder();
        $this->deliver($order, 'A', 11)->assertSessionHasNoErrors();
        $this->assertSame('partially_received', $order->refresh()->status);
        $this->assertSame(1, $order->items->firstWhere('product_id', $this->nut->id)->outstandingQuantity());
        $this->deliver($order, 'B', 1)->assertSessionHasErrors('quantities');
        $this->assertDatabaseCount('stock_ledgers', 1);
    }

    public function test_strict_limit_cannot_be_overridden_by_request_data(): void
    {
        $order = $this->approvedOrder(0);
        $this->deliver($order, 'A', 11, 1)->assertSessionHasErrors('quantities');
        $this->assertDatabaseCount('receivings', 0);
        $this->assertDatabaseCount('stock_ledgers', 0);
    }

    public function test_fractional_extra_unit_is_not_rounded_up_or_partially_posted(): void
    {
        $order = $this->approvedOrder();
        $this->deliver($order, 'A', 11, 2)->assertSessionHasErrors('quantities');
        foreach (['receivings', 'receiving_items', 'stock_ledgers', 'stock_balances'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame('approved', $order->refresh()->status);
    }

    public function test_unused_allowance_does_not_reopen_a_received_order(): void
    {
        $order = $this->approvedOrder();
        $this->deliver($order, 'A', 10, 1)->assertSessionHasNoErrors();
        $this->deliver($order, 'B', 1)->assertSessionHasErrors('status');
        $this->assertSame('received', $order->refresh()->status);
        $this->assertDatabaseCount('receivings', 1);
        $this->assertDatabaseCount('stock_ledgers', 2);
    }

    public function test_warehouse_and_auditor_see_the_same_cumulative_variance(): void
    {
        $order = $this->approvedOrder();
        $url = '/receiving/'.$order->id;
        $this->get($url)->assertOk()->assertSee('10%')->assertSee('max="11"', false);
        $this->deliver($order, 'FIRST', 4)->assertRedirect('/receiving');
        $this->get('/receiving')->assertOk()->assertSee('6 missing')->assertSee('1 missing');
        $this->get($url)->assertOk()->assertSee('6 missing')->assertSee('max="7"', false);
        $this->deliver($order, 'SECOND', 7, 1)->assertRedirect('/receiving');
        $this->get('/receiving')->assertOk()->assertSee('1 excess')->assertSee('Exact')
            ->assertSee('No approved orders')->assertDontSee('12.46')->assertDontSee('1.2345');
        $this->get('/receiving')->assertOk()->assertDontSee('Delivery totals to date');

        $this->actingAs(User::factory()->create(['role' => Role::Auditor]));
        $this->get('/purchase-orders/'.$order->id)->assertOk()->assertSee('10% per line')
            ->assertSee('Variance')->assertSee('1 excess')->assertSee('Exact')->assertSee('12.46');
        $this->get($url)->assertForbidden();
    }

    public function test_strict_receiving_screen_shows_the_actual_remaining_number_of_units(): void
    {
        $order = $this->approvedOrder(0);
        $this->deliver($order, 'FIRST', 4)->assertSessionHasNoErrors();
        $this->get('/receiving/'.$order->id)->assertOk()->assertSee('0%')
            ->assertSee('6 missing')->assertSee('max="6"', false);
    }
}
