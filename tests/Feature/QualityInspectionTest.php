<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Control\AuditLog;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\Procurement\Budget;
use App\Models\Procurement\Inspection;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use Tests\Support\PurchaseOrderTestCase;

class QualityInspectionTest extends PurchaseOrderTestCase
{
    private PurchaseOrder $order;

    private User $staff;

    private int $line;

    protected function setUp(): void
    {
        parent::setUp();
        config(['procurement.tolerance_percent' => 0]);
        Budget::create([
            'name' => 'Operations', 'scope_type' => 'department', 'scope_value' => 'Operations',
            'period_start' => today()->subDay(), 'period_end' => today()->addDay(), 'limit_amount' => 100,
        ]);
        $this->post('/purchase-orders', ['quantities' => [$this->bolt->id => 10]] + $this->data())->assertSessionHasNoErrors();
        $this->order = PurchaseOrder::sole();
        $this->line = $this->order->items->sole()->id;
        $this->patch("/purchase-orders/{$this->order->id}/submit", ['scope_type' => 'department', 'scope_value' => 'Operations']);
        $this->actingAs(User::factory()->create(['role' => Role::Approver]))
            ->patch("/purchase-orders/{$this->order->id}/approve")->assertSessionHasNoErrors();
        $this->staff = User::factory()->create(['role' => Role::WarehouseStaff]);
        $this->actingAs($this->staff);
    }

    private function deliver(string $note, ?int $accepted, ?int $rejected = null, ?int $held = null, ?string $reason = 'Dented')
    {
        return $this->post('/receiving/'.$this->order->id, [
            'delivery_reference' => $note,
            'quantities' => [$this->line => $accepted],
            'rejected' => [$this->line => $rejected],
            'quarantined' => [$this->line => $held],
            'reasons' => [$this->line => $reason],
        ]);
    }

    private function resolve(int $release)
    {
        return $this->patch('/inspections/'.Inspection::pending()->sole()->id.'/resolve', [
            'release_quantity' => $release, 'resolution_note' => 'Checked again',
        ]);
    }

    private function onHand(): string
    {
        return StockBalance::where('product_id', $this->bolt->id)->value('on_hand') ?? '0.0000';
    }

    public function test_only_accepted_units_reach_stock(): void
    {
        $this->deliver('D-1', 6, 1, 3)->assertSessionHasNoErrors();

        $this->assertSame('6.0000', $this->onHand());
        $this->assertSame(6, StockLedger::sole()->quantity);
        $this->assertSame([6, 1, 3], array_values(Inspection::sole()->only(['accepted_quantity', 'rejected_quantity', 'quarantined_quantity'])));
        $this->assertSame('partially_received', $this->order->refresh()->status);
        // 10 ordered, 6 accepted and 3 held: the supplier may still send only 1.
        $this->assertSame(1, $this->order->items->sole()->remainingAllowance(0));
        $this->deliver('D-2', 2)->assertSessionHasErrors('quantities');
        $this->assertTrue(AuditLog::where('action', 'inspected')->exists());
    }

    public function test_releasing_part_of_the_quarantine_posts_stock_once_and_rejects_the_rest(): void
    {
        $this->deliver('D-1', 6, null, 4);
        $this->get('/inspections')->assertOk()->assertSee('Dented')->assertSee('Save decision');
        $id = Inspection::sole()->id;
        $this->resolve(5)->assertSessionHasErrors('release_quantity');
        $this->resolve(3)->assertSessionHasNoErrors();

        $this->assertSame('9.0000', $this->onHand());
        $this->assertSame([6, 3], StockLedger::orderBy('id')->pluck('quantity')->all());
        $this->assertSame(1, Inspection::sole()->totalRejected());
        $this->patch("/inspections/{$id}/resolve", ['release_quantity' => 1, 'resolution_note' => 'Again'])
            ->assertSessionHasErrors('release_quantity');
        $this->assertSame('9.0000', $this->onHand());

        // The rejected unit is still owed, and its replacement completes the order.
        $this->deliver('D-2', 1)->assertSessionHasNoErrors();
        $this->assertSame('received', $this->order->refresh()->status);
        $this->actingAs($this->officer)->get("/purchase-orders/{$this->order->id}")->assertOk()
            ->assertSee('4 quarantined')->assertSee('Close purchase order');
    }

    public function test_a_fully_rejected_delivery_adds_no_stock_and_the_remainder_can_be_cancelled(): void
    {
        $this->deliver('D-1', null, 10)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stock_ledgers', 0);
        $this->assertSame('partially_received', $this->order->refresh()->status);

        $this->actingAs($this->officer)->patch("/purchase-orders/{$this->order->id}/cancel-remainder", [
            'cancellation_reason' => 'All damaged', 'receipt_count' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->order->refresh()->status);
        $this->assertSame('0.00', Budget::sole()->spent_amount);
    }

    public function test_an_order_cannot_be_finished_while_units_are_in_quarantine(): void
    {
        $this->deliver('D-1', 6, null, 4);
        $this->actingAs($this->officer)->patch("/purchase-orders/{$this->order->id}/cancel-remainder", [
            'cancellation_reason' => 'Late', 'receipt_count' => 1,
        ])->assertSessionHasErrors('status');
        $this->get("/purchase-orders/{$this->order->id}")->assertOk()->assertSee('Some units are in quarantine');
    }

    public function test_a_reason_and_at_least_one_unit_are_required(): void
    {
        $this->deliver('D-1', 5, 1, null, null)->assertSessionHasErrors("reasons.{$this->line}");
        $this->deliver('D-1', null)->assertSessionHasErrors('quantities');
        $this->deliver('D-1', 5, -1)->assertSessionHasErrors("rejected.{$this->line}");
        $this->deliver('qc-1', 5)->assertSessionHasErrors('delivery_reference');
        $this->assertDatabaseCount('receivings', 0);
        $this->assertDatabaseCount('inspections', 0);
        $this->assertDatabaseCount('stock_ledgers', 0);
    }

    public function test_only_warehouse_staff_and_admin_can_decide(): void
    {
        $this->deliver('D-1', 6, null, 4);
        foreach ([Role::ProcurementOfficer, Role::Approver, Role::SeniorManager, Role::Auditor] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get('/inspections')->assertOk()->assertDontSee('Save decision');
            $this->resolve(4)->assertForbidden();
        }
        $this->assertSame('6.0000', $this->onHand());
        $this->actingAs(User::factory()->create(['role' => Role::Admin]));
        $this->resolve(4)->assertSessionHasNoErrors();
        $this->assertSame('10.0000', $this->onHand());
    }
}
