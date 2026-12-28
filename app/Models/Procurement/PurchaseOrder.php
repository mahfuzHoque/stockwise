<?php

namespace App\Models\Procurement;

use App\Enums\Role;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    protected $attributes = ['status' => 'draft'];

    // These are lifecycle rules. The service must also check the actor,
    // budget and delivery quantities before saving an order.
    private const TRANSITIONS = [
        'draft' => ['submitted', 'cancelled'],
        'submitted' => ['approved', 'rejected', 'cancelled'],
        'approved' => ['partially_received', 'received', 'cancelled'],
        'partially_received' => ['received'],
        'received' => ['closed'],
        'rejected' => [],
        'cancelled' => [],
        'closed' => [],
    ];

    protected function casts(): array
    {
        return [
            'expected_delivery_date' => 'date',
            'total_amount' => 'decimal:2',
            'tolerance_percent' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    public static function configuredTolerance(): int
    {
        $value = config('procurement.tolerance_percent', 0);
        // A malformed setting must never give permission to accept extra stock.
        if (! is_int($value) && ! is_string($value)) {
            return 0;
        }

        return (int) filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 100],
        ]);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function exceedsRemainingBudget(): bool
    {
        return $this->budget && Budget::toCents($this->total_amount) > $this->budget->remainingCents();
    }

    public function canBeReviewedBy(User $user): bool
    {
        if ($this->status !== 'submitted' || ! $this->submitted_at
            || in_array($user->id, [(int) $this->created_by, (int) $this->submitted_by], true)) {
            return false;
        }

        return match ($this->requires_approval_role) {
            ApprovalThreshold::ROLE_APPROVER => $user->hasRole(Role::Approver, Role::SeniorManager),
            ApprovalThreshold::ROLE_SENIOR_MANAGER => $user->hasRole(Role::SeniorManager),
            default => false,
        };
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receiving::class);
    }

    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function readyForDelivery(): bool
    {
        return $this->canReceive() && $this->reviewed_at !== null
            && $this->reviewed_by !== null && $this->rejection_reason === null;
    }

    public function fullyReceived(): bool
    {
        return $this->items->isNotEmpty()
            && $this->items->every(fn (PurchaseOrderItem $item) => $item->varianceQuantity() >= 0);
    }

    public function hasHeldUnits(): bool
    {
        return $this->items->contains(fn (PurchaseOrderItem $item) => $item->heldQuantity() > 0);
    }

    public function canCancelRemainder(): bool
    {
        return $this->status === 'partially_received' && $this->readyForDelivery()
            && $this->finalized_at === null && $this->cancellation_reason === null
            && $this->receipts->isNotEmpty() && ! $this->hasHeldUnits()
            && $this->items->every(fn (PurchaseOrderItem $item) => $item->cancelled_quantity === 0)
            && ! $this->fullyReceived();
    }

    public function unreceivedAmount(): BigDecimal
    {
        $amount = BigDecimal::zero();
        foreach ($this->items as $item) {
            $amount = $amount->plus($item->unreceivedAmount());
        }

        return $amount->toScale(2);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function canTransitionTo(string $next): bool
    {
        // Ordinary closure still requires full receipt. A partial order has a
        // separate path only after all undelivered units have been accounted for.
        if ($this->status === 'partially_received' && $next === 'closed') {
            return filled($this->cancellation_reason)
                && $this->items->contains(fn (PurchaseOrderItem $item) => $item->cancelled_quantity > 0)
                && $this->items->every(fn (PurchaseOrderItem $item) => $item->outstandingQuantity() === 0);
        }

        return in_array($next, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function transitionTo(string $next): void
    {
        if (! $this->canTransitionTo($next)) {
            throw new DomainException("Cannot change a purchase order from {$this->status} to {$next}.");
        }

        $this->status = $next;
    }

    public function canReceive(): bool
    {
        // A partially received order was already approved.
        return in_array($this->status, ['approved', 'partially_received'], true);
    }
}
