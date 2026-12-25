<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\Inventory\Transfer;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// From the StockWise root, run php vendor/bin/phpunit tests/Feature/WarehouseTransferTest.php
class WarehouseTransferTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;
    private Warehouse $source;
    private Warehouse $destination;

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
        $staff = User::factory()->create(['role' => Role::WarehouseStaff]);
        $this->actingAs($staff);
        $this->source = Warehouse::create(['code' => 'D', 'name' => 'Dhaka']);
        $this->destination = Warehouse::create(['code' => 'C', 'name' => 'Chattogram']);
        $this->product = Product::create([
            'sku' => 'B-31', 'name' => 'Bolt', 'category' => 'Parts',
            'unit_of_measure' => 'pcs', 'unit_cost' => 3, 'minimum_stock_level' => 0,
            'status' => 'active',
        ]);
        // Begin with ten units in Dhaka and no stock in Chattogram.
        $this->post("/warehouses/{$this->source->id}/opening-stock", [
            'product_id' => $this->product->id,
            'quantity' => '10',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->checkStock(10, 0);
    }

    private function requestData(string $quantity): array
    {
        return [
            'source_warehouse_id' => $this->source->id,
            'destination_warehouse_id' => $this->destination->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
        ];
    }

    private function draft(): Transfer
    {
        $this->post('/transfers', $this->requestData('6'))->assertSessionHasNoErrors();

        return Transfer::sole();
    }

    private function receipt(Transfer $transfer, string $received, string $accepted): array
    {
        return ['items' => [[
            'transfer_item_id' => $transfer->items()->sole()->id,
            'received_quantity' => $received,
            'accepted_quantity' => $accepted,
        ]]];
    }

    private function checkStock(int $from, int $to): void
    {
        foreach ([[$this->source, $from], [$this->destination, $to]] as [$warehouse, $expected]) {
            $this->assertSame($expected, StockLedger::stockOnHand($this->product->id, $warehouse->id));
            $balance = StockBalance::where('product_id', $this->product->id)
                ->where('warehouse_id', $warehouse->id)->value('on_hand');
            $this->assertEquals((float) $expected, (float) ($balance ?? 0));
        }
    }

    public function test_invalid_draft_quantities_never_move_stock(): void
    {
        foreach (['1.5', '0', '-1', '100000000'] as $quantity) {
            $this->post('/transfers', $this->requestData($quantity))
                ->assertSessionHasErrors('items.0.quantity');
        }
        $this->assertDatabaseCount('transfers', 0);
        $this->checkStock(10, 0);
    }

    public function test_old_fractional_draft_cannot_be_rounded_at_dispatch(): void
    {
        $transfer = $this->draft();
        $transfer->items()->sole()->update(['requested_quantity' => '1.5000']);
        $this->patch("/transfers/{$transfer->id}/dispatch")->assertSessionHasErrors('items');
        $this->assertSame('draft', $transfer->refresh()->status);
        $this->checkStock(10, 0);
    }

    public function test_product_deactivated_after_drafting_cannot_be_dispatched(): void
    {
        $transfer = $this->draft();
        $this->product->deactivate();
        $this->patch("/transfers/{$transfer->id}/dispatch")->assertSessionHasErrors('items');
        $this->assertSame('draft', $transfer->refresh()->status);
        $this->checkStock(10, 0);
    }

    public function test_fractional_receipt_or_acceptance_is_rejected(): void
    {
        $transfer = $this->draft();
        $url = "/transfers/{$transfer->id}";
        $this->patch("$url/dispatch")->assertSessionHasNoErrors();
        $this->patch("$url/receive", $this->receipt($transfer, '1.5', '1'))
            ->assertSessionHasErrors('items.0.received_quantity');
        $this->patch("$url/receive", $this->receipt($transfer, '2', '1.5'))
            ->assertSessionHasErrors('items.0.accepted_quantity');
        $this->assertSame('in_transit', $transfer->refresh()->status);
        $this->checkStock(4, 0);
    }

    public function test_legacy_fractional_shipment_needs_review_before_receipt(): void
    {
        $transfer = $this->draft();
        $url = "/transfers/{$transfer->id}";
        $this->patch("$url/dispatch")->assertSessionHasNoErrors();
        // Simulate an old document whose ledger quantity was rounded up.
        $transfer->items()->sole()->update(['dispatched_quantity' => '5.5000']);
        $this->patch("$url/receive", $this->receipt($transfer, '1', '1'))->assertSessionHasErrors('items');
        $this->checkStock(4, 0);
    }

    public function test_only_accepted_units_reach_the_destination(): void
    {
        $transfer = $this->draft();
        $url = "/transfers/{$transfer->id}";
        $this->checkStock(10, 0);
        $this->patch("$url/dispatch")->assertSessionHasNoErrors();
        $this->checkStock(4, 0);
        $this->patch("$url/receive", $this->receipt($transfer, '4', '3'))->assertSessionHasNoErrors();
        $this->assertSame('partially_received', $transfer->refresh()->status);
        $this->checkStock(4, 3);
        $this->patch("$url/receive", $this->receipt($transfer, '2', '2'))->assertSessionHasNoErrors();
        $this->assertSame('received', $transfer->refresh()->status);
        $this->checkStock(4, 5);
    }

    public function test_partial_receipt_flags_outstanding_and_rejected_units_separately(): void
    {
        $transfer = $this->draft();
        $url = '/transfers/'.$transfer->id;
        $this->patch("$url/dispatch")->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('Awaiting receipt')->assertDontSee('6 outstanding');

        $receipt = $this->receipt($transfer, '4', '3');
        $receipt['items'][0]['notes'] = 'One damaged <box>';
        $this->patch("$url/receive", $receipt)->assertSessionHasNoErrors();
        $this->get($url)->assertOk()
            ->assertSee('2 outstanding')->assertSee('1 rejected')
            ->assertSee('One damaged <box>')->assertDontSee('One damaged <box>', false);

        $this->patch("$url/receive", $this->receipt($transfer, '2', '2'))->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create(['role' => Role::Auditor]));
        $this->get($url)->assertOk()
            ->assertDontSee('2 outstanding')->assertSee('1 rejected')
            ->assertSee('One damaged <box>')->assertDontSee('Fully accepted');
        $this->checkStock(4, 5);
    }

    public function test_full_acceptance_is_distinct_from_a_rejection(): void
    {
        $transfer = $this->draft();
        $url = '/transfers/'.$transfer->id;
        $this->get($url)->assertOk()->assertDontSee('Fully accepted');
        $this->patch("$url/dispatch")->assertSessionHasNoErrors();
        $this->patch("$url/receive", $this->receipt($transfer, '6', '6'))->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('Fully accepted')
            ->assertDontSee(' outstanding')->assertDontSee(' rejected');
        $this->checkStock(4, 6);
    }

    public function test_transfer_forms_use_whole_unit_steps(): void
    {
        $this->get('/transfers/create')->assertOk()
            ->assertSee('step="1"', false)
            ->assertSee('min="1"', false)
            ->assertSee('max="99999999"', false)
            ->assertDontSee('min="0.0001"', false)
            ->assertDontSee('max="99999999.9999"', false)
            ->assertDontSee('step="0.0001"', false);
        $url = '/transfers/'.$this->draft()->id;
        $this->patch("$url/dispatch")->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('step="1"', false)
            ->assertDontSee('step="0.0001"', false);
    }

    public function test_dispatch_rechecks_available_stock_after_reservations(): void
    {
        $transfer = $this->draft();
        // Ten on hand minus three reserved and two allocated leaves five available.
        StockBalance::where('warehouse_id', $this->source->id)->sole()
            ->update(['reserved' => 3, 'allocated' => 2]);
        $this->patch("/transfers/{$transfer->id}/dispatch")->assertSessionHasErrors('stock');
        $this->assertSame('draft', $transfer->refresh()->status);
        $this->checkStock(10, 0);
    }

    public function test_invalid_or_repeated_actions_cannot_duplicate_stock(): void
    {
        $transfer = $this->draft();
        $url = "/transfers/{$transfer->id}";
        $six = $this->receipt($transfer, '6', '6');
        $this->patch("$url/receive", $six)->assertSessionHasErrors();
        $this->checkStock(10, 0);
        $this->patch("$url/dispatch")->assertSessionHasNoErrors();
        $this->patch("$url/dispatch")->assertSessionHasErrors();
        $this->patch("$url/receive", $this->receipt($transfer, '3', '4'))->assertSessionHasErrors();
        $this->patch("$url/receive", $this->receipt($transfer, '7', '7'))->assertSessionHasErrors();
        $this->checkStock(4, 0);
        $this->patch("$url/receive", $six)->assertSessionHasNoErrors();
        $this->patch("$url/receive", $six)->assertSessionHasErrors();
        $this->checkStock(4, 6);
        $this->assertDatabaseCount('stock_ledgers', 3);
        foreach (['transfer_out' => -6, 'transfer_in' => 6] as $type => $qty) {
            $this->assertDatabaseHas('stock_ledgers', [
                'reference_type' => 'transfer', 'reference_id' => $transfer->id,
                'type' => $type, 'quantity' => $qty,
            ]);
        }
    }

    public function test_auditor_can_view_but_cannot_manage_transfers(): void
    {
        $transfer = $this->draft();
        $url = "/transfers/{$transfer->id}";
        $this->get('/transfers')->assertOk()->assertSee('Create Transfer');
        $this->get($url)->assertOk()->assertSee('Dispatch Transfer')->assertSee('Cancel Transfer');

        $auditor = User::factory()->create(['role' => Role::Auditor]);
        $this->actingAs($auditor);
        $this->get('/transfers')->assertOk()->assertDontSee('Create Transfer');
        $this->get('/transfers/create')->assertForbidden();
        $this->get($url)->assertOk()->assertDontSee('Dispatch Transfer')->assertDontSee('Cancel Transfer');
        $this->post('/transfers', $this->requestData('1'))->assertForbidden();
        $this->patch("$url/dispatch")->assertForbidden();
        $this->patch("$url/cancel")->assertForbidden();
        $this->checkStock(10, 0);

        $this->actingAs(User::factory()->create(['role' => Role::Admin]));
        $this->patch("$url/dispatch")->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('Receive Transfer');
        $this->actingAs($auditor);
        $this->get($url)->assertOk()->assertDontSee('Receive Transfer');
        $this->patch("$url/receive", $this->receipt($transfer, '6', '6'))->assertForbidden();
        $this->checkStock(4, 0);
    }
}
