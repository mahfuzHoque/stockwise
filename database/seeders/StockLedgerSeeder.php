<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Database\Seeder;

/**
 * Feature 3 - sample ledger entries for testing.
 *
 * Posted through LedgerService::post()/reverse() rather than
 * StockLedger::create() directly, so this seeder exercises exactly the same
 * code path the application uses - and, as a side effect, StockBalance and
 * Feature 5's alerts get seeded consistently for free. Safe to run more
 * than once: it only posts new entries when neither product has any ledger
 * history yet, so re-running `db:seed` doesn't keep stacking entries.
 */
class StockLedgerSeeder extends Seeder
{
    public function run(LedgerService $ledgerService): void
    {
        if (StockLedger::query()->exists()) {
            $this->command?->info('StockLedgerSeeder: ledger already has entries, skipping.');

            return;
        }

        $warehouseStaff = User::where('role', Role::WarehouseStaff)->first()
            ?? User::where('role', Role::Admin)->firstOrFail();

        $dhaka = Warehouse::where('code', 'DHAKA-01')->firstOrFail();
        $ctg = Warehouse::where('code', 'CTG-01')->firstOrFail();

        $widget = Product::where('sku', 'DEMO-001')->firstOrFail();
        $bolt = Product::where('sku', 'DEMO-002')->firstOrFail();
        $cable = Product::where('sku', 'DEMO-003')->firstOrFail();

        // Opening receipts.
        $ledgerService->post($widget->id, $dhaka->id, StockLedger::TYPE_RECEIPT, 100, 'seed', null, $warehouseStaff->id, notes: 'Opening stock (seeded)');
        $ledgerService->post($bolt->id, $dhaka->id, StockLedger::TYPE_RECEIPT, 50, 'seed', null, $warehouseStaff->id, notes: 'Opening stock (seeded)');
        $ledgerService->post($cable->id, $dhaka->id, StockLedger::TYPE_RECEIPT, 20, 'seed', null, $warehouseStaff->id, notes: 'Opening stock (seeded)');
        $ledgerService->post($widget->id, $ctg->id, StockLedger::TYPE_RECEIPT, 40, 'seed', null, $warehouseStaff->id, notes: 'Opening stock (seeded)');

        // A transfer out of Dhaka and into Chattogram for the bolt pack.
        $ledgerService->post($bolt->id, $dhaka->id, StockLedger::TYPE_TRANSFER_OUT, -15, 'seed', null, $warehouseStaff->id, notes: 'Seeded transfer to CTG-01');
        $ledgerService->post($bolt->id, $ctg->id, StockLedger::TYPE_TRANSFER_IN, 15, 'seed', null, $warehouseStaff->id, notes: 'Seeded transfer from DHAKA-01');

        // Issues against normal demand - cable reel is deliberately driven
        // low so ReorderRuleAlertSeeder has something real to alert on.
        $ledgerService->post($cable->id, $dhaka->id, StockLedger::TYPE_ISSUE, -17, 'seed', null, $warehouseStaff->id, notes: 'Seeded demand issue');
        $ledgerService->post($widget->id, $dhaka->id, StockLedger::TYPE_ISSUE, -30, 'seed', null, $warehouseStaff->id, notes: 'Seeded demand issue');

        // A stock-count correction.
        $correction = $ledgerService->post($widget->id, $dhaka->id, StockLedger::TYPE_ADJUSTMENT, -2, 'seed', null, $warehouseStaff->id, notes: 'Seeded cycle-count correction (2 units damaged)');

        // A reversal, to demonstrate the append-only correction flow: this
        // posts a NEW row undoing the correction above, it does not edit it.
        $ledgerService->reverse($correction->id, $warehouseStaff->id, 'Seeded: correction was itself entered in error');

        $this->command?->info('StockLedgerSeeder: posted '.StockLedger::count().' ledger entries.');
    }
}
