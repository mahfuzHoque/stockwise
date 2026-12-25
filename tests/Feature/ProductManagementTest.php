<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\Procurement\Budget;
use App\Models\User;
use Tests\Support\PurchaseOrderTestCase;

// Reuse the in-memory database guard, warehouse, supplier and two products.
class ProductManagementTest extends PurchaseOrderTestCase
{
    private function fields(string $sku = 'PART-001'): array
    {
        return [
            'sku' => $sku, 'name' => 'Steel washer', 'category' => 'Fasteners',
            'unit_of_measure' => 'pcs', 'unit_cost' => '2.5375',
            'minimum_stock_level' => 5, 'status' => 'active',
        ];
    }

    public function test_create_and_edit_keep_the_sku_and_price_precision(): void
    {
        $this->get('/products/create')->assertOk()->assertSee('Create Product');
        $this->post('/products', $this->fields())->assertSessionHasNoErrors()->assertRedirect('/products');
        $washer = Product::where('sku', 'PART-001')->sole();
        $this->assertSame('2.5375', $washer->unit_cost);
        $this->assertSame(5, $washer->minimum_stock_level);
        $this->get("/products/{$washer->id}/edit")->assertOk()->assertSee('PART-001');

        $fields = $this->fields();
        $fields['name'] = 'Small washer';
        $fields['status'] = 'discontinued';
        $this->put('/products/'.$washer->id, $fields)->assertSessionHasNoErrors()->assertRedirect('/products');
        $this->assertSame('Small washer', $washer->refresh()->name);
        $this->assertSame('discontinued', $washer->status);
        $this->patch("/products/{$washer->id}/activate")->assertSessionHas('error');
        $this->assertSame('discontinued', $washer->refresh()->status);
    }

    public function test_duplicate_sku_is_rejected_on_creation_and_update(): void
    {
        $duplicate = $this->fields($this->nut->sku);
        $this->post('/products', $duplicate)->assertSessionHasErrors('sku');
        $this->put('/products/'.$this->bolt->id, $duplicate)->assertSessionHasErrors('sku');
        $this->assertSame('SKU-Bolt', $this->bolt->refresh()->sku);
        $this->assertDatabaseCount('products', 2);
    }

    public function test_invalid_product_fields_do_not_replace_an_existing_product(): void
    {
        $invalid = [
            'sku' => 'bad sku', 'name' => ' ', 'category' => '', 'unit_of_measure' => '',
            'unit_cost' => -1, 'minimum_stock_level' => '0.5', 'status' => 'archived',
        ];
        $this->post('/products', $invalid)->assertSessionHasErrors(array_keys($invalid));
        $this->put('/products/'.$this->bolt->id, $invalid)->assertSessionHasErrors(array_keys($invalid));
        $this->assertSame('Bolt', $this->bolt->refresh()->name);
        $this->assertTrue($this->bolt->isActive());
    }

    public function test_deactivation_preserves_stock_ledger_and_open_order_lines(): void
    {
        Budget::create([
            'name' => 'Parts budget', 'scope_type' => 'department', 'scope_value' => 'Operations',
            'period_start' => today()->subDay(), 'period_end' => today()->addDay(), 'limit_amount' => 100,
        ]);
        $order = $this->draft();
        $this->patch("/purchase-orders/{$order->id}/submit", [
            'scope_type' => 'department', 'scope_value' => 'Operations',
        ])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create(['role' => Role::Approver]))
            ->patch("/purchase-orders/{$order->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $order->refresh()->status);
        $this->actingAs(User::factory()->create(['role' => Role::Admin]))
            ->post("/warehouses/{$this->warehouse->id}/opening-stock", [
                'product_id' => $this->bolt->id, 'quantity' => '10',
            ])->assertSessionHasNoErrors();
        $url = '/products/'.$this->bolt->id;
        $this->delete($url)->assertStatus(405);
        $this->patch($url.'/deactivate')->assertSessionHas('success');
        $this->assertSame('inactive', $this->bolt->refresh()->status);
        $this->patch($url.'/deactivate')->assertSessionHas('error');
        $this->assertSame('approved', $order->refresh()->status);
        $this->assertSame(10, $order->items->firstWhere('product_id', $this->bolt->id)->ordered_quantity);
        $this->assertSame('10.0000', StockBalance::sole()->on_hand);
        $this->assertSame(10, StockLedger::sole()->quantity);

        $this->actingAs(User::factory()->create(['role' => Role::WarehouseStaff]))
            ->patch($url.'/activate')->assertSessionHas('success');
        $this->assertTrue($this->bolt->refresh()->isActive());
        $this->assertDatabaseCount('stock_ledgers', 1);
    }

    public function test_read_only_roles_cannot_write_even_by_direct_requests(): void
    {
        $url = '/products/'.$this->bolt->id;
        foreach ([Role::Auditor, Role::Approver] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get('/products')->assertOk()->assertSee('SKU-Bolt')->assertDontSee('+ Add Product')
                ->assertDontSee($url.'/edit')->assertDontSee($url.'/deactivate');
            $this->get('/products/create')->assertForbidden();
            $this->get($url.'/edit')->assertForbidden();
            $this->post('/products', $this->fields())->assertForbidden();
            $this->put($url, $this->fields())->assertForbidden();
            $this->patch($url.'/deactivate')->assertForbidden();
            $this->patch($url.'/activate')->assertForbidden();
        }
        $this->assertDatabaseCount('products', 2);
        $this->assertTrue($this->bolt->refresh()->isActive());
    }

    public function test_search_category_and_status_filters_can_be_combined(): void
    {
        $this->patch("/products/{$this->bolt->id}/deactivate")->assertSessionHas('success');
        $this->get('/products?search=SKU&category=Parts&status=inactive')
            ->assertOk()->assertSee('SKU-Bolt')->assertDontSee('SKU-Nut');
        $this->get('/products?search=Bolt&category=Parts&status=active')
            ->assertOk()->assertSee('No products found.');
    }
}
