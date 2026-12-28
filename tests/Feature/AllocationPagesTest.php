<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\Batch;
use App\Models\Inventory\BatchAllocation;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AllocationPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Product $product;

    private Warehouse $warehouse;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->staff = User::factory()->create(['role' => Role::WarehouseStaff]);

        $this->product = Product::create([
            'sku' => 'PAGE-001',
            'name' => 'Page Product',
            'category' => 'Test',
            'unit_of_measure' => 'pcs',
            'unit_cost' => 10,
            'minimum_stock_level' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->warehouse = Warehouse::create([
            'code' => 'WH-PAGE',
            'name' => 'Page Warehouse',
            'is_active' => true,
        ]);

        $this->batch = Batch::create([
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'lot_number' => 'LOT-PAGE',
            'received_date' => today()->subDays(5),
            'expiry_date' => null,
            'quantity_received' => 20,
            'status' => Batch::STATUS_ACTIVE,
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
    }

    private function formData(int $quantity): array
    {
        return [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'quantity' => $quantity,
        ];
    }

    private function remaining(): float
    {
        return (float) $this->batch->fresh()->quantity_remaining;
    }

    public function test_staff_can_open_the_form(): void
    {
        $this->actingAs($this->staff)
            ->get(route('allocations.create'))
            ->assertOk()
            ->assertSee('PAGE-001')
            ->assertSee('Preview batches');
    }

    public function test_preview_shows_the_batches_and_saves_nothing(): void
    {
        $this->actingAs($this->staff)
            ->get(route('allocations.preview', $this->formData(8)))
            ->assertOk()
            ->assertSee('LOT-PAGE')
            ->assertSee('Confirm and issue');

        $this->assertSame(20.0, $this->remaining());
        $this->assertSame(0, BatchAllocation::count());
    }

    public function test_confirming_the_preview_issues_the_stock(): void
    {
        $this->actingAs($this->staff);

        $code = $this->get(route('allocations.preview', $this->formData(8)))->viewData('code');

        $this->post(route('allocations.store'), $this->formData(8) + ['code' => $code])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('batches.index', ['product_id' => $this->product->id]));

        $this->assertSame(12.0, $this->remaining());
        $this->assertSame(1, BatchAllocation::count());
    }

    public function test_an_old_preview_code_is_refused(): void
    {
        $this->actingAs($this->staff)
            ->post(route('allocations.store'), $this->formData(8) + ['code' => 'old-code'])
            ->assertRedirect(route('allocations.create'))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(20.0, $this->remaining());
    }

    public function test_too_large_a_quantity_returns_to_the_form(): void
    {
        $this->actingAs($this->staff)
            ->get(route('allocations.preview', $this->formData(21)))
            ->assertRedirect(route('allocations.create'))
            ->assertSessionHasErrors('quantity');
    }

    public function test_an_auditor_cannot_issue_stock(): void
    {
        $auditor = User::factory()->create(['role' => Role::Auditor]);

        $this->actingAs($auditor)->get(route('allocations.create'))->assertForbidden();
        $this->actingAs($auditor)
            ->post(route('allocations.store'), $this->formData(8) + ['code' => 'x'])
            ->assertForbidden();

        $this->assertSame(20.0, $this->remaining());
    }
    
    public function test_batches_page_shows_the_remaining_quantity_and_button(): void
    {
        $this->batch->quantity_remaining = '13.2500';
        $this->batch->save();

        $this->actingAs($this->staff)
            ->get(route('batches.index'))
            ->assertOk()
            ->assertSee('Remaining')
            ->assertSee('13.25')
            ->assertSee(route('allocations.create'));
    }

    public function test_an_auditor_does_not_see_the_issue_button(): void
    {
        $auditor = User::factory()->create(['role' => Role::Auditor]);

        $this->actingAs($auditor)
            ->get(route('batches.index'))
            ->assertOk()
            ->assertSee('LOT-PAGE')
            ->assertDontSee(route('allocations.create'));
    }
    
    private function productFields(string $sku, string $method): array
    {
        return [
            'sku' => $sku,
            'name' => 'Page Product',
            'category' => 'Test',
            'unit_of_measure' => 'pcs',
            'unit_cost' => 10,
            'minimum_stock_level' => 0,
            'status' => 'active',
            'allocation_method' => $method,
        ];
    }

    public function test_the_allocation_method_is_saved_on_create_and_edit(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Admin]));

        $this->post(route('products.store'), $this->productFields('PAGE-002', 'fefo'))
            ->assertSessionHasNoErrors();
        $this->assertSame('fefo', Product::where('sku', 'PAGE-002')->firstOrFail()->allocation_method);

        $this->get(route('products.edit', $this->product))
            ->assertOk()
            ->assertSee('Batch Allocation Method');

        $this->put(route('products.update', $this->product), $this->productFields('PAGE-001', 'fefo'))
            ->assertSessionHasNoErrors();
        $this->assertSame('fefo', $this->product->fresh()->allocation_method);
    }

    public function test_an_unknown_allocation_method_is_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Admin]))
            ->put(route('products.update', $this->product), $this->productFields('PAGE-001', 'lifo'))
            ->assertSessionHasErrors('allocation_method');

        $this->assertSame('fifo', $this->product->fresh()->allocation_method);
    }
    
    public function test_a_batch_quantity_must_be_a_whole_number(): void
    {
        $this->actingAs($this->staff)
            ->post(route('batches.store'), [
                'product_id' => $this->product->id,
                'warehouse_id' => $this->warehouse->id,
                'lot_number' => 'LOT-DECIMAL',
                'received_date' => today()->format('Y-m-d'),
                'quantity_received' => '19.9998',
            ])
            ->assertSessionHasErrors('quantity_received');

        $this->assertDatabaseMissing('batches', ['lot_number' => 'LOT-DECIMAL']);
    }
    
    public function test_preview_is_refused_when_available_stock_is_too_low(): void
    {
        // Batches now hold 40, but only 20 are in stock.
        Batch::create([
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'lot_number' => 'LOT-NO-STOCK',
            'received_date' => today(),
            'quantity_received' => 20,
            'status' => Batch::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->staff)
            ->get(route('allocations.preview', $this->formData(25)))
            ->assertRedirect(route('allocations.create'))
            ->assertSessionHasErrors('quantity');
    }
        public function test_stock_can_be_issued_from_a_chosen_location(): void
    {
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
            quantity: 6,
            referenceType: null,
            referenceId: null,
            userId: $this->staff->id,
            locationId: $location->id,
        );

        $this->actingAs($this->staff);

        // The location holds 6, so 7 is refused.
        $this->get(route('allocations.preview', $this->formData(7) + ['location_id' => $location->id]))
            ->assertRedirect(route('allocations.create'))
            ->assertSessionHasErrors('location_id');

        $form = $this->formData(5) + ['location_id' => $location->id];
        $preview = $this->get(route('allocations.preview', $form))
            ->assertOk()
            ->assertSee('A / 1 / 1');

        $this->post(route('allocations.store'), $form + ['code' => $preview->viewData('code')])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, StockLedger::stockAtLocation($this->product->id, $this->warehouse->id, $location->id));
        $this->assertSame(20, StockLedger::stockAtLocation($this->product->id, $this->warehouse->id, null));
    }
}