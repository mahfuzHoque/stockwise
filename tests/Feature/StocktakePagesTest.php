<?php

namespace Tests\Feature;

use App\Enums\Role;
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

class StocktakePagesTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->staff = User::factory()->create(['role' => Role::WarehouseStaff]);

        $product = Product::create([
            'sku' => 'CNT-PAGE',
            'name' => 'Count Page Product',
            'category' => 'Test',
            'unit_of_measure' => 'pcs',
            'unit_cost' => 10,
            'minimum_stock_level' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->warehouse = Warehouse::create([
            'code' => 'WH-CPG',
            'name' => 'Count Page Warehouse',
            'is_active' => true,
        ]);

        // 30 in stock, and 20 of them are in a batch.
        app(LedgerService::class)->post(
            productId: $product->id,
            warehouseId: $this->warehouse->id,
            type: StockLedger::TYPE_RECEIPT,
            quantity: 30,
            referenceType: null,
            referenceId: null,
            userId: $this->staff->id,
        );

        Batch::create([
            'product_id' => $product->id,
            'warehouse_id' => $this->warehouse->id,
            'lot_number' => 'LOT-CPG',
            'received_date' => today(),
            'quantity_received' => 20,
            'status' => Batch::STATUS_ACTIVE,
        ]);
    }

    private function startCount(): Stocktake
    {
        return app(StocktakeService::class)->start($this->warehouse->id, null, $this->staff->id);
    }

    /** The ids of the two lines: the batch first, then "No batch". */
    private function lineIds(Stocktake $stocktake): array
    {
        return $stocktake->lines()->orderBy('id')->pluck('id')->all();
    }

    public function test_staff_can_open_the_list_and_the_form(): void
    {
        $this->actingAs($this->staff)
            ->get(route('stocktakes.index'))
            ->assertOk()
            ->assertSee('Start a count')
            ->assertSee('No counts yet.');

        $this->get(route('stocktakes.create'))
            ->assertOk()
            ->assertSee('Count Page Warehouse');
    }

    public function test_starting_a_count_opens_the_count_sheet(): void
    {
        $response = $this->actingAs($this->staff)
            ->post(route('stocktakes.store'), ['warehouse_id' => $this->warehouse->id]);

        $stocktake = Stocktake::firstOrFail();
        $response->assertRedirect(route('stocktakes.show', $stocktake));

        $this->get(route('stocktakes.show', $stocktake))
            ->assertOk()
            ->assertSee('LOT-CPG')
            ->assertSee('No batch')
            ->assertSee('Save and complete');
    }

    public function test_counts_can_be_saved_and_then_completed(): void
    {
        $stocktake = $this->startCount();
        [$batchLine, $otherLine] = $this->lineIds($stocktake);
        $url = route('stocktakes.update', $stocktake);

        $this->actingAs($this->staff)
            ->put($url, ['action' => 'save', 'counts' => [$batchLine => '18', $otherLine => '']])
            ->assertSessionHasNoErrors();
        $this->assertTrue($stocktake->fresh()->isOpen());

        $this->put($url, ['action' => 'complete', 'counts' => [$batchLine => '18', $otherLine => '10']])
            ->assertSessionHasNoErrors();
        $this->assertFalse($stocktake->fresh()->isOpen());
        $this->assertSame(-2.0, $stocktake->lines()->findOrFail($batchLine)->variance());

        $this->get(route('stocktakes.show', $stocktake))
            ->assertOk()
            ->assertDontSee('Save counts');
    }

    public function test_an_unfinished_count_stays_open_but_keeps_the_numbers(): void
    {
        $stocktake = $this->startCount();
        [$batchLine, $otherLine] = $this->lineIds($stocktake);

        $this->actingAs($this->staff)
            ->put(route('stocktakes.update', $stocktake), [
                'action' => 'complete',
                'counts' => [$batchLine => '18', $otherLine => ''],
            ])
            ->assertSessionHasErrors('counts');

        $this->assertTrue($stocktake->fresh()->isOpen());
        $this->assertSame(18.0, (float) $stocktake->lines()->findOrFail($batchLine)->counted_quantity);
    }

    public function test_decimal_and_negative_counts_are_refused(): void
    {
        $stocktake = $this->startCount();
        [$batchLine, $otherLine] = $this->lineIds($stocktake);

        $this->actingAs($this->staff)
            ->put(route('stocktakes.update', $stocktake), [
                'counts' => [$batchLine => '1.5', $otherLine => '-1'],
            ])
            ->assertSessionHasErrors(["counts.{$batchLine}", "counts.{$otherLine}"]);

        $this->assertNull($stocktake->lines()->findOrFail($batchLine)->counted_quantity);
    }

    public function test_an_auditor_can_look_but_not_count(): void
    {
        $stocktake = $this->startCount();
        $auditor = User::factory()->create(['role' => Role::Auditor]);

        $this->actingAs($auditor)->get(route('stocktakes.index'))->assertOk()->assertDontSee('Start a count');
        $this->get(route('stocktakes.show', $stocktake))->assertOk()->assertDontSee('Save counts');
        $this->get(route('stocktakes.create'))->assertForbidden();
        $this->put(route('stocktakes.update', $stocktake), ['counts' => []])->assertForbidden();
    }
}