<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\Batch;
use App\Models\Inventory\StockLedger;
use App\Models\Procurement\Budget;
use App\Models\Procurement\Inspection;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use App\Services\LedgerService;
use Tests\Support\PurchaseOrderTestCase;

/** Feature 15: the lot number and expiry date are recorded at receiving. */
class BatchAtReceivingTest extends PurchaseOrderTestCase
{
    private PurchaseOrder $order;

    private User $staff;

    private int $line;

    private string $expiry;

    /** An approved order for 10 units, opened by warehouse staff. */
    protected function setUp(): void
    {
        parent::setUp();

        config(['procurement.tolerance_percent' => 0]);
        $this->expiry = today()->addYear()->format('Y-m-d');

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

    private function deliver(string $note, ?int $accepted, ?string $lot, ?string $expiry, ?int $held = null)
    {
        return $this->post('/receiving/'.$this->order->id, [
            'delivery_reference' => $note,
            'quantities' => [$this->line => $accepted],
            'quarantined' => [$this->line => $held],
            'reasons' => [$this->line => $held ? 'Dented' : null],
            'lots' => [$this->line => $lot],
            'expiries' => [$this->line => $expiry],
        ]);
    }

    public function test_the_receiving_page_asks_for_the_lot_and_expiry(): void
    {
        $this->get('/receiving/'.$this->order->id)
            ->assertOk()
            ->assertSee("lots[{$this->line}]", false)
            ->assertSee("expiries[{$this->line}]", false);
    }

    public function test_receiving_with_a_lot_number_creates_the_batch(): void
    {
        $this->deliver('D-1', 6, 'LOT-A', $this->expiry)->assertSessionHasNoErrors();

        $batch = Batch::sole();
        $this->assertSame('LOT-A', $batch->lot_number);
        $this->assertSame($this->bolt->id, $batch->product_id);
        $this->assertSame($this->expiry, $batch->expiry_date->format('Y-m-d'));
        $this->assertSame(6.0, (float) $batch->quantity_received);
        $this->assertSame(6.0, (float) $batch->quantity_remaining);
        $this->assertSame(Batch::STATUS_ACTIVE, $batch->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'batch_recorded',
            'document_ref' => "PO-{$this->order->id}",
        ]);
    }

    public function test_the_same_lot_in_a_second_delivery_adds_to_the_batch(): void
    {
        $this->deliver('D-1', 6, 'LOT-A', $this->expiry)->assertSessionHasNoErrors();
        $this->deliver('D-2', 4, 'LOT-A', $this->expiry)->assertSessionHasNoErrors();

        $this->assertSame(10.0, (float) Batch::sole()->quantity_received);
        $this->assertSame(10.0, (float) Batch::sole()->quantity_remaining);
    }

    public function test_the_same_lot_with_another_expiry_date_is_refused(): void
    {
        $this->deliver('D-1', 6, 'LOT-A', $this->expiry)->assertSessionHasNoErrors();
        $this->deliver('D-2', 4, 'LOT-A', today()->addYears(2)->format('Y-m-d'))->assertSessionHasErrors('lots');

        // Nothing from the refused delivery is saved.
        $this->assertSame(6.0, (float) Batch::sole()->quantity_received);
        $this->assertSame(6, StockLedger::sole()->quantity);
    }

    public function test_quarantined_units_become_a_batch_only_when_released(): void
    {
        $this->deliver('D-1', null, 'LOT-Q', $this->expiry, 4)->assertSessionHasNoErrors();
        $this->assertSame(0, Batch::count());

        $this->patch('/inspections/'.Inspection::sole()->id.'/resolve', [
            'release_quantity' => 3, 'resolution_note' => 'Checked again',
        ])->assertSessionHasNoErrors();

        $batch = Batch::sole();
        $this->assertSame('LOT-Q', $batch->lot_number);
        $this->assertSame($this->expiry, $batch->expiry_date->format('Y-m-d'));
        $this->assertSame(3.0, (float) $batch->quantity_remaining);
    }

    public function test_receiving_without_a_lot_number_still_works(): void
    {
        $this->deliver('D-1', 6, null, null)->assertSessionHasNoErrors();

        $this->assertSame(0, Batch::count());
        $this->assertSame(6, StockLedger::sole()->quantity);
    }

    public function test_a_missing_lot_or_a_past_expiry_date_is_refused(): void
    {
        $this->deliver('D-1', 6, null, $this->expiry)->assertSessionHasErrors("lots.{$this->line}");
        $this->deliver('D-1', 6, 'LOT-A', today()->subDay()->format('Y-m-d'))->assertSessionHasErrors("expiries.{$this->line}");

        $this->assertSame(0, Batch::count());
        $this->assertSame(0, StockLedger::count());
    }

    public function test_reversing_the_receipt_takes_the_units_out_of_the_batch(): void
    {
        $this->deliver('D-1', 6, 'LOT-A', $this->expiry)->assertSessionHasNoErrors();

        app(LedgerService::class)->reverse(StockLedger::sole()->id, $this->staff->id);

        $this->assertSame(0.0, (float) Batch::sole()->quantity_remaining);
    }
}