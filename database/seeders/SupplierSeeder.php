<?php

namespace Database\Seeders;

use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use Illuminate\Database\Seeder;

/**
 * Demo suppliers (+ a few demo products so linking can be tested before the
 * Product feature is finished). Safe to run repeatedly.
 */
class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        $suppliers = [
            ['name' => 'Acme Industrial Supplies', 'contact_person' => 'Rahim Uddin', 'email' => 'sales@acme.test', 'phone' => '+880 1711-000001', 'address' => 'Dhaka', 'payment_terms' => 'Net 30', 'lead_time_days' => 7, 'status' => 'active'],
            ['name' => 'Global Parts Ltd', 'contact_person' => 'Nadia Karim', 'email' => 'orders@globalparts.test', 'phone' => '+880 1711-000002', 'address' => 'Chattogram', 'payment_terms' => 'Net 45', 'lead_time_days' => 14, 'status' => 'active'],
            ['name' => 'Old Town Traders', 'contact_person' => 'Selim Hasan', 'email' => 'info@oldtown.test', 'phone' => '+880 1711-000003', 'address' => 'Khulna', 'payment_terms' => 'Cash on delivery', 'lead_time_days' => 3, 'status' => 'inactive'],
        ];

        foreach ($suppliers as $row) {
            Supplier::updateOrCreate(['name' => $row['name']], $row);
        }

        $products = [
            ['sku' => 'DEMO-001', 'name' => 'Demo Widget'],
            ['sku' => 'DEMO-002', 'name' => 'Demo Bolt Pack'],
            ['sku' => 'DEMO-003', 'name' => 'Demo Cable Reel'],
        ];

        $created = [];
        Product::unguarded(function () use ($products, &$created) {
            foreach ($products as $row) {
              $created[] = Product::firstOrCreate(['sku' => $row['sku']], [
    'name' => $row['name'],
    'status' => 'active',
    'category' => 'Electronics',
    'unit_of_measure' => 'pcs',
]);
            }
        });

        $acme = Supplier::where('name', 'Acme Industrial Supplies')->first();

        foreach ([$created[0]->id => '12.5000', $created[1]->id => '3.2500'] as $productId => $price) {
            if (! $acme->products()->whereKey($productId)->exists()) {
                $acme->linkProduct($productId, $price);
            }
        }
    }
}
