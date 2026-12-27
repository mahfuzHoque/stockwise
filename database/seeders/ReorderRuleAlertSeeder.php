<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Inventory\ReorderRule;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\AlertService;
use App\Services\LedgerService;
use Illuminate\Database\Seeder;

/**
 * Feature 5 - sample reorder rules and alerts for testing.
 *
 * Must run AFTER StockLedgerSeeder (needs real stock_balances rows to
 * compare against) and WarehouseSeeder/SupplierSeeder (needs the demo
 * warehouses and products). Deliberately seeds three different outcomes so
 * all of AlertService's branches are exercised with real data:
 *   - Demo Cable Reel @ DHAKA-01: breaches its threshold -> stays ACTIVE.
 *   - Demo Bolt Pack @ DHAKA-01: breaches its threshold, then a seeded
 *     restock pushes it back over the line -> ends up RESOLVED, with the
 *     auto-resolve happening through the normal LedgerService -> AlertService
 *     path (a further receipt is posted, not a manual status edit).
 *   - Demo Bolt Pack @ CTG-01: breaches its threshold -> stays ACTIVE.
 *   - Demo Widget @ DHAKA-01 and @ CTG-01: thresholds are set below current
 *     stock, so no alert is raised - shows the "healthy" case too.
 */
class ReorderRuleAlertSeeder extends Seeder
{
    public function run(AlertService $alertService, LedgerService $ledgerService): void
    {
        if (ReorderRule::query()->exists()) {
            $this->command?->info('ReorderRuleAlertSeeder: reorder rules already exist, skipping.');

            return;
        }

        $warehouseStaff = User::where('role', Role::WarehouseStaff)->first()
            ?? User::where('role', Role::Admin)->firstOrFail();

        $dhaka = Warehouse::where('code', 'DHAKA-01')->firstOrFail();
        $ctg = Warehouse::where('code', 'CTG-01')->firstOrFail();

        $widget = Product::where('sku', 'DEMO-001')->firstOrFail();
        $bolt = Product::where('sku', 'DEMO-002')->firstOrFail();
        $cable = Product::where('sku', 'DEMO-003')->firstOrFail();

        $rules = [
            // [product, warehouse, min_level, max_level]
            [$cable, $dhaka, 10, 40], // available 3 -> stays ACTIVE
            [$bolt, $dhaka, 40, 120],  // available 35 -> ACTIVE, then resolved below
            [$bolt, $ctg, 20, 60],    // available 15 -> stays ACTIVE
            [$widget, $dhaka, 50, 150],// available 70 -> healthy, no alert
            [$widget, $ctg, 20, 80],  // available 40 -> healthy, no alert
        ];

        foreach ($rules as [$product, $warehouse, $minLevel, $maxLevel]) {
            $rule = ReorderRule::create([
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'min_level' => $minLevel,
                'max_level' => $maxLevel,
            ]);

            $alertService->evaluate($rule->product_id, $rule->warehouse_id);
        }

        // Restock the bolt pack at Dhaka so its alert auto-resolves through
        // the normal path: LedgerService::post() -> AlertService::evaluate().
        $ledgerService->post($bolt->id, $dhaka->id, StockLedger::TYPE_RECEIPT, 10, 'seed', null, $warehouseStaff->id, notes: 'Seeded restock to demonstrate auto-resolve');

        $this->command?->info('ReorderRuleAlertSeeder: seeded reorder rules and alerts.');
    }
}
