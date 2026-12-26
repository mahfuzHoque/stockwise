<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\StockAvailabilityCheckResult;
use App\Services\StockAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->product = Product::create([
            'sku' => 'AVL-001',
            'name' => 'Steel Bearing',
            'category' => 'Hardware',
            'unit_of_measure' => 'pcs',
            'unit_cost' => 12.5,
            'minimum_stock_level' => 5,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->warehouse = Warehouse::create([
            'code' => 'WH-MAIN',
            'name' => 'Main Warehouse',
            'is_active' => true,
        ]);
    }

    private function createUserWithRole(?Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function createBalance(float $onHand, float $reserved = 0, float $allocated = 0): StockBalance
    {
        return StockBalance::create([
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'on_hand' => $onHand,
            'reserved' => $reserved,
            'allocated' => $allocated,
        ]);
    }

    public function test_available_equals_on_hand_minus_reserved_minus_allocated(): void
    {
        $this->createBalance(100, 25, 15);
        $service = app(StockAvailabilityService::class);

        $snapshot = $service->snapshotForProductInWarehouse($this->product->id, $this->warehouse->id);

        $this->assertSame(100.0, $snapshot['on_hand']);
        $this->assertSame(25.0, $snapshot['reserved']);
        $this->assertSame(15.0, $snapshot['allocated']);
        $this->assertSame(60.0, $snapshot['available']);
    }

    public function test_missing_balance_returns_zero_availability(): void
    {
        $service = app(StockAvailabilityService::class);

        $this->assertSame(0.0, $service->availableQuantity($this->product->id, $this->warehouse->id));
    }

    public function test_issue_transfer_and_reservation_requests_are_rejected_when_exceeding_available(): void
    {
        $this->createBalance(50, 20, 10);
        $service = app(StockAvailabilityService::class);

        foreach (StockAvailabilityCheckResult::REQUEST_TYPES as $requestType) {
            $allowed = $service->checkRequest($this->product->id, $this->warehouse->id, $requestType, 20);
            $this->assertTrue($allowed->isAllowed);
            $this->assertSame(0.0, $allowed->shortfall);

            $rejected = $service->checkRequest($this->product->id, $this->warehouse->id, $requestType, 21);
            $this->assertTrue($rejected->isRejected());
            $this->assertSame(1.0, $rejected->shortfall);
        }
    }

    public function test_ledger_service_rejects_issue_and_transfer_out_exceeding_available_stock(): void
    {
        $staff = $this->createUserWithRole(Role::WarehouseStaff);
        $this->createBalance(30, 10, 5);
        $ledgerService = app(LedgerService::class);

        try {
            $ledgerService->post(
                productId: $this->product->id,
                warehouseId: $this->warehouse->id,
                type: StockLedger::TYPE_ISSUE,
                quantity: -16,
                referenceType: 'manual_entry',
                referenceId: null,
                userId: $staff->id,
            );
            $this->fail('Expected issue exceeding available stock to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        try {
            $ledgerService->post(
                productId: $this->product->id,
                warehouseId: $this->warehouse->id,
                type: StockLedger::TYPE_TRANSFER_OUT,
                quantity: -20,
                referenceType: 'transfer',
                referenceId: 1,
                userId: $staff->id,
            );
            $this->fail('Expected transfer_out exceeding available stock to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseCount('stock_ledgers', 0);
        $this->assertEquals(30.0, (float) StockBalance::first()->on_hand);

        $entry = $ledgerService->post(
            productId: $this->product->id,
            warehouseId: $this->warehouse->id,
            type: StockLedger::TYPE_ISSUE,
            quantity: -15,
            referenceType: 'manual_entry',
            referenceId: null,
            userId: $staff->id,
        );

        $this->assertSame(-15, $entry->quantity);
        $this->assertEquals(15.0, (float) StockBalance::first()->on_hand);
    }

    public function test_access_control_on_stock_availability_routes(): void
    {
        $this->get('/stock-availability')->assertRedirect('/login');
        $this->actingAs($this->createUserWithRole(null))->get('/stock-availability')->assertForbidden();

        foreach (Role::cases() as $role) {
            $this->actingAs($this->createUserWithRole($role))
                ->get('/stock-availability')
                ->assertOk()
                ->assertSee('Stock Availability');
        }
    }

    public function test_http_availability_check_endpoint_validates_web_and_json_requests(): void
    {
        $this->createBalance(40, 10, 5);
        $user = $this->createUserWithRole(Role::WarehouseStaff);

        $this->actingAs($user)
            ->post('/stock-availability/check', [
                'product_id' => $this->product->id,
                'warehouse_id' => $this->warehouse->id,
                'request_type' => 'reservation',
                'quantity' => 25,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $this->actingAs($user)
            ->post('/stock-availability/check', [
                'product_id' => $this->product->id,
                'warehouse_id' => $this->warehouse->id,
                'request_type' => 'reservation',
                'quantity' => 26,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('quantity');

        $this->actingAs($user)
            ->postJson('/stock-availability/check', [
                'product_id' => $this->product->id,
                'warehouse_id' => $this->warehouse->id,
                'request_type' => 'transfer',
                'quantity' => 30,
            ])
            ->assertStatus(422)
            ->assertJson([
                'is_allowed' => false,
                'available' => 25,
                'shortfall' => 5,
            ]);
    }
}
