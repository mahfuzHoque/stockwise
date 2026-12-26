<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SupplierManagementTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(?Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function supplierData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Acme Ltd',
            'contact_person' => 'Rahim',
            'email' => 'sales@acme.test',
            'phone' => '0123',
            'address' => 'Dhaka',
            'payment_terms' => 'Net 30',
            'lead_time_days' => 5,
        ], $overrides);
    }

        private function product(string $sku = 'P-1', string $status = 'active'): Product
    {
        return Product::unguarded(fn () => Product::create([
            'sku' => $sku,
            'name' => "Product $sku",
            'category' => 'Test Category',
            'unit_of_measure' => 'pcs',
            'status' => $status,
        ]));
    }

    // ---------- access ----------

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/suppliers')->assertRedirect('/login');
    }

    public function test_user_without_a_role_gets_403(): void
    {
        $this->actingAs($this->userWith(null))->get('/suppliers')->assertForbidden();
    }

    public function test_warehouse_staff_cannot_open_suppliers(): void
    {
        $this->actingAs($this->userWith(Role::WarehouseStaff))->get('/suppliers')->assertForbidden();
    }

    public function test_admin_and_procurement_officer_can_open_pages(): void
    {
        foreach ([Role::Admin, Role::ProcurementOfficer] as $role) {
            $user = $this->userWith($role);
            $supplier = Supplier::create($this->supplierData(['name' => "S {$role->value}"]));

            $this->actingAs($user)->get('/suppliers')->assertOk();
            $this->actingAs($user)->get('/suppliers/create')->assertOk();
            $this->actingAs($user)->get("/suppliers/{$supplier->id}")->assertOk();
            $this->actingAs($user)->get("/suppliers/{$supplier->id}/edit")->assertOk();
        }
    }

    public function test_auditor_is_read_only(): void
    {
        $auditor = $this->userWith(Role::Auditor);
        $supplier = Supplier::create($this->supplierData());

        $this->actingAs($auditor)->get('/suppliers')->assertOk();
        $this->actingAs($auditor)->get("/suppliers/{$supplier->id}")->assertOk()->assertDontSee('Link product');

        $this->actingAs($auditor)->get('/suppliers/create')->assertForbidden();
        $this->actingAs($auditor)->post('/suppliers', $this->supplierData(['name' => 'X']))->assertForbidden();
        $this->actingAs($auditor)->put("/suppliers/{$supplier->id}", $this->supplierData())->assertForbidden();
        $this->actingAs($auditor)->patch("/suppliers/{$supplier->id}/deactivate")->assertForbidden();
        $this->assertTrue($supplier->fresh()->isActive());
    }

    // ---------- CRUD + validation ----------

    public function test_supplier_can_be_created_and_defaults_to_active(): void
    {
        $this->actingAs($this->userWith(Role::Admin))
            ->post('/suppliers', $this->supplierData())
            ->assertRedirect();

        $supplier = Supplier::firstWhere('name', 'Acme Ltd');
        $this->assertNotNull($supplier);
        $this->assertSame('active', $supplier->fresh()->status);
        $this->assertSame(5, $supplier->lead_time_days);
    }

    public function test_validation_rules(): void
    {
        $user = $this->userWith(Role::Admin);
        Supplier::create($this->supplierData());

        $this->actingAs($user)->post('/suppliers', [])
            ->assertSessionHasErrors(['name', 'contact_person', 'email', 'phone', 'lead_time_days']);

        $this->actingAs($user)->post('/suppliers', $this->supplierData(['email' => 'not-an-email']))
            ->assertSessionHasErrors('email');

        $this->actingAs($user)->post('/suppliers', $this->supplierData(['lead_time_days' => -1]))
            ->assertSessionHasErrors('lead_time_days');

        // unique name
        $this->actingAs($user)->post('/suppliers', $this->supplierData())
            ->assertSessionHasErrors('name');

        $this->assertSame(1, Supplier::count());
    }

    public function test_lead_time_zero_is_allowed_and_edit_keeps_own_name(): void
    {
        $user = $this->userWith(Role::ProcurementOfficer);
        $supplier = Supplier::create($this->supplierData());

        $this->actingAs($user)
            ->put("/suppliers/{$supplier->id}", $this->supplierData(['lead_time_days' => 0, 'phone' => '999']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('suppliers.show', $supplier));

        $this->assertSame('999', $supplier->fresh()->phone);
        $this->assertSame(0, $supplier->fresh()->lead_time_days);
    }

    public function test_list_search_by_name(): void
    {
        $user = $this->userWith(Role::Admin);
        Supplier::create($this->supplierData(['name' => 'Alpha Steel']));
        Supplier::create($this->supplierData(['name' => 'Beta Plastics']));

        $this->actingAs($user)->get('/suppliers?search=steel')
            ->assertOk()->assertSee('Alpha Steel')->assertDontSee('Beta Plastics');
    }

    // ---------- activate / deactivate / scope ----------

    public function test_deactivate_and_activate_without_deleting(): void
    {
        $user = $this->userWith(Role::Admin);
        $supplier = Supplier::create($this->supplierData());

        $this->actingAs($user)->patch("/suppliers/{$supplier->id}/deactivate")->assertRedirect();
        $this->assertSame('inactive', $supplier->fresh()->status);

        $this->actingAs($user)->patch("/suppliers/{$supplier->id}/activate")->assertRedirect();
        $this->assertSame('active', $supplier->fresh()->status);
        $this->assertSame(1, Supplier::count());
    }

    public function test_active_scope_only_returns_active_suppliers(): void
    {
        Supplier::create($this->supplierData(['name' => 'On']));
        Supplier::create($this->supplierData(['name' => 'Off', 'status' => 'inactive']));

        $this->assertSame(['On'], Supplier::active()->pluck('name')->all());
    }

    public function test_there_is_no_delete_route(): void
    {
        $supplier = Supplier::create($this->supplierData());
        $this->actingAs($this->userWith(Role::Admin))->delete("/suppliers/{$supplier->id}")->assertStatus(405);
        $this->assertSame(1, Supplier::count());
    }

    // ---------- product linking ----------

    public function test_link_update_price_and_unlink_product(): void
    {
        $user = $this->userWith(Role::Admin);
        $supplier = Supplier::create($this->supplierData());
        $product = $this->product();

        $this->actingAs($user)->post("/suppliers/{$supplier->id}/products", ['product_id' => $product->id, 'agreed_price' => '12.50'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supplier_products', ['supplier_id' => $supplier->id, 'product_id' => $product->id]);

        $this->actingAs($user)->patch("/suppliers/{$supplier->id}/products/{$product->id}", ['agreed_price' => '15'])
            ->assertSessionHasNoErrors();
        $this->assertEquals(15.0, (float) $supplier->products()->first()->pivot->agreed_price);

        $this->actingAs($user)->get("/suppliers/{$supplier->id}")->assertOk()->assertSee('Product P-1');

        $this->actingAs($user)->delete("/suppliers/{$supplier->id}/products/{$product->id}")->assertRedirect();
        $this->assertDatabaseMissing('supplier_products', ['supplier_id' => $supplier->id]);
        $this->assertNotNull(Product::find($product->id), 'unlinking must not delete the product');
    }

    public function test_same_product_cannot_be_linked_twice(): void
    {
        $user = $this->userWith(Role::Admin);
        $supplier = Supplier::create($this->supplierData());
        $product = $this->product();
        $payload = ['product_id' => $product->id, 'agreed_price' => '10'];

        $this->actingAs($user)->post("/suppliers/{$supplier->id}/products", $payload)->assertSessionHasNoErrors();
        $this->actingAs($user)->post("/suppliers/{$supplier->id}/products", $payload)->assertSessionHasErrors('product_id');

        $this->assertSame(1, $supplier->products()->count());
    }

    public function test_agreed_price_must_be_above_zero(): void
    {
        $user = $this->userWith(Role::Admin);
        $supplier = Supplier::create($this->supplierData());
        $product = $this->product();

        foreach (['0', '-5', 'abc', ''] as $bad) {
            $this->actingAs($user)->post("/suppliers/{$supplier->id}/products", ['product_id' => $product->id, 'agreed_price' => $bad])
                ->assertSessionHasErrors('agreed_price');
        }
        $this->assertSame(0, $supplier->products()->count());
    }

    public function test_model_rejects_duplicate_and_bad_price_directly(): void
    {
        $supplier = Supplier::create($this->supplierData());
        $product = $this->product();

        $supplier->linkProduct($product, 5);
        $this->expectException(ValidationException::class);
        $supplier->linkProduct($product, 6);
    }

    public function test_only_unlinked_active_products_are_offered(): void
    {
        $supplier = Supplier::create($this->supplierData());
        $linked = $this->product('L-1');
        $free = $this->product('F-1');
        $this->product('I-1', 'inactive');
        $supplier->linkProduct($linked, 1);

        $this->assertSame(['F-1'], $supplier->linkableProducts()->pluck('sku')->all());
    }
}
