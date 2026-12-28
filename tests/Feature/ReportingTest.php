<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Inventory\ReorderRule;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\Budget;
use App\Models\Procurement\Inspection;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\ReportService;
use Tests\Support\PurchaseOrderTestCase;

class ReportingTest extends PurchaseOrderTestCase
{
    private function move(string $type, int $quantity, ?string $cost = null, ?Warehouse $warehouse = null): void
    {
        app(LedgerService::class)->post($this->bolt->id, ($warehouse ?? $this->warehouse)->id, $type, $quantity, 'test', null, $this->officer->id, unitCost: $cost);
    }

    private function build(string $report, array $filters = []): array
    {
        return app(ReportService::class)->build($report, $filters + ['from' => today()->subDay()->toDateString(), 'to' => today()->toDateString()]);
    }

    public function test_value_follows_the_weighted_average_cost(): void
    {
        $other = Warehouse::create(['code' => 'C', 'name' => 'Chattogram']);
        $this->move(StockLedger::TYPE_RECEIPT, 10, '2.0000');
        $this->move(StockLedger::TYPE_RECEIPT, 30, '4.0000'); // (20 + 120) / 40 = 3.50
        $this->move(StockLedger::TYPE_ISSUE, -20);            // Leaves the average at 3.50.
        $this->move(StockLedger::TYPE_TRANSFER_OUT, -5);
        $this->move(StockLedger::TYPE_TRANSFER_IN, 5, null, $other);
        $this->move(StockLedger::TYPE_RECEIPT, 20, '5.0000'); // (70 + 100) / 40 = 4.25

        $report = $this->build('valuation');
        $this->assertSame([
            ['SKU-Bolt', 'Bolt', 'Chattogram', 5, '4.2500', '21.25'],
            ['SKU-Bolt', 'Bolt', 'Dhaka', 35, '4.2500', '148.75'],
        ], $report['rows']);
        $this->assertSame('170.00', $report['summary']['Total value']);
        $this->assertSame('21.25', $this->build('valuation', ['warehouse_id' => $other->id])['summary']['Total value']);
        $this->assertSame([], $this->build('valuation', ['to' => today()->subDay()->toDateString()])['rows']);
    }

