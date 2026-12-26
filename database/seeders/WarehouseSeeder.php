<?php

namespace Database\Seeders;

use App\Models\MasterData\Warehouse;
use Illuminate\Database\Seeder;

/**
 * There was no warehouse seeder anywhere in the codebase before Feature 3/5
 * - StockLedgerSeeder and ReorderRuleAlertSeeder both need at least two real
 * warehouses to seed believable demo data into, so this was added as a
 * prerequisite. Safe to run repeatedly (updateOrCreate on the unique code).
 */
class WarehouseSeeder extends Seeder
{
    public function run(): void
    {
        $warehouses = [
            ['code' => 'DHAKA-01', 'name' => 'Dhaka Central Warehouse', 'location' => 'Tejgaon, Dhaka', 'is_active' => true],
            ['code' => 'CTG-01', 'name' => 'Chattogram Port Warehouse', 'location' => 'Chattogram', 'is_active' => true],
        ];

        foreach ($warehouses as $row) {
            Warehouse::updateOrCreate(['code' => $row['code']], $row);
        }
    }
}
