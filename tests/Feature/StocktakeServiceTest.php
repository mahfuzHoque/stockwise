<?php

namespace Tests\Feature;

use App\Models\Control\Stocktake;
use App\Models\Inventory\Batch;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Location;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\StocktakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StocktakeServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Product $product;

    private Warehouse $warehouse;

    private Location $location;

    private StocktakeService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(StocktakeService::class);
        $this->user = User::factory()->create();

        $this->product = Product::create([
            'sku' => 'CNT-001',
            'name' => 'Count Product',
            'category' => 'Test',
            'unit_of_measure' => 'pcs',
            'unit_cost' => 10,
            'minimum_stock_level' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->warehouse = Warehouse::create([
            'code' => 'WH-CNT',
            'name' => 'Count Warehouse',
            'is_active' => true,
        ]);

        $this->location = Location::create([
            'warehouse_id' => $this->warehouse->id,
            'zone' => 'A',
            'rack' => '1',
            'bin' => '1',
        ]);

        // 50 in stock: 30 unassigned and 20 in the location. 40 are in a batch.
        $this->receive(30);
        $this->receive(20, $this->location->id);

        Batch::create([
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'lot_number' => 'LOT-CNT',
            'received_date' => today(),
            'quantity_received' => 40,
            'status' => Batch::STATUS_ACTIVE,
        ]);
    }

    private function receive(int $quantity, ?int $locationId = null): void
    {
        app(LedgerService::class)->post(
            productId: $this->product->id,
            warehouseId: $this->warehouse->id,
            type: StockLedger::TYPE_RECEIPT,
            quantity: $quantity,
            referenceType: null,
            referenceId: null,
            userId: $this->user->id,
            locationId: $locationId,
        );
    }

    private function startCount(?int $locationId = null): Stocktake
    {
        return $this->service->start($this->warehouse->id, $locationId, $this->user->id);
    }

    /** The system quantities on the sheet, in order. */
    private function systemQuantities(Stocktake $stocktake): array
    {
        return $stocktake->lines()->orderBy('id')->get()
            ->map(fn ($line) => (float) $line->system_quantity)
            ->all();
    }

    public function test_a_warehouse_count_has_a_line_per_batch_and_one_without_batch(): void
    {
        $stocktake = $this->startCount();

        $this->assertTrue($stocktake->isOpen());
        $this->assertSame([40.0, 10.0], $this->systemQuantities($stocktake));
        $this->assertNotNull($stocktake->lines()->orderBy('id')->first()->batch_id);
    }

    public function test_a_location_count_has_one_line_per_product(): void
    {
        $this->assertSame([20.0], $this->systemQuantities($this->startCount($this->location->id)));
    }

    public function test_the_system_quantity_stays_frozen_when_stock_moves(): void
    {
        $stocktake = $this->startCount();

        $this->receive(25);

        $this->assertSame([40.0, 10.0], $this->systemQuantities($stocktake));
    }

    public function test_completing_records_the_differences_but_does_not_change_stock(): void
    {
        $stocktake = $this->startCount();
        [$batchLine, $otherLine] = $stocktake->lines()->orderBy('id')->get()->all();

        $this->service->saveCounts($stocktake, [$batchLine->id => 38, $otherLine->id => 10]);
        $completed = $this->service->complete($stocktake, $this->user->id);

        $this->assertFalse($completed->isOpen());
        $this->assertSame(-2.0, $batchLine->fresh()->variance());
        $this->assertSame(0.0, $otherLine->fresh()->variance());
        $this->assertSame(50, StockLedger::stockOnHand($this->product->id, $this->warehouse->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'stocktake_completed']);
    }

    public function test_a_count_with_an_empty_line_cannot_be_completed(): void
    {
        $stocktake = $this->startCount();
        $first = $stocktake->lines()->orderBy('id')->first();
        $this->service->saveCounts($stocktake, [$first->id => 40]);

        try {
            $this->service->complete($stocktake, $this->user->id);
            $this->fail('An unfinished count should be refused.');
        } catch (ValidationException) {
            $this->assertTrue($stocktake->fresh()->isOpen());
        }
    }

    public function test_a_completed_count_cannot_be_changed(): void
    {
        $stocktake = $this->startCount($this->location->id);
        $line = $stocktake->lines()->first();
        $this->service->saveCounts($stocktake, [$line->id => 20]);
        $this->service->complete($stocktake, $this->user->id);

        try {
            $this->service->saveCounts($stocktake, [$line->id => 5]);
            $this->fail('A completed count should be locked.');
        } catch (ValidationException) {
            $this->assertSame(20.0, (float) $line->fresh()->counted_quantity);
        }
    }

    public function test_only_one_count_can_be_open_in_the_same_place(): void
    {
        $this->startCount();

        try {
            $this->startCount();
            $this->fail('A second open count should be refused.');
        } catch (ValidationException) {
            $this->assertSame(1, Stocktake::count());
        }
    }
}
