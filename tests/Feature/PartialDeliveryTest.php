<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\Procurement\Budget;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use Tests\Support\PurchaseOrderTestCase;

class PartialDeliveryTest extends PurchaseOrderTestCase
{
    public function test_cancelling_whats_due_preserves_the_physical_shortage(): void
    {
        $order = $this->draft();
        $bolt = $order->items->firstWhere('product_id', $this->bolt->id);
        $nut = $order->items->firstWhere('product_id', $this->nut->id);
        $this->assertSame(0, $bolt->cancelled_quantity);
        $bolt->setRelation('receiptLines', collect([['quantity' => 1], ['quantity' => 3]]));
        $nut->setRelation('receiptLines', collect([['quantity' => 1]]));

        $this->assertSame(6, $bolt->outstandingQuantity());
        $this->assertSame(7, $bolt->remainingAllowance(10));
        $bolt->cancelled_quantity = 6;
        $this->assertSame(0, $bolt->outstandingQuantity());
        $this->assertSame(0, $bolt->remainingAllowance(10));
        $this->assertSame(4, $bolt->receivedQuantity());
        $this->assertSame('6 missing', $bolt->varianceLabel());
        $this->assertFalse($order->fullyReceived());
    }

    public function test_unused_commitment_is_the_difference_between_rounded_order_and_delivery_totals(): void
    {
        $order = $this->draft();
        $bolt = $order->items->firstWhere('product_id', $this->bolt->id);
        $bolt->setRelation('receiptLines', collect([['quantity' => 4]]));
        // 10 x 1.2345 = 12.35 and 4 x 1.2345 = 4.94, leaving 7.41.
        $this->assertSame('7.41', (string) $bolt->unreceivedAmount());
        $this->assertSame('7.52', (string) $order->unreceivedAmount());

        // Rounding the cancelled unit separately would release one cent too much.
        $bolt->ordered_quantity = 2;
        $bolt->unit_price = '0.1050';
        $bolt->setRelation('receiptLines', collect([['quantity' => 1]]));
        $this->assertSame('0.21', (string) $bolt->lineTotal());
        $this->assertSame('0.10', (string) $bolt->unreceivedAmount());
    }

    public function test_excess_never_offsets_the_unused_value_of_another_product(): void
    {
        $order = $this->draft();
        $bolt = $order->items->firstWhere('product_id', $this->bolt->id);
        $bolt->setRelation('receiptLines', collect([['quantity' => 11]]));
        $this->assertSame('0.00', (string) $bolt->unreceivedAmount());
        $this->assertSame('0.11', (string) $order->unreceivedAmount());
        $this->assertFalse($order->fullyReceived());
    }

    private function approvedOrder(bool $withBudget = true): PurchaseOrder
    {
        config(['procurement.tolerance_percent' => 10, 'budget.block_when_no_budget' => $withBudget]);
        if ($withBudget) {
            $budget = Budget::create([
                'name' => 'Operations', 'scope_type' => 'department', 'scope_value' => 'Operations',
                'period_start' => today()->subDay(), 'period_end' => today()->addDay(), 'limit_amount' => 100,
            ]);
            $budget->addSpent('5.00'); // Another order's spending.
        }
        $order = $this->draft();
        $this->patch("/purchase-orders/{$order->id}/submit", [
            'scope_type' => 'department', 'scope_value' => 'Operations',
        ])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create(['role' => Role::Approver]))
            ->patch("/purchase-orders/{$order->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $order->refresh()->status);
        $this->actingAs($this->officer);

        return $order;
    }

    private function deliver(PurchaseOrder $order, string $reference, int $bolts, int $nuts = 0): void
    {
        $lines = $order->items->keyBy('product_id');
        $this->actingAs(User::factory()->create(['role' => Role::WarehouseStaff]))
            ->post('/receiving/'.$order->id, [
                'delivery_reference' => $reference,
                'quantities' => array_filter([
                    $lines[$this->bolt->id]->id => $bolts, $lines[$this->nut->id]->id => $nuts,
                ]),
            ])->assertSessionHasNoErrors()->assertRedirect('/receiving');
        $this->actingAs($this->officer);
        $order->refresh();
    }

    private function reason(int $count = 1): array
    {
        return ['receipt_count' => $count, 'cancellation_reason' => 'Supplier discontinued this part.'];
    }

