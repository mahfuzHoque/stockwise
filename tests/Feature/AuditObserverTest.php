<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Control\AuditLog;
use App\Models\Inventory\StockLedger;
use App\Models\Procurement\ApprovalThreshold;
use App\Models\Procurement\Budget;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use App\Services\LedgerService;
use Tests\Support\PurchaseOrderTestCase;

/** Feature 23: stock, orders, settings and master data are logged automatically. */
class AuditObserverTest extends PurchaseOrderTestCase
{
    private function budget(): Budget
    {
        return Budget::create([
            'name' => 'Operations', 'scope_type' => 'department', 'scope_value' => 'Operations',
            'period_start' => today()->subDay(), 'period_end' => today()->addDay(), 'limit_amount' => 100,
        ]);
    }

    private function approvedOrder(User $approver): PurchaseOrder
    {
        $this->budget();
        $order = $this->draft();
        $this->patch("/purchase-orders/{$order->id}/submit", ['scope_type' => 'department', 'scope_value' => 'Operations'])
            ->assertSessionHasNoErrors();
        $this->actingAs($approver)->patch("/purchase-orders/{$order->id}/approve")->assertSessionHasNoErrors();

        return $order;
    }

    private function postStock(string $type, int $quantity): StockLedger
    {
        return app(LedgerService::class)->post(
            productId: $this->bolt->id,
            warehouseId: $this->warehouse->id,
            type: $type,
            quantity: $quantity,
            referenceType: null,
            referenceId: null,
            userId: $this->officer->id,
        );
    }

    public function test_every_stock_change_is_logged_with_the_stock_before_and_after(): void
    {
        $this->postStock(StockLedger::TYPE_RECEIPT, 10);
        $adjustment = $this->postStock(StockLedger::TYPE_ADJUSTMENT, -3);
        app(LedgerService::class)->reverse($adjustment->id, $this->officer->id);

        $expected = ['stock_receipt' => [0, 10], 'stock_adjustment' => [10, 7], 'stock_reversal' => [7, 10]];

        foreach ($expected as $action => [$before, $after]) {
            $log = AuditLog::where('action', $action)->sole();
            $this->assertSame(['on_hand' => $before], $log->old_values);
            $this->assertSame(['on_hand' => $after], $log->new_values);
            $this->assertSame($this->officer->name, $log->user_name);
        }
    }

    public function test_an_order_approval_shows_who_approved_it(): void
    {
        $approver = User::factory()->create(['role' => Role::Approver]);
        $order = $this->approvedOrder($approver);

        $log = AuditLog::where('module', 'procurement')->where('action', 'approved')->sole();
        $this->assertSame("PO-{$order->id}", $log->document_ref);
        $this->assertSame($approver->name, $log->user_name);
        $this->assertSame('submitted', $log->old_values['status']);
        $this->assertSame('approved', $log->new_values['status']);
        $this->assertTrue(AuditLog::where('action', 'submitted')->exists());
    }

    public function test_a_settings_change_keeps_the_old_and_new_value(): void
    {
        $this->budget()->fresh()->update(['limit_amount' => 250]);

        $log = AuditLog::where('module', 'config')->where('action', 'updated')->sole();
        $this->assertEquals(100, $log->old_values['limit_amount']);
        $this->assertEquals(250, $log->new_values['limit_amount']);
    }

    public function test_a_deleted_setting_is_still_in_the_log(): void
    {
        ApprovalThreshold::create(['min_amount' => 50, 'required_role' => ApprovalThreshold::ROLE_APPROVER])->delete();

        $log = AuditLog::where('module', 'config')->where('action', 'deleted')->sole();
        $this->assertEquals(50, $log->old_values['min_amount']);
        $this->assertNull($log->new_values);
    }

    public function test_saving_without_a_change_logs_nothing(): void
    {
        $before = AuditLog::count();

        $this->bolt->fresh()->save();
        $this->assertSame($before, AuditLog::count());

        $this->bolt->fresh()->update(['name' => 'Long bolt']);
        $this->assertSame($before + 1, AuditLog::count());
    }

    public function test_an_auditor_can_find_an_order_by_its_number(): void
    {
        $order = $this->approvedOrder(User::factory()->create(['role' => Role::Approver]));

        $this->actingAs(User::factory()->create(['role' => Role::Auditor]))
            ->get(route('audit.index', ['document' => "PO-{$order->id}"]))
            ->assertOk()
            ->assertSee("Purchase Order PO-{$order->id} approved");
    }
}