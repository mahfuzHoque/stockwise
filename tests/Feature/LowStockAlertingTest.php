<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\Alert;
use App\Models\Inventory\ReorderRule;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LowStockAlertingTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->product = Product::create([
            'sku' => 'ALT-001',
            'name' => 'Copper Wire',
            'category' => 'Electrical',
            'unit_of_measure' => 'roll',
            'unit_cost' => 20,
            'minimum_stock_level' => 10,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->warehouse = Warehouse::create([
            'code' => 'WH-DHK',
            'name' => 'Dhaka Warehouse',
            'is_active' => true,
        ]);
    }

    private function createUserWithRole(?Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_alert_is_raised_once_per_breach_and_auto_resolved_on_replenishment(): void
    {
        $staff = $this->createUserWithRole(Role::WarehouseStaff);
        $ledgerService = app(LedgerService::class);

        $ledgerService->post($this->product->id, $this->warehouse->id, StockLedger::TYPE_RECEIPT, 20, 'seed', null, $staff->id);

        ReorderRule::create([
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'min_level' => 10,
        ]);

        $ledgerService->post($this->product->id, $this->warehouse->id, StockLedger::TYPE_ISSUE, -12, 'order', 1, $staff->id);

        $this->assertSame(1, Alert::active()->count());
        $alert = Alert::active()->sole();
        $this->assertSame(8, $alert->current_stock);
        $this->assertSame(10, $alert->min_level);

        $ledgerService->post($this->product->id, $this->warehouse->id, StockLedger::TYPE_ISSUE, -3, 'order', 2, $staff->id);

        $this->assertSame(1, Alert::count());
        $this->assertSame(5, $alert->fresh()->current_stock);
        $this->assertTrue($alert->fresh()->isActive());

        $ledgerService->post($this->product->id, $this->warehouse->id, StockLedger::TYPE_RECEIPT, 10, 'po', 1, $staff->id);

        $this->assertSame(0, Alert::active()->count());
        $this->assertSame(Alert::STATUS_RESOLVED, $alert->fresh()->status);
        $this->assertNotNull($alert->fresh()->resolved_at);
        $this->assertSame(15, $alert->fresh()->current_stock);

        $ledgerService->post($this->product->id, $this->warehouse->id, StockLedger::TYPE_ISSUE, -10, 'order', 3, $staff->id);

        $this->assertSame(2, Alert::count());
        $this->assertSame(1, Alert::active()->count());
    }

    public function test_reorder_rule_crud_evaluates_immediately_and_blocks_duplicates(): void
    {
        $admin = $this->createUserWithRole(Role::Admin);

        $this->actingAs($admin)
            ->post('/reorder-rules', [
                'product_id' => $this->product->id,
                'warehouse_id' => $this->warehouse->id,
                'min_level' => 15,
            ])
            ->assertRedirect(route('reorder-rules.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Alert::active()->count());

        $this->actingAs($admin)
            ->post('/reorder-rules', [
                'product_id' => $this->product->id,
                'warehouse_id' => $this->warehouse->id,
                'min_level' => 5,
            ])
            ->assertSessionHasErrors('product_id');

        $rule = ReorderRule::sole();

        $this->actingAs($admin)
            ->put("/reorder-rules/{$rule->id}", [
                'product_id' => $this->product->id,
                'warehouse_id' => $this->warehouse->id,
                'min_level' => 0,
            ])
            ->assertRedirect(route('reorder-rules.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, Alert::active()->count());

        $this->actingAs($admin)
            ->delete("/reorder-rules/{$rule->id}")
            ->assertRedirect(route('reorder-rules.index'));

        $this->assertSame(0, ReorderRule::count());
    }

    public function test_role_permissions_for_alerts_and_reorder_rules(): void
    {
        $this->get('/alerts')->assertRedirect('/login');
        $this->actingAs($this->createUserWithRole(null))->get('/alerts')->assertForbidden();

        foreach (Role::cases() as $role) {
            $user = $this->createUserWithRole($role);
            $this->actingAs($user)->get('/alerts')->assertOk();
            $this->actingAs($user)->get('/reorder-rules')->assertOk();
        }

        foreach ([Role::Approver, Role::SeniorManager, Role::Auditor] as $readOnlyRole) {
            $user = $this->createUserWithRole($readOnlyRole);
            $this->actingAs($user)->get('/reorder-rules/create')->assertForbidden();
            $this->actingAs($user)->post('/reorder-rules', [
                'product_id' => $this->product->id,
                'warehouse_id' => $this->warehouse->id,
                'min_level' => 5,
            ])->assertForbidden();
        }
    }
}
