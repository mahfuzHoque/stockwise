<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Procurement\ApprovalThreshold;
use App\Models\Procurement\Budget;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderReviewService
{
    public function submit(PurchaseOrder $draft, User $user, string $type, string $scope): void
    {
        abort_unless($user->canManagePurchaseOrders(), 403);

        DB::transaction(function () use ($draft, $user, $type, $scope) {
            $order = $this->lockOrder($draft, 'submitted');
            $order->budget_scope_type = $type;
            $order->budget_scope_value = trim($scope);
            $order->submitted_by = $user->id;
            $order->submitted_at = now();

            $this->checkLines($order);
            $result = $this->checkBudget($order);
            $order->budget_id = $result->budget?->id;
            $order->requires_approval_role = $result->requiredRole ?? ApprovalThreshold::ROLE_APPROVER;
            $this->saveTransition($order, 'submitted');
        });
    }

    // This preview is for the review screen. Approval always checks again under lock.
    public function approvalProblem(PurchaseOrder $order, User $user): ?string
    {
        if (! $order->canBeReviewedBy($user)) {
            return null;
        }

        try {
            $this->checkBudget($order, $user, false);
        } catch (ValidationException $error) {
            return $error->errors()['budget'][0];
        }

        return null;
    }

    public function approve(PurchaseOrder $submitted, User $user): void
    {
        DB::transaction(function () use ($submitted, $user) {
            $order = $this->lockOrder($submitted, 'approved');
            abort_unless($order->canBeReviewedBy($user), 403);

            // The remaining funds or approval tier may have changed since submission.
            $this->checkLines($order);
            $budget = $this->checkBudget($order, $user)->budget;
            if ($budget) {
                $expected = Budget::toCents($budget->spent_amount) + Budget::toCents($order->total_amount);
                $budget->addSpent($order->total_amount);
                if (Budget::toCents($budget->spent_amount) !== $expected) {
                    throw new \RuntimeException('Budget spending could not be recorded.');
                }
            }

            $order->reviewed_by = $user->id;
            $order->reviewed_at = now();
            $this->saveTransition($order, 'approved');
        });
    }

    public function reject(PurchaseOrder $submitted, User $user, string $reason): void
    {
        DB::transaction(function () use ($submitted, $user, $reason) {
            $order = $this->lockOrder($submitted, 'rejected');
            abort_unless($order->canBeReviewedBy($user), 403);

            // A reviewer can still reject an order if the supplier or budget went inactive.
            $order->reviewed_by = $user->id;
            $order->reviewed_at = now();
            $order->rejection_reason = trim($reason);
            $this->saveTransition($order, 'rejected');
        });
    }

    private function lockOrder(PurchaseOrder $order, string $next): PurchaseOrder
    {
        $current = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
        if (! $current->canTransitionTo($next)) {
            throw ValidationException::withMessages(['status' => 'This action is unavailable for the current order status.']);
        }

        return $current;
    }

    private function checkLines(PurchaseOrder $order): void
    {
        $supplier = $order->supplier()->active()->lockForUpdate()->first();
        $warehouse = $order->warehouse()->where('is_active', true)->lockForUpdate()->first();
        $items = $order->items()->lockForUpdate()->get();
        if (! $supplier || ! $warehouse || $items->isEmpty()) {
            throw ValidationException::withMessages(['order' => 'Check the supplier, warehouse and order lines.']);
        }

        // Use the agreed prices saved on the draft, not current catalogue prices.
        $products = $supplier->products()->active()->whereKey($items->pluck('product_id')->all())
            ->lockForUpdate()->get()->keyBy('id');
        $total = BigDecimal::zero();
        foreach ($items as $item) {
            $product = $products->get($item->product_id);
            $amount = $item->lineTotal();
            if (! $product || $item->ordered_quantity < 1 || ! $amount->isPositive()) {
                throw ValidationException::withMessages(['order' => 'Check the products, supplier links and quantities.']);
            }
            if ($order->budget_scope_type === Budget::SCOPE_CATEGORY
                && strcasecmp($order->budget_scope_value, $product->category) !== 0) {
                throw ValidationException::withMessages(['scope_value' => 'Every product must match the selected budget category.']);
            }
            $total = $total->plus($amount);
        }
        if (! $total->isEqualTo($order->total_amount)) {
            throw ValidationException::withMessages(['order' => 'The order total does not match the saved lines.']);
        }
    }

    private function checkBudget(PurchaseOrder $order, ?User $reviewer = null, bool $lock = true): BudgetCheckResult
    {
        $type = $order->budget_scope_type;
        $scope = $order->budget_scope_value;
        $date = $order->submitted_at;
        if ($lock) {
            // Serialize competing approvals before reading the remaining balance.
            $locked = Budget::active()->forScope($scope, $type)->coveringDate($date)
                ->orderByDesc('period_start')->lockForUpdate()->first();
        }
        $result = Budget::check($scope, $order->total_amount, $date, $type);
        if ($result->isBlocked()) {
            throw ValidationException::withMessages(['budget' => $result->reason]);
        }
        $budget = $result->budget;
        if (($lock && $locked?->id !== $budget?->id)
            || ($result->requiresEscalation() && ! isset(ApprovalThreshold::ROLES[$result->requiredRole]))) {
            throw ValidationException::withMessages(['budget' => 'Review the budget and approval settings.']);
        }
        if ($reviewer && $budget?->id !== $order->budget_id) {
            throw ValidationException::withMessages(['budget' => 'The original budget no longer matches this order.']);
        }
        if ($budget && Budget::toCents($budget->spent_amount) + Budget::toCents($order->total_amount) > 99_999_999_999_999) {
            throw ValidationException::withMessages(['budget' => 'The charge exceeds the supported spending range.']);
        }
        if ($budget && Budget::toCents($order->total_amount) > $budget->remainingCents()
            && $result->requiredRole !== ApprovalThreshold::ROLE_SENIOR_MANAGER) {
            throw ValidationException::withMessages(['budget' => 'Over budget. A senior approval tier must be configured.']);
        }

        if ($reviewer && $result->requiredRole === ApprovalThreshold::ROLE_SENIOR_MANAGER && ! $reviewer->hasRole(Role::SeniorManager)) {
            throw ValidationException::withMessages(['budget' => 'The current budget rules require a senior manager.']);
        }

        return $result;
    }

    private function saveTransition(PurchaseOrder $order, string $next): void
    {
        $order->transitionTo($next);
        if (! $order->save()) {
            throw new \RuntimeException('The purchase order status could not be saved.');
        }
    }
}
