<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\Procurement\Budget;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\Receiving;
use App\Models\User;
use Tests\Support\PurchaseOrderTestCase;

class PurchaseOrderFulfillmentTest extends PurchaseOrderTestCase
{
    private PurchaseOrder $order;

    private Budget $budget;

    private User $staff;

    private string $po;

    private string $receive;

    private int $boltLine;

    private int $nutLine;

    protected function setUp(): void
    {
        parent::setUp();
        // These baseline tests exercise the original exact-quantity policy.
        config(['procurement.tolerance_percent' => 0]);
        $this->staff = User::factory()->create(['role' => Role::WarehouseStaff]);
        $this->budget = Budget::create([
            'name' => 'Operations', 'scope_type' => 'department', 'scope_value' => 'Operations',
            'period_start' => today()->subDay(), 'period_end' => today()->addDay(), 'limit_amount' => '100.00',
        ]);
        $this->budget->addSpent('5.00'); // Unrelated purchase that must survive a reversal.
        $this->order = $this->draft(); // 10 bolts and 1 nut, total 12.46.
        $this->po = '/purchase-orders/'.$this->order->id;
        $this->receive = '/receiving/'.$this->order->id;
        $this->boltLine = $this->order->items->firstWhere('product_id', $this->bolt->id)->id;
        $this->nutLine = $this->order->items->firstWhere('product_id', $this->nut->id)->id;
    }

    private function submit(): void
    {
        $this->actingAs($this->officer)->patch($this->po.'/submit', [
            'scope_type' => 'department', 'scope_value' => 'Operations',
        ])->assertSessionHasNoErrors()->assertRedirect($this->po);
    }

    private function approve(): void
    {
        $this->submit();
        $this->actingAs(User::factory()->create(['role' => Role::Approver]))
            ->patch($this->po.'/approve')->assertSessionHasNoErrors()->assertRedirect($this->po);
        $this->assertSame('17.46', $this->budget->refresh()->spent_amount);
        $this->actingAs($this->staff);
    }

    private function delivery(string $note, array $quantities): array
    {
        return ['delivery_reference' => $note, 'quantities' => $quantities];
    }