    public function test_multiple_shipments_can_be_closed_once_preserving_stock_and_charged_units(): void
    {
        $order = $this->approvedOrder();
        $this->deliver($order, 'A', 1);
        $this->deliver($order, 'B', 3);
        $this->assertSame('partially_received', $order->status);
        $this->assertSame('17.46', $order->budget->spent_amount);
        $order->budget->deactivate();
        $this->supplier->updateAgreedPrice($this->bolt, '9.0000');
        $url = "/purchase-orders/{$order->id}/cancel-remainder";
        $this->patch($url, $this->reason(2) + ['cancelled_quantity' => 99, 'amount' => 800])
            ->assertSessionHasNoErrors()->assertRedirect('/purchase-orders/'.$order->id);
        $this->assertSame('closed', $order->refresh()->status);
        $this->assertSame('Supplier discontinued this part.', $order->cancellation_reason);
        $this->assertTrue($order->finalizedBy->is($this->officer));
        $this->assertNotNull($order->finalized_at);
        $this->assertFalse($order->fullyReceived());
        $this->assertFalse($order->canReceive());
        $this->assertSame('12.46', $order->total_amount);
        $lines = $order->items->keyBy('product_id');
        $this->assertSame(6, $lines[$this->bolt->id]->cancelled_quantity);
        $this->assertSame(1, $lines[$this->nut->id]->cancelled_quantity);
        $this->assertSame(0, $lines->sum(fn ($line) => $line->outstandingQuantity()));
        $this->assertSame(-6, $lines[$this->bolt->id]->varianceQuantity());

        $this->patch($url, $this->reason(2))->assertSessionHasErrors('status');
        $this->actingAs(User::factory()->create(['role' => Role::WarehouseStaff]))
            ->post('/receiving/'.$order->id, [
                'delivery_reference' => 'C', 'quantities' => [$lines[$this->bolt->id]->id => 1],
            ])->assertSessionHasErrors('status');
        $this->assertSame('9.94', $order->budget->refresh()->spent_amount);
        $this->assertSame(['A', 'B'], $order->receipts()->orderBy('id')->pluck('delivery_reference')->all());
        $this->assertDatabaseCount('receiving_items', 2);
        $this->assertSame([1, 3], StockLedger::orderBy('id')->pluck('quantity')->all());
        $this->assertSame('4.0000', StockBalance::sole()->on_hand);
    }

    public function test_only_order_managers_can_cancel_and_admin_can_close_an_overdelivered_line_beside_an_open_one(): void
    {
        $order = $this->approvedOrder();
        $this->deliver($order, 'A', 11);
        $url = "/purchase-orders/{$order->id}/cancel-remainder";
        foreach ([Role::Auditor, Role::WarehouseStaff, Role::Approver, Role::SeniorManager, null] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->patch($url, $this->reason())->assertForbidden();
        }
        $this->assertSame('partially_received', $order->refresh()->status);
        $this->assertSame('17.46', $order->budget->spent_amount);
        $admin = User::factory()->create(['role' => Role::Admin]);
        $this->actingAs($admin)->patch($url, $this->reason())->assertSessionHasNoErrors();
        $this->assertTrue($order->refresh()->finalizedBy->is($admin));
        $this->assertSame(0, $order->items->firstWhere('product_id', $this->bolt->id)->cancelled_quantity);
        $this->assertSame(1, $order->items->firstWhere('product_id', $this->nut->id)->cancelled_quantity);
        $this->assertSame('17.35', $order->budget->spent_amount);
        $this->assertSame(11, StockLedger::sole()->quantity);
    }

    public function test_reason_and_up_to_date_delivery_count_are_required(): void
    {
        $order = $this->approvedOrder();
        $this->deliver($order, 'A', 2);
        $url = "/purchase-orders/{$order->id}/cancel-remainder";
        foreach (['', '  ', str_repeat('x', 1001), ['invalid']] as $reason) {
            $this->patch($url, ['cancellation_reason' => $reason, 'receipt_count' => 1])
                ->assertSessionHasErrors('cancellation_reason');
        }
        $this->deliver($order, 'B', 2);
        $this->patch($url, $this->reason())->assertSessionHasErrors('receipt_count');
        $this->assertSame('partially_received', $order->refresh()->status);
        $this->assertNull($order->cancellation_reason);
        $this->assertSame(0, $order->items->sum('cancelled_quantity'));
        $this->assertSame('17.46', $order->budget->spent_amount);
        $this->patch($url, $this->reason(2))->assertSessionHasNoErrors();
        $this->assertSame('closed', $order->refresh()->status);
    }

    public function test_empty_or_completed_orders_cannot_use_partial_cancellation(): void
    {
        $order = $this->approvedOrder();
        $url = "/purchase-orders/{$order->id}/cancel-remainder";
        $this->patch($url, $this->reason())->assertSessionHasErrors('status');
        $this->deliver($order, 'A', 10, 1);
        $this->patch($url, $this->reason())->assertSessionHasErrors('status');
        $this->assertSame('received', $order->refresh()->status);
        $this->assertSame('17.46', $order->budget->spent_amount);
    }

