<?php

namespace Tests\Feature;

use App\Models\Control\Adjustment;
use App\Models\Control\Stocktake;
use App\Models\Inventory\Batch;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\AdjustmentService;
use App\Services\LedgerService;
use App\Services\StocktakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdjustmentServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $approver;

    private Product $product;

    private Warehouse $warehouse;

    private Batch $batch;

    private AdjustmentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(AdjustmentService::class);
        $this->staff = User::factory()->create();
        $this->approver = User::factory()->create();

        $this->product = Product::create([
            'sku' => 'ADJ-001',
            'name' => 'Adjust Product',
            'category' => 'Test',
            'unit_of_measure' => 'pcs',
            'unit_cost' => 10,
            'minimum_stock_level' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->warehouse = Warehouse::create([
            'code' => 'WH-ADJ',
            'name' => 'Adjust Warehouse',
            'is_active' => true,
        ]);

        // 30 in stock: 20 in a batch and 10 without one.
        app(LedgerService::class)->post(
            productId: $this->product->id,
            warehouseId: $this->warehouse->id,
            type: StockLedger::TYPE_RECEIPT,
            quantity: 30,
            referenceType: null,
            referenceId: null,
            userId: $this->staff->id,
        );

        $this->batch = Batch::create([
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'lot_number' => 'LOT-ADJ',
            'received_date' => today(),
            'quantity_received' => 20,
            'status' => Batch::STATUS_ACTIVE,
        ]);
    }

    /** A completed count. The system expects 20 in the batch and 10 outside it. */
    private function countedStocktake(int $inBatch, int $outside): Stocktake
    {
        $stocktakes = app(StocktakeService::class);
        $stocktake = $stocktakes->start($this->warehouse->id, null, $this->staff->id);
        [$batchLine, $otherLine] = $stocktake->lines()->orderBy('id')->pluck('id')->all();

        $stocktakes->saveCounts($stocktake, [$batchLine => $inBatch, $otherLine => $outside]);

        return $stocktakes->complete($stocktake, $this->staff->id);
    }

    private function submit(Stocktake $stocktake): Adjustment
    {
        $reasons = $stocktake->lines()->pluck('id')->mapWithKeys(fn ($id) => [$id => 'Damaged']);

        return $this->service->submit($stocktake, $reasons->all(), $this->staff->id);
    }

    private function assertStock(int $onHand, float $inBatch): void
    {
        $this->assertSame($onHand, StockLedger::stockOnHand($this->product->id, $this->warehouse->id));
        $this->assertSame($inBatch, (float) $this->batch->fresh()->quantity_remaining);
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
        } catch (ValidationException) {
            return;
        }

        $this->fail('This should have been refused.');
    }

    public function test_submitting_does_not_change_stock(): void
    {
        $adjustment = $this->submit($this->countedStocktake(18, 10));

        $this->assertTrue($adjustment->isPending());
        $this->assertSame(-2.0, (float) $adjustment->lines()->sole()->quantity);
        $this->assertStock(30, 20.0);
    }

    public function test_every_difference_needs_a_reason(): void
    {
        $stocktake = $this->countedStocktake(18, 10);

        $this->assertRefused(fn () => $this->service->submit($stocktake, [], $this->staff->id));
        $this->assertSame(0, Adjustment::count());
    }

    public function test_the_same_count_cannot_be_submitted_twice(): void
    {
        $stocktake = $this->countedStocktake(18, 10);
        $this->submit($stocktake);

        $this->assertRefused(fn () => $this->submit($stocktake));
        $this->assertSame(1, Adjustment::count());
    }

    public function test_approval_corrects_the_batch_and_posts_a_ledger_entry(): void
    {
        $adjustment = $this->submit($this->countedStocktake(18, 10));

        $approved = $this->service->approve($adjustment, $this->approver->id);

        $entry = $adjustment->lines()->sole()->stockLedger;
        $this->assertSame(Adjustment::STATUS_APPROVED, $approved->status);
        $this->assertSame(StockLedger::TYPE_ADJUSTMENT, $entry->type);
        $this->assertSame(-2, $entry->quantity);
        $this->assertStock(28, 18.0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'adjustment_approved']);
    }

    public function test_nobody_can_approve_their_own_request(): void
    {
        $adjustment = $this->submit($this->countedStocktake(18, 10));

        $this->assertRefused(fn () => $this->service->approve($adjustment, $this->staff->id));
        $this->assertTrue($adjustment->fresh()->isPending());
        $this->assertStock(30, 20.0);
    }

    public function test_rejection_changes_nothing_and_allows_a_new_request(): void
    {
        $stocktake = $this->countedStocktake(18, 10);
        $this->service->reject($this->submit($stocktake), $this->approver->id, 'Please check again');

        $this->assertStock(30, 20.0);
        $this->assertTrue($this->submit($stocktake)->isPending());
    }

    public function test_approval_is_refused_when_the_batch_was_used_after_the_count(): void
    {
        $adjustment = $this->submit($this->countedStocktake(18, 10));
        $this->batch->quantity_remaining = '1.0000';
        $this->batch->save();

        $this->assertRefused(fn () => $this->service->approve($adjustment, $this->approver->id));
        $this->assertTrue($adjustment->fresh()->isPending());
        $this->assertStock(30, 1.0);
    }

    public function test_a_wrong_batch_is_corrected_even_when_the_total_was_right(): void
    {
        $adjustment = $this->submit($this->countedStocktake(18, 12));

        $this->service->approve($adjustment, $this->approver->id);

        $this->assertStock(30, 18.0);
        $this->assertSame(1, StockLedger::count());
    }

    public function test_reversing_the_ledger_entry_also_restores_the_batch(): void
    {
        $adjustment = $this->submit($this->countedStocktake(18, 10));
        $this->service->approve($adjustment, $this->approver->id);
        $entry = $adjustment->lines()->sole()->stockLedger;

        app(LedgerService::class)->reverse($entry->id, $this->approver->id);

        $this->assertStock(30, 20.0);
    }
}