    private function assertNoDeliveries(): void
    {
        foreach (['receivings', 'receiving_items', 'stock_ledgers', 'stock_balances'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_delivery_in_full_posts_stock_at_saved_prices_and_allows_closure_once(): void
    {
        $this->approve();
        $this->supplier->updateAgreedPrice($this->bolt, '9.0000');
        $this->get('/receiving')->assertOk()->assertSee('PO-'.$this->order->id)->assertDontSee('17.46');
        $this->get($this->receive)->assertOk()->assertSee('SKU-Bolt')->assertDontSee('1.2345')
            ->assertDontSee('Operations')->assertSee('name="quantities['.$this->boltLine.']"', false);
        $data = $this->delivery('DN-71', [$this->boltLine => '10', $this->nutLine => '1']);
        $this->post($this->receive, $data)->assertSessionHasNoErrors()->assertRedirect('/receiving');
        $this->assertSame('received', $this->order->refresh()->status);
        $this->assertFalse($this->order->canReceive());
        $this->assertTrue($this->order->fullyReceived());
        $receipt = Receiving::sole();
        $this->assertTrue($receipt->receiver->is($this->staff));
        $this->assertDatabaseCount('receiving_items', 2);
        $ledger = StockLedger::where('product_id', $this->bolt->id)->sole();
        $this->assertSame('receipt', $ledger->type);
        $this->assertSame('1.2345', $ledger->unit_cost);
        $this->assertSame('receiving', $ledger->reference_type);
        $this->assertSame($receipt->id, $ledger->reference_id);
        $this->assertSame(10, $ledger->quantity);
        $this->assertSame($this->staff->id, $ledger->user_id);
        $this->assertDatabaseHas('stock_balances', [
            'product_id' => $this->bolt->id, 'warehouse_id' => $this->warehouse->id, 'on_hand' => 10,
        ]);
        $this->get('/receiving')->assertOk()->assertSee('No approved orders');
        $this->get($this->receive)->assertNotFound();
        $this->post($this->receive, $data)->assertSessionHasErrors('status');
        $this->actingAs($this->officer)->get($this->po)->assertOk()->assertSee('DN-71')
            ->assertSee('Ledger #'.$ledger->id)->assertSee('Close purchase order')->assertDontSee('Confirm cancellation');
        $this->patch($this->po.'/close')->assertSessionHasNoErrors()->assertRedirect($this->po);
        $this->assertSame('closed', $this->order->refresh()->status);
        $this->assertTrue($this->order->finalizedBy->is($this->officer));
        $this->get($this->po)->assertOk()->assertSee('Closed by')->assertDontSee('Close purchase order');
        $this->patch($this->po.'/close')->assertSessionHasErrors('status');
        $this->patch($this->po.'/cancel', ['cancellation_reason' => 'Late'])->assertSessionHasErrors('status');
        $this->assertDatabaseCount('stock_ledgers', 2);
        $this->assertSame('17.46', $this->budget->refresh()->spent_amount);
    }

    public function test_multiple_partial_deliveries_keep_the_order_open_until_every_line_arrives(): void
    {
        $this->approve();
        foreach ([1 => '3', 2 => '4'] as $i => $qty) {
            $this->post($this->receive, $this->delivery("D-$i", [
                $this->boltLine => $qty, $this->nutLine => '',
            ]))->assertSessionHasNoErrors()->assertRedirect('/receiving');
            $this->assertSame('partially_received', $this->order->refresh()->status);
        }
        $this->assertSame(3, $this->order->items->find($this->boltLine)->outstandingQuantity());
        $this->get($this->receive)->assertOk()->assertSee('max="3"', false);
        $this->actingAs($this->officer)->get($this->po)->assertOk()->assertSee('D-1')->assertSee('D-2')
            ->assertDontSee('Close purchase order')->assertDontSee('Confirm cancellation');
        $this->patch($this->po.'/close')->assertSessionHasErrors('status');
        $this->patch($this->po.'/cancel', ['cancellation_reason' => 'No'])->assertSessionHasErrors('status');
        $this->actingAs($this->staff)->post($this->receive, $this->delivery('D-3', [$this->boltLine => '4']))
            ->assertSessionHasErrors('quantities');
        $this->assertSame('7.0000', StockBalance::sole()->on_hand);
        $this->post($this->receive, $this->delivery('D-3', [$this->boltLine => '3', $this->nutLine => '1']))
            ->assertSessionHasNoErrors();
        $this->assertSame('received', $this->order->refresh()->status);
        $this->assertSame(0, $this->order->items->find($this->boltLine)->outstandingQuantity());
        $this->assertDatabaseCount('receivings', 3);
        $this->assertDatabaseCount('stock_ledgers', 4);
        $this->assertSame('17.46', $this->budget->refresh()->spent_amount);
    }

    public function test_duplicate_delivery_note_never_posts_stock_twice(): void
    {
        $this->approve();
        $this->post($this->receive, $this->delivery('dn-21', [$this->boltLine => 2]))->assertSessionHasNoErrors();
        $this->post($this->receive, $this->delivery(' DN-21 ', [$this->boltLine => 2]))->assertSessionHasErrors('delivery_reference');
        $this->assertSame('2.0000', StockBalance::sole()->on_hand);
        $this->assertDatabaseCount('receivings', 1);
        $this->assertDatabaseCount('stock_ledgers', 1);
    }

    public function test_draft_submitted_and_rejected_orders_cannot_receive_goods(): void
    {
        $data = $this->delivery('DN-5', [$this->nutLine => 1]);
        $this->actingAs($this->staff)->get($this->receive)->assertNotFound();
        $this->post($this->receive, $data)->assertSessionHasErrors('status');
        $this->submit();
        $this->actingAs($this->staff)->post($this->receive, $data)->assertSessionHasErrors('status');
        $this->actingAs(User::factory()->create(['role' => Role::Approver]))
            ->patch($this->po.'/reject', ['rejection_reason' => 'Wrong specification'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->order->refresh()->status);
        $this->actingAs($this->staff)->post($this->receive, $data)->assertSessionHasErrors('status');
        $this->assertNoDeliveries();
    }

    public function test_invalid_quantities_foreign_lines_and_inactive_warehouses_fail_without_side_effects(): void
    {
        $this->approve();
        foreach (['0', '-1', '0.2', '1e2'] as $bad) {
            $this->post($this->receive, $this->delivery('D', [$this->boltLine => $bad]))
                ->assertSessionHasErrors('quantities.'.$this->boltLine);
        }
        foreach ([[], [$this->boltLine => ''], [999999 => '1'], [$this->boltLine => 2, $this->nutLine => 2]] as $bad) {
            $this->post($this->receive, $this->delivery('D', $bad))->assertSessionHasErrors('quantities');
        }
        $this->post($this->receive, $this->delivery('', [$this->nutLine => 1]))->assertSessionHasErrors('delivery_reference');
        $this->warehouse->update(['is_active' => false]);
        $this->post($this->receive, $this->delivery('D', [$this->nutLine => 1]))->assertSessionHasErrors('warehouse');
        $this->assertSame('approved', $this->order->refresh()->status);
        $this->assertNoDeliveries();
    }

    public function test_failure_on_second_stock_post_rolls_back_the_delivery(): void
    {
        $this->approve();
        StockLedger::creating(function (StockLedger $entry) {
            if ($entry->product_id === $this->nut->id) {
                throw new \RuntimeException('Second stock post failed.');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->post($this->receive, $this->delivery('DN-4', [$this->boltLine => 3, $this->nutLine => 1]));
            $this->fail('Expected a ledger posting failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Second stock post failed.', $error->getMessage());
        }

        $this->assertNoDeliveries();
        $this->assertSame('approved', $this->order->refresh()->status);
    }

    public function test_failed_balance_write_rolls_back_the_stock_entry_and_receipt(): void
    {
        $this->approve();
        StockBalance::updating(fn () => false);
        $this->withoutExceptionHandling();
        try {
            $this->post($this->receive, $this->delivery('DN-18', [$this->boltLine => 2]));
            $this->fail('Expected a balance write failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('The stock balance update failed.', $error->getMessage());
        }
        $this->assertNoDeliveries();
        $this->assertSame('approved', $this->order->refresh()->status);
    }

    public function test_a_status_alone_cannot_replace_an_approval_or_a_receipt(): void
    {
        $this->order->status = 'approved';
        $this->order->save();
        $this->actingAs($this->staff)->get($this->receive)->assertNotFound();
        $this->post($this->receive, $this->delivery('DN-19', [$this->boltLine => 2]))->assertSessionHasErrors('status');
        $this->order->status = 'received';
        $this->order->save();
        $this->actingAs($this->officer)->patch($this->po.'/close')->assertSessionHasErrors('status');
        $this->assertNoDeliveries();
    }

    public function test_draft_cancellation_requires_a_reason_and_changes_no_budget(): void
    {
        $this->patch($this->po.'/cancel', ['cancellation_reason' => '  '])->assertSessionHasErrors('cancellation_reason');
        $this->assertTrue($this->order->refresh()->isDraft());
        $this->patch($this->po.'/cancel', ['cancellation_reason' => 'Duplicate request'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $this->order->refresh()->status);
        $this->get($this->po)->assertOk()->assertSee('Duplicate request')->assertSee('Cancelled by');
        $this->assertSame('5.00', $this->budget->refresh()->spent_amount);
    }

    public function test_submitted_order_can_be_withdrawn_before_approval(): void
    {
        $this->submit();
        $this->patch($this->po.'/cancel', ['cancellation_reason' => 'Supplier unavailable'])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create(['role' => Role::Approver]))
            ->patch($this->po.'/approve')->assertSessionHasErrors('status');
        $this->assertSame('cancelled', $this->order->refresh()->status);
        $this->assertSame('5.00', $this->budget->refresh()->spent_amount);
    }

    public function test_approved_cancellation_restores_only_the_original_charge_once(): void
    {
        $this->approve();
        $this->budget->deactivate();
        $reason = ['cancellation_reason' => 'Supplier cancelled delivery'];
        $this->actingAs($this->officer)->patch($this->po.'/cancel', $reason)->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $this->order->refresh()->status);
        $this->assertNotNull($this->order->finalized_at);
        $this->assertTrue($this->order->finalizedBy->is($this->officer));
        $this->patch($this->po.'/cancel', $reason)->assertSessionHasErrors('status');
        $this->actingAs($this->staff)->post($this->receive, $this->delivery('DN', [$this->nutLine => 1]))
            ->assertSessionHasErrors('status');
        $this->assertSame('5.00', $this->budget->refresh()->spent_amount);
        $this->assertNoDeliveries();
    }

    public function test_failed_cancellation_does_not_reverse_budget_spending(): void
    {
        $this->approve();
        PurchaseOrder::updating(fn () => false);
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->officer)->patch($this->po.'/cancel', ['cancellation_reason' => 'Duplicate']);
            $this->fail('Expected a failed save.');
        } catch (\RuntimeException $e) {
            $this->assertSame('The order could not be finalized.', $e->getMessage());
        }
        $this->assertSame('approved', $this->order->refresh()->status);
        $this->assertSame('17.46', $this->budget->refresh()->spent_amount);
    }

    public function test_warehouse_and_procurement_permissions_are_enforced_on_direct_requests(): void
    {
        $this->approve();
        foreach ([Role::Approver, Role::SeniorManager, Role::Auditor, Role::WarehouseStaff, Role::ProcurementOfficer] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            if ($role !== Role::WarehouseStaff) {
                $this->get('/receiving')->assertForbidden();
                $this->post($this->receive, $this->delivery('DN', [$this->nutLine => 1]))->assertForbidden();
            }
            if ($role !== Role::ProcurementOfficer) {
                $this->patch($this->po.'/close')->assertForbidden();
                $this->patch($this->po.'/cancel', ['cancellation_reason' => 'Denied'])->assertForbidden();
            }
        }
        $this->assertNoDeliveries();
        $this->actingAs(User::factory()->create(['role' => Role::Admin]));
        $this->get($this->po)->assertOk()->assertSee('Receive delivery');
        $this->post($this->receive, $this->delivery('DN', [$this->nutLine => 1]))->assertSessionHasNoErrors();
        $this->assertSame('partially_received', $this->order->refresh()->status);
    }
}
