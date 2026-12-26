<?php

namespace App\Models\Procurement;

use App\Services\BudgetCheckResult;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Feature 22 - Procurement Budget Control.
 *
 * INTEGRATION (Purchase Order feature)
 * ------------------------------------
 *   1. On submit / approve:
 *        $result = Budget::check($scopeValue, $poTotal, $poDate);   // see check() below
 *   2. When the PO is finally approved:
 *        $result->budget->addSpent($poTotal);
 *      (store $result->budget->id on the PO so a cancellation can reverse the same budget)
 *   3. When an approved PO is cancelled:
 *        $po->budget->reverseSpent($poTotal);
 *
 * All money is handled in whole cents internally so there are no float rounding surprises.
 */
class Budget extends Model
{
    public const SCOPE_DEPARTMENT = 'department';

    public const SCOPE_CATEGORY = 'category';

    public const SCOPE_TYPES = [self::SCOPE_DEPARTMENT, self::SCOPE_CATEGORY];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /** spent_amount is deliberately NOT fillable: it only changes via addSpent()/reverseSpent(). */
    protected $fillable = [
        'name',
        'scope_type',
        'scope_value',
        'period_start',
        'period_end',
        'limit_amount',
        'status',
    ];

    protected $attributes = [
        'spent_amount' => 0,
        'status' => self::STATUS_ACTIVE,
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'limit_amount' => 'decimal:2',
            'spent_amount' => 'decimal:2',
        ];
    }

    // ==================================================================
    // THE CORE RULE
    // ==================================================================

    /**
     * Validate a purchase-order total against the budget and approval thresholds.
     *
     * @param  string  $scopeValue  Department or category name the PO is charged to (e.g. "Operations").
     * @param  string|int|float  $poTotal  PO total, must be > 0.
     * @param  DateTimeInterface|string|null  $date  PO date used to find the budget period (null = today).
     * @param  string|null  $scopeType  Optional "department" / "category" to disambiguate a shared name.
     *
     * Result (see BudgetCheckResult):
     *   BLOCKED  - no ACTIVE budget covers the scope on that date (only if config budget.block_when_no_budget is true).
     *   ESCALATE - PO total > remaining budget, OR PO total >= an approval threshold.
     *              ->requiredRole says who must approve (the matching tier; the most senior tier when over budget).
     *   ALLOWED  - total fits the remaining budget AND is below every approval threshold.
     *
     * Boundaries: total == remaining is allowed; total == a threshold's min_amount escalates.
     * Nothing is written: call $result->budget->addSpent() when the PO is actually approved.
     *
     * @throws InvalidArgumentException when $poTotal is not a positive number
     */
    public static function check(
        string $scopeValue,
        string|int|float $poTotal,
        DateTimeInterface|string|null $date = null,
        ?string $scopeType = null,
    ): BudgetCheckResult {
        $totalCents = self::toCents($poTotal);

        if ($totalCents <= 0) {
            throw new InvalidArgumentException('The PO total must be greater than 0.');
        }

        $on = $date === null ? Carbon::today() : Carbon::parse($date);

        $budget = static::query()
            ->active()
            ->forScope($scopeValue, $scopeType)
            ->coveringDate($on)
            ->orderByDesc('period_start')
            ->first();

        if ($budget === null && config('budget.block_when_no_budget', true)) {
            return BudgetCheckResult::blocked(
                "No active budget exists for \"{$scopeValue}\" on {$on->toDateString()}."
            );
        }

        $remainingCents = $budget?->remainingCents();
        $remaining = $remainingCents === null ? null : self::fromCents($remainingCents);

        // Over the remaining budget -> needs the most senior approver.
        if ($budget !== null && $totalCents > $remainingCents) {
            $role = ApprovalThreshold::highestTier()?->required_role
                ?? config('budget.default_escalation_role', ApprovalThreshold::ROLE_APPROVER);

            return BudgetCheckResult::escalate(
                "PO total {$poTotal} exceeds the remaining budget of {$remaining} ({$budget->name}).",
                $budget,
                $role,
                $remaining,
            );
        }

        // At or above an approval threshold -> needs that tier's role.
        $tier = ApprovalThreshold::tierFor($poTotal);

        if ($tier !== null) {
            return BudgetCheckResult::escalate(
                "PO total {$poTotal} is at or above the {$tier->min_amount} approval threshold.",
                $budget,
                $tier->required_role,
                $remaining,
            );
        }

        return BudgetCheckResult::allowed(
            $budget === null
                ? 'No budget configured for this scope; PO is below every approval threshold.'
                : "PO total {$poTotal} fits within the remaining budget of {$remaining} ({$budget->name}).",
            $budget,
            $remaining,
        );
    }

    // ==================================================================
    // Spending (call when a PO is approved / cancelled)
    // ==================================================================

    /**
     * Add an approved PO total to spent_amount. Row-locked so two approvals at the
     * same moment cannot overwrite each other.
     *
     * @throws InvalidArgumentException when $amount is not a positive number
     */
    public function addSpent(string|int|float $amount): self
    {
        $cents = self::toCents($amount);

        if ($cents <= 0) {
            throw new InvalidArgumentException('The amount to add must be greater than 0.');
        }

        return $this->adjustSpent($cents);
    }

    /**
     * Reverse a previously added amount (PO cancelled). spent_amount never goes below 0.
     *
     * @throws InvalidArgumentException when $amount is not a positive number
     */
    public function reverseSpent(string|int|float $amount): self
    {
        $cents = self::toCents($amount);

        if ($cents <= 0) {
            throw new InvalidArgumentException('The amount to reverse must be greater than 0.');
        }

        return $this->adjustSpent(-$cents);
    }

    private function adjustSpent(int $deltaCents): self
    {
        DB::transaction(function () use ($deltaCents) {
            $locked = static::query()->lockForUpdate()->findOrFail($this->getKey());

            $newSpent = max(0, self::toCents($locked->spent_amount) + $deltaCents);

            $locked->spent_amount = self::fromCents($newSpent);
            $locked->save();
        });

        return $this->refresh();
    }

    // ==================================================================
    // Status (no hard delete)
    // ==================================================================

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function activate(): void
    {
        $this->update(['status' => self::STATUS_ACTIVE]);
    }

    public function deactivate(): void
    {
        $this->update(['status' => self::STATUS_INACTIVE]);
    }

    // ==================================================================
    // Scopes
    // ==================================================================

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeForScope(Builder $query, string $scopeValue, ?string $scopeType = null): Builder
    {
        $query->where('scope_value', trim($scopeValue));

        return $scopeType === null ? $query : $query->where('scope_type', $scopeType);
    }

    public function scopeCoveringDate(Builder $query, CarbonInterface $date): Builder
    {
        return $query
            ->whereDate('period_start', '<=', $date->toDateString())
            ->whereDate('period_end', '>=', $date->toDateString());
    }

    // ==================================================================
    // Display helpers (views only read these)
    // ==================================================================

    /** Remaining = limit - spent, as "1234.50" (can be negative after an escalated approval). */
    protected function remainingAmount(): Attribute
    {
        return Attribute::get(fn () => self::fromCents($this->remainingCents()));
    }

    /** Percentage of the limit already spent (one decimal place). */
    protected function percentUsed(): Attribute
    {
        return Attribute::get(function () {
            $limit = self::toCents($this->limit_amount);

            return $limit <= 0 ? 0.0 : round(self::toCents($this->spent_amount) / $limit * 100, 1);
        });
    }

    public function remainingCents(): int
    {
        return self::toCents($this->limit_amount) - self::toCents($this->spent_amount);
    }

    /** Paginated list for the index page; $status = "active" / "inactive" / null (all). */
    public static function listing(?string $status = null, int $perPage = 10)
    {
        return static::query()
            ->when(in_array($status, [self::STATUS_ACTIVE, self::STATUS_INACTIVE], true),
                fn (Builder $q) => $q->where('status', $status))
            ->orderBy('scope_type')
            ->orderBy('scope_value')
            ->orderByDesc('period_start')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Data for the overview page: every ACTIVE budget plus grand totals.
     *
     * @return array{budgets: Collection<int, Budget>, total_limit: string, total_spent: string, total_remaining: string}
     */
    public static function overview(): array
    {
        $budgets = static::query()->active()
            ->orderBy('scope_type')->orderBy('scope_value')->orderBy('period_start')
            ->get();

        $limit = $budgets->sum(fn (Budget $b) => self::toCents($b->limit_amount));
        $spent = $budgets->sum(fn (Budget $b) => self::toCents($b->spent_amount));

        return [
            'budgets' => $budgets,
            'total_limit' => self::fromCents($limit),
            'total_spent' => self::fromCents($spent),
            'total_remaining' => self::fromCents($limit - $spent),
        ];
    }

    /**
     * Is there another ACTIVE budget for the same scope whose period overlaps [start, end]?
     * Used by BudgetRequest so check() always finds at most one budget per scope and date.
     */
    public static function hasOverlap(
        string $scopeType,
        string $scopeValue,
        string $start,
        string $end,
        ?int $ignoreId = null,
    ): bool {
        return static::query()
            ->active()
            ->where('scope_type', $scopeType)
            ->where('scope_value', trim($scopeValue))
            ->whereDate('period_start', '<=', $end)
            ->whereDate('period_end', '>=', $start)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    // ==================================================================
    // Money helpers (whole cents, no floats in comparisons)
    // ==================================================================

    /** "1234.5" / 1234.5 / "1234.50" -> 123450 */
    public static function toCents(string|int|float|null $amount): int
    {
        return (int) round(((float) ($amount ?? 0)) * 100);
    }

    /** 123450 -> "1234.50" */
    public static function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** Any numeric -> two-decimal string, e.g. for SQL comparisons. */
    public static function normalize(string|int|float $amount): string
    {
        return self::fromCents(self::toCents($amount));
    }
}
