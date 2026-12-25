<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseOrderDraftTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private Product $bolt;

    private Product $nut;

    protected function beforeRefreshingDatabase(): void
    {
        // This hook runs before RefreshDatabase applies any migrations.
        if (! app()->environment('testing')
            || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.driver') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.sqlite.url')
            || config('database.connections.sqlite.read')
            || config('database.connections.sqlite.write')) {
            throw new \RuntimeException('Stopped before migrations. These tests require SQLite in memory.');
        }

        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:'
            || $connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'sqlite'
            || $connection->selectOne('PRAGMA database_list')->file !== '') {
            throw new \RuntimeException('Stopped before migrations. The active connection is not in memory.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->officer = User::factory()->create(['role' => Role::ProcurementOfficer]);
        $this->actingAs($this->officer);

        $this->warehouse = Warehouse::create(['code' => 'D', 'name' => 'Dhaka']);
        $this->supplier = Supplier::create([
            'name' => 'Metro Parts', 'contact_person' => 'Mina',
            'email' => 'parts@example.test', 'phone' => '01234',
        ]);
        $this->bolt = $this->product('Bolt');
        $this->nut = $this->product('Nut');
        $this->supplier->linkProduct($this->bolt, '1.2345');
        $this->supplier->linkProduct($this->nut, '0.1050');
    }

    private function product(string $name): Product
    {
        return Product::create([
            'sku' => 'SKU-'.$name, 'name' => $name, 'category' => 'Parts',
            'unit_of_measure' => 'pcs', 'status' => 'active',
        ]);
    }

    private function data(): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'expected_delivery_date' => '2027-03-14',
            'quantities' => [$this->bolt->id => '10', $this->nut->id => '1'],
        ];
    }

    private function draft(): PurchaseOrder
    {
        $this->post('/purchase-orders', $this->data())->assertSessionHasNoErrors();

        return PurchaseOrder::sole();
    }

    public function test_original_placeholder_schema_shows_a_message_and_stops_writes(): void
    {
        $migration = require database_path('migrations/2026_12_25_000001_add_purchase_order_draft_fields.php');
        $migration->down();
        try {
            $this->get('/purchase-orders')->assertStatus(503)->assertSee('Purchase orders are unavailable');
            $this->post('/purchase-orders', $this->data())->assertStatus(503);
            $this->assertDatabaseCount('purchase_orders', 0);
        } finally {
            $migration->up();
        }
    }

    public function test_form_only_offers_active_suppliers_warehouses_and_linked_products(): void
    {
        $other = $this->supplier->replicate();
        $other->name = 'Old Supplier';
        $other->status = 'inactive';
        $other->save();
        Warehouse::create(['code' => 'X', 'name' => 'Closed depot', 'is_active' => false]);
        $this->product('Unlinked');
        $this->nut->deactivate();

        $this->get('/purchase-orders/create')->assertOk()->assertSee('Metro Parts')->assertDontSee('Old Supplier');
        $this->get('/purchase-orders/create?supplier_id='.$this->supplier->id)
            ->assertOk()->assertSee('SKU-Bolt')->assertSee('1.2345')->assertSee('Dhaka')
            ->assertSee('name="quantities['.$this->bolt->id.']"', false)
            ->assertSee('name="supplier_id" value="'.$this->supplier->id.'"', false)
            ->assertDontSee('Closed depot')->assertDontSee('SKU-Unlinked')->assertDontSee('SKU-Nut');
    }

    public function test_creator_status_and_prices_come_from_server_and_totals_round_once_per_line(): void
    {
        $response = $this->post('/purchase-orders', $this->data() + [
            'status' => 'approved', 'total_amount' => '0.01', 'unit_price' => '0.01', 'created_by' => 888,
        ])->assertSessionHasNoErrors();

        $order = PurchaseOrder::sole();
        $response->assertRedirect(route('purchase-orders.show', $order));
        $this->assertSame('draft', $order->status);
        $this->assertTrue($this->officer->is($order->creator));
        $this->assertSame('2027-03-14', $order->expected_delivery_date->toDateString());
        $this->assertCount(2, $order->items);
        // 10 x 1.2345 -> 12.35, 1 x 0.1050 -> 0.11.
        $this->assertSame('12.46', $order->total_amount);
        $this->assertDatabaseCount('stock_ledgers', 0);
        $this->assertDatabaseCount('stock_balances', 0);
        $this->get('/purchase-orders')->assertOk()->assertSee('PO-'.$order->id)->assertSee('Metro Parts');
        $this->get('/purchase-orders/'.$order->id)->assertOk()->assertSee('Edit draft')
            ->assertSee('1.2345')->assertSee('12.35')->assertSee('12.46')->assertSee('SKU-Nut');
    }

    public function test_edit_can_add_change_and_remove_lines_and_keeps_original_quotes(): void
    {
        $order = $this->draft();
        $this->supplier->updateAgreedPrice($this->bolt, '77.0000');
        $washer = $this->product('Washer');
        $this->supplier->linkProduct($washer, '2.0000');
        $url = '/purchase-orders/'.$order->id;
        $this->get($url.'/edit')->assertOk()->assertSee('1.2345')->assertSee('SKU-Washer')
            ->assertSee('name="_method" value="PUT"', false)->assertSee('value="10"', false);

        $this->actingAs(User::factory()->create(['role' => Role::Admin]));
        $data = $this->data();
        $data['quantities'] = [$this->bolt->id => '2', $this->nut->id => '', $washer->id => '3'];
        $this->put($url, $data)->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertSame('8.47', $order->refresh()->total_amount);
        $this->assertTrue($this->officer->is($order->creator));
        $this->assertDatabaseCount('purchase_order_items', 2);
        $this->assertDatabaseMissing('purchase_order_items', ['product_id' => $this->nut->id]);
        $this->assertDatabaseHas('purchase_order_items', ['product_id' => $washer->id, 'ordered_quantity' => 3]);
    }

    public function test_invalid_quantities_and_empty_orders_are_rejected(): void
    {
        foreach (['', '0', '-1', '1.5', '100000000'] as $bad) {
            $data = $this->data();
            $data['quantities'] = [$this->bolt->id => $bad];
            $this->post('/purchase-orders', $data)
                ->assertSessionHasErrors($bad === '' ? 'quantities' : 'quantities.'.$this->bolt->id);
        }
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('purchase_order_items', 0);
    }

    public function test_inactive_suppliers_warehouses_products_and_unlinked_items_are_rechecked(): void
    {
        $this->supplier->deactivate();
        $this->post('/purchase-orders', $this->data())->assertSessionHasErrors('supplier_id');
        $this->supplier->activate();
        $this->warehouse->update(['is_active' => false]);
        $this->post('/purchase-orders', $this->data())->assertSessionHasErrors('warehouse_id');
        $this->warehouse->update(['is_active' => true]);
        $this->nut->deactivate();
        $this->post('/purchase-orders', $this->data())->assertSessionHasErrors('quantities');
        $this->nut->update(['status' => 'active']);
        $this->supplier->unlinkProduct($this->nut);
        $this->post('/purchase-orders', $this->data())->assertSessionHasErrors('quantities');
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('purchase_order_items', 0);
    }

    public function test_edit_cannot_replace_the_supplier_or_overwrite_a_quote(): void
    {
        $order = $this->draft();
        $other = $this->supplier->replicate();
        $other->name = 'Different supplier';
        $other->save();
        $other->linkProduct($this->bolt, '5.0000');
        $other->linkProduct($this->nut, '8.0000');
        $data = $this->data();
        $data['supplier_id'] = $other->id;
        $this->put('/purchase-orders/'.$order->id, $data)->assertSessionHasErrors('supplier_id');
        $this->assertTrue($order->refresh()->supplier->is($this->supplier));
        $this->assertSame('12.46', $order->total_amount);
    }

    public function test_an_order_outside_the_budget_column_range_is_rejected(): void
    {
        $this->supplier->updateAgreedPrice($this->bolt, '99999999.9999');
        $data = $this->data();
        $data['quantities'] = [$this->bolt->id => '99999999'];
        $this->post('/purchase-orders', $data)->assertSessionHasErrors('quantities');
        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_a_failed_item_insert_rolls_back_the_header_and_first_item(): void
    {
        PurchaseOrderItem::creating(function (PurchaseOrderItem $item) {
            if ($item->product_id === $this->nut->id) {
                throw new \RuntimeException('Second line failed');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->post('/purchase-orders', $this->data());
            $this->fail('Expected the second item to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Second line failed', $exception->getMessage());
        }
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('purchase_order_items', 0);
    }

    public function test_submitted_order_cannot_be_edited_even_from_an_old_form(): void
    {
        $order = $this->draft();
        $url = '/purchase-orders/'.$order->id;
        $order->transitionTo('submitted');
        $order->save();
        $this->get($url)->assertOk()->assertDontSee('Edit draft');
        $this->get($url.'/edit')->assertStatus(409);
        $this->put($url, array_replace($this->data(), ['quantities' => [$this->bolt->id => 1]]))
            ->assertSessionHasErrors('status');
        $this->assertSame('12.46', $order->refresh()->total_amount);
        $this->assertSame('submitted', $order->status);
        $this->assertDatabaseCount('purchase_order_items', 2);
    }

    public function test_approvers_and_auditors_can_read_but_cannot_write(): void
    {
        $order = $this->draft();
        $url = '/purchase-orders/'.$order->id;
        foreach ([Role::Auditor, Role::Approver] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get('/purchase-orders')->assertOk()->assertDontSee('New purchase order');
            $this->get($url)->assertOk()->assertDontSee('Edit draft');
            $this->get('/purchase-orders/create')->assertForbidden();
            $this->post('/purchase-orders', $this->data())->assertForbidden();
            $this->get($url.'/edit')->assertForbidden();
            $this->put($url, $this->data())->assertForbidden();
        }
        $this->assertDatabaseCount('purchase_orders', 1);
    }

    public function test_warehouse_staff_and_users_without_a_role_cannot_access_procurement_drafts(): void
    {
        foreach ([Role::WarehouseStaff, null] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get('/purchase-orders')->assertForbidden();
            $this->post('/purchase-orders', $this->data())->assertForbidden();
        }
    }
}
