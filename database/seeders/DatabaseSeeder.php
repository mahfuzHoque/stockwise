<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => Role::Admin,
        ]);

        $this->call([
            RoleUserSeeder::class,         // one demo user per role
            SupplierSeeder::class,         // Feature 7 (also creates demo products)
            WarehouseSeeder::class,        // prerequisite for the two seeders below (was missing)
            StockLedgerSeeder::class,      // Feature 3
            ReorderRuleAlertSeeder::class, // Feature 5 (must run after StockLedgerSeeder)
            BudgetSeeder::class,           // Feature 22
        ]);
    }
}
