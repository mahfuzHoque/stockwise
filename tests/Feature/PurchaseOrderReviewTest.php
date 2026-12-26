<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Procurement\ApprovalThreshold;
use App\Models\Procurement\Budget;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\PurchaseOrderTestCase;

class PurchaseOrderReviewTest extends PurchaseOrderTestCase
{
    private Budget $budget;

    private PurchaseOrder $order;

    private string $url;

    private array $scope = ['scope_type' => 'department', 'scope_value' => 'Operations'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['budget.block_when_no_budget' => true]);
        $this->budget = Budget::create($this->scope + [
            'name' => 'Operations budget',
            'period_start' => today()->subDay(),
            'period_end' => today()->addDay(),
            'limit_amount' => '100.00',
        ]);
        $this->order = $this->draft(); // The two lines total 12.46.
        $this->url = '/purchase-orders/'.$this->order->id;
    }

    private function submit(): void
    {
        $this->patch($this->url.'/submit', $this->scope)->assertSessionHasNoErrors()->assertRedirect($this->url);
        $this->assertSame('submitted', $this->order->refresh()->status);
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    public function test_submission_saves_the_actor_and_budget_without_spending_or_receiving_stock(): void
    {
        $this->get($this->url)->assertOk()->assertSee('Submit order')->assertSee('Operations budget');
        $this->patch($this->url.'/submit', $this->scope + [
            'submitted_by' => 999, 'total_amount' => 1, 'status' => 'approved', 'budget_id' => 999,
        ])->assertSessionHasNoErrors();

        $this->assertSame('submitted', $this->order->refresh()->status);
        $this->assertTrue($this->officer->is($this->order->submitter));
        $this->assertTrue($this->budget->is($this->order->budget));
        $this->assertSame('approver', $this->order->requires_approval_role);
        $this->assertFalse($this->order->canReceive());
        $this->assertSame('0.00', $this->budget->refresh()->spent_amount);
        $this->get($this->url)->assertOk()->assertSee('Approval history')->assertDontSee('Submit order')
            ->assertDontSee('Edit draft')->assertDontSee('Approve order');
        $this->patch($this->url.'/submit', $this->scope)->assertSessionHasErrors('status');
        $this->assertDatabaseCount('stock_ledgers', 0);
    }

    public function test_approval_records_one_charge_and_never_posts_inventory(): void
    {
        $this->submit();
        $approver = $this->signIn(Role::Approver);
        $this->get($this->url)->assertOk()->assertSee('Approve order')->assertSee('Reject order');
        $this->patch($this->url.'/approve', ['total_amount' => 1, 'reviewed_by' => 999])
            ->assertSessionHasNoErrors()->assertRedirect($this->url);
        $this->assertSame('approved', $this->order->refresh()->status);
        $this->assertTrue($approver->is($this->order->reviewer));
        $this->assertNotNull($this->order->reviewed_at);
        $this->assertTrue($this->order->canReceive());
        $this->get($this->url)->assertOk()->assertSee('Approved by')->assertDontSee('Approve order');
        $this->patch($this->url.'/approve')->assertSessionHasErrors('status');
        $this->patch($this->url.'/reject', ['rejection_reason' => 'Too late'])->assertSessionHasErrors('status');
        $this->assertSame('12.46', $this->budget->refresh()->spent_amount);
        $this->assertDatabaseCount('stock_ledgers', 0);
        $this->assertDatabaseCount('stock_balances', 0);
    }

    public function test_rejection_requires_an_explanation_and_never_charges_the_budget(): void
    {
        $this->submit();
        $reviewer = $this->signIn(Role::Approver);
        foreach (['   ', str_repeat('x', 1001)] as $bad) {
            $this->patch($this->url.'/reject', ['rejection_reason' => $bad])->assertSessionHasErrors('rejection_reason');
        }
        $this->assertSame('submitted', $this->order->refresh()->status);
        $this->budget->deactivate();
        $reason = 'Request a second quote.';
        $this->patch($this->url.'/reject', ['rejection_reason' => $reason])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->order->refresh()->status);
        $this->assertTrue($reviewer->is($this->order->reviewer));
        $this->assertFalse($this->order->canReceive());
        $this->get($this->url)->assertOk()->assertSee('Rejected by')->assertSee($reason)->assertDontSee('Approve order');
        $this->patch($this->url.'/approve')->assertSessionHasErrors('status');
        $this->assertSame('0.00', $this->budget->refresh()->spent_amount);
    }

    public function test_draft_cannot_skip_submission(): void
    {
        $this->signIn(Role::Approver);
        $this->patch($this->url.'/approve')->assertSessionHasErrors('status');
        $this->patch($this->url.'/reject', ['rejection_reason' => 'No'])->assertSessionHasErrors('status');
        $this->assertTrue($this->order->refresh()->isDraft());
    }

    public function test_direct_requests_cannot_bypass_roles(): void
    {
        foreach ([Role::Approver, Role::SeniorManager, Role::Auditor, Role::WarehouseStaff] as $role) {
            $this->signIn($role);
            $this->patch($this->url.'/submit', $this->scope)->assertForbidden();
        }
        $this->signIn(Role::Admin);
        $this->submit();
        foreach ([Role::ProcurementOfficer, Role::Admin, Role::Auditor, Role::WarehouseStaff] as $role) {
            $this->signIn($role);
            $this->patch($this->url.'/approve')->assertForbidden();
            $this->patch($this->url.'/reject', ['rejection_reason' => 'No'])->assertForbidden();
        }
        $this->assertSame('submitted', $this->order->refresh()->status);
        $this->assertSame('0.00', $this->budget->refresh()->spent_amount);
    }

    public function test_creator_and_submitter_cannot_review_after_a_role_change(): void
    {
        $admin = $this->signIn(Role::Admin);
        $this->submit();
        foreach ([$admin, $this->officer] as $user) {
            $user->role = Role::Approver;
            $user->save();
            $this->actingAs($user);
            $this->get($this->url)->assertOk()->assertDontSee('Approve order');
            $this->patch($this->url.'/approve')->assertForbidden();
            $this->patch($this->url.'/reject', ['rejection_reason' => 'No'])->assertForbidden();
        }
    }

    public function test_inactive_and_missing_budgets_are_blocked_by_default(): void
    {
        $this->patch($this->url.'/submit', [])->assertSessionHasErrors(['scope_type', 'scope_value']);
        $this->budget->deactivate();
        $this->patch($this->url.'/submit', $this->scope)->assertSessionHasErrors('budget');
        $this->assertTrue($this->order->refresh()->isDraft());
        $this->assertNull($this->order->submitted_at);
    }

    public function test_optional_budget_policy_still_requires_approval(): void
    {
        config(['budget.block_when_no_budget' => false]);
        $this->budget->deactivate();
        $this->submit();
        $this->assertNull($this->order->budget_id);
        $this->signIn(Role::Approver);
        $this->patch($this->url.'/approve')->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->order->refresh()->status);
        $this->assertSame('0.00', $this->budget->refresh()->spent_amount);
    }

    public function test_approval_cannot_switch_to_another_budget_for_the_same_scope(): void
    {
        $this->submit();
        $replacement = $this->budget->replicate();
        $this->budget->deactivate();
        $replacement->name = 'Replacement budget';
        $replacement->save();
        $this->signIn(Role::Approver);
        $this->patch($this->url.'/approve')->assertSessionHasErrors('budget');
        $this->assertSame('submitted', $this->order->refresh()->status);
        $this->assertSame('0.00', $replacement->refresh()->spent_amount);
    }

    public function test_category_budget_must_match_all_lines(): void
    {
        $this->budget->update(['scope_type' => 'category', 'scope_value' => 'Parts']);
        $this->scope = ['scope_type' => 'category', 'scope_value' => 'Parts'];
        $this->nut->update(['category' => 'Tools']);
        $this->patch($this->url.'/submit', $this->scope)->assertSessionHasErrors('scope_value');
        $this->nut->update(['category' => 'Parts']);
        $this->submit();
    }

    public function test_senior_threshold_includes_the_exact_boundary(): void
    {
        ApprovalThreshold::create(['min_amount' => '12.46', 'required_role' => 'senior_manager']);
        $this->submit();
        $this->assertSame('senior_manager', $this->order->requires_approval_role);
        $this->signIn(Role::Approver);
        $this->get($this->url)->assertOk()->assertDontSee('Approve order');
        $this->patch($this->url.'/approve')->assertForbidden();
        $this->patch($this->url.'/reject', ['rejection_reason' => 'No'])->assertForbidden();
        $this->signIn(Role::SeniorManager);
        $this->get($this->url)->assertOk()->assertSee('Approve order');
        $this->get('/purchase-orders/create')->assertForbidden();
        $this->patch($this->url.'/approve')->assertSessionHasNoErrors();
        $this->assertSame('12.46', $this->budget->refresh()->spent_amount);
    }

    public function test_changed_budget_is_checked_at_approval_even_if_order_was_below_threshold(): void
    {
        ApprovalThreshold::create(['min_amount' => '75.00', 'required_role' => 'senior_manager']);
        $this->submit();
        $this->budget->addSpent('95.00');
        $this->signIn(Role::Approver);
        $this->get($this->url)->assertOk()->assertSee('require a senior manager')->assertDontSee('Approve order');
        $this->patch($this->url.'/approve')->assertSessionHasErrors('budget');
        $this->assertSame('submitted', $this->order->refresh()->status);
        $this->assertSame('95.00', $this->budget->refresh()->spent_amount);
        $this->signIn(Role::SeniorManager);
        $this->get($this->url)->assertOk()->assertSee('exceeds the remaining budget')->assertSee('Approve order');
        $this->patch($this->url.'/approve')->assertSessionHasNoErrors();
        $this->assertSame('107.46', $this->budget->refresh()->spent_amount);
    }

    public function test_over_budget_without_a_senior_tier_is_blocked(): void
    {
        $this->budget->addSpent('95.00');
        $this->patch($this->url.'/submit', $this->scope)->assertSessionHasErrors('budget');
        $this->assertTrue($this->order->refresh()->isDraft());
        $this->assertSame('95.00', $this->budget->refresh()->spent_amount);
    }

    public function test_unavailable_supplier_and_inconsistent_lines_cannot_be_approved(): void
    {
        $this->submit();
        $this->signIn(Role::Approver);
        $this->supplier->deactivate();
        $this->patch($this->url.'/approve')->assertSessionHasErrors('order');
        $this->supplier->activate();
        $this->order->items()->increment('ordered_quantity');
        $this->patch($this->url.'/approve')->assertSessionHasErrors('order');
        $this->assertSame('submitted', $this->order->refresh()->status);
        $this->assertSame('0.00', $this->budget->refresh()->spent_amount);
    }

    public function test_a_failed_budget_write_cannot_leave_an_approved_order(): void
    {
        $this->submit();
        $this->signIn(Role::Approver);
        Budget::updating(fn () => false);
        $this->withoutExceptionHandling();
        try {
            $this->patch($this->url.'/approve');
            $this->fail('Expected the budget update to fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Budget spending could not be recorded.', $e->getMessage());
        }
        $this->assertSame('submitted', $this->order->refresh()->status);
        $this->assertSame('0.00', $this->budget->refresh()->spent_amount);
    }

    public function test_an_existing_draft_survives_a_rollback_and_the_review_schema_can_be_restored(): void
    {
        $migration = require database_path('migrations/2026_12_25_000002_add_purchase_order_review_fields.php');
        // RefreshDatabase wraps this test in a transaction. SQLite must defer the
        // item reference while Laravel rebuilds the parent table in that transaction.
        DB::statement('PRAGMA defer_foreign_keys = ON');
        $migration->down();
        try {
            $this->get($this->url)->assertStatus(503);
            $this->patch($this->url.'/submit', $this->scope)->assertStatus(503);
        } finally {
            $migration->up();
        }
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertSame('12.46', $this->order->refresh()->total_amount);
        $this->assertCount(2, $this->order->items);
        $this->submit();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Review history exists');
        $migration->down();
    }

    public function test_spending_is_rolled_back_if_saving_the_decision_fails(): void
    {
        $this->submit();
        $this->signIn(Role::Approver);
        PurchaseOrder::updating(fn () => false);
        $this->withoutExceptionHandling();
        try {
            $this->patch($this->url.'/approve');
            $this->fail('Expected the order update to fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('The purchase order status could not be saved.', $e->getMessage());
        }
        $this->assertSame('submitted', $this->order->refresh()->status);
        $this->assertNull($this->order->reviewed_at);
        $this->assertSame('0.00', $this->budget->refresh()->spent_amount);
    }
}
