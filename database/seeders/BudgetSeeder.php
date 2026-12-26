<?php

namespace Database\Seeders;

use App\Models\Procurement\ApprovalThreshold;
use App\Models\Procurement\Budget;
use Illuminate\Database\Seeder;

/**
 * Sample budgets + approval thresholds for testing Budget::check().
 * Safe to run repeatedly.
 */
class BudgetSeeder extends Seeder
{
    public function run(): void
    {
        $start = now()->startOfYear();
        $end = now()->endOfYear();

        $rows = [
            // name, type, value, limit, spent, status, start, end
            ['Operations FY', 'department', 'Operations', '50000.00', '10000.00', 'active', $start, $end],
            ['IT FY', 'department', 'IT', '20000.00', '19000.00', 'active', $start, $end],
            ['Electronics FY', 'category', 'Electronics', '30000.00', '0.00', 'active', $start, $end],
            ['Marketing FY (switched off)', 'department', 'Marketing', '15000.00', '0.00', 'inactive', $start, $end],
            ['Operations last year', 'department', 'Operations', '40000.00', '38000.00', 'active', $start->copy()->subYear(), $end->copy()->subYear()],
        ];

        foreach ($rows as [$name, $type, $value, $limit, $spent, $status, $from, $to]) {
            $budget = Budget::firstOrNew(['name' => $name]);
            $budget->fill([
                'scope_type' => $type, 'scope_value' => $value, 'limit_amount' => $limit,
                'status' => $status, 'period_start' => $from->toDateString(), 'period_end' => $to->toDateString(),
            ]);
            $budget->spent_amount = $spent; // set directly: not mass-assignable
            $budget->save();
        }

        ApprovalThreshold::updateOrCreate(['min_amount' => '5000.00'], ['required_role' => ApprovalThreshold::ROLE_APPROVER]);
        ApprovalThreshold::updateOrCreate(['min_amount' => '25000.00'], ['required_role' => ApprovalThreshold::ROLE_SENIOR_MANAGER]);
    }
}
