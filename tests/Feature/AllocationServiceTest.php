<?php

namespace Tests\Feature;

use App\Models\Inventory\Batch;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Services\AllocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AllocationServiceTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->product = Product::create([
            'sku' => 'ALC-001',
            'name' => 'Test Product',
            'category' => 'Test',
            'unit_of_measure' => 'pcs',
            'unit_cost' => 10,
            'minimum_stock_level' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->warehouse = Warehouse::create([
            'code' => 'WH-ALC',
            'name' => 'Test Warehouse',
            'is_active' => true,
        ]);

        // Lot, received days ago, expires in days (null = never), quantity.
        $this->makeBatch('NO-EXPIRY', 30, null, 10);
        $this->makeBatch('LATE-EXPIRY', 20, 200, 10);
        $this->makeBatch('EARLY-EXPIRY', 10, 100, 10);
    }

    private function makeBatch(
        string $lot,
        int $receivedDaysAgo,
        ?int $expiresInDays,
        int $quantity,
        string $status = Batch::STATUS_ACTIVE,
    ): void {
        Batch::create([
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'lot_number' => $lot,
            'received_date' => today()->subDays($receivedDaysAgo),
            'expiry_date' => $expiresInDays === null ? null : today()->addDays($expiresInDays),
            'quantity_received' => $quantity,
            'status' => $status,
        ]);
    }

    /** Returns the picks as [lot number => quantity], in picking order. */
    private function picks(int $quantity): array
    {
        $result = [];

        $picks = app(AllocationService::class)
            ->propose($this->product, $this->warehouse->id, $quantity);

        foreach ($picks as $pick) {
            $result[$pick['batch']->lot_number] = (float) $pick['quantity'];
        }

        return $result;
    }

    public function test_fifo_picks_the_oldest_received_batch_first(): void
    {
        $this->assertSame(
            ['NO-EXPIRY' => 10.0, 'LATE-EXPIRY' => 10.0, 'EARLY-EXPIRY' => 5.0],
            $this->picks(25),
        );
    }

    public function test_fefo_picks_the_earliest_expiry_first_and_no_expiry_last(): void
    {
        $this->product->update(['allocation_method' => Product::ALLOCATION_FEFO]);

        $this->assertSame(
            ['EARLY-EXPIRY' => 10.0, 'LATE-EXPIRY' => 10.0, 'NO-EXPIRY' => 5.0],
            $this->picks(25),
        );
    }

    public function test_expired_and_quarantined_batches_are_skipped(): void
    {
        $this->makeBatch('EXPIRED', 60, -1, 50);
        $this->makeBatch('QUARANTINED', 50, 300, 50, Batch::STATUS_QUARANTINED);

        $this->assertSame(['NO-EXPIRY' => 5.0], $this->picks(5));
    }

    public function test_it_refuses_when_usable_batches_are_not_enough(): void
    {
        $this->expectException(ValidationException::class);

        $this->picks(31);
    }
}