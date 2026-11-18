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
            RoleUserSeeder::class,   // one demo user per role
            SupplierSeeder::class,   // Feature 7
            BudgetSeeder::class,     // Feature 22
        ]);
    }
}
