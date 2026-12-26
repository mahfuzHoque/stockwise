<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Procurement\ApprovalThreshold;
use App\Models\Procurement\Budget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetControlTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(?Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function budget(array $o = []): Budget
    {
        $b = new Budget(array_merge([
            'name' => 'Ops',
            'scope_type' => 'department',
            'scope_value' => 'Operations',
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'limit_amount' => '10000.00',
        ], $o));
        $b->spent_amount = $o['spent'] ?? 0;
        $b->save();

        return $b;
    }

    private function thresholds(): void
    {
        ApprovalThreshold::create(['min_amount' => 5000, 'required_role' => 'approver']);
        ApprovalThreshold::create(['min_amount' => 25000, 'required_role' => 'senior_manager']);
    }

    // ---------- Budget::check() ----------

    public function test_allowed_when_within_remaining_and_below_threshold(): void
    {
        $this->budget();
        $this->thresholds();

        $r = Budget::check('Operations', 1000, '2026-06-01');

        $this->assertTrue($r->isAllowed());
        $this->assertNull($r->requiredRole);
        $this->assertSame('10000.00', $r->remaining);
    }

    public function test_exactly_the_remaining_amount_is_allowed_without_thresholds(): void
    {
        $this->budget(['spent' => 4000]); // remaining 6000

        $this->assertTrue(Budget::check('Operations', 6000, '2026-06-01')->isAllowed());
        $this->assertTrue(Budget::check('Operations', 6000.01, '2026-06-01')->requiresEscalation());
    }

    public function test_escalates_to_approver_at_threshold_boundary(): void
    {
        $this->budget();
        $this->thresholds();

        $this->assertTrue(Budget::check('Operations', 4999.99, '2026-06-01')->isAllowed());

        $r = Budget::check('Operations', 5000, '2026-06-01');
        $this->assertTrue($r->requiresEscalation());
        $this->assertSame('approver', $r->requiredRole);
    }

    public function test_highest_matching_threshold_wins(): void
    {
        $this->budget(['limit_amount' => '100000.00']);
        $this->thresholds();

        $r = Budget::check('Operations', 30000, '2026-06-01');
        $this->assertTrue($r->requiresEscalation());
        $this->assertSame('senior_manager', $r->requiredRole);
    }

    public function test_over_remaining_budget_escalates_to_most_senior_role(): void
    {
        $this->budget(['spent' => 9500]); // remaining 500
        $this->thresholds();

        $r = Budget::check('Operations', 600, '2026-06-01'); // below 5000 threshold but over budget
        $this->assertTrue($r->requiresEscalation());
        $this->assertSame('senior_manager', $r->requiredRole);
        $this->assertSame('500.00', $r->remaining);
    }

    public function test_over_budget_uses_default_role_when_no_thresholds_exist(): void
    {
        $this->budget(['spent' => 9500]);

        $this->assertSame('approver', Budget::check('Operations', 600, '2026-06-01')->requiredRole);
    }

    public function test_blocked_when_no_active_budget_for_scope_or_period(): void
    {
        $this->budget();

        $this->assertTrue(Budget::check('Unknown Dept', 10, '2026-06-01')->isBlocked());
        $this->assertTrue(Budget::check('Operations', 10, '2027-02-01')->isBlocked(), 'outside period');
        $this->assertTrue(Budget::check('Operations', 10, '2025-12-31')->isBlocked(), 'day before start');
        $this->assertFalse(Budget::check('Operations', 10, '2026-12-31')->isBlocked(), 'last day is included');
    }

    public function test_inactive_budget_blocks(): void
    {
        $b = $this->budget();
        $b->deactivate();

        $this->assertTrue(Budget::check('Operations', 10, '2026-06-01')->isBlocked());
    }

    public function test_blocking_can_be_switched_off(): void
    {
        config(['budget.block_when_no_budget' => false]);
        $this->thresholds();

        $this->assertTrue(Budget::check('Nowhere', 100, '2026-06-01')->isAllowed());
        $this->assertSame('approver', Budget::check('Nowhere', 6000, '2026-06-01')->requiredRole);
    }

    public function test_scope_type_disambiguates_shared_names(): void
    {
        $this->budget(['name' => 'Dept', 'scope_type' => 'department', 'scope_value' => 'Tools']);
        $this->budget(['name' => 'Cat', 'scope_type' => 'category', 'scope_value' => 'Tools', 'limit_amount' => '50.00']);

        $this->assertTrue(Budget::check('Tools', 100, '2026-06-01', 'category')->requiresEscalation());
        $this->assertTrue(Budget::check('Tools', 100, '2026-06-01', 'department')->isAllowed());
    }

    public function test_invalid_total_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Budget::check('Operations', 0, '2026-06-01');
    }

    // ---------- spend / reverse ----------

    public function test_add_and_reverse_spent(): void
    {
        $b = $this->budget();

        $b->addSpent('1234.50');
        $this->assertSame('1234.50', $b->spent_amount);
        $this->assertSame('8765.50', $b->remaining_amount);

        $b->reverseSpent(234.5);
        $this->assertSame('1000.00', $b->fresh()->spent_amount);
    }

    public function test_reverse_never_goes_below_zero_and_floats_do_not_drift(): void
    {
        $b = $this->budget();

        $b->addSpent(0.1)->addSpent(0.2);
        $this->assertSame('0.30', $b->spent_amount);

        $b->reverseSpent(500);
        $this->assertSame('0.00', $b->fresh()->spent_amount);
    }

    public function test_spent_amount_is_not_mass_assignable(): void
    {
        $b = $this->budget();
        $b->update(['spent_amount' => 999]);

        $this->assertSame('0.00', $b->fresh()->spent_amount);
    }

    public function test_check_then_spend_changes_next_result(): void
    {
        $b = $this->budget(['limit_amount' => '1000.00']);

        $r = Budget::check('Operations', 800, '2026-06-01');
        $this->assertTrue($r->isAllowed());
        $r->budget->addSpent(800);

        $this->assertTrue(Budget::check('Operations', 800, '2026-06-01')->requiresEscalation());
    }

    // ---------- HTTP: access ----------

    public function test_budget_access_by_role(): void
    {
        $b = $this->budget();

        $this->get('/budgets')->assertRedirect('/login');
        $this->actingAs($this->userWith(null))->get('/budgets')->assertForbidden();
        $this->actingAs($this->userWith(Role::WarehouseStaff))->get('/budgets')->assertForbidden();

        foreach ([Role::Admin, Role::Approver, Role::ProcurementOfficer, Role::Auditor] as $role) {
            $u = $this->userWith($role);
            $this->actingAs($u)->get('/budgets')->assertOk();
            $this->actingAs($u)->get('/budgets/overview')->assertOk();
            $this->actingAs($u)->get('/approval-thresholds')->assertOk();
        }

        foreach ([Role::ProcurementOfficer, Role::Auditor] as $role) {
            $u = $this->userWith($role);
            $this->actingAs($u)->get('/budgets/create')->assertForbidden();
            $this->actingAs($u)->patch("/budgets/{$b->id}/deactivate")->assertForbidden();
            $this->actingAs($u)->post('/approval-thresholds', ['min_amount' => 1, 'required_role' => 'approver'])->assertForbidden();
        }
        $this->assertTrue($b->fresh()->isActive());
    }

    // ---------- HTTP: CRUD ----------

    private function payload(array $o = []): array
    {
        return array_merge([
            'name' => 'IT FY', 'scope_type' => 'department', 'scope_value' => 'IT',
            'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'limit_amount' => '20000',
        ], $o);
    }

    public function test_create_edit_and_deactivate_budget(): void
    {
        $u = $this->userWith(Role::Admin);

        $this->actingAs($u)->get('/budgets/create')->assertOk();
        $this->actingAs($u)->post('/budgets', $this->payload())->assertSessionHasNoErrors()->assertRedirect('/budgets');

        $b = Budget::firstWhere('name', 'IT FY');
        $this->assertSame('0.00', $b->spent_amount);
        $this->assertSame('active', $b->status);

        $this->actingAs($u)->get("/budgets/{$b->id}/edit")->assertOk();
        $this->actingAs($u)->put("/budgets/{$b->id}", $this->payload(['limit_amount' => '25000']))->assertSessionHasNoErrors();
        $this->assertSame('25000.00', $b->fresh()->limit_amount);

        $this->actingAs($u)->patch("/budgets/{$b->id}/deactivate");
        $this->assertSame('inactive', $b->fresh()->status);
        $this->actingAs($u)->patch("/budgets/{$b->id}/activate");
        $this->assertSame('active', $b->fresh()->status);
    }

    public function test_budget_validation(): void
    {
        $u = $this->userWith(Role::Approver);

        $this->actingAs($u)->post('/budgets', [])->assertSessionHasErrors(['name', 'scope_type', 'scope_value', 'period_start', 'period_end', 'limit_amount']);
        $this->actingAs($u)->post('/budgets', $this->payload(['scope_type' => 'region']))->assertSessionHasErrors('scope_type');
        $this->actingAs($u)->post('/budgets', $this->payload(['limit_amount' => 0]))->assertSessionHasErrors('limit_amount');
        $this->actingAs($u)->post('/budgets', $this->payload(['period_end' => '2025-01-01']))->assertSessionHasErrors('period_end');
        $this->assertSame(0, Budget::count());
    }

    public function test_overlapping_active_budgets_for_same_scope_are_rejected(): void
    {
        $u = $this->userWith(Role::Admin);
        $this->actingAs($u)->post('/budgets', $this->payload())->assertSessionHasNoErrors();

        $this->actingAs($u)->post('/budgets', $this->payload(['name' => 'Dup', 'period_start' => '2026-06-01', 'period_end' => '2027-05-31']))
            ->assertSessionHasErrors('period_start');

        // different scope value or non-overlapping period is fine
        $this->actingAs($u)->post('/budgets', $this->payload(['name' => 'Other', 'scope_value' => 'HR']))->assertSessionHasNoErrors();
        $this->actingAs($u)->post('/budgets', $this->payload(['name' => 'Next', 'period_start' => '2027-01-01', 'period_end' => '2027-12-31']))->assertSessionHasNoErrors();
        $this->assertSame(3, Budget::count());
    }

    public function test_limit_cannot_be_set_below_spent(): void
    {
        $b = $this->budget(['spent' => 5000]);

        $this->actingAs($this->userWith(Role::Admin))
            ->put("/budgets/{$b->id}", $this->payload(['scope_value' => 'Operations', 'name' => 'Ops', 'limit_amount' => '4000']))
            ->assertSessionHasErrors('limit_amount');
    }

    // ---------- HTTP: thresholds + overview ----------

    public function test_threshold_crud_and_validation(): void
    {
        $u = $this->userWith(Role::Admin);

        $this->actingAs($u)->post('/approval-thresholds', ['min_amount' => 5000, 'required_role' => 'approver'])->assertSessionHasNoErrors();
        $this->actingAs($u)->post('/approval-thresholds', ['min_amount' => 5000, 'required_role' => 'approver'])->assertSessionHasErrors('min_amount');
        $this->actingAs($u)->post('/approval-thresholds', ['min_amount' => 100, 'required_role' => 'janitor'])->assertSessionHasErrors('required_role');
        $this->actingAs($u)->post('/approval-thresholds', ['min_amount' => -1, 'required_role' => 'approver'])->assertSessionHasErrors('min_amount');

        $t = ApprovalThreshold::first();
        $this->actingAs($u)->get("/approval-thresholds/{$t->id}/edit")->assertOk();
        $this->actingAs($u)->put("/approval-thresholds/{$t->id}", ['min_amount' => 7500, 'required_role' => 'senior_manager'])->assertSessionHasNoErrors();
        $this->assertSame('7500.00', $t->fresh()->min_amount);

        $this->actingAs($u)->delete("/approval-thresholds/{$t->id}");
        $this->assertSame(0, ApprovalThreshold::count());
    }

    public function test_overview_shows_limit_spent_and_remaining(): void
    {
        $this->budget(['name' => 'Ops', 'spent' => 2500]);
        $this->budget(['name' => 'IT', 'scope_value' => 'IT', 'limit_amount' => '5000.00', 'spent' => 500]);
        $this->budget(['name' => 'Hidden', 'scope_value' => 'Hidden', 'status' => 'inactive']);

        $data = Budget::overview();
        $this->assertSame('15000.00', $data['total_limit']);
        $this->assertSame('3000.00', $data['total_spent']);
        $this->assertSame('12000.00', $data['total_remaining']);
        $this->assertCount(2, $data['budgets']);

        $this->actingAs($this->userWith(Role::Auditor))->get('/budgets/overview')
            ->assertOk()->assertSee('7,500.00')->assertSee('12,000.00')->assertDontSee('Hidden');
    }
}