    public function test_unbudgeted_orders_can_be_closed_without_touching_a_budget(): void
    {
        $order = $this->approvedOrder(false);
        $this->deliver($order, 'A', 4, 1);
        $this->patch("/purchase-orders/{$order->id}/cancel-remainder", $this->reason())->assertSessionHasNoErrors();
        $this->assertSame('closed', $order->refresh()->status);
        $this->assertSame(6, $order->items->sum('cancelled_quantity'));
        $this->assertDatabaseCount('budgets', 0);
    }

    public function test_failed_finalization_rolls_back_both_line_cancellations_and_budget(): void
    {
        $order = $this->approvedOrder();
        $this->deliver($order, 'A', 4);
        PurchaseOrder::updating(fn () => false);
        $this->withoutExceptionHandling();
        try {
            $this->patch("/purchase-orders/{$order->id}/cancel-remainder", $this->reason());
            $this->fail('Expected finalization to fail.');
        } catch (\RuntimeException $error) {
            $this->assertSame('The order could not be finalized.', $error->getMessage());
        }
        $this->assertSame('partially_received', $order->refresh()->status);
        $this->assertSame(0, $order->items->sum('cancelled_quantity'));
        $this->assertNull($order->finalized_at);
        $this->assertSame('17.46', $order->budget->spent_amount);
        $this->assertSame(4, StockLedger::sole()->quantity);
    }

    public function test_only_managers_see_the_preview_and_only_while_units_are_outstanding(): void
    {
        $order = $this->approvedOrder();
        $url = '/purchase-orders/'.$order->id;
        $this->get($url)->assertOk()->assertDontSee('Cancel outstanding quantities');
        $this->deliver($order, 'A', 4, 1);
        $this->get($url)->assertOk()->assertSee('Cancel outstanding quantities')
            ->assertSee('name="receipt_count" value="1"', false)->assertSee('6 pcs to cancel')
            ->assertDontSee('0 pcs to cancel')->assertSee('Budget to release')->assertSee('7.41')
            ->assertSee('Cancel remainder and close order')->assertDontSee('Close purchase order');
        foreach ([Role::Auditor, Role::Approver, Role::SeniorManager] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get($url)
                ->assertOk()->assertSee('6 missing')->assertDontSee('Cancel outstanding quantities')
                ->assertDontSee('cancel-remainder');
        }
        $this->actingAs(User::factory()->create(['role' => Role::Admin]))->get($url)
            ->assertOk()->assertSee('Cancel outstanding quantities')->assertSee('Receive delivery');
        $this->deliver($order, 'B', 6);
        $this->get($url)->assertOk()->assertDontSee('Cancel outstanding quantities')->assertSee('Close purchase order');
    }

    public function test_closed_order_shows_cancellations_separately_from_variance_and_preserves_history(): void
    {
        $order = $this->approvedOrder();
        $this->deliver($order, 'DEL-01', 4);
        $url = '/purchase-orders/'.$order->id;
        $this->patch($url.'/cancel-remainder', ['cancellation_reason' => 'Discontinued <part>', 'receipt_count' => 1])
            ->assertSessionHasNoErrors()->assertRedirect($url);
        $this->actingAs(User::factory()->create(['role' => Role::Auditor]))->get($url)->assertOk()
            ->assertSeeTextInOrder(['Ordered', 'Received', 'Cancelled', 'Outstanding', 'Variance'])
            ->assertSeeTextInOrder(['SKU-Bolt', '10 pcs', '4', '6', '0', '6 missing'])
            ->assertSee('DEL-01')->assertSee('Ledger #')->assertSee('Closed by '.$this->officer->name)
            ->assertSee('Outstanding quantities cancelled')->assertSee('Budget released')->assertSee('7.52')
            ->assertSee('Discontinued <part>')->assertDontSee('Discontinued <part>', false)
            ->assertDontSee('Cancel remainder and close order')->assertDontSee('Close purchase order');
        $this->actingAs(User::factory()->create(['role' => Role::WarehouseStaff]));
        $this->get('/receiving')->assertOk()->assertSee('No approved orders')->assertDontSee('7.52');
        $this->get('/receiving/'.$order->id)->assertNotFound();
    }

    public function test_a_new_delivery_reopens_the_preview_with_current_quantities_before_a_retry(): void
    {
        $order = $this->approvedOrder(false);
        $this->deliver($order, 'A', 4);
        $url = '/purchase-orders/'.$order->id;
        $this->get($url)->assertOk()->assertSee('6 pcs to cancel')->assertDontSee('Budget to release');
        $this->deliver($order, 'B', 1);
        $this->from($url)->patch($url.'/cancel-remainder', $this->reason())
            ->assertSessionHasErrors('receipt_count')->assertRedirect($url);
        // Send the session cookie on the redirect so Laravel restores the flashed errors.
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get($url)->assertOk()->assertSee('Deliveries changed')->assertSee('5 pcs to cancel')
            ->assertSee('name="receipt_count" value="2"', false)->assertSee('Supplier discontinued this part.');
    }
}
