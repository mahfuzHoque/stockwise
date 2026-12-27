<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Location;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use Tests\Support\PurchaseOrderTestCase;

class LocationsAndLedgerTest extends PurchaseOrderTestCase
{
    private Location $shelf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => Role::WarehouseStaff]));
        $this->post("/warehouses/{$this->warehouse->id}/locations", ['zone' => 'A', 'rack' => '1', 'bin' => '2'])->assertSessionHasNoErrors();
        $this->shelf = Location::sole();
    }

    private function opening(int $quantity, ?int $location = null): void
    {
        $this->post("/warehouses/{$this->warehouse->id}/opening-stock", [
            'product_id' => $this->bolt->id, 'quantity' => $quantity, 'location_id' => $location,
        ])->assertSessionHasNoErrors();
    }

    private function entry(array $changes)
    {
        return $this->post('/ledger', $changes + [
            'product_id' => $this->bolt->id, 'warehouse_id' => $this->warehouse->id, 'type' => 'issue', 'quantity' => 1,
        ]);
    }

    public function test_locations_are_unique_and_cannot_be_removed_once_used(): void
    {
        $this->post("/warehouses/{$this->warehouse->id}/locations", ['zone' => 'A', 'rack' => '1', 'bin' => '2'])->assertSessionHasErrors('bin');
        $this->post("/warehouses/{$this->warehouse->id}/locations", ['zone' => 'A', 'rack' => '1', 'bin' => '3'])->assertSessionHasNoErrors();
        $this->delete('/locations/'.Location::where('bin', '3')->sole()->id)->assertSessionHasNoErrors();
        $this->opening(5, $this->shelf->id);
        $this->delete("/locations/{$this->shelf->id}")->assertSessionHasErrors('location');
        $this->get("/warehouses/{$this->warehouse->id}")->assertOk()->assertSee('A / 1 / 2')->assertSee('Stock by location');
    }

    public function test_an_issue_takes_stock_from_the_chosen_location_only(): void
    {
        $this->opening(5, $this->shelf->id);
        $this->opening(3);
        $this->entry(['quantity' => 6, 'location_id' => $this->shelf->id])->assertSessionHasErrors('location_id');
        $this->entry(['quantity' => 4])->assertSessionHasErrors('location_id');
        $this->entry(['quantity' => 4, 'location_id' => $this->shelf->id])->assertSessionHasNoErrors();

        $this->assertSame(1, StockLedger::stockAtLocation($this->bolt->id, $this->warehouse->id, $this->shelf->id));
        $this->assertSame(3, StockLedger::stockAtLocation($this->bolt->id, $this->warehouse->id, null));
        $this->assertSame('4.0000', StockBalance::sole()->on_hand);
        $this->get('/ledger')->assertOk()->assertSee('A / 1 / 2')->assertSee('-4');
    }

    public function test_bad_entries_are_refused_and_stock_never_goes_below_zero(): void
    {
        $this->opening(5);
        $other = Warehouse::create(['code' => 'C', 'name' => 'Chattogram']);
        $foreign = $other->locations()->create(['zone' => 'Z', 'rack' => '9', 'bin' => '9']);
        $this->entry(['location_id' => $foreign->id])->assertSessionHasErrors('location_id');
        $this->entry(['type' => 'adjustment', 'direction' => 'decrease', 'quantity' => 6])->assertSessionHasErrors('quantity');
        $this->entry(['type' => 'adjustment'])->assertSessionHasErrors('direction');
        $this->entry(['type' => 'receipt'])->assertSessionHasErrors('type');
        $this->assertDatabaseCount('stock_ledgers', 1);
    }

    public function test_a_mistake_is_reversed_once_and_no_edit_route_exists(): void
    {
        $this->opening(5);
        $this->entry(['quantity' => 2])->assertSessionHasNoErrors();
        $id = StockLedger::latest('id')->first()->id;
        $this->get("/ledger/{$id}")->assertOk()->assertSee('Post reversing entry');
        $this->post("/ledger/{$id}/reverse", ['notes' => 'Wrong count'])->assertSessionHasNoErrors();
        $this->post("/ledger/{$id}/reverse")->assertSessionHasErrors('reverse');
        $this->assertSame('5.0000', StockBalance::sole()->on_hand);
        $this->put("/ledger/{$id}", ['quantity' => 9])->assertStatus(405);
        $this->delete("/ledger/{$id}")->assertStatus(405);
    }

    public function test_roles_control_warehouse_changes_and_ledger_access(): void
    {
        $this->get('/ledger/create')->assertOk()->assertSee('A / 1 / 2');
        foreach ([Role::Auditor, Role::Approver] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get('/ledger')->assertOk()->assertDontSee('Record issue');
            $this->get('/warehouses')->assertOk()->assertDontSee('Add Warehouse');
            $this->entry([])->assertForbidden();
            $this->post('/warehouses', ['code' => 'X', 'name' => 'X'])->assertForbidden();
            $this->delete("/locations/{$this->shelf->id}")->assertForbidden();
        }
        $this->actingAs($this->officer)->get('/ledger')->assertForbidden();
    }
}
