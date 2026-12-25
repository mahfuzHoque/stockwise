<?php

namespace Tests\Support;

use App\Enums\Role;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class PurchaseOrderTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $officer;

    protected Supplier $supplier;

    protected Warehouse $warehouse;

    protected Product $bolt;

    protected Product $nut;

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

    protected function product(string $name): Product
    {
        return Product::create([
            'sku' => 'SKU-'.$name, 'name' => $name, 'category' => 'Parts',
            'unit_of_measure' => 'pcs', 'status' => 'active',
        ]);
    }

    protected function data(): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'expected_delivery_date' => '2027-03-14',
            'quantities' => [$this->bolt->id => '10', $this->nut->id => '1'],
        ];
    }

    protected function draft(): PurchaseOrder
    {
        $this->post('/purchase-orders', $this->data())->assertSessionHasNoErrors();

        return PurchaseOrder::sole();
    }
}
