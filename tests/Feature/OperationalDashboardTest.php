<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\Alert;
use App\Models\Inventory\Batch;
use App\Models\Inventory\StockLedger;
use App\Models\Inventory\Transfer;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function createUserWithRole(?Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_dashboard_renders_live_widgets_for_admin(): void
    {
        $admin = $this->createUserWithRole(Role::Admin);

        $product = Product::create([
            'sku' => 'DSH-001',
            'name' => 'Hydraulic Pump',
            'category' => 'Machinery',
            'unit_of_measure' => 'pcs',
            'unit_cost' => 150,
            'minimum_stock_level' => 10,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $sourceWarehouse = Warehouse::create([
            'code' => 'WH-A',
            'name' => 'Alpha Warehouse',
            'is_active' => true,
        ]);

        $destinationWarehouse = Warehouse::create([
            'code' => 'WH-B',
            'name' => 'Beta Warehouse',
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'name' => 'Summit Industrial',
            'contact_person' => 'Karim',
            'email' => 'orders@summit.test',
            'phone' => '01700000000',
            'lead_time_days' => 4,
            'status' => Supplier::STATUS_ACTIVE,
        ]);

        Alert::create([
            'product_id' => $product->id,
            'warehouse_id' => $sourceWarehouse->id,
            'current_stock' => 2,
            'min_level' => 10,
            'status' => Alert::STATUS_ACTIVE,
            'triggered_at' => now(),
        ]);

        Batch::create([
            'product_id' => $product->id,
            'warehouse_id' => $sourceWarehouse->id,
            'lot_number' => 'LOT-NEAR-01',
            'received_date' => today()->subDays(10),
            'expiry_date' => today()->addDays(5),
            'quantity_received' => 10,
            'status' => Batch::STATUS_NEAR_EXPIRY,
        ]);

        $pendingOrder = new PurchaseOrder;
        $pendingOrder->supplier_id = $supplier->id;
        $pendingOrder->warehouse_id = $sourceWarehouse->id;
        $pendingOrder->created_by = $admin->id;
        $pendingOrder->status = 'submitted';
        $pendingOrder->total_amount = '500.00';
        $pendingOrder->submitted_by = $admin->id;
        $pendingOrder->submitted_at = now();
        $pendingOrder->requires_approval_role = 'approver';
        $pendingOrder->save();

        $approvedOrder = new PurchaseOrder;
        $approvedOrder->supplier_id = $supplier->id;
        $approvedOrder->warehouse_id = $destinationWarehouse->id;
        $approvedOrder->created_by = $admin->id;
        $approvedOrder->status = 'approved';
        $approvedOrder->total_amount = '800.00';
        $approvedOrder->expected_delivery_date = today()->addDays(3);
        $approvedOrder->save();

        Transfer::create([
            'transfer_number' => 'TRF-LIVE-001',
            'source_warehouse_id' => $sourceWarehouse->id,
            'destination_warehouse_id' => $destinationWarehouse->id,
            'status' => Transfer::STATUS_IN_TRANSIT,
            'created_by' => $admin->id,
            'dispatched_at' => now(),
        ]);

        app(LedgerService::class)->post(
            productId: $product->id,
            warehouseId: $sourceWarehouse->id,
            type: StockLedger::TYPE_RECEIPT,
            quantity: 25,
            referenceType: 'seed',
            referenceId: null,
            userId: $admin->id,
        );

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Operational Dashboard')
            ->assertSee('Low-Stock Alerts')
            ->assertSee('Near-Expiry Batches')
            ->assertSee('Pending POs')
            ->assertSee('Expected Deliveries')
            ->assertSee('Recent Warehouse Activity')
            ->assertSee('DSH-001')
            ->assertSee('LOT-NEAR-01')
            ->assertSee("PO-{$pendingOrder->id}")
            ->assertSee("PO-{$approvedOrder->id}")
            ->assertSee('TRF-LIVE-001');
    }

    public function test_dashboard_widgets_are_restricted_by_user_role(): void
    {
        $warehouseStaff = $this->createUserWithRole(Role::WarehouseStaff);
        $this->actingAs($warehouseStaff)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Low-Stock Alerts')
            ->assertSee('Near-Expiry Batches')
            ->assertSee('Expected Deliveries')
            ->assertSee('Recent Warehouse Activity')
            ->assertDontSee('Pending POs');

        $procurementOfficer = $this->createUserWithRole(Role::ProcurementOfficer);
        $this->actingAs($procurementOfficer)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Low-Stock Alerts')
            ->assertSee('Pending POs')
            ->assertSee('Expected Deliveries')
            ->assertDontSee('Near-Expiry Batches')
            ->assertDontSee('Recent Warehouse Activity');

        $approver = $this->createUserWithRole(Role::Approver);
        $this->actingAs($approver)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Pending POs')
            ->assertSee('Low-Stock Alerts')
            ->assertDontSee('Near-Expiry Batches')
            ->assertDontSee('Recent Warehouse Activity');

        $seniorManager = $this->createUserWithRole(Role::SeniorManager);
        $this->actingAs($seniorManager)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Pending POs')
            ->assertSee('Low-Stock Alerts')
            ->assertSee('Expected Deliveries')
            ->assertDontSee('Near-Expiry Batches');

        $auditor = $this->createUserWithRole(Role::Auditor);
        $this->actingAs($auditor)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Read-only view')
            ->assertSee('Low-Stock Alerts')
            ->assertSee('Near-Expiry Batches')
            ->assertSee('Pending POs')
            ->assertSee('Expected Deliveries')
            ->assertSee('Recent Warehouse Activity');

        $unassignedUser = $this->createUserWithRole(null);
        $this->actingAs($unassignedUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('does not have an operational role assigned yet');
    }
}
