<?php

namespace Tests\Feature;

use App\Models\Inventory\Batch;
use App\Models\Inventory\BatchAllocation;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\AllocationService;
use App\Services\LedgerService;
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
    
    private function addStock(int $quantity, User $user): void
    {
        app(LedgerService::class)->post(
            productId: $this->product->id,
            warehouseId: $this->warehouse->id,
            type: StockLedger::TYPE_RECEIPT,
            quantity: $quantity,
            referenceType: null,
            referenceId: null,
            userId: $user->id,
        );
    }

    private function previewCode(int $quantity): string
    {
        $service = app(AllocationService::class);

        return $service->fingerprint(
            $service->propose($this->product, $this->warehouse->id, $quantity)
        );
    }

    private function issue(int $quantity, User $user, string $code): StockLedger
    {
        return app(AllocationService::class)
            ->issue($this->product, $this->warehouse->id, $quantity, $user->id, $code);
    }

    private function remaining(string $lot): float
    {
        return (float) Batch::where('lot_number', $lot)->firstOrFail()->quantity_remaining;
    }

    public function test_issue_reduces_batches_and_records_what_was_used(): void
    {
        $user = User::factory()->create();
        $this->addStock(30, $user);

        $entry = $this->issue(15, $user, $this->previewCode(15));

        $this->assertSame(-15, $entry->quantity);
        $this->assertSame(0.0, $this->remaining('NO-EXPIRY'));
        $this->assertSame(5.0, $this->remaining('LATE-EXPIRY'));
        $this->assertSame(10.0, $this->remaining('EARLY-EXPIRY'));
        $this->assertSame(2, BatchAllocation::where('stock_ledger_id', $entry->id)->count());
        $this->assertSame(15, StockLedger::stockOnHand($this->product->id, $this->warehouse->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'stock_issued']);
    }

    public function test_the_same_preview_cannot_be_confirmed_twice(): void
    {
        $user = User::factory()->create();
        $this->addStock(30, $user);
        $code = $this->previewCode(5);

        $this->issue(5, $user, $code);

        try {
            $this->issue(5, $user, $code);
            $this->fail('The second confirm should be refused.');
        } catch (ValidationException) {
            $this->assertSame(5.0, $this->remaining('NO-EXPIRY'));
            $this->assertSame(1, BatchAllocation::count());
        }
    }

    public function test_nothing_changes_when_available_stock_is_too_low(): void
    {
        $user = User::factory()->create();
        $this->addStock(10, $user);

        try {
            $this->issue(25, $user, $this->previewCode(25));
            $this->fail('The issue should be refused.');
        } catch (ValidationException) {
            $this->assertSame(10.0, $this->remaining('NO-EXPIRY'));
            $this->assertSame(0, BatchAllocation::count());
        }
    }
    
    public function test_reversing_an_issue_puts_the_quantities_back(): void
    {
        $user = User::factory()->create();
        $this->addStock(30, $user);
        $entry = $this->issue(15, $user, $this->previewCode(15));

        app(LedgerService::class)->reverse($entry->id, $user->id);

        $this->assertSame(10.0, $this->remaining('NO-EXPIRY'));
        $this->assertSame(10.0, $this->remaining('LATE-EXPIRY'));
        $this->assertSame(30, StockLedger::stockOnHand($this->product->id, $this->warehouse->id));
    }
        public function test_stock_is_taken_only_from_the_chosen_location(): void
    {
        $user = User::factory()->create();
        $location = \App\Models\MasterData\Location::create([
            'warehouse_id' => $this->warehouse->id,
            'zone' => 'A',
            'rack' => '1',
            'bin' => '1',
        ]);

        app(LedgerService::class)->post(
            productId: $this->product->id,
            warehouseId: $this->warehouse->id,
            type: StockLedger::TYPE_RECEIPT,
            quantity: 30,
            referenceType: null,
            referenceId: null,
            userId: $user->id,
            locationId: $location->id,
        );

        // All the stock is in a location, so nothing is unassigned.
        try {
            $this->issue(5, $user, $this->previewCode(5));
            $this->fail('An unassigned issue should be refused.');
        } catch (ValidationException) {
            $this->assertSame(0, BatchAllocation::count());
        }

        app(AllocationService::class)->issue(
            $this->product, $this->warehouse->id, 5, $user->id, $this->previewCode(5), null, $location->id,
        );

        $this->assertSame(25, StockLedger::stockAtLocation($this->product->id, $this->warehouse->id, $location->id));
        $this->assertSame(5.0, $this->remaining('NO-EXPIRY'));
    }

}