    public function test_opening_stock_keeps_its_cost_and_a_missing_cost_uses_the_product_cost(): void
    {
        $this->nut->update(['unit_cost' => 7]);
        $this->actingAs(User::factory()->create(['role' => Role::WarehouseStaff]));
        foreach ([[$this->bolt->id, '3.5'], [$this->nut->id, null]] as [$id, $cost]) {
            $this->post("/warehouses/{$this->warehouse->id}/opening-stock", ['product_id' => $id, 'quantity' => 2, 'unit_cost' => $cost])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(['7.00', '14.00'], array_column($this->build('valuation')['rows'], 5));
    }

    public function test_stock_without_a_cost_takes_the_first_known_cost(): void
    {
        $this->move(StockLedger::TYPE_RECEIPT, 60);
        $this->assertSame('0.00', $this->build('valuation')['summary']['Total value']);
        $this->move(StockLedger::TYPE_RECEIPT, 40, '3.2500');
        $this->assertSame('325.00', $this->build('valuation')['summary']['Total value']);
    }

    public function test_supplier_performance_counts_quality_and_ignores_quarantine_releases(): void
    {
        Budget::create([
            'name' => 'Operations', 'scope_type' => 'department', 'scope_value' => 'Operations',
            'period_start' => today()->subDay(), 'period_end' => today()->addMonth(), 'limit_amount' => 100,
        ]);
        $this->post('/purchase-orders', ['expected_delivery_date' => today()->toDateString(), 'quantities' => [$this->bolt->id => 20]] + $this->data())
            ->assertSessionHasNoErrors();
        $order = PurchaseOrder::sole();
        $line = $order->items->sole()->id;
        $this->patch("/purchase-orders/{$order->id}/submit", ['scope_type' => 'department', 'scope_value' => 'Operations']);
        $this->actingAs(User::factory()->create(['role' => Role::Approver]))->patch("/purchase-orders/{$order->id}/approve");
        $this->actingAs(User::factory()->create(['role' => Role::WarehouseStaff]));
        $this->post("/receiving/{$order->id}", [
            'delivery_reference' => 'D-1', 'quantities' => [$line => 8], 'rejected' => [$line => 1],
            'quarantined' => [$line => 3], 'reasons' => [$line => 'Rust'],
        ])->assertSessionHasNoErrors();
        $this->patch('/inspections/'.Inspection::sole()->id.'/resolve', ['release_quantity' => 2, 'resolution_note' => 'Cleaned'])
            ->assertSessionHasNoErrors();
        $this->travel(1)->days(); // The second delivery is one day late.
        $this->post("/receiving/{$order->id}", ['delivery_reference' => 'D-2', 'quantities' => [$line => 6]])->assertSessionHasNoErrors();

        // 16 accepted of 20 ordered, and 2 rejected of 18 decided.
        $this->assertSame(
            [['Metro Parts', 1, 2, '50.0%', 20, 16, '80.0%', 2, '11.1%']],
            $this->build('supplier-performance', ['from' => today()->subDays(2)->toDateString()])['rows'],
        );
        $purchasing = $this->build('purchasing', ['from' => today()->subDays(2)->toDateString()]);
        $this->assertSame('24.69', $purchasing['summary']['Approved value']);
        $this->assertSame([], $this->build('purchasing', ['from' => today()->toDateString()])['rows']);
    }

    public function test_movements_and_shortages_respect_dates_and_warehouse(): void
    {
        $other = Warehouse::create(['code' => 'C', 'name' => 'Chattogram']);
        ReorderRule::create(['product_id' => $this->bolt->id, 'warehouse_id' => $this->warehouse->id, 'min_level' => 10]);
        $this->move(StockLedger::TYPE_RECEIPT, 12);
        $this->move(StockLedger::TYPE_ISSUE, -5);

        $this->assertSame(['Units in' => 12, 'Units out' => 5, 'Net change' => 7], $this->build('movements')['summary']);
        $this->assertSame(3, $this->build('shortages')['rows'][0][6]);
        foreach (['movements', 'shortages'] as $report) {
            $this->assertSame([], $this->build($report, ['warehouse_id' => $other->id])['rows']);
            $this->assertSame([], $this->build($report, ['to' => today()->subDay()->toDateString()])['rows']);
        }
    }

    public function test_roles_limit_reports_and_their_exports(): void
    {
        $everything = ['movements', 'valuation', 'supplier-performance', 'purchasing', 'shortages'];
        $allowed = [
            'admin' => $everything, 'approver' => $everything, 'senior_manager' => $everything, 'auditor' => $everything,
            'warehouse_staff' => ['movements', 'shortages'],
            'procurement_officer' => ['supplier-performance', 'purchasing', 'shortages'],
        ];
        foreach ($allowed as $role => $reports) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get('/reports')->assertRedirect("/reports/{$reports[0]}");
            foreach ($everything as $report) {
                $status = in_array($report, $reports, true) ? 200 : 403;
                $this->get("/reports/{$report}")->assertStatus($status);
                $this->get("/reports/{$report}/export/csv")->assertStatus($status);
            }
        }
        $this->get('/reports/unknown')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => null]))->get('/reports')->assertForbidden();
    }

    public function test_exports_match_the_page_and_bad_dates_are_refused(): void
    {
        $this->bolt->update(['name' => '=1+1']);
        $this->move(StockLedger::TYPE_RECEIPT, 4);
        $this->actingAs(User::factory()->create(['role' => Role::Auditor]));

        $csv = $this->get('/reports/movements/export/csv')->assertOk()->assertDownload()->streamedContent();
        $this->assertStringContainsString("SKU-Bolt,'=1+1,Dhaka,4,Test", $csv);
        $pdf = $this->get('/reports/movements/export/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get('/reports/movements/export/xlsx')->assertNotFound();
        $this->get('/reports/movements?from=2026-12-31&to=2026-12-01')->assertSessionHasErrors('to');
    }
}
