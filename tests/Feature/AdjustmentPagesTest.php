<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Control\Adjustment;
use App\Models\Control\Stocktake;
use App\Models\Inventory\Batch;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\StocktakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdjustmentPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $approver;

    private Product $product;

    private Warehouse $warehouse;

    /** A completed count with one difference: the batch has 18 instead of 20. */
    private Stocktake $stocktake;

    private int $lineId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->staff = User::factory()->create(['role' => Role::WarehouseStaff]);
        $this->approver = User::factory()->create(['role' => Role::Approver]);

        $this->product = Product::create([
            'sku' => 'ADJ-PAGE',
            'name' => 'Adjust Page Product',
            'category' => 'Test',
            'unit_of_measure' => 'pcs',
            'unit_cost' => 10,
            'minimum_stock_level' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->warehouse = Warehouse::create([
            'code' => 'WH-APG',
            'name' => 'Adjust Page Warehouse',
            'is_active' => true,
        ]);

        app(LedgerService::class)->post(
            productId: $this->product->id,
            warehouseId: $this->warehouse->id,
            type: StockLedger::TYPE_RECEIPT,
            quantity: 20,
            referenceType: null,
            referenceId: null,
            userId: $this->staff->id,
        );

        Batch::create([
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'lot_number' => 'LOT-APG',
            'received_date' => today(),
            'quantity_received' => 20,
            'status' => Batch::STATUS_ACTIVE,
        ]);

        $stocktakes = app(StocktakeService::class);
        $open = $stocktakes->start($this->warehouse->id, null, $this->staff->id);
        $this->lineId = $open->lines()->sole()->id;
        $stocktakes->saveCounts($open, [$this->lineId => 18]);
        $this->stocktake = $stocktakes->complete($open, $this->staff->id);
    }

    private function submitAs(User $user): Adjustment
    {
        $this->actingAs($user)
            ->post(route('adjustments.store', $this->stocktake), ['reasons' => [$this->lineId => 'Two were damaged']])
            ->assertSessionHasNoErrors();

        return Adjustment::latest('id')->firstOrFail();
    }

    private function onHand(): int
    {
        return StockLedger::stockOnHand($this->product->id, $this->warehouse->id);
    }

    public function test_a_completed_count_leads_to_the_reasons_form(): void
    {
        $this->actingAs($this->staff)
            ->get(route('stocktakes.show', $this->stocktake))
            ->assertOk()
            ->assertSee('Resolve differences');

        $this->get(route('adjustments.create', $this->stocktake))
            ->assertOk()
            ->assertSee('LOT-APG')
            ->assertSee('Send for approval');
    }

    public function test_staff_submit_and_an_approver_approves(): void
    {
        $adjustment = $this->submitAs($this->staff);
        $this->assertSame(20, $this->onHand());

        $this->actingAs($this->approver)->get(route('adjustments.index'))->assertOk()->assertSee('Pending');
        $this->get(route('adjustments.show', $adjustment))
            ->assertOk()
            ->assertSee('Two were damaged')
            ->assertSee('Approve and correct stock');

        $this->patch(route('adjustments.approve', $adjustment))->assertSessionHasNoErrors();

        $this->assertSame(18, $this->onHand());
        $this->get(route('adjustments.show', $adjustment))
            ->assertOk()
            ->assertSee('Approved')
            ->assertDontSee('Approve and correct stock');
    }

    public function test_rejecting_needs_a_note_and_changes_no_stock(): void
    {
        $adjustment = $this->submitAs($this->staff);
        $url = route('adjustments.reject', $adjustment);

        $this->actingAs($this->approver)->patch($url)->assertSessionHasErrors('note');
        $this->assertTrue($adjustment->fresh()->isPending());

        $this->patch($url, ['note' => 'Please count again'])->assertSessionHasNoErrors();
        $this->assertSame(Adjustment::STATUS_REJECTED, $adjustment->fresh()->status);
        $this->assertSame(20, $this->onHand());
    }

    public function test_an_admin_cannot_approve_their_own_request(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $adjustment = $this->submitAs($admin);

        $this->get(route('adjustments.show', $adjustment))->assertOk()->assertDontSee('Approve and correct stock');
        $this->patch(route('adjustments.approve', $adjustment))->assertSessionHasErrors('adjustment');

        $this->assertSame(20, $this->onHand());
    }

    public function test_each_role_can_only_do_its_own_part(): void
    {
        $adjustment = $this->submitAs($this->staff);

        $this->actingAs($this->staff)->patch(route('adjustments.approve', $adjustment))->assertForbidden();
        $this->actingAs($this->approver)->get(route('adjustments.create', $this->stocktake))->assertForbidden();

        $auditor = User::factory()->create(['role' => Role::Auditor]);
        $this->actingAs($auditor)->get(route('adjustments.show', $adjustment))->assertOk();
        $this->actingAs($auditor)->patch(route('adjustments.approve', $adjustment))->assertForbidden();
        $this->actingAs($auditor)->patch(route('adjustments.reject', $adjustment))->assertForbidden();
    }

    public function test_an_open_count_cannot_be_resolved_yet(): void
    {
        $open = app(StocktakeService::class)->start($this->warehouse->id, null, $this->staff->id);

        $this->actingAs($this->staff)
            ->get(route('adjustments.create', $open))
            ->assertRedirect(route('stocktakes.show', $open))
            ->assertSessionHasErrors('adjustment');
    }
    public function test_counts_and_adjustments_have_a_document_number_in_the_audit_log(): void
    {
        $adjustment = $this->submitAs($this->staff);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'stocktake_completed',
            'document_ref' => "COUNT-{$this->stocktake->id}",
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'adjustment_submitted',
            'document_ref' => "ADJ-{$adjustment->id}",
        ]);
    }

    public function test_opening_the_batches_page_updates_an_expired_batch(): void
    {
        $batch = Batch::sole();
        $batch->update(['expiry_date' => today()->subDay()]);
        $this->assertSame(Batch::STATUS_ACTIVE, $batch->fresh()->status);

        $this->actingAs($this->staff)->get(route('batches.index'))->assertOk();

        $this->assertSame(Batch::STATUS_EXPIRED, $batch->fresh()->status);
    }
}