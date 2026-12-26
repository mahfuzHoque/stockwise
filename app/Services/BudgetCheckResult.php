<?php

namespace App\Services;

use App\Models\Procurement\Budget;

/**
 * Immutable answer returned by Budget::check().
 *
 * Usage in the Purchase Order feature:
 *
 *     $result = Budget::check('Operations', $po->total, $po->order_date);
 *
 *     if ($result->isBlocked())            { ... refuse / show $result->reason ... }
 *     elseif ($result->requiresEscalation()) { ... need a user with role $result->requiredRole ... }
 *     else                                  { ... normal approval ... }
 */
final class BudgetCheckResult
{
    public const ALLOWED = 'allowed';

    public const ESCALATE = 'escalate';

    public const BLOCKED = 'blocked';

    private function __construct(
        /** One of ALLOWED, ESCALATE, BLOCKED. */
        public readonly string $status,
        /** Human-readable explanation, safe to show in the UI. */
        public readonly string $reason,
        /** The budget that was checked (null when none was found). */
        public readonly ?Budget $budget = null,
        /** Role needed to approve when status is ESCALATE (e.g. "approver", "senior_manager"). */
        public readonly ?string $requiredRole = null,
        /** Remaining budget (decimal string, e.g. "1250.00") before this PO; null when no budget. */
        public readonly ?string $remaining = null,
    ) {}

    public static function allowed(string $reason, ?Budget $budget, ?string $remaining): self
    {
        return new self(self::ALLOWED, $reason, $budget, null, $remaining);
    }

    public static function escalate(string $reason, ?Budget $budget, string $requiredRole, ?string $remaining): self
    {
        return new self(self::ESCALATE, $reason, $budget, $requiredRole, $remaining);
    }

    public static function blocked(string $reason): self
    {
        return new self(self::BLOCKED, $reason);
    }

    public function isAllowed(): bool
    {
        return $this->status === self::ALLOWED;
    }

    public function requiresEscalation(): bool
    {
        return $this->status === self::ESCALATE;
    }

    public function isBlocked(): bool
    {
        return $this->status === self::BLOCKED;
    }
}
